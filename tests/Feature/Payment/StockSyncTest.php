<?php

namespace Tests\Feature\Payment;

use App\Models\VipService;
use App\Services\Vipayment\StockSync;
use RuntimeException;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\Concerns\BuildsStockFixtures;
use Tests\TestCase;

/**
 * Rotasi stok: urutan antrean tiga tier dan guard penolakan beruntun.
 */
class StockSyncTest extends TestCase
{
    use BuildsPaymentFixtures;
    use BuildsStockFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();
        $this->addStockSchema();
        VipService::query()->delete(); // buang layanan seed milik fixture pembayaran
    }

    public function test_rejection_streak_aborts_the_run_without_touching_any_row(): void
    {
        foreach (range(1, 15) as $i) {
            $this->stockService("REJ{$i}");
        }

        $this->fakeStock(default: 'reject');

        try {
            app(StockSync::class)->sync(60, 0);
            $this->fail('Seharusnya dibatalkan oleh guard penolakan beruntun.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('dibatalkan', $e->getMessage());
        }

        // Berhenti tepat di ambang, bukan menyapu seluruh antrean.
        $this->assertCount(12, $this->stockRequests);
        // Kesalahan konfigurasi tidak boleh terbaca sebagai "layanan tanpa stok".
        $this->assertSame(0, VipService::whereNotNull('stock_supported')->count());
        $this->assertSame(0, VipService::whereNotNull('stock_checked_at')->count());
    }

    public function test_rejections_mixed_with_a_success_do_not_abort_and_mark_unsupported(): void
    {
        foreach (range(1, 14) as $i) {
            $this->stockService("MIX{$i}");
        }

        $this->fakeStock(['MIX1' => ['stock' => 7]], 'reject');

        $result = app(StockSync::class)->sync(60, 0);

        $this->assertSame(14, $result['checked']);
        $this->assertSame(1, $result['supported']);
        $this->assertSame(13, $result['unsupported']);
        $this->assertSame(7, VipService::where('code', 'MIX1')->value('stock'));
        $this->assertFalse((bool) VipService::where('code', 'MIX2')->value('stock_supported'));
    }

    public function test_a_long_block_of_services_that_do_not_support_stock_does_not_stop_the_rotation(): void
    {
        // Kasus produksi: 12+ layanan pertama (urut id) dijawab "tidak support".
        $answers = [];
        foreach (range(1, 70) as $i) {
            $code = sprintf('SVC%02d', $i);
            $this->stockService($code);
            $answers[$code] = 'unsupported';
        }
        $answers['SVC63'] = ['stock' => 9];

        $this->fakeStock($answers);

        $first = app(StockSync::class)->sync(60, 0);

        $this->assertSame(60, $first['checked']);
        $this->assertSame(60, $first['unsupported']);
        // Jawaban spesifik-layanan dicatat: layanan itu keluar dari antrean penemuan.
        $this->assertSame(60, VipService::where('stock_supported', false)->whereNotNull('stock_checked_at')->count());

        // Putaran berikutnya melanjutkan ke kandidat berikutnya, bukan mengulang kepala antrean.
        $second = app(StockSync::class)->sync(60, 0);

        $this->assertSame(10, $second['checked']);
        $this->assertSame(1, $second['supported']);
        $this->assertSame(9, VipService::where('code', 'SVC63')->value('stock'));
        $this->assertSame(0, VipService::whereNull('stock_supported')->count());
    }

    public function test_unsupported_answers_do_not_mask_a_global_rejection(): void
    {
        foreach (range(1, 6) as $i) {
            $this->stockService(sprintf('A%02d', $i));
        }
        foreach (range(1, 15) as $i) {
            $this->stockService(sprintf('B%02d', $i));
        }

        $answers = [];
        foreach (range(1, 6) as $i) {
            $answers[sprintf('A%02d', $i)] = 'unsupported';
        }
        $this->fakeStock($answers, 'reject'); // sisanya: penolakan yang tidak dikenal (mis. IP/kunci)

        try {
            app(StockSync::class)->sync(60, 0);
            $this->fail('Penolakan tak dikenal beruntun tetap harus membatalkan jalan.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('dibatalkan', $e->getMessage());
        }

        // 6 "tidak support" + 12 penolakan tak dikenal; tidak ada baris yang berubah.
        $this->assertCount(18, $this->stockRequests);
        $this->assertSame(0, VipService::whereNotNull('stock_supported')->count());
        $this->assertSame(0, VipService::whereNotNull('stock_checked_at')->count());
    }
    public function test_queue_takes_supported_then_discovery_then_stale_unsupported(): void
    {
        $this->stockService('SUP_OLD', ['stock_supported' => true, 'stock' => 4, 'stock_checked_at' => now()->subHours(3)]);
        $this->stockService('SUP_NEW', ['stock_supported' => true, 'stock' => 4, 'stock_checked_at' => now()->subHour()]);
        $this->stockService('SUP_FRESH', ['stock_supported' => true, 'stock' => 4, 'stock_checked_at' => now()->subMinute()]);
        $this->stockService('DISCOVER');
        $this->stockService('UNSUP_STALE', ['stock_supported' => false, 'stock_checked_at' => now()->subDays(2)]);
        $this->stockService('UNSUP_FRESH', ['stock_supported' => false, 'stock_checked_at' => now()->subHour()]);
        $this->stockService('INACTIVE', ['is_active' => false]);
        $this->stockService('JOKI', ['meta' => ['joki' => true]]);
        $this->stockService('SOSMED', ['kind' => VipService::KIND_SOCIAL]);

        $this->fakeStock();

        app(StockSync::class)->sync(60, 0);

        // Yang belum jatuh tempo, nonaktif, joki, dan bukan game tidak ikut.
        $this->assertSame(['SUP_OLD', 'SUP_NEW', 'DISCOVER', 'UNSUP_STALE'], $this->stockRequests);
    }

    public function test_limit_is_spent_on_higher_tiers_first(): void
    {
        $this->stockService('DISCOVER');
        $this->stockService('SUP_A', ['stock_supported' => true, 'stock' => 4, 'stock_checked_at' => now()->subHours(2)]);
        $this->stockService('SUP_B', ['stock_supported' => true, 'stock' => 4, 'stock_checked_at' => now()->subHour()]);

        $this->fakeStock();

        app(StockSync::class)->sync(2, 0);

        $this->assertSame(['SUP_A', 'SUP_B'], $this->stockRequests);
    }

    public function test_zero_stock_marks_service_empty_and_network_failure_keeps_queue_position(): void
    {
        $this->stockService('ZERO', ['stock_supported' => true, 'stock' => 3, 'stock_checked_at' => now()->subHour()]);
        $this->stockService('DOWN', ['stock_supported' => true, 'stock' => 3, 'stock_checked_at' => now()->subHours(2)]);

        $this->fakeStock(['ZERO' => ['stock' => 0, 'status' => 'available'], 'DOWN' => 'down']);

        $result = app(StockSync::class)->sync(60, 0);

        $this->assertSame(1, $result['failed']);

        $zero = VipService::where('code', 'ZERO')->first();
        $this->assertSame(0, $zero->stock);
        $this->assertSame('empty', $zero->status);

        $down = VipService::where('code', 'DOWN')->first();
        $this->assertSame(3, $down->stock);
        $this->assertTrue($down->stock_checked_at->lt(now()->subHour()));
    }
}
