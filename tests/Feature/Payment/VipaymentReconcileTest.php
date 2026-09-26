<?php

namespace Tests\Feature\Payment;

use App\Models\VipTransaction;
use App\Services\Vipayment\OrderService;
use App\Services\Vipayment\Reconciler;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * vipayment:reconcile dipisah: `status`/`orphans` hanya MEMBACA provider,
 * `paid` satu-satunya yang bisa memicu order baru.
 */
class VipaymentReconcileTest extends TestCase
{
    use BuildsPaymentFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();
    }

    /** Transaksi yang sudah ada di provider dan belum final. */
    private function open(string $trxId, int $ageSeconds, ?int $lastCheckedSecondsAgo, string $status = 'waiting', ?int $paidSecondsAgo = null, bool $withPaidAt = true): VipTransaction
    {
        $t = $this->paidTransaction([
            'trx_id' => $trxId,
            'status' => $status,
            'meta'   => ['provider_dispatch' => ['state' => 'accepted', 'at' => now()->subSeconds($ageSeconds)->toIso8601String()]],
        ]);

        // Umur tier polling dihitung dari paid_at (fallback created_at). Secara
        // default keduanya sama; $paidSecondsAgo memisahkan checkout lama dari
        // waktu bayar, $withPaidAt=false menguji fallback ke created_at.
        DB::table('vip_transactions')->where('id', $t->id)->update([
            'created_at'     => now()->subSeconds($ageSeconds),
            'paid_at'        => $withPaidAt ? now()->subSeconds($paidSecondsAgo ?? $ageSeconds) : null,
            'last_status_at' => $lastCheckedSecondsAgo === null ? null : now()->subSeconds($lastCheckedSecondsAgo),
        ]);

        return $t->refresh();
    }

    /** @return array<int, string> trxid yang benar-benar ditanyakan ke provider */
    private function polledTrxIds(): array
    {
        return Http::recorded()
            ->map(fn($pair) => $pair[0])
            ->filter(fn($request) => ($request['type'] ?? null) === 'status')
            ->map(fn($request) => $request['trxid'])
            ->values()
            ->all();
    }

    // --only ------------------------------------------------------------------------

    public function test_only_status_never_calls_fulfill_even_with_a_paid_unfulfilled_order(): void
    {
        $this->fakeProvider('accept', 'success');

        $this->mock(OrderService::class, function ($mock) {
            $mock->shouldNotReceive('fulfill');
        });

        $stuckPaid = $this->paidTransaction(); // lunas, belum terkirim: hanya mode `paid` yang boleh menyentuhnya
        $open      = $this->open('TRX-OPEN', 300, null);

        $this->artisan('vipayment:reconcile', ['--only' => 'status'])->assertSuccessful();

        $this->assertSame(VipTransaction::STATUS_SUCCESS, $open->refresh()->status, 'Status polling tetap berjalan.');
        $this->assertNull($stuckPaid->refresh()->trx_id);
        $this->assertSame(0, $this->orderCalls);
    }

    public function test_only_orphans_and_status_together_also_never_fulfill(): void
    {
        $this->fakeProvider('accept', 'success');

        $this->mock(OrderService::class, function ($mock) {
            $mock->shouldNotReceive('fulfill');
        });

        $this->paidTransaction();
        $this->open('TRX-OPEN', 300, null);

        $this->artisan('vipayment:reconcile', ['--only' => 'orphans,status'])->assertSuccessful();

        $this->assertSame(0, $this->orderCalls);
    }

    public function test_only_paid_forwards_the_paid_order_once_and_does_not_poll_status(): void
    {
        $this->fakeProvider('accept', 'success');

        $stuckPaid = $this->paidTransaction();
        $open      = $this->open('TRX-OPEN', 300, null);

        $this->artisan('vipayment:reconcile', ['--only' => 'paid'])->assertSuccessful();
        $this->artisan('vipayment:reconcile', ['--only' => 'paid'])->assertSuccessful(); // putaran kedua: no-op

        $this->assertSame(1, $this->orderCalls);
        $this->assertNotNull($stuckPaid->refresh()->trx_id);
        $this->assertSame(VipTransaction::STATUS_WAITING, $open->refresh()->status, 'Mode paid tidak memoll status.');
        $this->assertSame([], $this->polledTrxIds());
    }

    public function test_without_only_all_tasks_still_run(): void
    {
        $this->fakeProvider('accept', 'success');

        $stuckPaid = $this->paidTransaction();
        $open      = $this->open('TRX-OPEN', 300, null);

        $this->artisan('vipayment:reconcile')->assertSuccessful();

        $this->assertNotNull($stuckPaid->refresh()->trx_id);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $open->refresh()->status);
    }

    public function test_unknown_only_value_is_rejected_without_touching_anything(): void
    {
        $this->fakeProvider('accept');
        $this->paidTransaction();

        $this->artisan('vipayment:reconcile', ['--only' => 'status,bogus'])->assertFailed();

        $this->assertSame(0, $this->orderCalls);
        $this->assertSame(0, $this->statusCalls);
    }

    // Backoff & budget ----------------------------------------------------------------

    public function test_polling_backs_off_by_transaction_age(): void
    {
        $this->fakeProvider('accept', 'waiting');

        $this->open('A-YOUNG', 300, 180);          // 5 mnt, dicek 3 mnt lalu     -> dipoll (tiap putaran)
        $this->open('B-MID-RECENT', 3600, 180);    // 1 jam, dicek 3 mnt lalu     -> ditunda (jeda 10 mnt)
        $this->open('C-MID-DUE', 3600, 660);       // 1 jam, dicek 11 mnt lalu    -> dipoll
        $this->open('D-OLD-RECENT', 28800, 1200);  // 8 jam, dicek 20 mnt lalu    -> ditunda (jeda 30 mnt)
        $this->open('E-OLD-DUE', 28800, 1860);     // 8 jam, dicek 31 mnt lalu    -> dipoll
        $this->open('F-NEVER', 3600, null);        // 1 jam, belum pernah dicek   -> dipoll
        $this->open('G-TOO-NEW', 10, null);        // 10 dtk, di bawah umur minimal -> tidak dipoll

        $result = app(Reconciler::class)->pollOpenTransactions();

        $polled = $this->polledTrxIds();
        sort($polled);

        $this->assertSame(['A-YOUNG', 'C-MID-DUE', 'E-OLD-DUE', 'F-NEVER'], $polled);
        $this->assertSame(4, $result['checked']);
        $this->assertFalse($result['timed_out']);
        $this->assertSame(0, $this->orderCalls, 'Polling tidak pernah membuat order.');
    }

    public function test_polling_tier_uses_paid_at_so_a_late_paid_checkout_is_treated_as_new(): void
    {
        $this->fakeProvider('accept', 'waiting');

        // Checkout 1 jam lalu, baru dibayar 5 menit lalu, dicek 3 menit lalu.
        // Berdasar created_at ia kena jeda 10 menit (ditunda); berdasar paid_at
        // ia transaksi baru dan dipoll tiap putaran.
        $this->open('LATE-PAID', 3600, 180, 'waiting', 300);
        // Pembanding: dibayar 1 jam lalu, dicek 3 menit lalu -> tetap ditunda.
        $this->open('OLD-PAID', 3600, 180, 'waiting', 3600);

        app(Reconciler::class)->pollOpenTransactions();

        $this->assertSame(['LATE-PAID'], $this->polledTrxIds());
    }

    public function test_polling_tier_falls_back_to_created_at_when_paid_at_is_null(): void
    {
        $this->fakeProvider('accept', 'waiting');

        $this->open('NO-PAID-YOUNG', 300, 180, 'waiting', null, false);   // 5 mnt -> tiap putaran
        $this->open('NO-PAID-OLD', 3600, 180, 'waiting', null, false);    // 1 jam, dicek 3 mnt lalu -> ditunda

        app(Reconciler::class)->pollOpenTransactions();

        $this->assertSame(['NO-PAID-YOUNG'], $this->polledTrxIds());
    }

    public function test_final_transactions_are_never_polled_again(): void
    {
        $this->fakeProvider('accept', 'waiting');

        $this->open('DONE-SUCCESS', 300, null, 'success', 100);
        $this->open('DONE-ERROR', 300, null, 'error', 100);
        $this->open('STILL-OPEN', 300, null, 'processing', 100);

        app(Reconciler::class)->pollOpenTransactions();

        $this->assertSame(['STILL-OPEN'], $this->polledTrxIds());
    }

    public function test_polling_stops_at_the_time_budget_and_leaves_the_rest_for_the_next_run(): void
    {
        $calls = 0;

        Http::fake(function ($request) use (&$calls) {
            if (($request['type'] ?? null) === 'status') {
                $calls++;
                usleep(1_100_000); // provider lambat: satu panggilan melewati budget 1 dtk

                return Http::response(['result' => true, 'data' => [['trxid' => $request['trxid'], 'status' => 'waiting']]], 200);
            }

            return Http::response(['result' => true, 'data' => []], 200);
        });

        $this->open('T1', 300, null);
        $this->open('T2', 300, null);
        $this->open('T3', 300, null);

        $result = app(Reconciler::class)->pollOpenTransactions(200, 60, 1);

        $this->assertSame(1, $calls);
        $this->assertSame(1, $result['checked']);
        $this->assertTrue($result['timed_out']);
    }

    public function test_transaction_unknown_to_the_provider_is_not_asked_again_every_run(): void
    {
        $calls = 0;

        Http::fake(function ($request) use (&$calls) {
            if (($request['type'] ?? null) === 'status') {
                $calls++;
            }

            return Http::response(['result' => true, 'data' => []], 200); // provider tidak mengenali trxid
        });

        $t = $this->open('GHOST', 3600, 900);
        $lastStatusAt = $t->last_status_at;

        $reconciler = app(Reconciler::class);
        $reconciler->pollOpenTransactions();
        $reconciler->pollOpenTransactions();
        $reconciler->pollOpenTransactions();

        $this->assertSame(1, $calls, 'Hanya ditanya sekali sampai jendela recheck habis.');
        $this->assertEquals($lastStatusAt, $t->refresh()->last_status_at, 'last_status_at tidak diubah.');

        $this->travel(31)->minutes();
        $reconciler->pollOpenTransactions();

        $this->assertSame(2, $calls);
    }

    public function test_least_recently_checked_transactions_are_polled_first(): void
    {
        $this->fakeProvider('accept', 'waiting');

        $this->open('NEWER', 300, 200);
        $this->open('OLDER', 300, 900);

        app(Reconciler::class)->pollOpenTransactions(1);

        $this->assertSame(['OLDER'], $this->polledTrxIds());
    }

    // `sending` yang masih segar bukan macet ----------------------------------------

    public function test_fresh_sending_within_the_window_is_not_counted_as_stuck_and_never_resent(): void
    {
        $this->fakeProvider('accept');
        $t = $this->paidTransaction(['meta' => ['provider_dispatch' => [
            'state' => VipTransaction::DISPATCH_SENDING,
            'at'    => now()->subSeconds(60)->toIso8601String(),
        ]]]);

        $result = app(Reconciler::class)->reconcilePaidUnfulfilled(50, 0);

        $this->assertSame(0, $result['stuck']);
        $this->assertSame(1, $result['in_flight']);
        $this->assertSame(0, $this->orderCalls);
        $this->assertNull(data_get($t->refresh()->meta, 'stuck_alert_at'), 'Tidak ada peringatan admin.');
        $this->assertSame(VipTransaction::DISPATCH_SENDING, $t->dispatch_state, 'Penanda tidak diubah.');
    }

    public function test_sending_turns_ambiguous_and_alerts_only_after_the_window_expires(): void
    {
        $this->fakeProvider('accept');
        $t = $this->paidTransaction(['meta' => ['provider_dispatch' => [
            'state' => VipTransaction::DISPATCH_SENDING,
            'at'    => now()->subSeconds(OrderService::SENDING_WINDOW_SECONDS + 30)->toIso8601String(),
        ]]]);

        $result = app(Reconciler::class)->reconcilePaidUnfulfilled(50, 0);

        $this->assertSame(1, $result['stuck']);
        $this->assertSame(0, $result['in_flight']);
        $this->assertSame(VipTransaction::DISPATCH_AMBIGUOUS, $t->refresh()->dispatch_state);
        $this->assertNotNull(data_get($t->meta, 'stuck_alert_at'));
        $this->assertSame(0, $this->orderCalls, 'Ambigu tidak pernah dikirim ulang.');
    }

    public function test_losing_the_fulfill_lock_to_a_running_process_is_not_stuck(): void
    {
        $this->fakeProvider('accept');
        $t = $this->paidTransaction();

        // Proses lain (callback) memegang kunci fulfill dan sedang mengirim.
        $lock = Cache::lock('vip-fulfill:' . $t->getKey(), 60);
        $this->assertTrue($lock->get());

        $result = app(Reconciler::class)->reconcilePaidUnfulfilled(50, 0);
        $lock->release();

        $this->assertSame(0, $result['stuck']);
        $this->assertSame(0, $this->orderCalls);
        $this->assertNull(data_get($t->refresh()->meta, 'stuck_alert_at'));
    }

    public function test_genuinely_ambiguous_orders_are_still_reported_and_never_resent(): void
    {
        $this->fakeProvider('accept');
        $t = $this->paidTransaction(['meta' => ['provider_dispatch' => ['state' => VipTransaction::DISPATCH_AMBIGUOUS]]]);

        $result = app(Reconciler::class)->reconcilePaidUnfulfilled(50, 0);

        $this->assertSame(1, $result['stuck']);
        $this->assertSame(0, $this->orderCalls);
        $this->assertNotNull(data_get($t->refresh()->meta, 'stuck_alert_at'));
    }

    // Dua fulfill bersamaan -----------------------------------------------------------

    public function test_a_second_fulfill_arriving_mid_request_sends_no_second_order(): void
    {
        $t      = $this->paidTransaction();
        $orders = 0;
        $inner  = [];

        Http::fake(function ($request) use (&$orders, &$inner, $t) {
            if (($request['type'] ?? null) !== 'order') {
                return Http::response(['result' => true, 'data' => []], 200);
            }

            $orders++;

            // Di tengah request pertama, proses kedua mencoba lewat SEMUA pintu.
            $copy = VipTransaction::find($t->id);
            app(OrderService::class)->fulfill($copy); // kalah kunci cache -> no-op

            Cache::lock('vip-fulfill:' . $t->id)->forceRelease(); // kunci cache hilang: lapis DB yang menjaga

            try {
                app(OrderService::class)->fulfill(VipTransaction::find($t->id));
            } catch (\App\Services\Vipayment\VipaymentDispatchBlockedException $e) {
                $inner[] = 'blocked';
            }

            $inner[] = app(Reconciler::class)->reconcilePaidUnfulfilled(50, 0);

            return Http::response(['result' => true, 'data' => ['trxid' => 'TRX-ONE', 'status' => 'waiting', 'price' => 10000]], 200);
        });

        app(OrderService::class)->fulfill($t);

        $this->assertSame(1, $orders, 'Hanya satu order ke provider.');
        $this->assertSame('blocked', $inner[0]);
        $this->assertSame(0, $inner[1]['stuck'], 'Proses yang sedang berjalan bukan macet.');
        $this->assertSame('TRX-ONE', $t->refresh()->trx_id);
    }
}
