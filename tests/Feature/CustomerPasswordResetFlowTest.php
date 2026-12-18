<?php

namespace Tests\Feature;

use App\Mail\Transport\BrevoApiTransport;
use App\Mail\Transport\ResendApiTransport;
use App\Models\Customer;
use App\Notifications\CustomerResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class CustomerPasswordResetFlowTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        RateLimiter::clear('password-reset:127.0.0.1');

        $this->customer = Customer::create([
            'name' => 'Siti Rahma',
            'username' => 'sitirahma',
            'email' => 'siti@example.com',
            'phone' => '081234567801',
            'password' => Hash::make('OldPassword123!'),
            'is_active' => true,
        ]);
        $this->customer->forceFill([
            'email_verified_at' => now(),
            'remember_token' => 'initial-remember-token-1234567890',
        ])->save();
    }

    public function test_forgot_password_page_renders_and_sends_reset_link_for_registered_email_case_insensitively(): void
    {
        Notification::fake();

        $this->get(route('storefront.password.request'))
            ->assertOk()
            ->assertSee('Lupa Kata Sandi');

        // Input huruf kapital (umum dari auto-capitalize keyboard mobile) tetap harus menemukan akun.
        $res = $this->post(route('storefront.password.email'), [
            'email' => 'Siti@Example.COM',
        ]);

        $res->assertRedirect(route('storefront.password.sent', ['email' => 'siti@example.com']))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('customer_password_reset_tokens', [
            'email' => 'siti@example.com',
        ]);

        Notification::assertSentTo($this->customer, CustomerResetPassword::class, function (CustomerResetPassword $notification): bool {
            $mail = $notification->toMail($this->customer);

            return $mail->subject === 'Reset Kata Sandi — ALIGO'
                && str_contains($mail->viewData['url'] ?? '', '/reset-password/'.$notification->token);
        });
    }

    public function test_unregistered_email_returns_identical_generic_response_without_sending_notification(): void
    {
        Notification::fake();

        $res = $this->post(route('storefront.password.email'), [
            'email' => 'tidak-terdaftar@example.com',
        ]);

        $res->assertRedirect(route('storefront.password.sent', ['email' => 'tidak-terdaftar@example.com']))
            ->assertSessionHas('status', 'Bila email tidak-terdaftar@example.com terdaftar, tautan reset kata sandi sudah dikirim. Cek juga folder spam.');

        $this->assertDatabaseMissing('customer_password_reset_tokens', [
            'email' => 'tidak-terdaftar@example.com',
        ]);

        Notification::assertNothingSent();
    }

    public function test_valid_token_resets_password_invalidates_old_password_and_cannot_be_reused(): void
    {
        $token = Password::broker('customers')->createToken($this->customer);
        $oldRememberToken = $this->customer->remember_token;

        $this->get(route('storefront.password.reset', [
            'token' => $token,
            'email' => 'Siti@Example.com',
        ]))
            ->assertOk()
            ->assertSee('Atur Ulang Kata Sandi');

        // Reset password dengan token valid (dan email kapitalisasi campuran)
        $res = $this->post(route('storefront.password.update'), [
            'token' => $token,
            'email' => 'Siti@Example.com',
            'password' => 'NewSecurePass456!',
            'password_confirmation' => 'NewSecurePass456!',
        ]);

        $res->assertRedirect(route('storefront.dashboard.index'))
            ->assertSessionHas('status', 'Kata sandi berhasil diubah. Anda sudah masuk.');

        $this->assertAuthenticatedAs($this->customer, 'customer');

        $this->customer->refresh();
        $this->assertTrue(Hash::check('NewSecurePass456!', $this->customer->password));
        $this->assertFalse(Hash::check('OldPassword123!', $this->customer->password));
        $this->assertNotSame($oldRememberToken, $this->customer->remember_token);

        // Token sudah dihapus setelah dipakai sekali
        $this->assertDatabaseMissing('customer_password_reset_tokens', [
            'email' => 'siti@example.com',
        ]);

        // Logout untuk menguji login ulang dan reuse token
        $this->post(route('storefront.logout'));

        // Password lama tidak berlaku lagi
        $this->post(route('storefront.login.submit'), [
            'login' => 'siti@example.com',
            'password' => 'OldPassword123!',
        ])->assertSessionHasErrors('login');

        // Password baru berhasil login
        $this->post(route('storefront.login.submit'), [
            'login' => 'siti@example.com',
            'password' => 'NewSecurePass456!',
        ])->assertRedirect(route('storefront.dashboard.index'));

        $this->post(route('storefront.logout'));

        // Token yang sudah digunakan tidak dapat dipakai ulang
        $this->post(route('storefront.password.update'), [
            'token' => $token,
            'email' => 'siti@example.com',
            'password' => 'AnotherPass789!',
            'password_confirmation' => 'AnotherPass789!',
        ])->assertSessionHasErrors('email');
    }

    public function test_invalid_and_expired_tokens_are_rejected(): void
    {
        // 1. Token salah ditolak
        $this->post(route('storefront.password.update'), [
            'token' => 'invalid-token-xyz',
            'email' => 'siti@example.com',
            'password' => 'NewSecurePass456!',
            'password_confirmation' => 'NewSecurePass456!',
        ])->assertSessionHasErrors('email');

        // 2. Token kedaluwarsa (> 60 menit) ditolak
        $expiredToken = Password::broker('customers')->createToken($this->customer);
        DB::table('customer_password_reset_tokens')
            ->where('email', 'siti@example.com')
            ->update(['created_at' => now()->subMinutes(65)]);

        $this->post(route('storefront.password.update'), [
            'token' => $expiredToken,
            'email' => 'siti@example.com',
            'password' => 'NewSecurePass456!',
            'password_confirmation' => 'NewSecurePass456!',
        ])->assertSessionHasErrors('email');

        // Password lama tetap tidak berubah
        $this->customer->refresh();
        $this->assertTrue(Hash::check('OldPassword123!', $this->customer->password));
    }

    public function test_password_validation_rejects_short_or_mismatched_passwords(): void
    {
        $token = Password::broker('customers')->createToken($this->customer);

        $this->post(route('storefront.password.update'), [
            'token' => $token,
            'email' => 'siti@example.com',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');

        $this->post(route('storefront.password.update'), [
            'token' => $token,
            'email' => 'siti@example.com',
            'password' => 'ValidPass123!',
            'password_confirmation' => 'Mismatch123!',
        ])->assertSessionHasErrors('password');
    }

    public function test_ip_rate_limiting_blocks_excessive_forgot_password_requests(): void
    {
        Notification::fake();

        for ($i = 1; $i <= 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.55'])
                ->post(route('storefront.password.email'), [
                    'email' => "user{$i}@example.com",
                ])
                ->assertRedirect();
        }

        // Percobaan ke-6 dari IP yang sama harus ditolak oleh rate limiter
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.55'])
            ->post(route('storefront.password.email'), [
                'email' => 'user6@example.com',
            ])
            ->assertSessionHasErrors('email');
    }

    public function test_password_reset_email_uses_configured_resend_to_brevo_failover_mailer(): void
    {
        Http::preventStrayRequests();

        config([
            'mail.default' => 'failover',
            'mail.from.address' => 'noreply@favordigital.id',
            'mail.from.name' => 'FAVOR Digital',
            'services.resend.key' => 're_test_only_never_real_key',
            'services.resend.endpoint' => ResendApiTransport::DEFAULT_ENDPOINT,
            'services.resend.timeout' => 10,
            'services.resend.from_email' => 'noreply@favordigital.id',
            'services.resend.from_name' => 'FAVOR Digital',
            'services.brevo.api_key' => 'xkeysib-test-only-never-real-key',
            'services.brevo.endpoint' => BrevoApiTransport::DEFAULT_ENDPOINT,
            'services.brevo.timeout' => 10,
        ]);

        Mail::purge('failover');
        Mail::purge('resend');
        Mail::purge('brevo');

        // Simulasikan Resend 503 -> otomatis failover ke Brevo
        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response(['message' => 'Service Unavailable'], 503),
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response(['messageId' => '<brevo-reset-ok>'], 201),
        ]);

        $this->post(route('storefront.password.email'), [
            'email' => 'siti@example.com',
        ])->assertRedirect(route('storefront.password.sent', ['email' => 'siti@example.com']));

        Http::assertSentCount(2);
        Http::assertSent(fn (HttpRequest $req) => $req->url() === ResendApiTransport::DEFAULT_ENDPOINT);
        Http::assertSent(function (HttpRequest $req): bool {
            $data = $req->data();

            return $req->url() === BrevoApiTransport::DEFAULT_ENDPOINT
                && ($data['subject'] ?? '') === 'Reset Kata Sandi — ALIGO'
                && str_contains((string) ($data['htmlContent'] ?? ''), '/reset-password/');
        });
    }
}
