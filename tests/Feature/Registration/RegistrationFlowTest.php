<?php

namespace Tests\Feature\Registration;

use App\Mail\CustomerEmailOtpMail;
use App\Models\Customer;
use App\Models\CustomerEmailVerification as V;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\Concerns\BuildsRegistrationFixtures;
use Tests\TestCase;

/** Alur HTTP: daftar → OTP → login; akun belum terverifikasi tidak punya sesi login. */
class RegistrationFlowTest extends TestCase
{
    use BuildsRegistrationFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRegistration();
    }

    private function register(array $override = [], string $ip = '203.0.113.20')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->post('/daftar', $this->registrationPayload($override));
    }

    private function sentCount(): int
    {
        return Mail::sent(CustomerEmailOtpMail::class)->count();
    }

    // ------------------------------------------------------------------ daftar

    public function test_register_creates_an_unverified_account_without_logging_in_and_emails_the_code(): void
    {
        $this->register(['email' => 'Budi.Santoso@Gmail.com'])->assertRedirect(route('storefront.verify-email'));

        $c = Customer::where('username', 'budi.santoso')->firstOrFail();
        $this->assertGuest('customer');
        $this->assertNull($c->email_verified_at);
        $this->assertSame('budi.santoso@gmail.com', $c->email, 'email dinormalkan huruf kecil');
        $this->assertSame('6281290127856', $c->phone, 'nomor disimpan format 62… seperti data lama');
        $this->assertTrue(Hash::check('rahasia-password', $c->password));

        Mail::assertSent(CustomerEmailOtpMail::class, fn ($m) => $m->hasTo('budi.santoso@gmail.com'));
        $this->assertSame(1, $this->sentCount());
    }

    public function test_unverified_account_cannot_reach_the_dashboard_or_act_as_a_logged_in_customer(): void
    {
        $this->register();

        $this->get('/dashboard')->assertRedirect(route('storefront.login'));
        $this->get('/dashboard/order')->assertRedirect(route('storefront.login'));
        $this->assertGuest('customer');
    }

    public function test_opening_the_otp_page_never_sends_a_code_and_shows_spam_folder_guidance(): void
    {
        $this->register();
        $before = $this->sentCount();

        foreach (range(1, 4) as $i) {
            $html = $this->get('/verifikasi-email')->assertOk()->getContent();
        }

        $this->assertSame($before, $this->sentCount(), 'memuat halaman tidak boleh mengirim kode');
        $this->assertStringContainsString('Jika kode OTP belum masuk ke email utama, silakan periksa folder Spam.', $html);
        $this->assertStringContainsString('budi.santoso@gmail.com', $html);
        $this->assertStringContainsString('data-role="otp-resend"', $html);
        $this->assertStringContainsString('data-seconds="', $html);
        $this->assertMatchesRegularExpression('/data-role="otp-resend"\s+data-seconds="(5\d|60)"\s+disabled/', $html);
        $this->assertStringContainsString('autocomplete="one-time-code"', $html);
        $this->assertStringContainsString('inputmode="numeric"', $html);
        $this->assertStringNotContainsString('pasti masuk', $html, 'tidak menjanjikan Inbox');
        $this->assertStringContainsString('noindex', $html);
    }

    public function test_the_page_without_a_pending_session_redirects_to_login(): void
    {
        $this->get('/verifikasi-email')->assertRedirect(route('storefront.login'));
        $this->post('/verifikasi-email', ['code' => '123456'])->assertRedirect(route('storefront.login'));
        $this->post('/verifikasi-email/kirim-ulang')->assertRedirect(route('storefront.login'));
        Mail::assertNothingSent();
    }

    public function test_wrong_code_keeps_the_user_logged_out_and_correct_code_logs_in(): void
    {
        $this->register();
        $code = $this->lastOtpCode();
        $wrong = $code === '000000' ? '111111' : '000000';

        $this->post('/verifikasi-email', ['code' => $wrong])
            ->assertRedirect()->assertSessionHasErrors('code');
        $this->assertGuest('customer');

        $oldSession = session()->getId();

        $this->post('/verifikasi-email', ['code' => $code])->assertRedirect(route('storefront.dashboard.index'));

        $this->assertAuthenticated('customer');
        $c = Customer::where('username', 'budi.santoso')->firstOrFail();
        $this->assertNotNull($c->email_verified_at);
        $this->assertNotNull($c->last_login_at);
        $this->assertNotSame($oldSession, session()->getId(), 'sesi diputar ulang setelah verifikasi');
        $this->get('/dashboard')->assertOk();
    }

    public function test_resend_is_rate_controlled_by_cooldown(): void
    {
        $this->register();
        $this->assertSame(1, $this->sentCount());

        // langsung kirim ulang: ditolak karena cooldown, tidak ada email baru
        $this->post('/verifikasi-email/kirim-ulang')->assertSessionHasErrors('resend');
        $this->assertSame(1, $this->sentCount());

        $this->travel(61)->seconds();
        $this->post('/verifikasi-email/kirim-ulang')->assertSessionHas('otp_notice');
        $this->assertSame(2, $this->sentCount());
    }

    // -------------------------------------------------------------------- login

    public function test_login_of_an_unverified_account_gives_no_session_and_goes_to_the_code_page(): void
    {
        $c = $this->unverified(['email' => 'lama@gmail.com', 'username' => 'lama']);

        $this->post('/masuk', ['login' => 'lama', 'password' => 'rahasia-password'])
            ->assertRedirect(route('storefront.verify-email'));

        $this->assertGuest('customer');
        $this->assertSame(1, $this->sentCount());

        // login lagi segera: halaman kode muncul tetapi tidak ada email baru (cooldown)
        $this->post('/logout-tidak-ada');
        $this->post('/masuk', ['login' => 'lama', 'password' => 'rahasia-password'])->assertRedirect(route('storefront.verify-email'));
        $this->assertSame(1, $this->sentCount());
        $this->assertNull($c->fresh()->last_login_at, 'belum login sungguhan');
    }

    public function test_login_errors_are_generic_and_do_not_reveal_whether_the_account_exists(): void
    {
        $this->unverified(['email' => 'ada@gmail.com', 'username' => 'ada']);

        $wrongPassword = $this->post('/masuk', ['login' => 'ada', 'password' => 'salah-banget']);
        $unknown       = $this->post('/masuk', ['login' => 'tidak-ada', 'password' => 'salah-banget']);

        $this->assertSame($wrongPassword->getStatusCode(), $unknown->getStatusCode());
        $this->assertSame(
            session('errors')->getBag('default')->first('login'),
            'Akun atau kata sandi salah.'
        );
        $wrongPassword->assertSessionHasErrors(['login' => 'Akun atau kata sandi salah.']);
        $unknown->assertSessionHasErrors(['login' => 'Akun atau kata sandi salah.']);
        Mail::assertNothingSent();
    }

    public function test_verified_account_logs_in_normally(): void
    {
        $this->verified(['username' => 'oke']);

        $this->post('/masuk', ['login' => 'oke', 'password' => 'rahasia-password'])->assertRedirect(route('storefront.dashboard.index'));

        $this->assertAuthenticated('customer');
        Mail::assertNothingSent();
    }

    // ------------------------------------------------------------ validasi daftar

    public function test_registration_validation_rejects_bad_email_phone_and_name(): void
    {
        $cases = [
            ['email', ['email' => 'x@mailinator.com'], 'sementara'],
            ['email', ['email' => 'x@domain-tanpa-mx.example'], 'tidak dapat menerima'],
            ['phone', ['phone' => '+1 415 555 0132'], 'seluler Indonesia'],
            ['phone', ['phone' => '0000000000'], 'tidak valid'],
            ['phone', ['phone' => '081111111111'], 'aktif milikmu'],
            ['name',  ['name' => 'Budi <script>'], 'karakter yang tidak diizinkan'],
            ['password', ['password' => 'pendek', 'password_confirmation' => 'pendek'], 'minimal'],
        ];

        foreach ($cases as [$field, $override, $needle]) {
            \Illuminate\Support\Facades\RateLimiter::clear('x');
            \Illuminate\Support\Facades\Cache::flush();

            $response = $this->register($override);
            $response->assertSessionHasErrors($field);
            $this->assertStringContainsString($needle, session('errors')->first($field), $field);
        }

        $this->assertSame(0, Customer::count());
        Mail::assertNothingSent();
    }

    public function test_duplicate_messages_are_specific_at_registration_as_decided(): void
    {
        $this->verified(['username' => 'adaorang', 'email' => 'ada@gmail.com', 'phone' => '6281345297016']);

        $this->register(['username' => 'adaorang'])->assertSessionHasErrors(['username' => 'Username sudah dipakai.']);

        \Illuminate\Support\Facades\Cache::flush();
        $this->register(['email' => 'ada@gmail.com'])->assertSessionHasErrors(['email' => 'Email sudah dipakai.']);

        \Illuminate\Support\Facades\Cache::flush();
        $this->register(['phone' => '0813 4529 7016'])->assertSessionHasErrors(['phone' => 'Nomor WhatsApp sudah terdaftar.']);
    }

    // ------------------------------------------------------------- saklar rilis

    public function test_with_otp_disabled_the_legacy_behaviour_is_kept_but_new_validation_still_applies(): void
    {
        config(['registration.otp_enabled' => false]);

        $this->register()->assertRedirect(route('storefront.dashboard.index'));
        $this->assertAuthenticated('customer');
        Mail::assertNothingSent();

        auth('customer')->logout();
        \Illuminate\Support\Facades\Cache::flush();
        $this->register(['username' => 'lain', 'email' => 'lain@gmail.com', 'phone' => '0000000000'])->assertSessionHasErrors('phone');
    }

    // --------------------------------------------------- sesi lama & checkout tamu

    public function test_a_legacy_logged_in_unverified_session_is_dropped_on_dashboard_but_public_pages_still_work(): void
    {
        $legacy = $this->unverified();
        $this->actingAs($legacy, 'customer');

        $this->get('/calculator/winrate')->assertOk();
        $this->assertGuest('customer');

        $this->actingAs($legacy, 'customer');
        $this->get('/dashboard/history')->assertRedirect(route('storefront.verify-email'));
        $this->assertGuest('customer');
    }

    public function test_checkout_treats_an_unverified_session_as_a_guest_without_touching_checkout_code(): void
    {
        $legacy = $this->unverified();
        $this->actingAs($legacy, 'customer');

        // /checkout dipanggil tanpa kontak: sebagai tamu wajib kontak, sehingga 422 (bukan 500/redirect).
        $response = $this->postJson('/checkout', ['service_id' => 1, 'target' => '12345678']);

        $response->assertStatus(422);
        $this->assertGuest('customer');
        $this->assertSame(0, \App\Models\VipTransaction::count());
    }

    // ------------------------------------------------------------ bantuan akun

    public function test_wrong_email_lets_the_user_start_over_and_frees_the_address(): void
    {
        $this->register(['email' => 'salah.ketik@gmail.com']);

        $this->post('/verifikasi-email/ubah')
            ->assertRedirect(route('storefront.register'))
            ->assertSessionHasInput('username', 'budi.santoso');

        $this->assertSame(0, Customer::count());
        $this->assertSame(0, V::query()->whereNull('invalidated_at')->count());
    }

    public function test_password_reset_proves_email_ownership_and_marks_it_verified(): void
    {
        $c = $this->unverified(['email' => 'reset@gmail.com']);
        $token = Password::broker('customers')->createToken($c);

        $this->post('/reset-password', [
            'token' => $token, 'email' => 'reset@gmail.com',
            'password' => 'password-baru-123', 'password_confirmation' => 'password-baru-123',
        ])->assertRedirect();

        $this->assertNotNull($c->fresh()->email_verified_at);
        $this->assertAuthenticated('customer');
        // tidak langsung dilempar balik oleh middleware verifikasi
        $this->get('/dashboard')->assertOk();
    }

    // -------------------------------------------------- penggantian akun kedaluwarsa

    public function test_stale_unverified_accounts_after_rollout_can_be_replaced_but_old_and_active_ones_cannot(): void
    {
        $rollout = CarbonImmutable::now()->subDays(10);
        config(['registration.otp_since' => $rollout->toIso8601String()]);

        // dibuat setelah rilis, 2 hari lalu, tanpa transaksi => boleh digantikan
        $stale = $this->unverified(['username' => 'penduduk', 'email' => 'budi.santoso@gmail.com', 'phone' => '6281290127856']);
        $stale->forceFill(['created_at' => now()->subDays(2)])->saveQuietly();

        $this->register()->assertRedirect(route('storefront.verify-email'));
        $this->assertNull(Customer::find($stale->id), 'akun kedaluwarsa digantikan');
        $this->assertSame(1, Customer::where('email', 'budi.santoso@gmail.com')->count());
    }

    public function test_accounts_older_than_the_rollout_or_with_transactions_are_never_released(): void
    {
        config(['registration.otp_since' => now()->subDays(10)->toIso8601String()]);

        // akun LAMA (sebelum rilis): tidak boleh disentuh walau belum terverifikasi
        $legacy = $this->unverified(['username' => 'lama', 'email' => 'budi.santoso@gmail.com', 'phone' => '6281290127856']);
        $legacy->forceFill(['created_at' => now()->subDays(60)])->saveQuietly();

        $this->register()->assertSessionHasErrors();
        $this->assertNotNull(Customer::find($legacy->id));

        // akun baru tapi punya transaksi: tidak boleh digantikan
        \Illuminate\Support\Facades\Cache::flush();
        $legacy->forceDelete();
        $withOrder = $this->unverified(['username' => 'beli', 'email' => 'budi.santoso@gmail.com', 'phone' => '6281290127856']);
        $withOrder->forceFill(['created_at' => now()->subDays(2)])->saveQuietly();
        $this->dashTrx($withOrder, 'ALGOTP000001');

        $this->register()->assertSessionHasErrors();
        $this->assertNotNull(Customer::find($withOrder->id));
    }

    public function test_without_a_rollout_date_nothing_is_ever_replaced(): void
    {
        config(['registration.otp_since' => null]);

        $old = $this->unverified(['username' => 'x', 'email' => 'budi.santoso@gmail.com', 'phone' => '6281290127856']);
        $old->forceFill(['created_at' => now()->subDays(30)])->saveQuietly();

        $this->register()->assertSessionHasErrors();
        $this->assertNotNull(Customer::find($old->id));
    }
}
