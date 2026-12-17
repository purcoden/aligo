<?php

namespace Tests\Feature;

use App\Mail\NewOrderAdminMail;
use App\Mail\OpsAlertMail;
use App\Mail\OrderFulfilledMail;
use App\Mail\OrderInvoiceMail;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\Customer;
use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Notifications\CustomerResetPassword;
use App\Services\Payment\OrderAttention;
use App\Services\Payment\PaymentService;
use App\Services\Vipayment\TransactionUpdater;
use App\Support\TransactionalMailIdempotency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class EmailPolicyFiveCustomerEmailsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::preventStrayRequests();
        Http::fake();
    }

    public function test_admin_and_ops_emails_are_disabled_by_default_even_when_admin_email_is_configured(): void
    {
        $this->assertFalse(config('mail-notifications.admin_emails_enabled'));
        $this->assertFalse(config('mail-notifications.ops_alerts_enabled'));

        Mail::fake();
        config([
            'mail-notifications.admin_email' => 'admin@favordigital.id',
            'digiflazz.fulfillment_enabled' => true,
        ]);

        $category = ServiceCategory::create([
            'kind' => 'game',
            'name' => 'Mobile Legends',
            'slug' => 'ml-email-policy',
            'label' => 'Mobile Legends',
            'input_type' => 'game_id_zone',
            'is_active' => true,
        ]);

        $service = VipService::create([
            'service_category_id' => $category->id,
            'kind' => 'game',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => 'ML86-POLICY',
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

        $account = ManualTransferAccount::create([
            'bank_name' => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'PT FAVOR',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        PaymentSetting::current()->update(['va_cstore_active' => true, 'qris_active' => true]);

        // 1. Checkout mengirim invoice ke pelanggan, tetapi menunda NewOrderAdminMail.
        $res = $this->postJson('/checkout', [
            'service_id' => $service->id,
            'target' => '12345678',
            'zone' => '1234',
            'name' => 'Budi Santoso',
            'email' => 'budi@gmail.com',
            'phone' => '081374928154',
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel' => 'manual_transfer',
            'manual_transfer_account_id' => $account->id,
        ]);

        $res->assertCreated();
        Mail::assertSent(OrderInvoiceMail::class, 1);
        Mail::assertNotSent(NewOrderAdminMail::class);

        // 2. Watchdog & OrderAttention menunda OpsAlertMail.
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'Simulated failure',
            'failed_at' => now()->subMinutes(15),
        ]);

        Artisan::call('ops:watchdog');

        $trx = VipTransaction::firstOrFail();
        app(OrderAttention::class)->flag($trx, OrderAttention::PAID_UNFULFILLED, 'Simulasi attention');

        Mail::assertNotSent(OpsAlertMail::class);
        Http::assertNothingSent();
    }

    public function test_final_topup_success_and_error_each_notify_customer_once_without_admin_ops_alert(): void
    {
        Mail::fake();
        config(['mail-notifications.admin_email' => 'admin@favordigital.id']);

        $category = ServiceCategory::create([
            'kind' => 'game',
            'name' => 'Free Fire',
            'slug' => 'ff-email-policy',
            'label' => 'Free Fire',
            'input_type' => 'game_id',
            'is_active' => true,
        ]);

        $service = VipService::create([
            'service_category_id' => $category->id,
            'kind' => 'game',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => 'FF70-POLICY',
            'name' => '70 Diamonds',
            'category' => 'Free Fire',
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
            'stock' => 0,
            'price_basic' => 9000,
            'price_premium' => 9000,
            'price_special' => 9000,
            'margin_type' => 'fixed',
            'margin_value' => 1000,
            'sell_price' => 10000,
        ]);

        $updater = app(TransactionUpdater::class);

        $successTrx = VipTransaction::create([
            'reference' => 'FVR-POL-OK-1',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'kind' => 'game',
            'vip_service_id' => $service->id,
            'service_code' => $service->code,
            'service_name' => $service->name,
            'target' => '99887766',
            'quantity' => 1,
            'cost_price' => 9000,
            'sell_price' => 10000,
            'payment_amount' => 10000,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_PROCESSING,
            'trx_id' => 'DF-OK-1',
            'customer_name' => 'Ani',
            'customer_email' => 'ani@gmail.com',
            'customer_phone' => '6281234567890',
        ]);

        // Status sukses dipanggil dua kali -> hanya 1 email pelanggan (tidak berulang).
        $updater->apply($successTrx, ['status' => VipTransaction::STATUS_SUCCESS, 'note' => 'SN-12345']);
        $updater->apply($successTrx->fresh(), ['status' => VipTransaction::STATUS_SUCCESS, 'note' => 'SN-12345']);

        $errorTrx = VipTransaction::create([
            'reference' => 'FVR-POL-ERR-1',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'kind' => 'game',
            'vip_service_id' => $service->id,
            'service_code' => $service->code,
            'service_name' => $service->name,
            'target' => '99887766',
            'quantity' => 1,
            'cost_price' => 9000,
            'sell_price' => 10000,
            'payment_amount' => 10000,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_PROCESSING,
            'trx_id' => 'DF-ERR-1',
            'customer_name' => 'Doni',
            'customer_email' => 'doni@gmail.com',
            'customer_phone' => '6281234567891',
        ]);

        // Kegagalan top-up tetap memberi notifikasi status pesanan ke pelanggan (1x), tanpa OpsAlertMail ke admin.
        $updater->apply($errorTrx, ['status' => VipTransaction::STATUS_ERROR, 'note' => 'Nomor tujuan salah']);
        $updater->apply($errorTrx->fresh(), ['status' => VipTransaction::STATUS_ERROR, 'note' => 'Nomor tujuan salah']);

        Mail::assertSent(OrderStatusUpdatedMail::class, 2);
        Mail::assertSent(OrderStatusUpdatedMail::class, fn ($m) => $m->hasTo('ani@gmail.com'));
        Mail::assertSent(OrderStatusUpdatedMail::class, fn ($m) => $m->hasTo('doni@gmail.com'));
        Mail::assertNotSent(OpsAlertMail::class);
    }

    public function test_five_transactional_emails_render_aligo_branding_and_enforce_idempotency(): void
    {
        Mail::fake();

        $category = ServiceCategory::create([
            'kind' => 'game',
            'name' => 'Mobile Legends',
            'slug' => 'ml-aligo-tpl',
            'label' => 'Mobile Legends',
            'input_type' => 'game_id_zone',
            'is_active' => true,
        ]);

        $service = VipService::create([
            'service_category_id' => $category->id,
            'kind' => 'game',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => 'ML86-ALIGO',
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
            'reference' => 'ALG-TX-001',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'kind' => 'game',
            'vip_service_id' => $service->id,
            'service_code' => $service->code,
            'service_name' => $service->name,
            'target' => '12345678',
            'zone' => '1234',
            'quantity' => 1,
            'cost_price' => 18000,
            'sell_price' => 20000,
            'payment_fee' => 500,
            'payment_amount' => 20500,
            'payment_group' => VipTransaction::GROUP_QRIS,
            'payment_channel' => 'qris',
            'payment_method' => 'QRIS',
            'payment_status' => VipTransaction::PAY_UNPAID,
            'payment_expired_at' => now()->addHour(),
            'status' => VipTransaction::STATUS_WAITING,
            'customer_name' => 'Rina',
            'customer_email' => 'rina@example.com',
            'customer_phone' => '6281234567890',
        ]);

        // 1. Pesanan dibuat
        $invoiceMail = new OrderInvoiceMail($trx);
        $this->assertSame('Pesanan Dibuat — ALG-TX-001 | ALIGO', $invoiceMail->envelope()->subject);
        $invoiceHtml = $invoiceMail->render();
        $this->assertStringContainsString('ALIGO', $invoiceHtml);
        $this->assertStringContainsString('QRIS', $invoiceHtml);
        $this->assertStringContainsString('Batas Pembayaran', $invoiceHtml);
        $this->assertStringContainsString('Menunggu Pembayaran', $invoiceHtml);
        $this->assertStringNotContainsString('Halo FAVOR', $invoiceHtml);

        // 2. Pembayaran berhasil
        $trx->forceFill([
            'payment_status' => VipTransaction::PAY_PAID,
            'paid_at' => now(),
        ])->save();

        $paidMail = new OrderFulfilledMail($trx);
        $this->assertSame('Pembayaran Berhasil — ALG-TX-001 | ALIGO', $paidMail->envelope()->subject);
        $paidHtml = $paidMail->render();
        $this->assertStringContainsString('ALIGO', $paidHtml);
        $this->assertStringContainsString('Pembayaran Berhasil', $paidHtml);
        $this->assertStringContainsString('Lihat Status Pesanan', $paidHtml);
        $this->assertStringNotContainsString('Halo FAVOR', $paidHtml);

        // 3. Top-up berhasil
        $trx->forceFill([
            'status' => VipTransaction::STATUS_SUCCESS,
            'last_status_at' => now(),
        ])->save();

        $successMail = new OrderStatusUpdatedMail($trx);
        $this->assertSame('Top-Up Berhasil — ALG-TX-001 | ALIGO', $successMail->envelope()->subject);
        $successHtml = $successMail->render();
        $this->assertStringContainsString('Top-Up Berhasil', $successHtml);
        $this->assertStringNotContainsString('Halo FAVOR', $successHtml);

        // 4. Top-up gagal (dengan info refund)
        $trx->forceFill([
            'status' => VipTransaction::STATUS_ERROR,
            'last_status_at' => now(),
        ])->save();

        $failedMail = new OrderStatusUpdatedMail($trx);
        $this->assertSame('Top-Up Gagal — ALG-TX-001 | ALIGO', $failedMail->envelope()->subject);
        $failedHtml = $failedMail->render();
        $this->assertStringContainsString('Top-Up Gagal', $failedHtml);
        $this->assertStringContainsString('INFORMASI REFUND', $failedHtml);
        $this->assertStringContainsString('pengembalian dana (refund)', $failedHtml);
        $this->assertStringNotContainsString('Halo FAVOR', $failedHtml);

        // 5. Reset password
        $customer = new Customer([
            'name' => 'Rina',
            'email' => 'rina@example.com',
        ]);
        $resetMessage = (new CustomerResetPassword('tok-abc'))->toMail($customer);
        $this->assertSame('Reset Kata Sandi — ALIGO', $resetMessage->subject);
        $resetHtml = view($resetMessage->view, $resetMessage->viewData)->render();
        $this->assertStringContainsString('ALIGO', $resetHtml);
        $this->assertStringContainsString('Atur Ulang Kata Sandi', $resetHtml);
        $this->assertStringNotContainsString('Halo FAVOR', $resetHtml);

        // Idempotensi atomik: klaim pertama true, klaim ulang false.
        $this->assertTrue(TransactionalMailIdempotency::claim(TransactionalMailIdempotency::EVENT_PAYMENT_PAID, $trx));
        $this->assertFalse(TransactionalMailIdempotency::claim(TransactionalMailIdempotency::EVENT_PAYMENT_PAID, $trx->fresh()));
        $this->assertTrue(TransactionalMailIdempotency::claim(TransactionalMailIdempotency::EVENT_TOPUP_FAILED, $trx->fresh()));
        $this->assertFalse(TransactionalMailIdempotency::claim(TransactionalMailIdempotency::EVENT_TOPUP_FAILED, $trx->fresh()));
    }

    public function test_validated_payment_approval_sends_payment_paid_email_once(): void
    {
        Mail::fake();
        config(['digiflazz.fulfillment_enabled' => false]);

        $category = ServiceCategory::create([
            'kind' => 'game',
            'name' => 'Valorant',
            'slug' => 'val-paid-email',
            'label' => 'Valorant',
            'input_type' => 'game_id',
            'is_active' => true,
        ]);

        $service = VipService::create([
            'service_category_id' => $category->id,
            'kind' => 'game',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => 'VAL-475',
            'name' => '475 Points',
            'category' => 'Valorant',
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
            'stock' => 0,
            'price_basic' => 50000,
            'price_premium' => 50000,
            'price_special' => 50000,
            'margin_type' => 'fixed',
            'margin_value' => 3000,
            'sell_price' => 53000,
        ]);

        $admin = User::factory()->create();

        $trx = VipTransaction::create([
            'reference' => 'ALG-PAID-1',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'kind' => 'game',
            'vip_service_id' => $service->id,
            'service_code' => $service->code,
            'service_name' => $service->name,
            'target' => 'RiotID#1234',
            'quantity' => 1,
            'cost_price' => 50000,
            'sell_price' => 53000,
            'payment_amount' => 53123,
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel' => 'manual_transfer',
            'payment_status' => VipTransaction::PAY_AWAITING_VERIFICATION,
            'status' => VipTransaction::STATUS_WAITING,
            'customer_name' => 'Siti',
            'customer_email' => 'siti@example.com',
            'customer_phone' => '6281234567892',
        ]);

        $paymentService = app(PaymentService::class);
        $paymentService->approveManualTransfer($trx, $admin);
        // Panggilan ulang setelah lunas tidak boleh mengirim email ganda.
        $paymentService->approveManualTransfer($trx->fresh(), $admin);

        Mail::assertSent(OrderFulfilledMail::class, 1);
        Mail::assertSent(OrderFulfilledMail::class, fn ($m) => $m->hasTo('siti@example.com'));
    }

    public function test_idempotency_releases_lock_on_transport_failure_and_blocks_concurrent_or_duplicate_sends(): void
    {
        $category = ServiceCategory::create([
            'kind' => 'game',
            'name' => 'Mobile Legends',
            'slug' => 'ml-idem-retry',
            'label' => 'Mobile Legends',
            'input_type' => 'game_id_zone',
            'is_active' => true,
        ]);

        $service = VipService::create([
            'service_category_id' => $category->id,
            'kind' => 'game',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => 'ML86-IDEM',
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
            'reference' => 'ALG-IDEM-RETRY-1',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'kind' => 'game',
            'vip_service_id' => $service->id,
            'service_code' => $service->code,
            'service_name' => $service->name,
            'target' => '12345678',
            'quantity' => 1,
            'cost_price' => 18000,
            'sell_price' => 20000,
            'payment_amount' => 20000,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_PROCESSING,
            'customer_name' => 'Rudi',
            'customer_email' => 'rudi@example.com',
            'customer_phone' => '6281234567893',
        ]);

        // 1. Kegagalan transport melepas kunci `sending` agar retry berikutnya tidak kehilangan email.
        try {
            TransactionalMailIdempotency::sendOnce(
                TransactionalMailIdempotency::EVENT_PAYMENT_PAID,
                $trx,
                function (): void {
                    throw new \RuntimeException('Simulated transient transport failure');
                },
            );
            $this->fail('Expected transport exception to propagate');
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulated transient transport failure', $e->getMessage());
        }

        $this->assertNull(data_get($trx->fresh()->meta, 'mail_sent.payment_paid'));

        // 2. Kunci `sending` aktif (worker konkuren) menahan pengiriman ganda.
        $trx->forceFill([
            'meta' => [
                'mail_sent' => [
                    'payment_paid' => [
                        'status' => 'sending',
                        'at' => now()->toIso8601String(),
                        'token' => 'other-worker',
                    ],
                ],
            ],
        ])->save();

        $called = 0;
        $this->assertFalse(TransactionalMailIdempotency::sendOnce(
            TransactionalMailIdempotency::EVENT_PAYMENT_PAID,
            $trx->fresh(),
            function () use (&$called): void {
                $called++;
            },
        ));
        $this->assertSame(0, $called);

        // 3. Kunci `sending` basi (> 120 detik dari worker crash) dapat diklaim ulang lalu ditandai `sent`.
        $trx->forceFill([
            'meta' => [
                'mail_sent' => [
                    'payment_paid' => [
                        'status' => 'sending',
                        'at' => now()->subSeconds(TransactionalMailIdempotency::STALE_LOCK_SECONDS + 10)->toIso8601String(),
                        'token' => 'crashed-worker',
                    ],
                ],
            ],
        ])->save();

        $this->assertTrue(TransactionalMailIdempotency::sendOnce(
            TransactionalMailIdempotency::EVENT_PAYMENT_PAID,
            $trx->fresh(),
            function () use (&$called): void {
                $called++;
            },
        ));
        $this->assertSame(1, $called);
        $this->assertSame('sent', data_get($trx->fresh()->meta, 'mail_sent.payment_paid.status'));

        // 4. Setelah `sent`, panggilan berulang tidak akan pernah mengirim ulang.
        $this->assertFalse(TransactionalMailIdempotency::sendOnce(
            TransactionalMailIdempotency::EVENT_PAYMENT_PAID,
            $trx->fresh(),
            function () use (&$called): void {
                $called++;
            },
        ));
        $this->assertSame(1, $called);
    }
}
