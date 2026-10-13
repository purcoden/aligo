<?php

namespace Tests\Feature\Registration;

use App\Mail\CustomerEmailOtpMail;
use App\Models\Customer;
use App\Models\CustomerEmailVerification as V;
use App\Services\Auth\EmailOtpService;
use App\Services\Auth\OtpResult;
use App\Support\Registration\ClientKey;
use App\Support\Registration\RegistrationGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\BuildsRegistrationFixtures;
use Tests\TestCase;

/**
 * Keamanan/anti-abuse: spam pendaftaran, brute force OTP, penyalahgunaan kirim ulang,
 * enumerasi, pemalsuan IP/cookie, input aneh, dan log yang aman.
 */
class RegistrationAbuseTest extends TestCase
{
    use BuildsRegistrationFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRegistration();
    }

    private function fromIp(string $ip, array $headers = [])
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->withHeaders($headers);
    }

    private function req(string $ip = '203.0.113.10', ?string $device = null): Request
    {
        $r = Request::create('/x', 'POST', [], [], [], ['REMOTE_ADDR' => $ip]);
        if ($device) {
            $r->cookies->set('ag_dev', $device);
        }

        return $r;
    }

    private function fresh(int $i): array
    {
        return $this->registrationPayload([
            'username' => "user{$i}", 'email' => "orang{$i}@gmail.com",
            // nomor seluler Indonesia valid & berbeda untuk tiap akun, tanpa pola berurutan
            'phone' => '0857' . substr(sprintf('%07d', ($i * 7919 + 1357913) % 10000000), 0, 7),
        ]);
    }

    // ------------------------------------------------- spam pendaftaran (IP/email/nomor)

    public function test_registration_per_ip_is_capped_per_hour_and_other_ips_are_not_affected(): void
    {
        foreach (range(1, 5) as $i) {
            $this->fromIp('203.0.113.50')->post('/daftar', $this->fresh($i))->assertRedirect(route('storefront.verify-email'));
        }

        $blocked = $this->fromIp('203.0.113.50')->post('/daftar', $this->fresh(6));
        $blocked->assertSessionHasErrors('email');
        $this->assertStringContainsString('Terlalu banyak percobaan', session('errors')->first('email'));
        $this->assertSame(5, Customer::count());

        // IP lain tidak terdampak
        $this->fromIp('198.51.100.9')->post('/daftar', $this->fresh(7))->assertRedirect(route('storefront.verify-email'));
    }

    public function test_spoofed_forwarded_headers_from_untrusted_clients_cannot_bypass_the_ip_limit(): void
    {
        foreach (range(1, 5) as $i) {
            $this->fromIp('203.0.113.60', ['X-Forwarded-For' => "10.0.0.{$i}"])->post('/daftar', $this->fresh($i));
        }

        // klien yang sama mengganti X-Forwarded-For / X-Real-IP / Client-IP: tetap terblokir
        $this->fromIp('203.0.113.60', ['X-Forwarded-For' => '192.0.2.77', 'X-Real-IP' => '192.0.2.78', 'Client-IP' => '192.0.2.79'])
            ->post('/daftar', $this->fresh(9))->assertSessionHasErrors('email');
        $this->assertSame(5, Customer::count());
    }

    public function test_every_submit_counts_so_email_and_phone_probing_is_throttled(): void
    {
        config(['registration.limits.register_attempt_ip_hourly' => 8]);

        // 8 percobaan yang ditolak validasi (mis. memindai email terdaftar)
        foreach (range(1, 8) as $i) {
            $this->fromIp('203.0.113.70')->post('/daftar', $this->registrationPayload(['email' => 'bukan-email']))->assertSessionHasErrors('email');
        }

        // percobaan ke-9, walau datanya valid, ditolak dengan pesan generik
        $this->fromIp('203.0.113.70')->post('/daftar', $this->fresh(1))->assertSessionHasErrors('email');
        $this->assertStringContainsString('Terlalu banyak percobaan', session('errors')->first('email'));
        $this->assertSame(0, Customer::count());
    }

    public function test_per_email_and_per_phone_registration_limits(): void
    {
        $guard = app(RegistrationGuard::class);
        $request = $this->req('203.0.113.80');

        foreach (range(1, 5) as $i) {
            $guard->recordRegistration($request, 'korban@gmail.com', '6281290127856');
        }

        foreach ([['korban@gmail.com', '6285741289035'], ['lain@gmail.com', '6281290127856']] as [$email, $phone]) {
            try {
                $guard->assertCanRegister($this->req('198.51.100.99'), $email, $phone);
                $this->fail("harus diblokir: {$email}/{$phone}");
            } catch (ValidationException $e) {
                $this->assertStringContainsString('Terlalu banyak percobaan', $e->errors()['email'][0]);
            }
        }
    }

    public function test_device_cookie_is_only_a_supplement_forged_values_are_ignored_and_rotating_it_does_not_reset_ip_limits(): void
    {
        foreach (['', 'zzzz', str_repeat('a', 31), str_repeat('G', 32), '../../etc/passwd', "abc\0"] as $forged) {
            $this->assertNull(ClientKey::device($this->req('203.0.113.1', $forged)), json_encode($forged));
        }

        $this->assertNotNull(ClientKey::device($this->req('203.0.113.1', str_repeat('a', 32))));

        // berganti-ganti cookie perangkat dari IP yang sama tidak menghindari batas IP
        foreach (range(1, 5) as $i) {
            $this->fromIp('203.0.113.90')->withUnencryptedCookie('ag_dev', bin2hex(random_bytes(16)))->post('/daftar', $this->fresh($i));
        }
        $this->fromIp('203.0.113.90')->withUnencryptedCookie('ag_dev', bin2hex(random_bytes(16)))
            ->post('/daftar', $this->fresh(8))->assertSessionHasErrors('email');
    }

    public function test_ipv6_clients_are_grouped_by_their_64_bit_prefix(): void
    {
        $a = ClientKey::ip($this->req('2001:db8:abcd:12:1111:2222:3333:4444'));
        $b = ClientKey::ip($this->req('2001:db8:abcd:12:aaaa:bbbb:cccc:dddd'));
        $c = ClientKey::ip($this->req('2001:db8:abcd:13::1'));

        $this->assertSame($a, $b);
        $this->assertNotSame($a, $c);
    }

    // ------------------------------------------------------------ brute force OTP

    public function test_otp_brute_force_is_stopped_across_resends_by_the_per_account_limit(): void
    {
        $c = $this->unverified();
        $otp = app(EmailOtpService::class);
        $otp->issue($c, 'register', $c->email, $this->req('203.0.113.100'));

        $statuses = [];
        foreach (range(1, 14) as $i) {
            // IP berbeda tiap tebakan agar pembatas IP tidak menutupi pembatas per akun
            $statuses[] = $otp->verify($c, 'register', sprintf('%06d', 100000 + $i), $this->req('198.51.100.' . $i))->status;
        }

        $this->assertContains(OtpResult::LIMITED, $statuses, 'pembatas per akun (12/15 menit) harus menutup tebakan');
        $this->assertNotContains(OtpResult::VERIFIED, $statuses);
        $this->assertFalse($c->fresh()->hasVerifiedEmail());
    }

    public function test_otp_brute_force_is_stopped_per_ip_even_across_many_accounts(): void
    {
        $otp = app(EmailOtpService::class);
        $accounts = collect(range(1, 4))->map(fn () => $this->unverified());

        $limited = 0;
        foreach (range(1, 20) as $i) {
            $c = $accounts[$i % 4];
            $r = $otp->verify($c, 'register', sprintf('%06d', 200000 + $i), $this->req('203.0.113.110'));
            $limited += $r->status === OtpResult::LIMITED ? 1 : 0;
        }

        $this->assertGreaterThan(0, $limited, 'pembatas IP (15/15 menit) aktif');
    }

    public function test_verifying_your_own_account_does_not_reset_the_ip_counter_used_against_a_victim(): void
    {
        $otp = app(EmailOtpService::class);
        $victim = $this->unverified();
        $attacker = $this->unverified();
        $ip = '203.0.113.120';

        $otp->issue($attacker, 'register', $attacker->email, $this->req($ip));
        $mine = $this->lastOtpCode();

        foreach (range(1, 10) as $i) {
            $otp->verify($victim, 'register', sprintf('%06d', 300000 + $i), $this->req($ip));
        }
        $before = RateLimiter::attempts('otp-verify:ip:' . ClientKey::ip($this->req($ip)));

        $this->assertSame(OtpResult::VERIFIED, $otp->verify($attacker, 'register', $mine, $this->req($ip))->status);

        $this->assertGreaterThanOrEqual($before, RateLimiter::attempts('otp-verify:ip:' . ClientKey::ip($this->req($ip))), 'hitungan IP tidak direset oleh verifikasi akun sendiri');
    }

    // ------------------------------------------------------- penyalahgunaan kirim ulang

    public function test_hammering_resend_sends_at_most_one_email_per_cooldown_window(): void
    {
        $this->fromIp('203.0.113.130')->post('/daftar', $this->fresh(1));

        foreach (range(1, 40) as $i) {
            $this->fromIp('203.0.113.130')->post('/verifikasi-email/kirim-ulang');
        }

        $this->assertSame(1, Mail::sent(CustomerEmailOtpMail::class)->count(), 'cooldown menahan semua kirim ulang');
    }

    public function test_resend_is_also_capped_per_ip_across_accounts(): void
    {
        config(['registration.limits.resend_ip_hourly' => 3]);
        $otp = app(EmailOtpService::class);

        $results = collect(range(1, 6))->map(fn () => $otp->issue($this->unverified(), 'register', 'korban' . uniqid() . '@gmail.com', $this->req('203.0.113.140'))->status);

        $this->assertSame(3, $results->filter(fn ($s) => $s === OtpResult::SENT)->count());
        $this->assertContains(OtpResult::LIMITED, $results->all());
    }

    public function test_the_otp_pages_never_leak_whether_an_email_is_registered(): void
    {
        $this->verified(['email' => 'ada@gmail.com']);

        // tanpa sesi tertunda, semua endpoint OTP berperilaku sama untuk siapa pun
        foreach (['/verifikasi-email/kirim-ulang', '/verifikasi-email', '/verifikasi-email/ubah'] as $url) {
            $r = $this->post($url, ['code' => '123456', 'email' => 'ada@gmail.com']);
            $this->assertTrue(in_array($r->getStatusCode(), [302, 405, 404], true), $url);
        }

        Mail::assertNothingSent();
    }

    // ---------------------------------------------------------------- input aneh

    public function test_hostile_inputs_never_cause_server_errors_or_accounts(): void
    {
        $bad = [
            ['name' => str_repeat('A', 5000)],
            ['name' => "Budi\0Santoso"],
            ['username' => str_repeat('u', 5000)],
            ['username' => '../../etc/passwd'],
            ['email' => str_repeat('a', 5000) . '@gmail.com'],
            ['email' => ['x@gmail.com']],
            ['email' => 'тест@gmail.com'],
            ['email' => "a@gmail.com\r\nBcc: victim@gmail.com"],
            ['phone' => str_repeat('9', 5000)],
            ['phone' => ['0812']],
            ['phone' => '0812 9012 7856; DROP TABLE customers'],
            ['password' => str_repeat('p', 5000), 'password_confirmation' => str_repeat('p', 5000)],
            ['password' => ['a'], 'password_confirmation' => ['a']],
        ];

        foreach ($bad as $i => $override) {
            Cache::flush();
            $response = $this->fromIp('203.0.113.15' . ($i % 9))->post('/daftar', $this->registrationPayload($override));

            $this->assertLessThan(500, $response->getStatusCode(), json_encode($override) . substr(strip_tags((string) $response->getContent()), 0, 300));
        }

        $this->assertSame(0, Customer::count());
        Mail::assertNothingSent();
    }

    public function test_code_field_rejects_oversized_and_array_input_without_errors(): void
    {
        $this->fromIp('203.0.113.160')->post('/daftar', $this->fresh(1));

        foreach ([str_repeat('1', 5000), ['1', '2'], '１２３４５６', "123456\0", '<script>'] as $bad) {
            $r = $this->fromIp('203.0.113.160')->post('/verifikasi-email', ['code' => $bad]);

            $this->assertLessThan(500, $r->getStatusCode());
            $this->assertGuest('customer');
        }
    }

    // ----------------------------------------------------------------- log aman

    public function test_logs_never_contain_the_code_password_or_full_email(): void
    {
        Log::spy();

        $this->fromIp('203.0.113.170')->post('/daftar', $this->fresh(1));
        $code = $this->lastOtpCode();
        $this->fromIp('203.0.113.170')->post('/verifikasi-email', ['code' => $code === '000000' ? '111111' : '000000']);
        $this->fromIp('203.0.113.170')->post('/verifikasi-email', ['code' => $code]);

        $safe = true;
        Log::shouldHaveReceived('info')->withArgs(function (string $msg, array $ctx = []) use ($code, &$safe) {
            $dump = json_encode($ctx);
            $safe = $safe && ! str_contains($dump, $code) && ! str_contains($dump, 'rahasia-password') && ! str_contains($dump, '@gmail.com');

            return true;
        });

        $this->assertTrue($safe);
    }

    public function test_verification_rows_never_expose_the_hash_in_serialization(): void
    {
        $c = $this->unverified();
        app(EmailOtpService::class)->issue($c, 'register', $c->email, $this->req());

        $this->assertArrayNotHasKey('code_hash', V::query()->firstOrFail()->toArray());
    }
}
