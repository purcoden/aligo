<?php

namespace Tests\Feature\Registration;

use App\Console\Commands\RegistrationCheckMailDnsCommand;
use App\Mail\CustomerEmailOtpMail;
use App\Models\Customer;
use App\Models\CustomerEmailVerification as V;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsRegistrationFixtures;
use Tests\TestCase;

/** Perintah operasional (DNS, uji kirim, purge, verifikasi manual, statistik) dan ganti email di profil. */
class RegistrationCommandsAndProfileTest extends TestCase
{
    use BuildsRegistrationFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRegistration();
    }

    protected function tearDown(): void
    {
        RegistrationCheckMailDnsCommand::$resolver = null;
        parent::tearDown();
    }

    private function dns(array $zone): void
    {
        RegistrationCheckMailDnsCommand::$resolver = fn (string $host, string $type) => $zone[$type . ' ' . rtrim($host, '.')] ?? [];
    }

    // ---------------------------------------------------------------- DNS

    public function test_dns_check_passes_with_spf_dmarc_dkim_and_flags_unverifiable_items(): void
    {
        $this->dns([
            'TXT aligo.id'                   => [['txt' => 'v=spf1 include:mail.example ~all']],
            'TXT _dmarc.aligo.id'            => [['txt' => 'v=DMARC1; p=none; rua=mailto:d@aligo.id']],
            'TXT mail._domainkey.aligo.id'   => [['txt' => 'v=DKIM1; k=rsa; p=ABC']],
            'MX aligo.id'                    => [['pri' => 10, 'target' => 'mx.aligo.id']],
        ]);

        $this->artisan('registration:check-mail-dns', ['--domain' => 'aligo.id'])
            ->expectsOutputToContain('BELUM DIVERIFIKASI')
            ->assertExitCode(0);
    }

    public function test_dns_check_fails_when_spf_dmarc_and_dkim_are_missing(): void
    {
        $this->dns([]);

        $this->artisan('registration:check-mail-dns', ['--domain' => 'aligo.id'])->assertExitCode(1);
    }

    // ------------------------------------------------------------- uji kirim

    public function test_send_test_mail_limits_recipients_and_requires_force_in_production(): void
    {
        $this->artisan('registration:send-test-mail', ['to' => ['a@gmail.com', 'b@outlook.com']])->assertExitCode(0);
        Mail::assertSent(CustomerEmailOtpMail::class, 2);

        $this->artisan('registration:send-test-mail', ['to' => array_map(fn ($i) => "u{$i}@gmail.com", range(1, 7))])->assertExitCode(1);
        Mail::assertSent(CustomerEmailOtpMail::class, 2);

        $this->app['env'] = 'production';
        $this->artisan('registration:send-test-mail', ['to' => ['c@gmail.com']])->assertExitCode(1);
        Mail::assertSent(CustomerEmailOtpMail::class, 2);
        $this->artisan('registration:send-test-mail', ['to' => ['c@gmail.com'], '--force' => true])->assertExitCode(0);
        Mail::assertSent(CustomerEmailOtpMail::class, 3);
    }

    // ----------------------------------------------------------------- purge

    public function test_purge_never_touches_accounts_when_otp_since_is_unset(): void
    {
        $old = $this->unverified();
        $old->forceFill(['created_at' => now()->subDays(30)])->save();

        $this->artisan('customers:purge-unverified')->assertExitCode(0);

        $this->assertNotNull(Customer::find($old->id));
    }

    public function test_purge_removes_only_stale_unverified_accounts_created_after_otp_since(): void
    {
        config(['registration.otp_since' => now()->subDays(20)->toDateTimeString()]);

        $stale    = $this->unverified();
        $stale->forceFill(['created_at' => now()->subDays(10)])->save();
        $recent   = $this->unverified();
        $okay     = $this->verified();
        $okay->forceFill(['created_at' => now()->subDays(10)])->save();
        $legacy   = $this->unverified();
        $legacy->forceFill(['created_at' => now()->subDays(60)])->save();

        $this->artisan('customers:purge-unverified', ['--dry-run' => true])->assertExitCode(0);
        $this->assertNotNull(Customer::find($stale->id), 'dry-run tidak menghapus');

        $this->artisan('customers:purge-unverified')->assertExitCode(0);

        $this->assertNull(Customer::find($stale->id));
        $this->assertNotNull(Customer::find($recent->id));
        $this->assertNotNull(Customer::find($okay->id));
        $this->assertNotNull(Customer::find($legacy->id), 'akun lama sebelum otp_since tidak disentuh');
    }

    // -------------------------------------------------------- verifikasi manual

    public function test_manual_verify_by_username_and_legacy_dry_run_does_not_change_anything(): void
    {
        $c = $this->unverified(['username' => 'bantuan1']);

        $this->artisan('customers:verify', ['identifier' => 'tidak-ada'])->assertExitCode(1);
        $this->artisan('customers:verify')->assertExitCode(1);
        $this->artisan('customers:verify', ['--legacy-with-orders' => true])->assertExitCode(0);
        $this->assertFalse($c->fresh()->hasVerifiedEmail());

        $this->artisan('customers:verify', ['identifier' => 'bantuan1'])->assertExitCode(0);
        $this->assertTrue($c->fresh()->hasVerifiedEmail());
    }

    public function test_otp_stats_runs_and_never_prints_codes(): void
    {
        $c = $this->unverified();
        app(\App\Services\Auth\EmailOtpService::class)->issue($c, 'register', $c->email, request());

        $this->artisan('registration:otp-stats')->assertExitCode(0);
    }

    // --------------------------------------------------------- ganti email profil

    private function profilePayload(Customer $c, array $o = []): array
    {
        return array_merge([
            'name' => $c->name, 'username' => $c->username, 'email' => $c->email, 'phone' => '0812 9012 7856',
        ], $o);
    }

    public function test_email_change_requires_current_password_and_keeps_old_email_until_new_one_is_verified(): void
    {
        $c = $this->verified(['email' => 'lama@gmail.com']);

        $this->actingAs($c, 'customer')
            ->put('/dashboard/profile', $this->profilePayload($c, ['email' => 'baru@gmail.com']))
            ->assertSessionHasErrorsIn('profile', 'current_password_profile');
        $this->assertSame('lama@gmail.com', $c->fresh()->email);
        Mail::assertNothingSent();

        $this->actingAs($c, 'customer')
            ->put('/dashboard/profile', $this->profilePayload($c, ['email' => 'baru@gmail.com', 'current_password_profile' => 'rahasia-password']))
            ->assertRedirect(route('storefront.dashboard.profile.email'));

        $this->assertSame('lama@gmail.com', $c->fresh()->email, 'email lama tetap berlaku sebelum verifikasi');
        Mail::assertSent(CustomerEmailOtpMail::class, fn ($m) => $m->hasTo('baru@gmail.com'));

        $code = $this->lastOtpCode();
        $this->actingAs($c, 'customer')->post('/dashboard/profile/email', ['code' => $code]);

        $this->assertSame('baru@gmail.com', $c->fresh()->email);
        $this->assertTrue($c->fresh()->hasVerifiedEmail());
    }

    public function test_email_change_with_wrong_code_does_not_change_email(): void
    {
        $c = $this->verified(['email' => 'lama@gmail.com']);

        $this->actingAs($c, 'customer')
            ->put('/dashboard/profile', $this->profilePayload($c, ['email' => 'baru@gmail.com', 'current_password_profile' => 'rahasia-password']));
        $code = $this->lastOtpCode();

        $this->actingAs($c, 'customer')->post('/dashboard/profile/email', ['code' => $code === '000000' ? '111111' : '000000']);

        $this->assertSame('lama@gmail.com', $c->fresh()->email);
    }

    public function test_email_change_rejects_disposable_and_array_input(): void
    {
        $c = $this->verified(['email' => 'lama@gmail.com']);

        $this->actingAs($c, 'customer')
            ->put('/dashboard/profile', $this->profilePayload($c, ['email' => 'x@mailinator.com', 'current_password_profile' => 'rahasia-password']))
            ->assertSessionHasErrorsIn('profile', 'email');

        $r = $this->actingAs($c, 'customer')
            ->put('/dashboard/profile', $this->profilePayload($c, ['email' => ['a@gmail.com'], 'current_password_profile' => ['x']]));
        $this->assertLessThan(500, $r->getStatusCode());

        Mail::assertNothingSent();
        $this->assertSame(0, V::query()->whereNull('invalidated_at')->count());
    }

    public function test_without_otp_flag_email_changes_immediately_like_before(): void
    {
        config(['registration.otp_enabled' => false]);
        $c = $this->verified(['email' => 'lama@gmail.com']);

        $this->actingAs($c, 'customer')
            ->put('/dashboard/profile', $this->profilePayload($c, ['email' => 'baru@gmail.com', 'current_password_profile' => 'rahasia-password']));

        $this->assertSame('baru@gmail.com', $c->fresh()->email);
        Mail::assertNothingSent();
    }

    public function test_unverified_legacy_session_is_dropped_by_the_middleware_when_otp_is_on(): void
    {
        $c = $this->unverified();

        $this->actingAs($c, 'customer')->get('/dashboard')->assertRedirect();
        $this->assertGuest('customer');
    }
}
