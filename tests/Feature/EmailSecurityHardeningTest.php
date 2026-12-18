<?php

namespace Tests\Feature;

use App\Mail\OrderFulfilledMail;
use App\Mail\OrderInvoiceMail;
use App\Mail\OrderStatusUpdatedMail;
use App\Mail\Transport\BrevoApiTransport;
use App\Mail\Transport\MailProviderException;
use App\Mail\Transport\MailSecurityGuard;
use App\Mail\Transport\ResendApiTransport;
use App\Models\Customer;
use App\Models\CustomerEmailVerification;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Auth\EmailOtpService;
use App\Services\Auth\OtpResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class EmailSecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private const FAKE_RESEND_KEY = 're_test_only_hardening_resend_secret';

    private const FAKE_BREVO_KEY = 'xkeysib-test-only-hardening-brevo-secret';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::preventStrayRequests();

        config([
            'mail.default' => 'failover',
            'mail.from.address' => 'noreply@favordigital.id',
            'mail.from.name' => 'FAVOR Digital',
            'mail.security.emergency_kill_switch' => false,
            'mail.security.rate_limit_enabled' => true,
            'mail.security.max_recipients' => 10,
            'mail.security.max_subject_length' => 255,
            'mail.security.max_payload_bytes' => 524288,
            'mail.security.max_attachments' => 5,
            'mail.security.max_attachment_bytes' => 5242880,
            'mail.security.per_recipient_hourly' => 20,
            'mail.security.global_per_minute' => 60,
            'mail.security.global_daily' => 2000,
            'mail.security.fallback_per_minute' => 30,
            'services.resend.key' => self::FAKE_RESEND_KEY,
            'services.resend.endpoint' => ResendApiTransport::DEFAULT_ENDPOINT,
            'services.resend.timeout' => 10,
            'services.resend.from_email' => 'noreply@favordigital.id',
            'services.resend.from_name' => 'FAVOR Digital',
            'services.brevo.api_key' => self::FAKE_BREVO_KEY,
            'services.brevo.endpoint' => BrevoApiTransport::DEFAULT_ENDPOINT,
            'services.brevo.timeout' => 10,
        ]);

        Mail::purge('failover');
        Mail::purge('resend');
        Mail::purge('brevo');
    }

    public function test_emergency_kill_switch_via_config_blocks_failover_resend_and_brevo_with_zero_outbound_requests(): void
    {
        config(['mail.security.emergency_kill_switch' => true]);

        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response(['id' => 'should_not_send'], 200),
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response(['messageId' => 'should_not_send'], 201),
        ]);

        foreach (['failover', 'resend', 'brevo'] as $mailer) {
            try {
                Mail::mailer($mailer)->raw('Kill switch test', function (Message $m) {
                    $m->to('user@example.com')->subject('Kill Switch');
                });
                $this->fail("Mailer {$mailer} seharusnya diblokir saat emergency kill switch aktif.");
            } catch (MailProviderException $e) {
                $this->assertSame(MailProviderException::CATEGORY_SECURITY_BLOCKED, $e->category);
                $this->assertFalse($e->shouldFallback());
            }
        }

        Http::assertNothingSent();
    }

    public function test_emergency_kill_switch_via_runtime_cache_blocks_immediately(): void
    {
        Cache::put(MailSecurityGuard::KILL_SWITCH_CACHE_KEY, true, 300);

        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response(['id' => 'should_not_send'], 200),
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response(['messageId' => 'should_not_send'], 201),
        ]);

        try {
            Mail::mailer('failover')->raw('Runtime kill switch', function (Message $m) {
                $m->to('user@example.com')->subject('Runtime Kill Switch');
            });
            $this->fail('Seharusnya diblokir oleh runtime cache kill switch.');
        } catch (MailProviderException $e) {
            $this->assertSame(MailProviderException::CATEGORY_SECURITY_BLOCKED, $e->category);
        }

        Http::assertNothingSent();
    }

    public function test_recipient_count_payload_size_and_attachment_limits_block_without_failover(): void
    {
        config([
            'mail.security.max_recipients' => 2,
            'mail.security.max_payload_bytes' => 1024,
            'mail.security.max_attachments' => 1,
            'mail.security.max_attachment_bytes' => 512,
        ]);

        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response(['id' => 'should_not_send'], 200),
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response(['messageId' => 'should_not_send'], 201),
        ]);

        // 1. Terlalu banyak penerima (3 > 2)
        try {
            Mail::mailer('failover')->raw('Mass send', function (Message $m) {
                $m->to(['a@example.com', 'b@example.com', 'c@example.com'])->subject('Mass');
            });
            $this->fail('Seharusnya ditolak karena melebihi batas penerima.');
        } catch (MailProviderException $e) {
            $this->assertSame(MailProviderException::CATEGORY_SECURITY_BLOCKED, $e->category);
        }

        // 2. Ukuran payload melebihi 1024 byte
        try {
            Mail::mailer('failover')->raw(str_repeat('A', 2048), function (Message $m) {
                $m->to('a@example.com')->subject('Oversized');
            });
            $this->fail('Seharusnya ditolak karena melebihi batas ukuran payload.');
        } catch (MailProviderException $e) {
            $this->assertSame(MailProviderException::CATEGORY_SECURITY_BLOCKED, $e->category);
        }

        // 3. Ukuran attachment melebihi 512 byte
        try {
            Mail::mailer('failover')->raw('With big attachment', function (Message $m) {
                $m->to('a@example.com')
                    ->subject('Big Attachment')
                    ->attachData(str_repeat('X', 1024), 'big.txt', ['mime' => 'text/plain']);
            });
            $this->fail('Seharusnya ditolak karena melebihi batas ukuran attachment.');
        } catch (MailProviderException $e) {
            $this->assertSame(MailProviderException::CATEGORY_SECURITY_BLOCKED, $e->category);
        }

        Http::assertNothingSent();
    }

    public function test_transport_rate_limits_block_per_recipient_spam_and_global_burst_across_different_emails(): void
    {
        config([
            'mail.security.per_recipient_hourly' => 2,
            'mail.security.global_per_minute' => 3,
        ]);

        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response(['id' => 're_ok'], 200),
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response(['messageId' => 'should_not_send'], 201),
        ]);

        // 2 email ke victim@example.com berhasil
        Mail::mailer('failover')->raw('Msg 1', fn (Message $m) => $m->to('victim@example.com')->subject('S1'));
        Mail::mailer('failover')->raw('Msg 2', fn (Message $m) => $m->to('victim@example.com')->subject('S2'));

        // Email ke-3 ke victim@example.com diblokir batas per-recipient hourly (tidak failover)
        try {
            Mail::mailer('failover')->raw('Msg 3', fn (Message $m) => $m->to('victim@example.com')->subject('S3'));
            $this->fail('Email ke-3 ke penerima sama seharusnya diblokir batas per penerima.');
        } catch (MailProviderException $e) {
            $this->assertSame(MailProviderException::CATEGORY_SECURITY_BLOCKED, $e->category);
        }

        // Email ke penerima berbeda masih lolos hingga batas global_per_minute (total ke-3)
        Mail::mailer('failover')->raw('Msg other', fn (Message $m) => $m->to('other@example.com')->subject('S4'));

        // Email ke-4 dalam 1 menit ke email berbeda lagi diblokir batas global_per_minute
        try {
            Mail::mailer('failover')->raw('Msg burst', fn (Message $m) => $m->to('third@example.com')->subject('S5'));
            $this->fail('Email ke-4 seharusnya diblokir batas global per menit.');
        } catch (MailProviderException $e) {
            $this->assertSame(MailProviderException::CATEGORY_SECURITY_BLOCKED, $e->category);
        }

        Http::assertSentCount(3);
    }

    public function test_failover_fallback_burst_limit_prevents_mass_spam_through_brevo(): void
    {
        config([
            'mail.security.fallback_per_minute' => 2,
            'mail.security.global_per_minute' => 20,
            'mail.security.per_recipient_hourly' => 20,
        ]);

        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response(['name' => 'application_error', 'message' => 'Down'], 503),
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response(['messageId' => '<brevo-ok>'], 201),
        ]);

        // 2 failover pertama berhasil ke Brevo
        Mail::mailer('failover')->raw('F1', fn (Message $m) => $m->to('u1@example.com')->subject('F1'));
        Mail::mailer('failover')->raw('F2', fn (Message $m) => $m->to('u2@example.com')->subject('F2'));

        // Failover ke-3 melebihi fallback_per_minute -> Brevo TIDAK dipanggil lagi
        try {
            Mail::mailer('failover')->raw('F3', fn (Message $m) => $m->to('u3@example.com')->subject('F3'));
            $this->fail('Failover ke-3 seharusnya diblokir oleh fallback_per_minute.');
        } catch (TransportException $e) {
            $this->assertStringContainsString('failover ke Brevo', $e->getMessage());
        }

        // 3 request ke Resend + hanya 2 request ke Brevo (total 5)
        Http::assertSentCount(5);
    }

    public function test_otp_spam_cooldown_concurrent_lock_and_brute_force_protection(): void
    {
        config(['registration.otp_enabled' => true]);

        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response(['id' => 're_otp_1'], 200),
        ]);

        $customer = Customer::create([
            'name' => 'Dina',
            'username' => 'dinaharden',
            'email' => 'dina@gmail.com',
            'phone' => '081374928199',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
        ]);

        $otp = app(EmailOtpService::class);
        $req = Request::create('/verifikasi-email/kirim-ulang', 'POST', [], [], [], ['REMOTE_ADDR' => '203.0.113.10']);

        // 1. Concurrent lock aktif -> langsung tolak COOLDOWN tanpa kirim email
        $custLockKey = 'otp-issue-lock:cust:'.$customer->getKey().':'.CustomerEmailVerification::PURPOSE_REGISTER;
        Cache::put($custLockKey, 1, 10);
        $concurrent = $otp->issue($customer, CustomerEmailVerification::PURPOSE_REGISTER, $customer->email, $req);
        $this->assertSame(OtpResult::COOLDOWN, $concurrent->status);
        Http::assertNothingSent();
        Cache::forget($custLockKey);

        // 2. Pengiriman pertama berhasil
        $first = $otp->issue($customer, CustomerEmailVerification::PURPOSE_REGISTER, $customer->email, $req);
        $this->assertSame(OtpResult::SENT, $first->status);
        Http::assertSentCount(1);

        // 3. Pengiriman kedua langsung dari IP berbeda (rotasi IP) tetap ditolak oleh cooldown akun
        $reqRotatedIp = Request::create('/verifikasi-email/kirim-ulang', 'POST', [], [], [], ['REMOTE_ADDR' => '203.0.113.99']);
        $second = $otp->issue($customer, CustomerEmailVerification::PURPOSE_REGISTER, $customer->email, $reqRotatedIp);
        $this->assertSame(OtpResult::COOLDOWN, $second->status);
        Http::assertSentCount(1);

        // 4. Brute force 5 kode salah -> kode hangus (percobaan ke-6 EXPIRED)
        for ($i = 0; $i < 5; $i++) {
            $bad = $otp->verify($customer, CustomerEmailVerification::PURPOSE_REGISTER, '000000', $req);
            $this->assertSame(OtpResult::INVALID, $bad->status);
        }
        $afterExhausted = $otp->verify($customer, CustomerEmailVerification::PURPOSE_REGISTER, '000000', $req);
        $this->assertSame(OtpResult::EXPIRED, $afterExhausted->status);
    }

    public function test_password_reset_blocks_ip_rotation_and_prevents_email_enumeration(): void
    {
        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response(['id' => 're_reset_ok'], 200),
        ]);

        Customer::create([
            'name' => 'Tono',
            'username' => 'tonoreset',
            'email' => 'tono@gmail.com',
            'phone' => '081374928166',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        // 1. Anti-enumeration storefront: email terdaftar vs tidak terdaftar menghasilkan redirect & pesan generik identik
        $resExists = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1'])
            ->post(route('storefront.password.email'), ['email' => 'tono@gmail.com']);
        $resMissing = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.2'])
            ->post(route('storefront.password.email'), ['email' => 'tidakada@gmail.com']);

        $resExists->assertRedirect(route('storefront.password.sent', ['email' => 'tono@gmail.com']));
        $resMissing->assertRedirect(route('storefront.password.sent', ['email' => 'tidakada@gmail.com']));

        // 2. Rotasi IP ke 1 alamat email: setelah 3 hit per email, request ke-4 & ke-5 tidak mengirim email lagi
        RateLimiter::clear('password-reset-email:'.sha1('tono@gmail.com'));
        RateLimiter::clear('password-reset-email-daily:'.sha1('tono@gmail.com'));
        // Reset throttle broker dengan membersihkan token agar hanya menguji batas controller
        DB::table('customer_password_reset_tokens')->delete();

        for ($i = 1; $i <= 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.'.(10 + $i)])
                ->post(route('storefront.password.email'), ['email' => 'tono@gmail.com'])
                ->assertRedirect(route('storefront.password.sent', ['email' => 'tono@gmail.com']));
            DB::table('customer_password_reset_tokens')->delete();
        }

        // 1 dari test awal + maksimal 3 dari loop 5x rotasi IP = 4 email total (bukan 6)
        Http::assertSentCount(4);
    }

    public function test_admin_password_reset_prevents_enumeration_and_blocks_ip_rotation(): void
    {
        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response(['id' => 're_admin_reset'], 200),
        ]);

        $admin = User::factory()->create(['email' => 'admin-sec@favordigital.id']);

        // Email tidak terdaftar harus tetap mengembalikan status generik (bukan error "email not found")
        $resUnknown = $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])
            ->post(route('password.email'), ['email' => 'bukanadmin@favordigital.id']);
        $resUnknown->assertRedirect();
        $resUnknown->assertSessionHas('status');
        $resUnknown->assertSessionMissing('errors');

        // Rotasi IP pada email admin terdaftar dibatasi maksimal 3 per 15 menit
        for ($i = 1; $i <= 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.(10 + $i)])
                ->post(route('password.email'), ['email' => $admin->email])
                ->assertRedirect()
                ->assertSessionHas('status');
            DB::table('password_reset_tokens')->delete();
        }

        Http::assertSentCount(3);
    }

    public function test_queued_customer_mailables_have_bounded_retry_limits(): void
    {
        $trx = new VipTransaction(['reference' => 'FAV-LIMIT-1', 'status' => VipTransaction::STATUS_SUCCESS]);

        foreach ([
            new OrderInvoiceMail($trx),
            new OrderStatusUpdatedMail($trx),
            new OrderFulfilledMail($trx),
        ] as $mailable) {
            $this->assertSame(3, $mailable->tries);
            $this->assertSame(2, $mailable->maxExceptions);
            $this->assertSame([30, 120, 300], $mailable->backoff);
        }
    }

    public function test_cache_backend_failure_triggers_fail_closed_kill_switch_with_zero_provider_calls(): void
    {
        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response(['id' => 'should_not_send'], 200),
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response(['messageId' => 'should_not_send'], 201),
        ]);

        Cache::shouldReceive('get')
            ->with(MailSecurityGuard::KILL_SWITCH_CACHE_KEY, false)
            ->andThrow(new \RuntimeException('Simulated cache outage'));

        try {
            Mail::mailer('failover')->raw('Cache outage test', fn (Message $m) => $m->to('user@example.com')->subject('Outage'));
            $this->fail('Seharusnya fail-closed ketika cache gagal dibaca.');
        } catch (MailProviderException $e) {
            $this->assertSame(MailProviderException::CATEGORY_SECURITY_BLOCKED, $e->category);
            $this->assertFalse($e->shouldFallback());
        }

        Http::assertNothingSent();
    }

    public function test_kill_switch_activated_after_job_is_queued_blocks_delivery_when_worker_processes_it(): void
    {
        config(['queue.default' => 'database']);

        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response(['id' => 'should_not_send'], 200),
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response(['messageId' => 'should_not_send'], 201),
        ]);

        $cat = ServiceCategory::create([
            'kind' => 'game',
            'name' => 'Mobile Legends',
            'slug' => 'ml-kill-switch-queue',
            'label' => 'Mobile Legends',
            'input_type' => 'game_id_zone',
            'is_active' => true,
        ]);

        $svc = VipService::create([
            'service_category_id' => $cat->id,
            'kind' => 'game',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => 'ML86-KS',
            'name' => '86 Diamonds',
            'category' => 'Mobile Legends',
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
            'stock' => 0,
            'price_basic' => 18000,
            'price_premium' => 18000,
            'price_special' => 18000,
            'margin_type' => 'fixed',
            'margin_value' => 2000,
            'sell_price' => 20000,
        ]);

        $trx = VipTransaction::create([
            'reference' => 'FAV-KS-001',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'kind' => 'game',
            'vip_service_id' => $svc->id,
            'service_code' => $svc->code,
            'service_name' => $svc->name,
            'target' => '12345678',
            'zone' => '1234',
            'quantity' => 1,
            'cost_price' => 18000,
            'sell_price' => 20000,
            'payment_amount' => 20000,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
            'customer_name' => 'Queued User',
            'customer_email' => 'queued-ks@example.com',
            'customer_phone' => '6281374928154',
        ]);

        // 1. Masukkan email ke antrean saat kill switch masih OFF
        Mail::to('queued-ks@example.com')->queue(new OrderStatusUpdatedMail($trx));
        $this->assertSame(1, DB::table('jobs')->count());

        // 2. Aktifkan emergency kill switch SETELAH job masuk antrean
        Cache::put(MailSecurityGuard::KILL_SWITCH_CACHE_KEY, true, 300);

        // 3. Worker memproses 1 job -> wajib diblokir tanpa mengirim request ke Resend/Brevo
        Artisan::call('queue:work', [
            '--once' => true,
            '--tries' => 1,
        ]);

        Http::assertNothingSent();
    }

    public function test_direct_resend_and_brevo_mailers_cannot_bypass_transport_rate_limits(): void
    {
        config([
            'mail.security.per_recipient_hourly' => 1,
            'mail.security.global_per_minute' => 10,
        ]);

        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response(['id' => 're_direct_1'], 200),
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response(['messageId' => '<br_direct_1>'], 201),
        ]);

        // Direct Resend: 1 sukses, ke-2 diblokir
        Mail::mailer('resend')->raw('Direct R1', fn (Message $m) => $m->to('direct-r@example.com')->subject('R1'));
        try {
            Mail::mailer('resend')->raw('Direct R2', fn (Message $m) => $m->to('direct-r@example.com')->subject('R2'));
            $this->fail('Direct resend mailer tidak boleh melewati per_recipient_hourly.');
        } catch (MailProviderException $e) {
            $this->assertSame(MailProviderException::CATEGORY_SECURITY_BLOCKED, $e->category);
        }

        // Direct Brevo: 1 sukses, ke-2 diblokir
        Mail::mailer('brevo')->raw('Direct B1', fn (Message $m) => $m->to('direct-b@example.com')->subject('B1'));
        try {
            Mail::mailer('brevo')->raw('Direct B2', fn (Message $m) => $m->to('direct-b@example.com')->subject('B2'));
            $this->fail('Direct brevo mailer tidak boleh melewati per_recipient_hourly.');
        } catch (MailProviderException $e) {
            $this->assertSame(MailProviderException::CATEGORY_SECURITY_BLOCKED, $e->category);
        }

        Http::assertSentCount(2);
    }

    public function test_atomic_global_counter_enforces_exact_cap_across_multiple_attempts(): void
    {
        config([
            'mail.security.global_per_minute' => 3,
            'mail.security.per_recipient_hourly' => 20,
        ]);

        Http::fake([
            ResendApiTransport::DEFAULT_ENDPOINT => Http::response(['id' => 're_atomic_ok'], 200),
            BrevoApiTransport::DEFAULT_ENDPOINT => Http::response(['messageId' => 'should_not_send'], 201),
        ]);

        $sent = 0;
        $blocked = 0;
        for ($i = 1; $i <= 10; $i++) {
            try {
                Mail::mailer('failover')->raw("Burst {$i}", fn (Message $m) => $m->to("bot{$i}@example.com")->subject("Burst {$i}"));
                $sent++;
            } catch (MailProviderException $e) {
                $this->assertSame(MailProviderException::CATEGORY_SECURITY_BLOCKED, $e->category);
                $blocked++;
            }
        }

        $this->assertSame(3, $sent);
        $this->assertSame(7, $blocked);
        Http::assertSentCount(3);
    }
}
