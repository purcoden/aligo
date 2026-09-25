<?php

namespace Tests\Feature\Payment;

use App\Mail\OpsAlertMail;
use App\Models\VipTransaction;
use App\Services\Payment\OrderAttention;
use App\Services\Vipayment\OrderService;
use App\Services\Vipayment\Reconciler;
use App\Services\Vipayment\TransactionUpdater;
use App\Support\CustomerOrderStatus;
use App\Support\Heartbeat;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Penanganan kegagalan SETELAH pembayaran diterima: layanan tidak tersedia
 * (H1), provider error / refund (H2), callback Tripay yang gagal diproses dan
 * pemantauan reconcile (M1). Semuanya hanya menandai + memberi tahu admin —
 * tidak pernah refund, gagal otomatis, atau kirim ulang ke provider.
 */
class FailureHandlingTest extends TestCase
{
    use BuildsPaymentFixtures;

    private const PAY_REF = 'ALG-PAYREF-9';
    private const TRIPAY_REF = 'T-REF-9';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();
        config(['mail-notifications.admin_email' => 'admin@aligo.test', 'mail-notifications.admin_name' => 'Admin']);
    }

    private function orders(): OrderService
    {
        return app(OrderService::class);
    }

    /** Jumlah email peringatan internal yang terkirim ke admin. */
    private function alerts(): int
    {
        return Mail::sent(OpsAlertMail::class)->count();
    }

    private function setService(array $values): void
    {
        DB::table('vip_services')->where('id', 1)->update($values);
    }

    private function blockedSince(VipTransaction $t, int $minutesAgo): void
    {
        $t->refresh();
        $meta = $t->meta;
        $meta['fulfillment_block']['since'] = now()->subMinutes($minutesAgo)->toIso8601String();
        $t->meta = $meta;
        $t->save();
    }

    private function unpaid(array $overrides = []): VipTransaction
    {
        return $this->paidTransaction(array_merge([
            'status'            => VipTransaction::STATUS_UNPAID,
            'payment_status'    => VipTransaction::PAY_UNPAID,
            'payment_reference' => self::PAY_REF,
            'paid_at'           => null,
            'meta'              => ['tripay_reference' => self::TRIPAY_REF],
        ], $overrides));
    }

    private function detail(array $override = []): array
    {
        return array_merge([
            'reference' => self::TRIPAY_REF, 'merchant_ref' => self::PAY_REF, 'amount' => 11000,
            'status' => 'PAID', 'payment_method_code' => 'BRIVA', 'paid_at' => time(),
        ], $override);
    }

    private function paidBody(array $override = []): array
    {
        return array_merge([
            'reference' => self::TRIPAY_REF, 'merchant_ref' => self::PAY_REF,
            'payment_method_code' => 'BRIVA', 'total_amount' => 11000, 'status' => 'PAID', 'paid_at' => time(),
        ], $override);
    }

    private function send(array $body, ?string $signature = null)
    {
        $raw = json_encode($body);
        $signature ??= hash_hmac('sha256', $raw, 'tp-private');

        return $this->call('POST', '/webhooks/tripay', [], [], [], [
            'CONTENT_TYPE'              => 'application/json',
            'HTTP_X_CALLBACK_SIGNATURE' => $signature,
            'HTTP_X_CALLBACK_EVENT'     => 'payment_status',
        ], $raw);
    }

    // ---- H1: layanan tidak tersedia setelah bayar --------------------------------

    public function test_paid_order_is_held_not_failed_when_the_service_is_inactive(): void
    {
        $this->fakeProvider('accept');
        $this->setService(['is_active' => 0]);
        $t = $this->paidTransaction();

        $result = $this->orders()->fulfill($t);

        $this->assertNull($result->trx_id);
        $this->assertSame(0, $this->orderCalls, 'Tidak ada order ke provider.');
        $this->assertSame(VipTransaction::STATUS_PENDING, $t->refresh()->status, 'Tidak ditandai gagal.');
        $this->assertSame(VipTransaction::PAY_PAID, $t->payment_status, 'Pembayaran tetap lunas.');
        $this->assertSame(1, data_get($t->meta, 'fulfillment_block.attempts'));
        $this->assertFalse($t->needs_attention, 'Masih di dalam masa tunggu.');
        $this->assertSame(0, $this->alerts());
    }

    public function test_hold_escalates_after_grace_with_a_single_deduplicated_admin_alert(): void
    {
        $this->fakeProvider('accept');
        $this->setService(['status' => 'empty']);
        $t = $this->paidTransaction();

        $this->orders()->fulfill($t);
        $this->blockedSince($t, 31);

        $this->orders()->fulfill($t->refresh());
        $t->refresh();

        $this->assertSame(OrderAttention::SERVICE_UNAVAILABLE, $t->attention_reason);
        $this->assertNotNull(data_get($t->meta, 'attention.alerted_at'));
        $this->assertSame(1, $this->alerts());

        // Dicoba lagi berkali-kali: penanda tetap, email TIDAK berulang.
        $this->orders()->fulfill($t->refresh());
        $this->orders()->fulfill($t->refresh());

        $this->assertSame(1, $this->alerts(), 'Email dibatasi per transaksi.');
        $this->assertSame(VipTransaction::STATUS_PENDING, $t->refresh()->status);
        $this->assertSame(0, $this->orderCalls);
    }

    public function test_reminder_is_sent_again_only_after_the_alert_interval(): void
    {
        $this->fakeProvider('accept');
        $this->setService(['is_active' => 0]);
        $t = $this->paidTransaction();
        $this->orders()->fulfill($t);
        $this->blockedSince($t, 40);
        $this->orders()->fulfill($t->refresh());
        $this->assertSame(1, $this->alerts());

        $t->refresh();
        $meta = $t->meta;
        $meta['attention']['alerted_at'] = now()->subHours(7)->toIso8601String();
        $t->meta = $meta;
        $t->save();

        $this->orders()->fulfill($t->refresh());

        $this->assertSame(2, $this->alerts());
    }

    public function test_held_order_recovers_when_the_service_is_available_again(): void
    {
        $this->fakeProvider('accept');
        $this->setService(['is_active' => 0]);
        $t = $this->paidTransaction();
        $this->orders()->fulfill($t);
        $this->blockedSince($t, 45);
        $this->orders()->fulfill($t->refresh());
        $this->assertTrue($t->refresh()->needs_attention);

        $this->setService(['is_active' => 1]);
        $this->orders()->fulfill($t->refresh());

        $t->refresh();
        $this->assertNotNull($t->trx_id);
        $this->assertSame(1, $this->orderCalls);
        $this->assertFalse($t->needs_attention, 'Penanda hilang begitu order diterima provider.');
        $this->assertNull(data_get($t->meta, 'fulfillment_block'));
    }

    public function test_reconcile_does_not_loop_forever_on_an_unavailable_service(): void
    {
        $this->fakeProvider('accept');
        $this->setService(['is_active' => 0]);
        $t = $this->paidTransaction(['paid_at' => now()->subHours(2)]);

        $first = app(Reconciler::class)->reconcilePaidUnfulfilled();
        $this->blockedSince($t, 40);
        app(Reconciler::class)->reconcilePaidUnfulfilled();
        app(Reconciler::class)->reconcilePaidUnfulfilled();

        $this->assertSame(0, $first['fulfilled']);
        $this->assertSame(0, $this->orderCalls);
        $this->assertSame(OrderAttention::SERVICE_UNAVAILABLE, $t->refresh()->attention_reason);
        $this->assertSame(1, $this->alerts(), 'Eskalasi sekali, bukan tiap putaran.');
    }

    public function test_a_deleted_service_is_held_and_escalated_too(): void
    {
        $this->fakeProvider('accept');
        $t = $this->paidTransaction(['vip_service_id' => 999]);

        $this->orders()->fulfill($t);
        $this->blockedSince($t, 40);
        $this->orders()->fulfill($t->refresh());

        $this->assertNull($t->refresh()->trx_id);
        $this->assertSame(OrderAttention::SERVICE_UNAVAILABLE, $t->attention_reason);
        $this->assertSame(0, $this->orderCalls);
    }

    public function test_admin_orders_still_fail_loudly_when_the_service_is_unavailable(): void
    {
        $this->fakeProvider('accept');
        $this->setService(['is_active' => 0]);
        $t = $this->paidTransaction([
            'channel' => VipTransaction::CHANNEL_ADMIN, 'payment_status' => VipTransaction::PAY_MANUAL,
        ]);

        $this->expectException(\RuntimeException::class);
        $this->orders()->fulfill($t);
    }

    public function test_unsettled_web_order_with_unavailable_service_still_throws_and_is_never_flagged(): void
    {
        $this->fakeProvider('accept');
        $this->setService(['is_active' => 0]);

        foreach ([VipTransaction::PAY_UNPAID, VipTransaction::PAY_EXPIRED, VipTransaction::PAY_REFUND] as $payment) {
            $t = $this->paidTransaction(['payment_status' => $payment, 'status' => VipTransaction::STATUS_UNPAID]);

            try {
                $this->orders()->fulfill($t);
                $this->fail("Seharusnya melempar untuk pembayaran {$payment}.");
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('dinonaktifkan', $e->getMessage());
            }

            $t->refresh();
            $this->assertNull(data_get($t->meta, 'fulfillment_block'));
            $this->assertFalse($t->needs_attention);
        }

        $this->assertSame(0, $this->orderCalls);
        $this->assertSame(0, $this->alerts());
    }

    public function test_paid_order_stuck_for_any_reason_is_escalated_after_the_time_limit(): void
    {
        $this->fakeProvider('accept');
        $t = $this->paidTransaction([
            'paid_at' => now()->subMinutes(45),
            'meta'    => ['provider_dispatch' => ['state' => 'ambiguous', 'at' => now()->subMinutes(44)->toIso8601String()]],
        ]);

        app(Reconciler::class)->reconcilePaidUnfulfilled();
        app(Reconciler::class)->reconcilePaidUnfulfilled();

        $t->refresh();
        $this->assertSame(OrderAttention::PAID_UNFULFILLED, $t->attention_reason);
        $this->assertSame(0, $this->orderCalls, 'Ambigu tetap tidak dikirim ulang.');
        $this->assertNull($t->trx_id);
        $this->assertSame(1, $this->alerts());
    }

    public function test_paid_order_not_yet_overdue_is_not_flagged(): void
    {
        $this->fakeProvider('balance');
        $t = $this->paidTransaction(['paid_at' => now()->subMinutes(5)]);

        app(Reconciler::class)->reconcilePaidUnfulfilled(50, 0);

        $this->assertFalse($t->refresh()->needs_attention);
    }

    public function test_paid_order_wrongly_canceled_is_picked_up_by_reconcile(): void
    {
        $this->fakeProvider('accept');
        $t = $this->paidTransaction(['status' => VipTransaction::STATUS_CANCELED, 'paid_at' => now()->subMinutes(10)]);

        app(Reconciler::class)->reconcilePaidUnfulfilled();

        $this->assertNotNull($t->refresh()->trx_id);
        $this->assertSame(1, $this->orderCalls);
    }

    public function test_unpaid_or_refunded_canceled_orders_are_never_picked_up(): void
    {
        $this->fakeProvider('accept');
        $this->paidTransaction(['status' => VipTransaction::STATUS_CANCELED, 'payment_status' => VipTransaction::PAY_EXPIRED]);
        $this->paidTransaction(['status' => VipTransaction::STATUS_CANCELED, 'payment_status' => VipTransaction::PAY_REFUND]);

        app(Reconciler::class)->reconcilePaidUnfulfilled();

        $this->assertSame(0, $this->orderCalls);
    }

    // ---- H2: provider error / refund setelah bayar --------------------------------

    public function test_provider_error_after_payment_alerts_admin_and_never_reopens_retry(): void
    {
        $this->fakeProvider('accept');
        $t = $this->paidTransaction(['trx_id' => 'TRX-1', 'status' => VipTransaction::STATUS_WAITING]);

        app(TransactionUpdater::class)->apply($t, ['status' => 'error', 'note' => 'gagal di provider']);
        app(TransactionUpdater::class)->apply($t->refresh(), ['status' => 'error']);

        $t->refresh();
        $this->assertSame(VipTransaction::STATUS_ERROR, $t->status);
        $this->assertSame(OrderAttention::PROVIDER_ERROR_AFTER_PAID, $t->attention_reason);
        $this->assertSame(1, $this->alerts(), 'Satu alert, callback berulang tidak menggandakan.');

        $response = app(\App\Http\Controllers\VipTransactionController::class)->retry($t, $this->orders());
        $this->assertSame(422, $response->status());
        $this->assertSame(0, $this->orderCalls);
    }

    public function test_provider_error_on_admin_order_is_not_flagged(): void
    {
        $t = $this->paidTransaction([
            'trx_id' => 'TRX-2', 'status' => VipTransaction::STATUS_WAITING,
            'channel' => VipTransaction::CHANNEL_ADMIN, 'payment_status' => VipTransaction::PAY_MANUAL,
        ]);

        app(TransactionUpdater::class)->apply($t, ['status' => 'error']);

        $this->assertFalse($t->refresh()->needs_attention);
        $this->assertSame(0, $this->alerts());
    }

    public function test_provider_rejection_after_payment_is_marked_without_a_second_ops_email(): void
    {
        $this->fakeProvider('reject');
        $t = $this->paidTransaction();

        try {
            $this->orders()->fulfill($t);
            $this->fail('Seharusnya ditolak.');
        } catch (\App\Services\Vipayment\VipaymentRejectedException) {
        }

        $t->refresh();
        $this->assertSame(OrderAttention::PROVIDER_REJECTED, $t->attention_reason);
        $this->assertSame(VipTransaction::STATUS_ERROR, $t->status);
        $this->assertSame(VipTransaction::DISPATCH_REJECTED, $t->dispatch_state);
        $this->assertSame(0, $this->alerts(), 'Admin sudah dikabari email penolakan yang ada.');
    }

    public function test_refund_after_dispatch_is_flagged_once_and_keeps_provider_history(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail());
        $t = $this->unpaid();
        $this->send($this->paidBody())->assertOk();
        $trxId = $t->refresh()->trx_id;
        $this->assertNotNull($trxId);
        $this->assertSame(1, $this->orderCalls);

        $this->fakeProvider('accept', 'success', $this->detail(['status' => 'REFUND']));
        $this->send($this->paidBody(['status' => 'REFUND']))->assertOk()->assertJson(['success' => true]);
        $this->send($this->paidBody(['status' => 'REFUND']))->assertOk();

        $t->refresh();
        $this->assertSame(VipTransaction::PAY_REFUND, $t->payment_status);
        $this->assertSame($trxId, $t->trx_id);
        $this->assertSame(OrderAttention::REFUND_AFTER_DISPATCH, $t->attention_reason);
        $this->assertSame(1, $this->alerts(), 'Callback REFUND ganda tidak menggandakan email.');
        $this->assertSame(0, $this->orderCalls, 'Tidak ada order ulang.');
    }

    public function test_refund_before_dispatch_is_flagged_and_stays_canceled_for_the_customer(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail(['status' => 'REFUND']));
        $t = $this->paidTransaction([
            'payment_reference' => self::PAY_REF, 'meta' => ['tripay_reference' => self::TRIPAY_REF], 'paid_at' => now(),
        ]);

        $this->send($this->paidBody(['status' => 'REFUND']))->assertOk();

        $t->refresh();
        $this->assertSame(OrderAttention::REFUND_BEFORE_DISPATCH, $t->attention_reason);
        $this->assertSame(VipTransaction::STATUS_CANCELED, $t->status);
        $this->assertSame(0, $this->orderCalls);
        $this->assertSame('Dibatalkan', CustomerOrderStatus::resolve($t)['label']);
    }

    // ---- Status untuk pelanggan ----------------------------------------------------

    public function test_customer_status_is_professional_and_free_of_internal_terms(): void
    {
        $paid = $this->paidTransaction();
        $this->assertSame('Pembayaran berhasil diterima', CustomerOrderStatus::resolve($paid)['label']);

        $waiting = $this->paidTransaction(['status' => VipTransaction::STATUS_WAITING, 'trx_id' => 'X1']);
        $this->assertSame('Pesanan sedang diproses', CustomerOrderStatus::resolve($waiting)['label']);

        $ok = $this->paidTransaction(['status' => VipTransaction::STATUS_SUCCESS, 'trx_id' => 'X2']);
        $this->assertSame('Pesanan berhasil diproses', CustomerOrderStatus::resolve($ok)['label']);

        $err = $this->paidTransaction(['status' => VipTransaction::STATUS_ERROR, 'trx_id' => 'X3', 'payment_status' => VipTransaction::PAY_MANUAL]);
        $this->assertSame('Pesanan belum berhasil diproses', CustomerOrderStatus::resolve($err)['label']);

        foreach ([
            OrderAttention::SERVICE_UNAVAILABLE, OrderAttention::PROVIDER_ERROR_AFTER_PAID,
            OrderAttention::REFUND_AFTER_DISPATCH, OrderAttention::PAID_UNFULFILLED, OrderAttention::PROVIDER_REJECTED,
        ] as $reason) {
            $t = $this->paidTransaction([
                'status' => VipTransaction::STATUS_WAITING, 'trx_id' => 'Y-' . $reason,
                'meta'   => ['attention' => ['reason' => $reason, 'detail' => 'Saldo VIP Reseller habis, refund Tripay ML1']],
            ]);

            $status = CustomerOrderStatus::resolve($t);
            $this->assertSame('Pesanan memerlukan penanganan', $status['label']);
            $this->assertDoesNotMatchRegularExpression('/provider|vip|tripay|refund|saldo|ML1|error/i', $status['label']);
        }

        $delivered = $this->paidTransaction([
            'status' => VipTransaction::STATUS_SUCCESS, 'trx_id' => 'Z',
            'meta'   => ['attention' => ['reason' => OrderAttention::REFUND_AFTER_DISPATCH]],
        ]);
        $this->assertSame('Pesanan berhasil diproses', CustomerOrderStatus::resolve($delivered)['label']);
    }

    public function test_public_api_exposes_only_the_customer_label_never_the_attention_details(): void
    {
        $t = $this->paidTransaction([
            'status' => VipTransaction::STATUS_WAITING, 'trx_id' => 'T1', 'customer_email' => 'a@b.test',
            'meta'   => ['attention' => ['reason' => OrderAttention::PROVIDER_ERROR_AFTER_PAID, 'detail' => 'RAHASIA-PROVIDER']],
        ]);

        // Dipanggil langsung: routes/api.php belum didaftarkan di bootstrap/app.php.
        $request  = \Illuminate\Http\Request::create('/', 'GET', ['contact' => 'a@b.test']);
        $response = app(\App\Http\Controllers\Api\TransactionController::class)->show($request, $t->reference);

        $this->assertSame(200, $response->status());
        $this->assertSame('Pesanan memerlukan penanganan', $response->getData(true)['data']['status_label']);
        $this->assertStringNotContainsString('RAHASIA-PROVIDER', $response->getContent());
        $this->assertStringNotContainsString('attention', $response->getContent());
    }

    // ---- M1: webhook Tripay ---------------------------------------------------------

    public function test_internal_failure_while_processing_a_valid_callback_is_not_acknowledged_as_success(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail());
        $t = $this->unpaid();

        Schema::rename('tripay_callbacks', 'tripay_callbacks_off');

        $this->send($this->paidBody())->assertStatus(500)->assertJson(['success' => false]);
        $this->assertSame(VipTransaction::PAY_UNPAID, $t->refresh()->payment_status);

        // Tripay mengirim ulang setelah gangguan pulih: diproses sekali, tanpa order ganda.
        Schema::rename('tripay_callbacks_off', 'tripay_callbacks');

        $this->send($this->paidBody())->assertOk()->assertJson(['success' => true]);
        $this->send($this->paidBody())->assertOk()->assertJson(['success' => true]);

        $this->assertSame(VipTransaction::PAY_PAID, $t->refresh()->payment_status);
        $this->assertSame(1, $this->orderCalls, 'Kiriman ulang tidak menggandakan order.');
    }

    public function test_paid_callback_that_cannot_be_verified_yet_asks_tripay_to_retry(): void
    {
        Http::fake(fn() => throw new ConnectionException('cURL error 28: Operation timed out'));
        $t = $this->unpaid();

        $this->send($this->paidBody())->assertStatus(503)->assertJson(['success' => false]);

        $this->assertSame(VipTransaction::PAY_UNPAID, $t->refresh()->payment_status);
    }

    public function test_invalid_signature_is_still_rejected_and_never_processed(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail());
        $t = $this->unpaid();

        $this->send($this->paidBody(), 'salah')->assertStatus(403)->assertJson(['success' => false]);

        $this->assertSame(VipTransaction::PAY_UNPAID, $t->refresh()->payment_status);
        $this->assertSame(0, $this->orderCalls);
    }

    // ---- M1: heartbeat & watchdog -----------------------------------------------------

    public function test_reconcile_commands_record_a_heartbeat(): void
    {
        $this->fakeProvider('accept');

        $this->assertNull(Heartbeat::last(Heartbeat::TRIPAY_RECONCILE));
        Artisan::call('tripay:reconcile');
        $this->assertNotNull(Heartbeat::last(Heartbeat::TRIPAY_RECONCILE));

        Artisan::call('vipayment:reconcile', ['--only' => 'paid']);
        $this->assertNotNull(Heartbeat::last(Heartbeat::VIP_PAID));
        $this->assertNull(Heartbeat::last(Heartbeat::VIP_STATUS), '--only=paid tidak menandai polling status.');

        Artisan::call('vipayment:reconcile', ['--only' => 'orphans,status']);
        $this->assertNotNull(Heartbeat::last(Heartbeat::VIP_STATUS));
    }

    private function beatAll(): void
    {
        foreach ([Heartbeat::TRIPAY_RECONCILE, Heartbeat::VIP_PAID, Heartbeat::VIP_STATUS, Heartbeat::QUEUE_WORKER] as $name) {
            Heartbeat::beat($name);
        }
    }

    public function test_watchdog_is_silent_when_everything_is_healthy(): void
    {
        $this->beatAll();

        $this->assertSame(0, Artisan::call('ops:watchdog'));
        $this->assertSame(0, $this->alerts());
    }

    public function test_watchdog_alerts_once_when_a_heartbeat_goes_stale(): void
    {
        $this->beatAll();
        Cache::forever('heartbeat:' . Heartbeat::TRIPAY_RECONCILE, now()->subMinutes(30)->timestamp);

        Artisan::call('ops:watchdog');
        Artisan::call('ops:watchdog');

        $this->assertSame(1, $this->alerts(), 'Dibatasi per masalah, tidak spam tiap 10 menit.');
    }

    public function test_watchdog_flags_paid_orders_without_fulfillment_result(): void
    {
        $this->beatAll();
        $old   = $this->paidTransaction(['paid_at' => now()->subHour()]);
        $fresh = $this->paidTransaction(['paid_at' => now()->subMinutes(3)]);
        $done  = $this->paidTransaction(['paid_at' => now()->subHour(), 'trx_id' => 'DONE', 'status' => VipTransaction::STATUS_WAITING]);

        Artisan::call('ops:watchdog');
        Artisan::call('ops:watchdog');

        $this->assertSame(OrderAttention::PAID_UNFULFILLED, $old->refresh()->attention_reason);
        $this->assertFalse($fresh->refresh()->needs_attention);
        $this->assertFalse($done->refresh()->needs_attention);
        $this->assertSame(1, $this->alerts(), 'Satu email ringkasan.');
        $this->assertNull($old->trx_id);
        $this->assertSame(0, $this->orderCalls, 'Watchdog tidak pernah mengirim order.');
    }

    public function test_watchdog_dry_run_changes_nothing(): void
    {
        $this->beatAll();
        $old = $this->paidTransaction(['paid_at' => now()->subHour()]);

        Artisan::call('ops:watchdog', ['--dry-run' => true]);

        $this->assertFalse($old->refresh()->needs_attention);
        $this->assertSame(0, $this->alerts());
    }
}
