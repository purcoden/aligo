<?php

namespace Tests\Feature\Payment;

use App\Http\Controllers\VipTransactionController;
use App\Models\VipTransaction;
use App\Services\Vipayment\OrderService;
use App\Services\Vipayment\Reconciler;
use App\Services\Vipayment\VipaymentDispatchBlockedException;
use App\Services\Vipayment\VipaymentRejectedException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Jalur fulfillment ke VIP Reseller: tidak boleh ada SATU transaksi lokal yang
 * menghasilkan DUA order di provider, apa pun kegagalannya.
 */
class ProviderFulfillmentTest extends TestCase
{
    use BuildsPaymentFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();
    }

    private function orders(): OrderService
    {
        return app(OrderService::class);
    }

    // 1 + 3. Timeout / balasan hilang setelah provider menerima order ------------

    public function test_timeout_marks_dispatch_ambiguous_and_keeps_trx_id_empty(): void
    {
        $this->fakeProvider('timeout_after_accept');
        $t = $this->paidTransaction();

        try {
            $this->orders()->fulfill($t);
            $this->fail('Seharusnya melempar VipaymentDispatchBlockedException.');
        } catch (VipaymentDispatchBlockedException $e) {
            $this->assertTrue($e->needsResolution);
        }

        $t->refresh();
        $this->assertNull($t->trx_id);
        $this->assertSame(VipTransaction::DISPATCH_AMBIGUOUS, $t->dispatch_state);
        $this->assertSame(1, $this->orderCalls);
    }

    public function test_http_error_and_unreadable_success_are_also_ambiguous(): void
    {
        foreach (['http500', 'no_trxid'] as $mode) {
            $this->fakeProvider($mode);
            $t = $this->paidTransaction();

            try {
                $this->orders()->fulfill($t);
            } catch (VipaymentDispatchBlockedException) {
                // diharapkan untuk http500
            }

            $t->refresh();
            $this->assertSame(VipTransaction::DISPATCH_AMBIGUOUS, $t->dispatch_state, $mode);
            $this->assertSame(1, $this->orderCalls, $mode);
        }
    }

    // 2. Retry setelah timeout TIDAK boleh double order ---------------------------

    public function test_retry_after_timeout_never_sends_a_second_order(): void
    {
        $this->fakeProvider('timeout_after_accept'); // provider SUDAH menerima, balasan hilang
        $t = $this->paidTransaction();

        try {
            $this->orders()->fulfill($t);
        } catch (VipaymentDispatchBlockedException) {
        }

        $this->assertSame(1, $this->orderCalls);

        // Percobaan berikutnya lewat semua pintu masuk: service, tombol admin, reconcile.
        try {
            $this->orders()->fulfill($t->refresh());
            $this->fail('Kirim ulang seharusnya ditolak.');
        } catch (VipaymentDispatchBlockedException) {
        }

        $response = app(VipTransactionController::class)->retry($t->refresh(), $this->orders());
        $this->assertSame(409, $response->status());
        $this->assertTrue($response->getData(true)['needs_resolution']);

        $result = app(Reconciler::class)->reconcilePaidUnfulfilled(50, 0);
        $this->assertSame(1, $result['stuck']);
        $this->assertSame(0, $result['fulfilled']);

        $this->assertSame(1, $this->orderCalls, 'Order ke provider tidak boleh bertambah.');
    }

    public function test_operator_can_release_a_confirmed_not_received_order_exactly_once(): void
    {
        $this->fakeProvider('timeout_after_accept');
        $t = $this->paidTransaction();

        try {
            $this->orders()->fulfill($t);
        } catch (VipaymentDispatchBlockedException) {
        }

        $this->orders()->resolveDispatch($t->refresh(), 'not_received', null, 1);
        $this->assertSame(VipTransaction::DISPATCH_NOT_RECEIVED, $t->refresh()->dispatch_state);

        $this->fakeProvider('accept');
        $this->orders()->fulfill($t->refresh());
        $this->orders()->fulfill($t->refresh()); // kedua kali: no-op

        $this->assertSame(1, $this->orderCalls);
        $this->assertNotNull($t->refresh()->trx_id);
    }

    public function test_operator_can_link_an_order_the_provider_did_receive(): void
    {
        $this->fakeProvider('timeout_after_accept');
        $t = $this->paidTransaction();

        try {
            $this->orders()->fulfill($t);
        } catch (VipaymentDispatchBlockedException) {
        }

        $this->orders()->resolveDispatch($t->refresh(), 'received', 'TRX-FROM-DASHBOARD', 1);
        $t->refresh();

        $this->assertSame('TRX-FROM-DASHBOARD', $t->trx_id);
        $this->assertSame(VipTransaction::STATUS_WAITING, $t->status);

        // resolve hanya berlaku untuk state ambigu, dan trx_id tidak boleh dipakai dua kali.
        $other = $this->paidTransaction(['meta' => ['provider_dispatch' => ['state' => 'ambiguous']]]);
        $this->expectException(VipaymentDispatchBlockedException::class);
        $this->orders()->resolveDispatch($other, 'received', 'TRX-FROM-DASHBOARD', 1);
    }

    // 4 + 5. Pesanan lunas tanpa trx_id ditemukan & dipulihkan --------------------

    public function test_reconciliation_finds_paid_orders_without_trx_id_and_fulfills_once(): void
    {
        $this->fakeProvider('accept');
        $stuck = $this->paidTransaction();
        $this->paidTransaction(['payment_status' => VipTransaction::PAY_UNPAID, 'status' => VipTransaction::STATUS_UNPAID]); // tidak boleh tersentuh
        $this->paidTransaction(['paid_at' => now()]); // terlalu baru: mungkin sedang diproses callback

        $reconciler = app(Reconciler::class);

        $first = $reconciler->reconcilePaidUnfulfilled();
        $second = $reconciler->reconcilePaidUnfulfilled();

        $this->assertSame(1, $first['fulfilled']);
        $this->assertSame(0, $second['checked']);
        $this->assertSame(0, $second['fulfilled']);
        $this->assertNotNull($stuck->refresh()->trx_id);
        $this->assertSame(VipTransaction::PAY_PAID, $stuck->payment_status, 'Pembayaran tidak boleh berubah.');
        $this->assertSame(1, $this->orderCalls);
    }

    public function test_balance_shortage_is_recovered_by_reconciliation_after_backoff(): void
    {
        $this->fakeProvider('balance');
        $t = $this->paidTransaction();

        $this->orders()->fulfill($t); // channel web: tidak melempar
        $t->refresh();
        $this->assertSame(VipTransaction::DISPATCH_BALANCE, $t->dispatch_state);
        $this->assertSame(VipTransaction::STATUS_PENDING, $t->status);
        $this->assertSame(1, $this->orderCalls);

        // Belum waktunya dicoba lagi: reconcile tidak menyentuh provider.
        app(Reconciler::class)->reconcilePaidUnfulfilled(50, 0);
        $this->assertSame(1, $this->orderCalls);

        // Saldo diisi dan jeda lewat: pulih otomatis, satu order.
        $meta = $t->meta;
        $meta['provider_dispatch']['at'] = now()->subHour()->toIso8601String();
        $t->update(['meta' => $meta]);

        $this->fakeProvider('accept');
        app(Reconciler::class)->reconcilePaidUnfulfilled(50, 0);

        $this->assertSame(1, $this->orderCalls);
        $this->assertNotNull($t->refresh()->trx_id);
    }

    public function test_crash_before_dispatch_leaves_a_recoverable_order(): void
    {
        // Proses mati SEBELUM request keluar: tidak ada penanda sama sekali.
        $this->fakeProvider('accept');
        $t = $this->paidTransaction();
        $this->assertNull($t->dispatch_state);

        app(Reconciler::class)->reconcilePaidUnfulfilled(50, 0);

        $this->assertSame(1, $this->orderCalls);
        $this->assertNotNull($t->refresh()->trx_id);
    }

    public function test_crash_during_request_is_treated_as_ambiguous_not_retried(): void
    {
        // Proses mati SETELAH penanda `sending` ditulis: hasil request tak diketahui.
        $this->fakeProvider('accept');
        $t = $this->paidTransaction(['meta' => ['provider_dispatch' => [
            'state' => VipTransaction::DISPATCH_SENDING,
            'at'    => now()->subMinutes(30)->toIso8601String(),
        ]]]);

        $result = app(Reconciler::class)->reconcilePaidUnfulfilled(50, 0);

        $this->assertSame(0, $this->orderCalls);
        $this->assertSame(1, $result['stuck']);
        $this->assertSame(VipTransaction::DISPATCH_AMBIGUOUS, $t->refresh()->dispatch_state);
    }

    // 12. Konkurensi ---------------------------------------------------------------

    public function test_concurrent_fulfillment_cannot_double_send(): void
    {
        $this->fakeProvider('accept');
        $t = $this->paidTransaction();

        // (a) proses lain memegang kunci fulfill: tidak mengirim apa pun.
        $lock = Cache::lock('vip-fulfill:' . $t->getKey(), 60);
        $this->assertTrue($lock->get());
        $this->orders()->fulfill($t);
        $this->assertSame(0, $this->orderCalls);
        $lock->release();

        // (b) kunci cache hilang tetapi penanda `sending` baru masih di database
        // (proses lain sedang di tengah request): ditolak di lapis database.
        DB::table('vip_transactions')->where('id', $t->id)->update(['meta' => json_encode(['provider_dispatch' => [
            'state' => 'sending', 'at' => now()->toIso8601String(),
        ]])]);

        try {
            $this->orders()->fulfill($t->refresh());
            $this->fail('Seharusnya ditolak.');
        } catch (VipaymentDispatchBlockedException $e) {
            $this->assertFalse($e->needsResolution);
        }
        $this->assertSame(0, $this->orderCalls);

        // (c) setelah dilepas operator, dua pemanggilan berurutan = satu order.
        DB::table('vip_transactions')->where('id', $t->id)->update(['meta' => null]);
        $this->orders()->fulfill($t->refresh());
        $this->orders()->fulfill($t->refresh());
        $this->assertSame(1, $this->orderCalls);
    }

    public function test_unsettled_orders_are_never_sent_to_the_provider(): void
    {
        $this->fakeProvider('accept');

        foreach ([VipTransaction::PAY_UNPAID, VipTransaction::PAY_REFUND, VipTransaction::PAY_EXPIRED, VipTransaction::PAY_FAILED] as $state) {
            $t = $this->paidTransaction(['payment_status' => $state]);

            try {
                $this->orders()->fulfill($t);
                $this->fail("Order {$state} seharusnya ditolak.");
            } catch (VipaymentDispatchBlockedException) {
            }
        }

        $this->assertSame(0, $this->orderCalls);
    }

    // 13. Retry dari error / canceled ---------------------------------------------

    public function test_rejected_order_can_be_retried_and_ends_consistent_with_provider(): void
    {
        $this->fakeProvider('reject');
        $t = $this->paidTransaction();

        try {
            $this->orders()->fulfill($t);
            $this->fail('Penolakan provider seharusnya dilempar.');
        } catch (VipaymentRejectedException) {
        }

        $t->refresh();
        $this->assertSame(VipTransaction::STATUS_ERROR, $t->status);
        $this->assertSame(VipTransaction::DISPATCH_REJECTED, $t->dispatch_state);
        $this->assertNull($t->trx_id);

        // Retry berhasil: status TIDAK boleh terjebak di error.
        $this->fakeProvider('accept');
        $this->orders()->fulfill($t->refresh());
        $t->refresh();

        $this->assertNotNull($t->trx_id);
        $this->assertSame(VipTransaction::STATUS_WAITING, $t->status);
        $this->assertSame(1, $this->orderCalls);
    }

    public function test_paid_order_wrongly_canceled_can_be_recovered_but_unpaid_cannot(): void
    {
        $this->fakeProvider('accept');

        $paid = $this->paidTransaction(['status' => VipTransaction::STATUS_CANCELED]);
        $this->orders()->fulfill($paid);
        $this->assertNotNull($paid->refresh()->trx_id);
        $this->assertNotSame(VipTransaction::STATUS_CANCELED, $paid->status);

        $unpaid = $this->paidTransaction(['status' => VipTransaction::STATUS_CANCELED, 'payment_status' => VipTransaction::PAY_EXPIRED]);
        $this->expectException(VipaymentDispatchBlockedException::class);
        $this->orders()->fulfill($unpaid);
    }

    public function test_final_orders_with_a_provider_id_cannot_be_reopened(): void
    {
        $this->fakeProvider('accept');
        $t = $this->paidTransaction(['trx_id' => 'TRX-ALREADY', 'status' => VipTransaction::STATUS_ERROR]);

        $this->orders()->fulfill($t);

        $this->assertSame(0, $this->orderCalls);
        $this->assertSame(VipTransaction::STATUS_ERROR, $t->refresh()->status);

        $response = app(VipTransactionController::class)->retry($t, $this->orders());
        $this->assertSame(422, $response->status());
    }

    // Aturan tambahan --------------------------------------------------------------

    public function test_regular_game_orders_reject_quantity_above_one(): void
    {
        $service = \App\Models\VipService::find(1);

        $this->expectException(\RuntimeException::class);
        $this->orders()->draft($service, ['target' => '1', 'zone' => '2', 'quantity' => 3]);
    }

    public function test_joki_password_is_never_exposed_for_display(): void
    {
        DB::table('vip_services')->where('id', 1)->update(['meta' => json_encode(['joki' => true])]);
        $t = $this->paidTransaction(['zone' => 'Rahasia123!']);

        $this->assertTrue($t->is_joki);
        $this->assertNull($t->display_zone);

        DB::table('vip_services')->where('id', 1)->update(['meta' => null]);
        $this->assertSame('Rahasia123!', $t->refresh()->display_zone);
    }
}
