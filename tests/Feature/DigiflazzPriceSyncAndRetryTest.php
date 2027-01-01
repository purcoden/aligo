<?php

namespace Tests\Feature;

use App\Models\CatalogSyncRun;
use App\Models\ServicePriceHistory;
use App\Models\VipService;
use App\Services\Digiflazz\DigiflazzCatalogSync;
use App\Services\Digiflazz\DigiflazzSyncRunner;
use App\Support\ProgressivePricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DigiflazzPriceSyncAndRetryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'digiflazz.auto_activate_new_skus' => true,
            'digiflazz.mode' => 'development',
            'digiflazz.credentials.development.username' => 'userdev',
            'digiflazz.credentials.development.api_key' => 'dev-key',
            'digiflazz.pricelist_cache_seconds' => 300,
        ]);
        Cache::store('file')->flush();
        Cache::flush();
    }

    private function row(string $sku, int $price, array $over = []): array
    {
        return $over + [
            'product_name' => "Produk {$sku}",
            'category' => 'Games',
            'brand' => 'MOBILE LEGENDS',
            'type' => 'Umum',
            'seller_name' => 'Seller Uji',
            'price' => $price,
            'buyer_sku_code' => $sku,
            'buyer_product_status' => true,
            'seller_product_status' => true,
            'unlimited_stock' => true,
            'stock' => 0,
            'multi' => true,
            'start_cut_off' => '00:00',
            'end_cut_off' => '00:00',
            'desc' => 'Deskripsi produk',
        ];
    }

    public function test_price_increase_and_decrease_both_recalculate_progressive_pricing_and_log_accurate_history(): void
    {
        $sync = app(DigiflazzCatalogSync::class);

        // Initial import: 3 tiers (small <=5k, global >25k, rounding-bucket test)
        $sync->apply($sync->plan([
            $this->row('ML5', 1500),
            $this->row('ML140', 40000),
            $this->row('ML344', 236977),
        ]));

        $ml5 = VipService::where('code', 'ML5')->firstOrFail();
        $ml140 = VipService::where('code', 'ML140')->firstOrFail();
        $ml344 = VipService::where('code', 'ML344')->firstOrFail();

        $this->assertSame(ProgressivePricing::calculateSellPrice(1500, 'mobile-legends'), $ml5->sell_price);
        $this->assertSame(ProgressivePricing::calculateSellPrice(40000, 'mobile-legends'), $ml140->sell_price);
        $this->assertSame(ProgressivePricing::calculateSellPrice(236977, 'mobile-legends'), $ml344->sell_price);

        // 1. Simulasi MODAL NAIK pada ML5 (1500 -> 1635) dan ML140 (40000 -> 42500)
        $oldMl5Sell = $ml5->sell_price;
        $oldMl140Sell = $ml140->sell_price;

        $upStats = $sync->apply($sync->plan([
            $this->row('ML5', 1635),
            $this->row('ML140', 42500),
            $this->row('ML344', 236977), // tetap
        ]));

        $ml5->refresh();
        $ml140->refresh();
        $ml344->refresh();

        $this->assertSame(2, $upStats['price_up']);
        $this->assertSame(0, $upStats['price_down']);
        $this->assertSame(2, $upStats['sell_changed']);
        $this->assertSame(ProgressivePricing::calculateSellPrice(1635, 'mobile-legends'), $ml5->sell_price);
        $this->assertSame(ProgressivePricing::calculateSellPrice(42500, 'mobile-legends'), $ml140->sell_price);
        $this->assertGreaterThan($oldMl5Sell, $ml5->sell_price);
        $this->assertGreaterThan($oldMl140Sell, $ml140->sell_price);
        $this->assertSame('flat', $ml5->margin_type);

        // Pastikan ServicePriceHistory mencatat old_sell dan new_sell non-zero yang tepat
        $hUp = ServicePriceHistory::where('vip_service_id', $ml5->id)->orderByDesc('id')->firstOrFail();
        $this->assertSame(1500, $hUp->old_cost);
        $this->assertSame(1635, $hUp->new_cost);
        $this->assertSame($oldMl5Sell, $hUp->old_sell);
        $this->assertSame($ml5->sell_price, $hUp->new_sell);

        // 2. Simulasi MODAL TURUN: ML140 turun signifikan (42500 -> 38000), ML344 turun kecil dalam 1 bucket (236977 -> 236976)
        $beforeDownSell140 = $ml140->sell_price;
        $beforeDownSell344 = $ml344->sell_price;

        $downStats = $sync->apply($sync->plan([
            $this->row('ML5', 1635),     // tetap
            $this->row('ML140', 38000),  // turun besar -> jual ikut turun
            $this->row('ML344', 236976), // turun Rp1 -> masih satu bucket pembulatan Rp500 (241.000)
        ]));

        $ml140->refresh();
        $ml344->refresh();

        $this->assertSame(0, $downStats['price_up']);
        $this->assertSame(2, $downStats['price_down']);
        $this->assertSame(1, $downStats['sell_changed']);
        $this->assertSame(1, $downStats['sell_unchanged_rounding']);
        $this->assertSame(ProgressivePricing::calculateSellPrice(38000, 'mobile-legends'), $ml140->sell_price);
        $this->assertLessThan($beforeDownSell140, $ml140->sell_price);
        $this->assertSame(ProgressivePricing::calculateSellPrice(236976, 'mobile-legends'), $ml344->sell_price);
        $this->assertSame($beforeDownSell344, $ml344->sell_price);
        $this->assertGreaterThanOrEqual(50, $ml140->sell_price - $ml140->price_basic);

        // 3. Idempotency: jalankan ulang dengan harga sama -> 0 updated, 0 history baru
        $histCountBefore = ServicePriceHistory::count();
        $idemStats = $sync->apply($sync->plan([
            $this->row('ML5', 1635),
            $this->row('ML140', 38000),
            $this->row('ML344', 236976),
        ]));
        $this->assertSame(0, $idemStats['updated']);
        $this->assertSame(0, $idemStats['price_history']);
        $this->assertSame($histCountBefore, ServicePriceHistory::count());
    }

    public function test_rc83_rate_limit_schedules_retry_and_if_retry_due_recovers_safely(): void
    {
        $runner = app(DigiflazzSyncRunner::class);

        // 1. Simulasi Digiflazz mengembalikan RC 83 pada panggilan pertama, lalu normal pada panggilan kedua
        Http::fake([
            'https://api.digiflazz.com/v1/price-list' => Http::sequence()
                ->push(['data' => ['rc' => '83', 'message' => 'Limitasi pengecekan pricelist']], 200)
                ->push(['data' => [$this->row('ML5', 1620)]], 200),
        ]);

        $failedRun = $runner->run(false, null, 'cli', false);
        $this->assertSame('failed', $failedRun->status);

        $pending = $runner->pendingRetry();
        $this->assertNotNull($pending);
        $this->assertSame(1, $pending['attempts']);
        $this->assertSame('rc_83', $pending['reason']);
        $this->assertGreaterThan(time() + 250, $pending['retry_after']);

        // 2. Sebelum waktu retry_after tiba -> runIfRetryDue() tidak menembak API
        $this->assertNull($runner->runIfRetryDue());

        // 3. Simulasikan waktu cooldown sudah lewat & API Digiflazz kembali normal
        Cache::store('file')->put(DigiflazzSyncRunner::RETRY_CACHE_KEY, [
            'attempts' => 1,
            'retry_after' => time() - 5,
            'reason' => 'rc_83',
            'scheduled_at' => time() - 320,
        ], 3600);
        Cache::store('file')->forget('digiflazz:pricelist:failed:development');

        $exit = Artisan::call('digiflazz:sync-catalog', ['--apply' => true, '--if-retry-due' => true]);
        $this->assertSame(0, $exit);
        $this->assertNull($runner->pendingRetry());

        $lastRun = CatalogSyncRun::orderByDesc('id')->firstOrFail();
        $this->assertSame('success', $lastRun->status);
        $this->assertSame('cli_retry', $lastRun->trigger);
        $this->assertSame(ProgressivePricing::calculateSellPrice(1620, 'mobile-legends'), VipService::where('code', 'ML5')->value('sell_price'));
    }

    public function test_mutex_overlap_schedules_retry_without_duplicate_writes(): void
    {
        $runner = app(DigiflazzSyncRunner::class);

        $lock = Cache::lock('digiflazz-catalog-sync', 60);
        $this->assertTrue($lock->get());

        try {
            $skipped = $runner->run(false, null, 'cli', false);
            $this->assertSame('skipped', $skipped->status);

            $pending = $runner->pendingRetry();
            $this->assertNotNull($pending);
            $this->assertSame('mutex_overlap', $pending['reason']);
            $this->assertSame(1, $pending['attempts']);
        } finally {
            $lock->release();
        }
    }
}
