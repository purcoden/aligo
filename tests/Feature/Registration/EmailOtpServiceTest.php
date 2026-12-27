<?php

namespace Tests\Feature\Registration;

use App\Mail\CustomerEmailOtpMail;
use App\Models\Customer;
use App\Models\CustomerEmailVerification as V;
use App\Services\Auth\EmailOtpService;
use App\Services\Auth\OtpResult;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsRegistrationFixtures;
use Tests\TestCase;

/** Inti OTP: kode, hash, kedaluwarsa, percobaan, cooldown, batas kirim, kunci akun, kegagalan kirim. */
class EmailOtpServiceTest extends TestCase
{
    use BuildsRegistrationFixtures;

    private EmailOtpService $otp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRegistration();
        $this->otp = app(EmailOtpService::class);
    }

    private function req(string $ip = '203.0.113.10', ?string $device = null): Request
    {
        $r = Request::create('/verifikasi-email', 'POST', [], [], [], ['REMOTE_ADDR' => $ip]);

        if ($device) {
            $r->cookies->set('ag_dev', $device);
        }

        return $r;
    }

    private function issue(Customer $c, ?Request $r = null): OtpResult
    {
        return $this->otp->issue($c, 'register', $c->email, $r ?? $this->req());
    }

    private function verify(Customer $c, string $code, ?Request $r = null): OtpResult
    {
        return $this->otp->verify($c, 'register', $code, $r ?? $this->req());
    }

    private function seedSent(string $email, int $count, int $minutesAgo = 5, int $customerId = 9999): void
    {
        foreach (range(1, $count) as $i) {
            V::query()->forceCreate([
                'customer_id' => $customerId, 'purpose' => 'register', 'email' => $email, 'code_hash' => str_repeat('a', 64),
                'delivery_status' => 'sent', 'sent_at' => now()->subMinutes($minutesAgo), 'expires_at' => now()->addMinutes(5),
                'invalidated_at' => now(),
            ]);
        }
    }

    // ------------------------------------------------------------- kode & hash

    public function test_code_is_six_digits_hashed_and_never_stored_in_plain_text(): void
    {
        $c = $this->unverified();

        $this->assertSame(OtpResult::SENT, $this->issue($c)->status);

        $code = $this->lastOtpCode();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        $row = V::query()->firstOrFail();
        $this->assertSame(64, strlen($row->code_hash));
        $this->assertNotSame($code, $row->code_hash);

        $dump = json_encode(DB::table('customer_email_verifications')->get()->all());
        $this->assertStringNotContainsString('"' . $code . '"', $dump, 'kode polos tidak boleh ada di basis data');
        $this->assertTrue($row->expires_at->between(now()->addMinutes(9), now()->addMinutes(10)->addSecond()));
        $this->assertSame($c->email, $row->email);
    }

    public function test_correct_code_verifies_the_account_exactly_once(): void
    {
        $c = $this->unverified();
        $this->issue($c);
        $code = $this->lastOtpCode();

        $this->assertFalse($c->fresh()->hasVerifiedEmail());
        $this->assertSame(OtpResult::VERIFIED, $this->verify($c, $code)->status);
        $this->assertTrue($c->fresh()->hasVerifiedEmail());

        // sekali pakai
        $this->assertNotSame(OtpResult::VERIFIED, $this->verify($c, $code)->status);
    }

    public function test_the_code_is_bound_to_account_purpose_and_email(): void
    {
        $a = $this->unverified();
        $b = $this->unverified();
        $this->issue($a);
        $code = $this->lastOtpCode();

        // kode milik akun A tidak berlaku untuk akun B
        $this->issue($b);
        $this->assertNotSame(OtpResult::VERIFIED, $this->otp->verify($b, 'register', $code === $this->lastOtpCode() ? '000001' : $code, $this->req('203.0.113.77'))->status);
    }

    public function test_input_is_sanitized_and_malformed_codes_are_rejected_without_counting_as_attempts(): void
    {
        $c = $this->unverified();
        $this->issue($c);
        $code = $this->lastOtpCode();

        foreach (['abc123', '12345', '1234567', '', "12 34\n56x", '１２３４５６', '12-34-56'] as $bad) {
            $this->assertSame(OtpResult::INVALID, $this->verify($c, $bad)->status, json_encode($bad));
        }

        $this->assertSame(0, V::query()->firstOrFail()->attempts, 'format salah tidak menghabiskan percobaan');

        // spasi di tengah kode yang benar diperbolehkan (tempel dari email)
        $this->assertSame(OtpResult::VERIFIED, $this->verify($c, substr($code, 0, 3) . ' ' . substr($code, 3))->status);
    }

    // ------------------------------------------------------------- kedaluwarsa & percobaan

    public function test_code_expires_after_ten_minutes_with_a_generic_message(): void
    {
        $c = $this->unverified();
        $this->issue($c);
        $code = $this->lastOtpCode();

        $this->travel(11)->minutes();

        $result = $this->verify($c, $code);
        $this->assertSame(OtpResult::EXPIRED, $result->status);
        $this->assertSame('Kode salah atau sudah kedaluwarsa. Minta kode baru.', $result->message());
        $this->assertFalse($c->fresh()->hasVerifiedEmail());
    }

    public function test_five_wrong_attempts_burn_the_code_even_if_the_right_one_follows(): void
    {
        $c = $this->unverified();
        $this->issue($c);
        $code = $this->lastOtpCode();
        $wrong = $code === '000000' ? '111111' : '000000';

        foreach ([4, 3, 2, 1, 0] as $left) {
            $r = $this->verify($c, $wrong);
            $this->assertSame(OtpResult::INVALID, $r->status);
            $this->assertSame($left, $r->attemptsLeft);
        }

        $this->assertNotSame(OtpResult::VERIFIED, $this->verify($c, $code)->status, 'kode hangus setelah 5 salah');
        $this->assertFalse($c->fresh()->hasVerifiedEmail());
    }

    public function test_account_is_locked_after_five_exhausted_codes(): void
    {
        $c = $this->unverified();

        foreach (range(1, 5) as $i) {
            V::query()->forceCreate([
                'customer_id' => $c->getKey(), 'purpose' => 'register', 'email' => $c->email, 'code_hash' => str_repeat('b', 64),
                'attempts' => 5, 'delivery_status' => 'sent', 'sent_at' => now()->subMinutes(20 + $i), 'expires_at' => now()->subMinutes(10),
                'invalidated_at' => now()->subMinutes(10),
            ]);
        }

        $this->assertGreaterThan(0, $this->otp->lockedFor($c, 'register'));
        $this->assertSame(OtpResult::LOCKED, $this->issue($c)->status);
        $this->assertSame(OtpResult::LOCKED, $this->verify($c, '123456')->status);

        // 30 menit setelah kode terakhir hangus kunci selesai
        $this->travel(31)->minutes();
        $this->assertSame(0, $this->otp->lockedFor($c, 'register'));
    }

    // ------------------------------------------------------------- cooldown & kirim ulang

    public function test_resend_cooldown_grows_60_120_300_seconds(): void
    {
        $c = $this->unverified();

        $this->assertSame(OtpResult::SENT, $this->issue($c)->status);

        $r = $this->issue($c);
        $this->assertSame(OtpResult::COOLDOWN, $r->status);
        $this->assertEqualsWithDelta(60, $r->retryAfter, 2);

        $this->travel(61)->seconds();
        $this->assertSame(OtpResult::SENT, $this->issue($c)->status);          // kirim ke-2
        $this->assertEqualsWithDelta(120, $this->otp->cooldownRemaining($c, 'register'), 2);

        $this->travel(121)->seconds();
        $this->assertSame(OtpResult::SENT, $this->issue($c)->status);          // kirim ke-3
        $this->assertEqualsWithDelta(300, $this->otp->cooldownRemaining($c, 'register'), 2);

        $this->travel(299)->seconds();
        $this->assertSame(OtpResult::COOLDOWN, $this->issue($c)->status);
    }

    public function test_a_new_code_invalidates_the_previous_one_only_after_it_is_sent(): void
    {
        $c = $this->unverified();
        $this->issue($c);
        $first = $this->lastOtpCode();

        $this->travel(61)->seconds();
        $this->issue($c);
        $second = $this->lastOtpCode();

        $this->assertNotSame($first, $second);
        $this->assertNotSame(OtpResult::VERIFIED, $this->verify($c, $first, $this->req('203.0.113.50'))->status);
        $this->assertSame(OtpResult::VERIFIED, $this->verify($c, $second, $this->req('203.0.113.50'))->status);
    }

    public function test_status_for_the_page_never_sends_anything(): void
    {
        $c = $this->unverified();

        $status = $this->otp->status($c, 'register');

        $this->assertFalse($status['has_code']);
        Mail::assertNothingSent();
        $this->assertSame(0, V::query()->whereNull('invalidated_at')->count());
    }

    // ------------------------------------------------------------- batas kirim

    public function test_per_email_hourly_and_daily_caps(): void
    {
        $c = $this->unverified(['email' => 'korban@gmail.com']);

        $this->seedSent('korban@gmail.com', 5, 10);
        $r = $this->issue($c);
        $this->assertSame(OtpResult::LIMITED, $r->status);
        $this->assertGreaterThan(0, $r->retryAfter);

        // jam berikutnya: batas harian 10 (5 dari jam lalu + 5 baru di luar jam ini)
        V::query()->delete();
        $this->seedSent('korban@gmail.com', 10, 120);
        $this->assertSame(OtpResult::LIMITED, $this->issue($c)->status);
        Mail::assertNothingSent();
    }

    public function test_email_cap_applies_across_accounts_so_one_victim_cannot_be_flooded(): void
    {
        $victim = 'korban@gmail.com';
        $this->seedSent($victim, 5, 10, 111);

        $other = $this->unverified(['email' => $victim . '.x']);
        $other->forceFill(['email' => $victim])->saveQuietly();

        $this->assertSame(OtpResult::LIMITED, $this->issue($other)->status);
    }

    public function test_global_hourly_and_daily_caps_protect_the_sender_reputation(): void
    {
        config(['registration.otp.global_hourly' => 3, 'registration.otp.global_daily' => 100]);
        foreach (range(1, 3) as $i) {
            $this->seedSent("orang{$i}@gmail.com", 1, 5, 200 + $i);
        }

        $c = $this->unverified();
        $this->assertSame(OtpResult::BUSY, $this->issue($c)->status);
        Mail::assertNothingSent();

        config(['registration.otp.global_hourly' => 100, 'registration.otp.global_daily' => 3]);
        $this->assertSame(OtpResult::BUSY, $this->issue($c)->status);
    }

    public function test_failed_deliveries_are_logged_safely_and_do_not_consume_quota_or_invalidate_old_codes(): void
    {
        $c = $this->unverified();
        $this->issue($c);
        $old = $this->lastOtpCode();

        Log::spy();
        $this->travel(61)->seconds();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('550 rejected user@secret.example from 198.51.100.1'));

        $result = $this->issue($c);

        $this->assertSame(OtpResult::SEND_FAILED, $result->status);
        $failed = V::query()->where('delivery_status', 'failed')->first();
        $this->assertNotNull($failed);
        $this->assertSame('RuntimeException', $failed->delivery_error);

        // log aman: tanpa kode, tanpa alamat email lengkap
        Log::shouldHaveReceived('error')->withArgs(function (string $msg, array $ctx) use ($old) {
            $dump = json_encode($ctx);

            return $msg === 'registration.otp.send_failed'
                && ! str_contains($dump, '@secret.example')
                && ! str_contains($dump, $old)
                && ! preg_match('/\b\d{6}\b/', $dump);
        })->once();

        // kuota tidak terpakai, kode lama tetap berlaku
        $this->assertSame(OtpResult::VERIFIED, $this->verify($c, $old, $this->req('203.0.113.99'))->status);
    }

    // ------------------------------------------------------------- ganti email

    public function test_email_change_code_applies_the_new_email_and_marks_it_verified(): void
    {
        $c = $this->verified(['email' => 'lama@gmail.com']);

        $this->assertSame(OtpResult::SENT, $this->otp->issue($c, 'email_change', 'baru@gmail.com', $this->req())->status);
        Mail::assertSent(CustomerEmailOtpMail::class, fn ($m) => $m->hasTo('baru@gmail.com') && $m->purpose === 'email_change');

        $this->assertSame('lama@gmail.com', $c->fresh()->email, 'email baru belum berlaku sebelum kode benar');

        $this->assertSame(OtpResult::VERIFIED, $this->otp->verify($c, 'email_change', $this->lastOtpCode(), $this->req())->status);
        $this->assertSame('baru@gmail.com', $c->fresh()->email);
        $this->assertTrue($c->fresh()->hasVerifiedEmail());
    }

    public function test_email_change_is_refused_if_someone_else_took_the_address_meanwhile(): void
    {
        $c = $this->verified(['email' => 'lama@gmail.com']);
        $this->otp->issue($c, 'email_change', 'rebutan@gmail.com', $this->req());
        $code = $this->lastOtpCode();

        $this->verified(['email' => 'rebutan@gmail.com']);

        $this->assertSame(OtpResult::TAKEN, $this->otp->verify($c, 'email_change', $code, $this->req())->status);
        $this->assertSame('lama@gmail.com', $c->fresh()->email);
    }

    // ------------------------------------------------------------- email OTP

    public function test_otp_email_is_plain_transactional_with_consistent_sender_and_reply_to(): void
    {
        config(['registration.mail' => ['from_address' => 'halo@aligo.id', 'from_name' => 'ALIGO', 'reply_to' => 'halo@aligo.id', 'domain' => 'aligo.id', 'dkim_selectors' => ['mail']]]);

        $c = $this->unverified(['name' => 'Siti']);
        $this->issue($c);

        Mail::assertSent(CustomerEmailOtpMail::class, function (CustomerEmailOtpMail $m) use ($c) {
            $this->assertTrue($m->hasTo($c->email));
            $this->assertTrue($m->hasFrom('halo@aligo.id', 'ALIGO'));
            $this->assertTrue($m->hasReplyTo('halo@aligo.id'));
            $this->assertStringNotContainsString($m->code, $m->envelope()->subject, 'kode tidak ada di subjek');

            $html = $m->render();
            $this->assertStringContainsString($m->code, $html);
            $this->assertStringContainsString('10 menit', $html);
            $this->assertStringContainsString('Jangan bagikan kode ini', $html);
            // Email OTP memakai layout resmi emails.layouts.base (logo + footer ALIGO),
            // tetapi kontennya tetap murni transaksional tanpa bahasa promosi/spam.
            foreach (['diskon', 'promo'] as $spammy) {
                $this->assertStringNotContainsStringIgnoringCase($spammy, $html, "email OTP tidak boleh memuat {$spammy}");
            }

            $text = (new \ReflectionMethod($m, 'content'))->invoke($m)->text;
            $this->assertSame('emails.customer-email-otp-text', $text);

            return true;
        });
    }
}
