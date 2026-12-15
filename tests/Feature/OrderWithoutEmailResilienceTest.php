<?php

namespace Tests\Feature;

use App\Mail\OrderStatusUpdatedMail;
use App\Models\Customer;
use App\Models\CustomerEmailVerification;
use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;
use App\Models\Role;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Auth\EmailOtpService;
use App\Services\Auth\OtpResult;
use App\Services\Payment\PaymentService;
use App\Support\SafeMailLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

/**
 * Menguji ketahanan alur order, pembayaran, webhook, invoice, riwayat, OTP,
 * dan reset password ketika transport email nyata gagal (melempar TransportException).
 * Seluruh pengujian berjalan lokal (SQLite :memory:, Storage::fake, custom failing transport).
 */
class OrderWithoutEmailResilienceTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_SECRET = 'whsecret-resilience-test';

    private VipService $service;

    private ManualTransferAccount $account;

    private User $admin;

    private int $failedMailAttempts = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Storage::fake('payment_proofs');
        $this->failedMailAttempts = 0;

        config([
            'digiflazz.mode' => 'development',
            'digiflazz.fulfillment_enabled' => true,
            'digiflazz.allow_production_transactions' => false,
            'digiflazz.ca_bundle' => null,
            'digiflazz.retry_sleep_ms' => 0,
            'digiflazz.webhook_secret' => self::WEBHOOK_SECRET,
            'digiflazz.credentials.development' => ['username' => 'devuser', 'api_key' => 'devkey'],
            'vipayment.enabled' => false,
            'mail-notifications.admin_email' => 'ops@favordigital.id',
            'mail-notifications.admin_emails_enabled' => true,
            'mail-notifications.ops_alerts_enabled' => true,
        ]);

        $cat = ServiceCategory::create([
            'kind' => 'game',
            'name' => 'Mobile Legends',
            'slug' => 'ml-resilience',
            'label' => 'ML',
            'input_type' => 'game_id_zone',
            'is_active' => true,
        ]);

        $this->service = VipService::create([
            'service_category_id' => $cat->id,
            'kind' => 'game',
            'provider' => 'digiflazz',
            'code' => 'ML86',
            'name' => '86 Diamonds',
            'category' => 'Mobile Legends',
            'status' => 'available',
            'is_active' => true,
            'price_basic' => 18000,
            'price_premium' => 17500,
            'price_special' => 17000,
            'margin_type' => 'fixed',
            'margin_value' => 2000,
            'sell_price' => 20000,
        ]);

        $this->account = ManualTransferAccount::create([
            'bank_name' => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'PT FAVOR',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        PaymentSetting::current()->update(['va_cstore_active' => true, 'qris_active' => true]);

        $role = Role::create(['name' => 'Admin']);
        $this->admin = User::create([
            'role_id' => $role->id,
            'name' => 'Admin',
            'email' => 'admin@favordigital.id',
            'password' => Hash::make('AdminPass123!'),
        ]);
    }

    /**
     * Pasang transport Symfony nyata yang selalu melempar TransportException.
     * Menembus seluruh pipeline MailManager, Mailable rendering, dan MailChannel (Notification).
     */
    private function useFailingTransport(): void
    {
        $counter = &$this->failedMailAttempts;

        Mail::extend('failing', function () use (&$counter) {
            return new class($counter) extends AbstractTransport
            {
                public function __construct(private int &$counter)
                {
                    parent::__construct();
                }

                protected function doSend(SentMessage $message): void
                {
                    $this->counter++;
                    throw new TransportException(
                        'SMTP smtps://user:supersecret@smtp-relay.brevo.com failed for buyer@example.com api_key=xkeysib-secret123'
                    );
                }

                public function __toString(): string
                {
                    return 'failing://local';
                }
            };
        });

        config([
            'mail.default' => 'failing',
            'mail.mailers.failing' => ['transport' => 'failing'],
        ]);
        Mail::purge('failing');
    }

    private function postDigiflazzWebhook(array $payload)
    {
        $raw = json_encode($payload);
        $sig = 'sha1='.hash_hmac('sha1', $raw, self::WEBHOOK_SECRET);

        return $this->call('POST', '/webhooks/digiflazz', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE' => $sig,
            'HTTP_X_DIGIFLAZZ_EVENT' => 'update',
            'HTTP_USER_AGENT' => 'Digiflazz-Hookshot',
        ], $raw);
    }

    public function test_checkout_succeeds_and_invoice_is_accessible_when_mailer_fails(): void
    {
        $this->useFailingTransport();

        $response = $this->postJson('/checkout', [
            'service_id' => $this->service->id,
            'target' => '12345678',
            'zone' => '1234',
            'name' => 'Budi Santoso',
            'email' => 'budi@gmail.com',
            'phone' => '081374928154',
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel' => 'manual_transfer',
            'manual_transfer_account_id' => $this->account->id,
        ]);

        $response->assertCreated();
        $reference = (string) $response->json('data.reference');
        $this->assertNotSame('', $reference);
        $this->assertGreaterThanOrEqual(2, $this->failedMailAttempts);

        $trx = VipTransaction::where('reference', $reference)->first();
        $this->assertNotNull($trx);
        $this->assertSame(VipTransaction::PAY_UNPAID, $trx->payment_status);

        // Invoice dan pelacakan pesanan tetap dapat diakses tanpa email.
        $this->get(route('storefront.payment.show', $reference))
            ->assertOk()
            ->assertSee($reference);

        $this->get(route('storefront.invoices.search', ['reference' => $reference]))
            ->assertOk()
            ->assertSee($reference);
    }

    public function test_customer_order_history_works_after_checkout_when_mailer_fails(): void
    {
        $this->useFailingTransport();

        $customer = Customer::create([
            'name' => 'Rina Putri',
            'username' => 'rinaputri',
            'email' => 'rina@gmail.com',
            'phone' => '081374928199',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $checkout = $this->actingAs($customer, 'customer')->postJson('/checkout', [
            'service_id' => $this->service->id,
            'target' => '12345678',
            'zone' => '1234',
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel' => 'manual_transfer',
            'manual_transfer_account_id' => $this->account->id,
        ]);

        $checkout->assertCreated();
        $reference = (string) $checkout->json('data.reference');
        $this->assertNotSame('', $reference);
        $this->assertGreaterThanOrEqual(2, $this->failedMailAttempts);

        $this->actingAs($customer, 'customer')
            ->get(route('storefront.dashboard.history'))
            ->assertOk()
            ->assertSee($reference);
    }

    public function test_manual_payment_confirmation_and_rejection_persist_when_mailer_fails(): void
    {
        $this->useFailingTransport();

        $trx = VipTransaction::create([
            'reference' => 'FAV-MAN-001',
            'vip_service_id' => $this->service->id,
            'provider' => 'digiflazz',
            'kind' => 'game',
            'service_code' => $this->service->code,
            'service_name' => $this->service->name,
            'target' => '12345678',
            'zone' => '1234',
            'quantity' => 1,
            'cost_price' => 18000,
            'sell_price' => 20000,
            'payment_status' => VipTransaction::PAY_UNPAID,
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel_code' => 'manual_transfer',
            'payment_amount' => 20123,
            'manual_transfer_account_id' => $this->account->id,
            'status' => VipTransaction::STATUS_UNPAID,
            'channel' => VipTransaction::CHANNEL_WEB,
            'customer_name' => 'Budi',
            'customer_email' => 'budi@gmail.com',
            'customer_phone' => '081374928154',
        ]);

        $payments = app(PaymentService::class);
        $proof = UploadedFile::fake()->image('bukti.jpg', 400, 400);

        $payments->submitManualTransferProof($trx, $proof, [
            'sender_name' => 'Budi Santoso',
            'sender_bank' => 'BCA',
            'amount' => 20123,
            'transferred_at' => now()->format('Y-m-d'),
            'note' => null,
        ]);

        $trx->refresh();
        $this->assertSame(VipTransaction::PAY_AWAITING_VERIFICATION, $trx->payment_status);
        $this->assertSame(2, $this->failedMailAttempts);

        $payments->rejectManualTransfer($trx, $this->admin, 'Nominal tidak sesuai');

        $trx->refresh();
        $this->assertSame(VipTransaction::PAY_FAILED, $trx->payment_status);
        $this->assertSame(VipTransaction::STATUS_CANCELED, $trx->status);
        $this->assertSame(3, $this->failedMailAttempts);
    }

    public function test_digiflazz_webhook_succeeds_and_handles_error_alert_when_mailer_fails(): void
    {
        $this->useFailingTransport();

        $trxOk = VipTransaction::create([
            'reference' => 'FAV-WH-001',
            'provider_ref_id' => 'FVR-WH-001',
            'trx_id' => 'FVR-WH-001',
            'vip_service_id' => $this->service->id,
            'provider' => 'digiflazz',
            'kind' => 'game',
            'service_code' => 'ML86',
            'service_name' => '86 Diamonds',
            'target' => '12345678',
            'zone' => '1234',
            'quantity' => 1,
            'cost_price' => 18000,
            'sell_price' => 20000,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_PROCESSING,
            'channel' => VipTransaction::CHANNEL_WEB,
            'customer_email' => 'buyer@gmail.com',
            'meta' => [
                'provider_request' => [
                    'ref_id' => 'FVR-WH-001',
                    'buyer_sku_code' => 'ML86',
                    'customer_no' => '123456781234',
                    'max_price' => 18000,
                ],
            ],
        ]);

        $this->postDigiflazzWebhook([
            'data' => [
                'ref_id' => 'FVR-WH-001',
                'buyer_sku_code' => 'ML86',
                'customer_no' => '123456781234',
                'status' => 'Sukses',
                'rc' => '00',
                'sn' => 'SN-RESILIENT',
                'message' => 'Transaksi Sukses',
                'price' => 18000,
            ],
        ])->assertOk()->assertJson(['message' => 'applied']);

        $trxOk->refresh();
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $trxOk->status);
        $this->assertSame('SN-RESILIENT', $trxOk->provider_sn);
        $this->assertSame(1, $this->failedMailAttempts);

        // Jalur errorAfterPaid memicu OpsAlertMail + OrderStatusUpdatedMail; keduanya gagal tidak boleh membatalkan status error.
        $trxErr = VipTransaction::create([
            'reference' => 'FAV-WH-ERR',
            'provider_ref_id' => 'FVR-WH-ERR',
            'trx_id' => 'FVR-WH-ERR',
            'vip_service_id' => $this->service->id,
            'provider' => 'digiflazz',
            'kind' => 'game',
            'service_code' => 'ML86',
            'service_name' => '86 Diamonds',
            'target' => '12345678',
            'zone' => '1234',
            'quantity' => 1,
            'cost_price' => 18000,
            'sell_price' => 20000,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_PROCESSING,
            'channel' => VipTransaction::CHANNEL_WEB,
            'customer_email' => 'buyer@gmail.com',
            'meta' => [
                'provider_request' => [
                    'ref_id' => 'FVR-WH-ERR',
                    'buyer_sku_code' => 'ML86',
                    'customer_no' => '123456781234',
                    'max_price' => 18000,
                ],
            ],
        ]);

        $this->postDigiflazzWebhook([
            'data' => [
                'ref_id' => 'FVR-WH-ERR',
                'buyer_sku_code' => 'ML86',
                'customer_no' => '123456781234',
                'status' => 'Gagal',
                'rc' => '02',
                'sn' => '',
                'message' => 'Transaksi Gagal',
                'price' => 18000,
            ],
        ])->assertOk()->assertJson(['message' => 'applied']);

        $trxErr->refresh();
        $this->assertSame(VipTransaction::STATUS_ERROR, $trxErr->status);
        $this->assertNotEmpty(data_get($trxErr->meta, 'attention'));
        $this->assertSame(3, $this->failedMailAttempts);
    }

    public function test_duplicate_digiflazz_webhook_does_not_send_duplicate_email(): void
    {
        Mail::fake();

        VipTransaction::create([
            'reference' => 'FAV-WH-002',
            'provider_ref_id' => 'FVR-WH-002',
            'trx_id' => 'FVR-WH-002',
            'vip_service_id' => $this->service->id,
            'provider' => 'digiflazz',
            'kind' => 'game',
            'service_code' => 'ML86',
            'service_name' => '86 Diamonds',
            'target' => '12345678',
            'zone' => '1234',
            'quantity' => 1,
            'cost_price' => 18000,
            'sell_price' => 20000,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_PROCESSING,
            'channel' => VipTransaction::CHANNEL_WEB,
            'customer_email' => 'buyer@gmail.com',
            'meta' => [
                'provider_request' => [
                    'ref_id' => 'FVR-WH-002',
                    'buyer_sku_code' => 'ML86',
                    'customer_no' => '123456781234',
                    'max_price' => 18000,
                ],
            ],
        ]);

        $payload = [
            'data' => [
                'ref_id' => 'FVR-WH-002',
                'buyer_sku_code' => 'ML86',
                'customer_no' => '123456781234',
                'status' => 'Sukses',
                'rc' => '00',
                'sn' => 'SN-ONCE',
                'message' => 'Transaksi Sukses',
                'price' => 18000,
            ],
        ];

        $this->postDigiflazzWebhook($payload)->assertOk()->assertJson(['message' => 'applied']);
        $this->postDigiflazzWebhook($payload)->assertOk()->assertJson(['message' => 'duplicate']);

        Mail::assertSent(OrderStatusUpdatedMail::class, 1);
    }

    public function test_otp_is_not_bypassed_and_handles_mail_failure_safely(): void
    {
        config(['registration.otp_enabled' => true]);
        $this->useFailingTransport();

        $customer = Customer::create([
            'name' => 'Unverified User',
            'username' => 'unverified1',
            'email' => 'unverified@gmail.com',
            'phone' => '081374928111',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
            'email_verified_at' => null,
        ]);

        $req = Request::create('/verifikasi-email', 'POST', [], [], [], ['REMOTE_ADDR' => '127.0.0.1']);
        $result = app(EmailOtpService::class)->issue($customer, 'register', $customer->email, $req);

        $this->assertSame(OtpResult::SEND_FAILED, $result->status);
        $this->assertFalse($result->ok());
        $this->assertSame(1, $this->failedMailAttempts);

        $row = CustomerEmailVerification::where('customer_id', $customer->id)->latest('id')->first();
        $this->assertNotNull($row);
        $this->assertSame(CustomerEmailVerification::DELIVERY_FAILED, $row->delivery_status);
        $this->assertNotNull($row->invalidated_at);

        // Login akun belum terverifikasi saat otp_enabled=true tetap tidak mendapat sesi login.
        $login = $this->post('/masuk', [
            'login' => 'unverified@gmail.com',
            'password' => 'Password123!',
        ]);
        $login->assertRedirect(route('storefront.verify-email'));
        $this->assertGuest('customer');
        $this->assertNull($customer->fresh()->email_verified_at);
    }

    public function test_customer_and_admin_password_reset_do_not_return_500_when_transport_fails(): void
    {
        $this->useFailingTransport();

        Customer::create([
            'name' => 'Reset User',
            'username' => 'resetuser1',
            'email' => 'resetuser@gmail.com',
            'phone' => '081374928122',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $resCustomer = $this->post(route('storefront.password.email'), [
            'email' => 'resetuser@gmail.com',
        ]);
        $resCustomer->assertRedirect(route('storefront.password.sent', ['email' => 'resetuser@gmail.com']));
        $this->assertSame(1, $this->failedMailAttempts);

        $resAdmin = $this->post(route('password.email'), [
            'email' => $this->admin->email,
        ]);
        $resAdmin->assertRedirect();
        $resAdmin->assertSessionHasErrors('email');
        $this->assertSame(2, $this->failedMailAttempts);
    }

    public function test_smtp_timeout_is_bounded_and_safe_mail_log_scrubs_sensitive_values(): void
    {
        $timeout = config('mail.mailers.smtp.timeout');
        $this->assertIsInt($timeout);
        $this->assertGreaterThan(0, $timeout);
        $this->assertLessThanOrEqual(30, $timeout);

        $scrubbed = SafeMailLog::scrub(
            'Auth failed smtps://mailer:s3cr3t@smtp.brevo.com for user@example.com with Bearer tok_12345 Basic dXNlcjpwYXNz api_key=xkeysib-abcd1234 password=mysecret'
        );

        $this->assertStringNotContainsString('s3cr3t', $scrubbed);
        $this->assertStringNotContainsString('user@example.com', $scrubbed);
        $this->assertStringNotContainsString('tok_12345', $scrubbed);
        $this->assertStringNotContainsString('dXNlcjpwYXNz', $scrubbed);
        $this->assertStringNotContainsString('xkeysib-abcd1234', $scrubbed);
        $this->assertStringNotContainsString('mysecret', $scrubbed);
        $this->assertStringContainsString('smtps://[redacted]@smtp.brevo.com', $scrubbed);
        $this->assertStringContainsString('[email]', $scrubbed);
        $this->assertStringContainsString('[redacted]', $scrubbed);
    }

    public function test_otp_send_failure_log_scrubs_credentials_and_email(): void
    {
        config(['registration.otp_enabled' => true]);
        $this->useFailingTransport();

        $logged = [];
        Log::shouldReceive('error')
            ->once()
            ->withArgs(function (string $message, array $context) use (&$logged): bool {
                $logged = ['message' => $message, 'context' => $context];

                return $message === 'registration.otp.send_failed';
            });

        $customer = Customer::create([
            'name' => 'Otp Log User',
            'username' => 'otploguser1',
            'email' => 'otploguser@gmail.com',
            'phone' => '081374928199',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
            'email_verified_at' => null,
        ]);

        $req = Request::create('/verifikasi-email', 'POST', [], [], [], ['REMOTE_ADDR' => '127.0.0.1']);
        $result = app(EmailOtpService::class)->issue($customer, 'register', $customer->email, $req);

        $this->assertSame(OtpResult::SEND_FAILED, $result->status);
        $this->assertSame('registration.otp.send_failed', $logged['message'] ?? null);
        $this->assertSame('TransportException', $logged['context']['error'] ?? null);
        $this->assertSame('gmail.com', $logged['context']['domain'] ?? null);

        $serialized = (string) json_encode($logged['context'], JSON_UNESCAPED_SLASHES);
        $this->assertStringNotContainsString('supersecret', $serialized);
        $this->assertStringNotContainsString('xkeysib-secret123', $serialized);
        $this->assertStringNotContainsString('buyer@example.com', $serialized);
        $this->assertStringNotContainsString('otploguser@gmail.com', $serialized);
        $this->assertStringContainsString('smtps://[redacted]@smtp-relay.brevo.com', $serialized);
        $this->assertStringContainsString('api_key=[redacted]', $serialized);
    }
}
