<?php

namespace Tests\Feature\Payment;

use App\Console\Commands\TripayReconcileCommand;
use App\Http\Controllers\VipTransactionController;
use App\Models\TripayCallback;
use App\Models\VipTransaction;
use App\Services\Payment\PaymentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * tripay:reconcile (cadangan callback): tanpa log baru bila status tidak
 * berubah, jeda per umur tagihan, dan budget waktu.
 */
class TripayReconcileTest extends TestCase
{
    use BuildsPaymentFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();
    }

    private function unpaid(string $suffix, int $ageSeconds = 60): VipTransaction
    {
        $t = $this->paidTransaction([
            'status'            => VipTransaction::STATUS_UNPAID,
            'payment_status'    => VipTransaction::PAY_UNPAID,
            'payment_reference' => "ALG-PAY-{$suffix}",
            'payment_amount'    => 11000,
            'paid_at'           => null,
            'meta'              => ['tripay_reference' => "T-{$suffix}"],
        ]);

        DB::table('vip_transactions')->where('id', $t->id)->update(['created_at' => now()->subSeconds($ageSeconds)]);

        return $t->refresh();
    }

    /** @param array<string, mixed> $override */
    private function detail(string $suffix, array $override = []): array
    {
        return array_merge([
            'reference' => "T-{$suffix}", 'merchant_ref' => "ALG-PAY-{$suffix}", 'amount' => 11000,
            'status' => 'UNPAID', 'payment_method_code' => 'BRIVA', 'paid_at' => time(),
        ], $override);
    }

    private function tripayCalls(): int
    {
        return Http::recorded()->filter(fn($pair) => str_contains($pair[0]->url(), 'tripay.co.id'))->count();
    }

    // Tanpa log baru bila tidak ada perubahan ---------------------------------------

    public function test_reconcile_writes_no_callback_row_while_the_invoice_is_still_unpaid(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail('1'));
        $t = $this->unpaid('1');

        for ($i = 0; $i < 3; $i++) {
            $this->assertNull(app(PaymentService::class)->syncFromGateway($t->refresh()));
        }

        $this->assertSame(0, TripayCallback::count());
        $this->assertSame(VipTransaction::PAY_UNPAID, $t->refresh()->payment_status);
        $this->assertSame(0, $this->orderCalls);
    }

    public function test_reconcile_still_records_an_audit_row_when_the_status_changes(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail('2', ['status' => 'PAID']));
        $t = $this->unpaid('2');

        $log = app(PaymentService::class)->syncFromGateway($t);

        $this->assertNotNull($log);
        $this->assertTrue($log->applied);
        $this->assertSame(1, TripayCallback::where('event', 'reconcile')->count());
        $this->assertSame(VipTransaction::PAY_PAID, $t->refresh()->payment_status);
        $this->assertNotNull($t->trx_id, 'Reconcile (CLI) meneruskan pesanan secara sinkron.');
        $this->assertSame(1, $this->orderCalls);
    }

    public function test_reconcile_records_expired_and_cancels_the_order(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail('3', ['status' => 'EXPIRED']));
        $t = $this->unpaid('3');

        app(PaymentService::class)->syncFromGateway($t);

        $this->assertSame(1, TripayCallback::count());
        $this->assertSame(VipTransaction::PAY_EXPIRED, $t->refresh()->payment_status);
        $this->assertSame(VipTransaction::STATUS_CANCELED, $t->status);
        $this->assertSame(0, $this->orderCalls);
    }

    public function test_repeat_reconcile_after_settlement_adds_no_rows_and_no_second_order(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail('4', ['status' => 'PAID']));
        $t = $this->unpaid('4');
        $payments = app(PaymentService::class);

        $payments->syncFromGateway($t);
        $rows = TripayCallback::count();

        $this->assertNull($payments->syncFromGateway($t->refresh()));
        $this->assertSame($rows, TripayCallback::count());
        $this->assertSame(1, $this->orderCalls);
    }

    public function test_paid_without_provider_order_is_still_processed_so_the_order_can_recover(): void
    {
        // Lunas tercatat tetapi pengiriman ke provider dulu gagal (trx_id kosong):
        // reconcile TIDAK boleh menganggapnya "tidak berubah" dan membuang kesempatan pulih.
        $this->fakeProvider('accept', 'success', $this->detail('5', ['status' => 'PAID']));
        $t = $this->unpaid('5');
        $t->update(['payment_status' => VipTransaction::PAY_PAID, 'status' => VipTransaction::STATUS_PENDING, 'paid_at' => now()->subMinutes(5)]);

        $log = app(PaymentService::class)->syncFromGateway($t->refresh());

        $this->assertNotNull($log);
        $this->assertSame(1, $this->orderCalls);
        $this->assertNotNull($t->refresh()->trx_id);
    }

    public function test_admin_sync_button_reports_no_change_instead_of_a_missing_reference(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail('10'));
        $t = $this->unpaid('10');

        $response = app(VipTransactionController::class)->syncPayment($t, app(PaymentService::class));

        $this->assertSame(200, $response->status());
        $this->assertStringContainsString('belum ada perubahan', $response->getData(true)['message']);
        $this->assertSame(VipTransaction::PAY_UNPAID, $response->getData(true)['payment_status']);
        $this->assertSame(0, TripayCallback::count());

        $noRef = $this->unpaid('11');
        $noRef->update(['meta' => []]);

        $this->assertSame(422, app(VipTransactionController::class)->syncPayment($noRef->refresh(), app(PaymentService::class))->status());
    }

    // Jeda per umur ------------------------------------------------------------------

    public function test_gap_tiers_grow_with_invoice_age(): void
    {
        $this->assertSame(0, TripayReconcileCommand::minGapSeconds(0));
        $this->assertSame(0, TripayReconcileCommand::minGapSeconds(600));
        $this->assertSame(300, TripayReconcileCommand::minGapSeconds(1800));
        $this->assertSame(300, TripayReconcileCommand::minGapSeconds(7199));
        $this->assertSame(900, TripayReconcileCommand::minGapSeconds(7200));
        $this->assertSame(900, TripayReconcileCommand::minGapSeconds(40 * 3600));
    }

    public function test_young_invoices_are_checked_every_run(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail('6'));
        $this->unpaid('6', 120);

        $this->artisan('tripay:reconcile')->assertSuccessful();
        $this->artisan('tripay:reconcile')->assertSuccessful();
        $this->artisan('tripay:reconcile')->assertSuccessful();

        $this->assertSame(3, $this->tripayCalls());
    }

    public function test_older_invoices_are_checked_at_most_once_per_gap(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail('7'));
        $this->unpaid('7', 3600); // 1 jam: jeda minimal 5 menit

        $this->artisan('tripay:reconcile')->assertSuccessful();
        $this->artisan('tripay:reconcile')->assertSuccessful();
        $this->artisan('tripay:reconcile')->assertSuccessful();

        $this->assertSame(1, $this->tripayCalls(), 'Putaran berikutnya dilewati sampai jeda habis.');

        $this->travel(6)->minutes();
        $this->artisan('tripay:reconcile')->assertSuccessful();

        $this->assertSame(2, $this->tripayCalls());
    }

    public function test_explicit_reference_ignores_the_age_gap(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail('8'));
        $t = $this->unpaid('8', 3600);

        $this->artisan('tripay:reconcile', ['--reference' => $t->reference])->assertSuccessful();
        $this->artisan('tripay:reconcile', ['--reference' => $t->reference])->assertSuccessful();

        $this->assertSame(2, $this->tripayCalls());
    }

    public function test_reissued_invoice_on_an_old_transaction_counts_as_young(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail('9'));
        $t = $this->unpaid('9', 5 * 3600); // transaksi 5 jam lalu...
        $t->update(['payment_expired_at' => now()->addMinutes(55)]); // ...tapi tagihan baru terbit 5 menit lalu

        $this->artisan('tripay:reconcile')->assertSuccessful();
        $this->artisan('tripay:reconcile')->assertSuccessful();

        $this->assertSame(2, $this->tripayCalls());
    }

    // Budget --------------------------------------------------------------------------

    public function test_run_stops_at_the_time_budget(): void
    {
        $calls = 0;

        Http::fake(function ($request) use (&$calls) {
            $calls++;
            usleep(1_100_000);

            return Http::response(['success' => true, 'data' => ['status' => 'UNPAID']], 200);
        });

        $this->unpaid('B1');
        $this->unpaid('B2');
        $this->unpaid('B3');

        $this->artisan('tripay:reconcile', ['--budget' => 1])->assertSuccessful();

        $this->assertSame(1, $calls);
    }
}
