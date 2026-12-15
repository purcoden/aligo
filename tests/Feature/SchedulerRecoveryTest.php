<?php

namespace Tests\Feature;

use App\Jobs\OptimizeImageJob;
use App\Mail\OpsAlertMail;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Scheduler, recovery, expiry, dan pemantauan. Tanpa HTTP nyata (Http::fake) dan
 * tanpa menyentuh DB produksi (SQLite :memory:).
 */
class SchedulerRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'vipayment.enabled'                 => false,
            'digiflazz.fulfillment_enabled'     => false,
            'digiflazz.mode'                    => 'development',
            'digiflazz.retry_sleep_ms'          => 0,
            'digiflazz.credentials.development' => ['username' => 'devuser', 'api_key' => 'devkey'],
        ]);
    }

    private function trx(array $over = []): VipTransaction
    {
        $n = ++$this->seq;

        return VipTransaction::create($over + [
            'reference'      => 'ALG-SR-' . $n,
            'kind'           => 'game',
            'provider'       => 'digiflazz',
            'channel'        => VipTransaction::CHANNEL_WEB,
            'service_code'   => 'ML86',
            'service_name'   => '86 Diamonds',
            'target'         => '12345678',
            'zone'           => '1234',
            'quantity'       => 1,
            'cost_price'     => 18000,
            'sell_price'     => 19800,
            'payment_amount' => 19800,
            'payment_status' => VipTransaction::PAY_UNPAID,
            'status'         => VipTransaction::STATUS_UNPAID,
        ]);
    }

    private function aged(VipTransaction $t, int $minutes): VipTransaction
    {
        DB::table('vip_transactions')->where('id', $t->id)->update(['created_at' => Carbon::now()->subMinutes($minutes)]);

        return $t->fresh();
    }

    private function service(): VipService
    {
        $cat = ServiceCategory::firstOrCreate(['kind' => 'game', 'name' => 'GAME A'], ['label' => 'GAME A', 'sort_order' => 1, 'is_active' => true]);

        return VipService::create([
            'kind' => 'game', 'provider' => 'digiflazz', 'service_category_id' => $cat->id, 'code' => 'ML86', 'category' => 'GAME A',
            'name' => '86 Diamonds', 'price_basic' => 18000, 'price_premium' => 18000, 'price_special' => 18000,
            'margin_type' => 'percent', 'margin_value' => 10, 'status' => 'available', 'is_active' => true,
        ]);
    }

    // ------------------------------------------------------------ draft yatim

    public function test_orphan_draft_is_closed_not_deleted_and_is_idempotent(): void
    {
        $draft = $this->aged($this->trx(['checkout_key' => str_repeat('a', 64)]), 45);

        Artisan::call('payments:expire-unpaid');

        $fresh = VipTransaction::find($draft->id);
        $this->assertNotNull($fresh, 'transaksi tidak boleh dihapus');
        $this->assertSame(VipTransaction::STATUS_CANCELED, $fresh->status);
        $this->assertSame(VipTransaction::PAY_EXPIRED, $fresh->payment_status);
        $this->assertNull($fresh->checkout_key);

        $updatedAt = $fresh->updated_at;
        Artisan::call('payments:expire-unpaid');
        $this->assertEquals($updatedAt, VipTransaction::find($draft->id)->updated_at);
    }

    public function test_orphan_cleanup_never_touches_in_flight_or_billed_or_paid_orders(): void
    {
        $recent   = $this->aged($this->trx(), 5);                                                             // checkout masih berjalan
        $billed   = $this->aged($this->trx(['payment_group' => 'virtual_account']), 90);                       // sudah punya tagihan
        $withRef  = $this->aged($this->trx(['payment_reference' => 'X-1', 'payment_gateway' => 'tripay']), 90);
        $pending  = $this->aged($this->trx(['meta' => [\App\Services\Payment\PaymentService::CREATE_PENDING_KEY => now()->toIso8601String()]]), 90);
        $paid     = $this->aged($this->trx(['payment_status' => VipTransaction::PAY_PAID, 'status' => VipTransaction::STATUS_PENDING]), 90);
        $provider = $this->aged($this->trx(['trx_id' => 'PRV-1']), 90);

        Artisan::call('payments:expire-unpaid');

        foreach ([$recent, $billed, $withRef, $pending, $paid, $provider] as $t) {
            $this->assertSame($t->status, VipTransaction::find($t->id)->status, $t->reference);
            $this->assertSame($t->payment_status, VipTransaction::find($t->id)->payment_status, $t->reference);
        }
    }

    public function test_dry_run_changes_nothing(): void
    {
        $draft = $this->aged($this->trx(), 90);

        Artisan::call('payments:expire-unpaid', ['--dry-run' => true]);

        $this->assertSame(VipTransaction::STATUS_UNPAID, $draft->fresh()->status);
    }

    public function test_manual_transfer_expiry_still_closes_overdue_but_not_awaiting_verification(): void
    {
        $overdue  = $this->trx(['payment_group' => 'manual_transfer', 'payment_expired_at' => now()->subHour()]);
        $awaiting = $this->trx(['payment_group' => 'manual_transfer', 'payment_expired_at' => now()->subHour(), 'payment_status' => VipTransaction::PAY_AWAITING_VERIFICATION]);
        $future   = $this->trx(['payment_group' => 'manual_transfer', 'payment_expired_at' => now()->addHour()]);

        Artisan::call('payments:expire-unpaid');

        $this->assertSame(VipTransaction::PAY_EXPIRED, $overdue->fresh()->payment_status);
        $this->assertSame(VipTransaction::PAY_AWAITING_VERIFICATION, $awaiting->fresh()->payment_status);
        $this->assertSame(VipTransaction::PAY_UNPAID, $future->fresh()->payment_status);
    }

    // ------------------------------------------------------------ digiflazz:reconcile

    public function test_digiflazz_reconcile_is_inert_while_fulfillment_is_locked(): void
    {
        Http::fake();
        $t = $this->trx(['payment_status' => VipTransaction::PAY_PAID, 'status' => VipTransaction::STATUS_PENDING, 'created_at' => now()->subHour()]);

        Artisan::call('digiflazz:reconcile');

        Http::assertNothingSent();
        $this->assertNull($t->fresh()->trx_id);
    }

    public function test_scheduler_registers_digiflazz_reconcile_only_when_fulfillment_is_open(): void
    {
        Artisan::call('schedule:list');
        $out = Artisan::output();

        // Pembayaran FAVOR manual: Tripay hanya dijadwalkan bila kredensialnya ada.
        $hasTripay = filled(config('tripay.api_key')) && filled(config('tripay.private_key')) && filled(config('tripay.merchant_code'));
        $hasTripay
            ? $this->assertStringContainsString('tripay:reconcile', $out)
            : $this->assertStringNotContainsString('tripay:reconcile', $out);
        $this->assertStringContainsString('payments:expire-unpaid', $out);
        $this->assertStringContainsString('ops:watchdog', $out);
        $this->assertStringNotContainsString('queue:work', $out);
        $this->assertStringNotContainsString('digiflazz:reconcile', $out);
        $this->assertStringNotContainsString('vipayment:', $out);
    }

    public function test_queue_worker_looping_records_heartbeat_for_watchdog(): void
    {
        $this->assertNull(\App\Support\Heartbeat::last(\App\Support\Heartbeat::QUEUE_WORKER));

        event(new \Illuminate\Queue\Events\Looping('database', 'default'));

        $this->assertNotNull(\App\Support\Heartbeat::last(\App\Support\Heartbeat::QUEUE_WORKER));
    }

    public function test_paid_but_unfulfilled_order_is_recovered_once_when_fulfillment_is_open(): void
    {
        config(['digiflazz.fulfillment_enabled' => true]);
        $service = $this->service();
        $t = $this->trx([
            'vip_service_id' => $service->id,
            'payment_status' => VipTransaction::PAY_PAID,
            'status'         => VipTransaction::STATUS_PENDING,
        ]);
        $this->aged($t, 30);

        Http::fake(['*' => fn ($request) => Http::response(['data' => [
            'ref_id' => $request['ref_id'], 'customer_no' => $request['customer_no'], 'buyer_sku_code' => $request['buyer_sku_code'],
            'message' => 'Transaksi Sukses', 'status' => 'Sukses', 'rc' => '00', 'sn' => 'SN-1', 'price' => 18000, 'buyer_last_saldo' => 1,
        ]])]);

        Artisan::call('digiflazz:reconcile', ['--only' => 'paid']);
        Artisan::call('digiflazz:reconcile', ['--only' => 'paid']);
        Artisan::call('digiflazz:reconcile', ['--only' => 'paid']);

        Http::assertSentCount(1);
        $fresh = $t->fresh();
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $fresh->status);
        $this->assertNotNull($fresh->trx_id);
    }

    public function test_reconcile_does_not_resend_a_rejected_order(): void
    {
        config(['digiflazz.fulfillment_enabled' => true]);
        $service = $this->service();
        $t = $this->trx([
            'vip_service_id' => $service->id,
            'payment_status' => VipTransaction::PAY_PAID,
            'status'         => VipTransaction::STATUS_PENDING,
            'meta'           => ['provider_dispatch' => ['state' => VipTransaction::DISPATCH_REJECTED, 'at' => now()->toIso8601String()]],
        ]);
        $this->aged($t, 30);
        Http::fake();

        Artisan::call('digiflazz:reconcile', ['--only' => 'paid']);

        Http::assertNothingSent();
    }

    // ------------------------------------------------------------ tripay:reconcile

    public function test_tripay_reconcile_fails_safe_without_credentials(): void
    {
        config(['tripay.api_key' => '', 'tripay.private_key' => '', 'tripay.merchant_code' => '']);
        Http::fake();

        $this->assertSame(1, Artisan::call('tripay:reconcile'));
        Http::assertNothingSent();
    }

    public function test_tripay_reconcile_recovers_a_lost_paid_callback_and_is_idempotent(): void
    {
        config(['tripay.api_key' => 'k', 'tripay.private_key' => 's', 'tripay.merchant_code' => 'M1']);

        $t = $this->trx([
            'payment_gateway'   => VipTransaction::GATEWAY_TRIPAY,
            'payment_group'     => 'virtual_account',
            'payment_reference' => 'ALG-SR-REC-1',
            'payment_amount'    => 19800,
            'meta'              => ['tripay_reference' => 'T-REC-1'],
        ]);

        Http::fake(['*transaction/detail*' => Http::response(['success' => true, 'data' => [
            'reference' => 'T-REC-1', 'merchant_ref' => 'ALG-SR-REC-1', 'status' => 'PAID', 'amount' => 19800, 'paid_at' => 1780000000,
        ]])]);

        Artisan::call('tripay:reconcile');
        $first = $t->fresh();
        $this->assertSame(VipTransaction::PAY_PAID, $first->payment_status);
        $paidAt = $first->paid_at;
        $this->assertNotNull($paidAt);

        // Putaran berikutnya (transaksi sudah lunas tidak lagi diambil) tidak mengubah apa pun.
        Artisan::call('tripay:reconcile');
        Artisan::call('tripay:reconcile', ['--reference' => $t->reference]);

        $again = $t->fresh();
        $this->assertSame(VipTransaction::PAY_PAID, $again->payment_status);
        $this->assertEquals($paidAt, $again->paid_at);
        $this->assertNull($again->trx_id);   // fulfillment terkunci: tidak ada order ke provider
    }

    public function test_tripay_reconcile_ignores_amount_mismatch(): void
    {
        config(['tripay.api_key' => 'k', 'tripay.private_key' => 's', 'tripay.merchant_code' => 'M1']);

        $t = $this->trx([
            'payment_gateway' => VipTransaction::GATEWAY_TRIPAY, 'payment_group' => 'virtual_account',
            'payment_reference' => 'ALG-SR-MM-1', 'payment_amount' => 19800, 'meta' => ['tripay_reference' => 'T-MM-1'],
        ]);

        Http::fake(['*transaction/detail*' => Http::response(['success' => true, 'data' => [
            'reference' => 'T-MM-1', 'merchant_ref' => 'ALG-SR-MM-1', 'status' => 'PAID', 'amount' => 100,
        ]])]);

        Artisan::call('tripay:reconcile');

        $this->assertSame(VipTransaction::PAY_UNPAID, $t->fresh()->payment_status);
    }

    // ------------------------------------------------------------ watchdog & queue

    public function test_watchdog_alerts_on_failed_jobs_once_and_not_in_dry_run(): void
    {
        Mail::fake();
        config([
            'mail-notifications.admin_email' => 'ops@example.test',
            'mail-notifications.ops_alerts_enabled' => true,
        ]);

        $this->insertFailedJob(now()->subHour());

        Artisan::call('ops:watchdog', ['--dry-run' => true]);
        $this->assertStringContainsString('job antrean gagal', Artisan::output());
        Mail::assertNothingSent();

        Artisan::call('ops:watchdog');
        Artisan::call('ops:watchdog');   // peringatan identik dibatasi per jendela
        Mail::assertSent(OpsAlertMail::class, 1);
    }

    public function test_watchdog_ignores_old_failed_jobs(): void
    {
        Mail::fake();
        config(['mail-notifications.admin_email' => 'ops@example.test']);
        $this->insertFailedJob(now()->subDays(3));

        Artisan::call('ops:watchdog', ['--dry-run' => true]);

        $this->assertStringNotContainsString('job antrean gagal', Artisan::output());
    }

    public function test_watchdog_does_not_flag_tripay_heartbeat_without_gateway_credentials(): void
    {
        Mail::fake();
        config(['tripay.api_key' => null, 'tripay.private_key' => null, 'tripay.merchant_code' => null]);
        Cache::put('ops:watchdog:since', now()->subDays(2)->timestamp);

        Artisan::call('ops:watchdog', ['--dry-run' => true]);

        $this->assertStringNotContainsString('tripay-reconcile', Artisan::output());
    }

    public function test_watchdog_reminds_about_old_transfer_proofs_without_approving_them(): void
    {
        Mail::fake();
        config(['mail-notifications.admin_email' => 'ops@example.test']);
        $old   = $this->trx(['payment_group' => 'manual_transfer', 'payment_status' => VipTransaction::PAY_AWAITING_VERIFICATION]);
        $fresh = $this->trx(['payment_group' => 'manual_transfer', 'payment_status' => VipTransaction::PAY_AWAITING_VERIFICATION]);
        DB::table('vip_transactions')->where('id', $old->id)->update(['updated_at' => now()->subHours(20)]);

        Artisan::call('ops:watchdog', ['--dry-run' => true]);
        $out = Artisan::output();

        $this->assertStringContainsString($old->reference, $out);
        $this->assertStringNotContainsString($fresh->reference, $out);
        $this->assertSame(VipTransaction::PAY_AWAITING_VERIFICATION, $old->fresh()->payment_status);
        $this->assertSame(VipTransaction::STATUS_UNPAID, $old->fresh()->status);
    }

    public function test_reconcile_never_sends_unverified_transfer_even_when_fulfillment_is_open(): void
    {
        config(['digiflazz.fulfillment_enabled' => true]);
        Http::fake();
        $t = $this->aged($this->trx(['payment_group' => 'manual_transfer', 'payment_status' => VipTransaction::PAY_AWAITING_VERIFICATION]), 120);

        Artisan::call('digiflazz:reconcile');

        Http::assertNothingSent();
        $this->assertNull($t->fresh()->trx_id);
    }

    public function test_queue_retry_after_exceeds_longest_job_timeout(): void
    {
        $timeout = (new \ReflectionClass(OptimizeImageJob::class))->getProperty('timeout')->getDefaultValue();

        $this->assertGreaterThan($timeout, (int) config('queue.connections.database.retry_after'));
    }

    private function insertFailedJob($failedAt): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => (string) \Illuminate\Support\Str::uuid(), 'connection' => 'database', 'queue' => 'default',
            'payload' => '{}', 'exception' => 'boom', 'failed_at' => $failedAt,
        ]);
    }
}
