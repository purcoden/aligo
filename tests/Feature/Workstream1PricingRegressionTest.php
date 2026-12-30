<?php

namespace Tests\Feature;

use App\Http\Controllers\Store\StorefrontController;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Services\Digiflazz\DigiflazzCatalogSync;
use App\Services\Digiflazz\DigiflazzClient;
use App\Support\InternationalCurrency;
use App\Support\ProgressivePricing;
use App\Support\PromotionalDiscountDisplay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Workstream1PricingRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function makeDigiflazzRow(string $sku, string $brand, string $name, int $price, string $type = 'Umum', bool $available = true): array
    {
        return [
            'product_name'          => $name,
            'category'              => 'Games',
            'brand'                 => $brand,
            'type'                  => $type,
            'seller_name'           => 'Seller Resmi',
            'price'                 => $price,
            'buyer_sku_code'        => $sku,
            'buyer_product_status'  => $available,
            'seller_product_status' => $available,
            'unlimited_stock'       => true,
            'stock'                 => 0,
            'multi'                 => true,
            'start_cut_off'         => '23:55',
            'end_cut_off'           => '00:05',
            'desc'                  => 'Top up resmi',
        ];
    }

    public function test_plan_and_apply_match_exactly_for_id_and_intl_on_cost_increase_and_decrease(): void
    {
        $catId = ServiceCategory::create([
            'kind'      => VipService::KIND_GAME,
            'name'      => 'Mobile Legends',
            'label'     => 'Mobile Legends',
            'slug'      => 'mobile-legends',
            'is_active' => true,
        ]);

        // 1. SKU Indonesia dengan margin manual lama (harus otomatis dinormalkan ke AUTO ProgressivePricing)
        $svcId = VipService::create([
            'provider'            => VipService::PROVIDER_DIGIFLAZZ,
            'kind'                => VipService::KIND_GAME,
            'country_scope'       => VipService::SCOPE_ID,
            'service_category_id' => $catId->id,
            'code'                => 'mlbb-id-86',
            'category'            => 'MOBILE LEGENDS',
            'provider_category'   => 'Games',
            'provider_type'       => 'Umum',
            'name'                => '86 Diamonds',
            'price_basic'         => 20000,
            'price_premium'       => 20000,
            'price_special'       => 20000,
            'status'              => 'available',
            'unlimited_stock'     => true,
            'buyer_product_status'=> true,
            'seller_product_status'=> true,
            'is_active'           => true,
            'margin_type'         => 'percent',
            'margin_value'        => 10,
        ]);

        // 2. SKU Internasional (Malaysia)
        $svcIntl = VipService::create([
            'provider'            => VipService::PROVIDER_DIGIFLAZZ,
            'kind'                => VipService::KIND_GAME,
            'country_scope'       => VipService::SCOPE_INTL,
            'service_category_id' => null,
            'code'                => 'mlbb-my-86',
            'category'            => 'Mobile Legends (Malaysia)',
            'provider_category'   => 'Games',
            'provider_type'       => 'Malaysia',
            'name'                => '86 Diamonds MY',
            'price_basic'         => 22000,
            'price_premium'       => 22000,
            'price_special'       => 22000,
            'status'              => 'available',
            'unlimited_stock'     => true,
            'buyer_product_status'=> true,
            'seller_product_status'=> true,
            'is_active'           => true,
            'margin_type'         => 'flat',
            'margin_value'        => 800,
        ]);

        // Pastikan saving hook langsung memakai ProgressivePricing
        $this->assertSame('flat', $svcId->fresh()->margin_type);
        $this->assertSame(ProgressivePricing::calculateSellPrice(20000, 'mobile-legends'), $svcId->fresh()->sell_price);
        $this->assertSame(ProgressivePricing::calculateSellPrice(22000, 'mobile-legends-malaysia'), $svcIntl->fresh()->sell_price);

        $sync = new DigiflazzCatalogSync($this->createMock(DigiflazzClient::class));

        // Simulasi modal NAIK (ID: 20000 -> 26000, INTL: 22000 -> 30000)
        $rowsUp = [
            $this->makeDigiflazzRow('mlbb-id-86', 'MOBILE LEGENDS', '86 Diamonds', 26000, 'Umum'),
            $this->makeDigiflazzRow('mlbb-my-86', 'MOBILE LEGENDS', '86 Diamonds MY', 30000, 'Malaysia'),
        ];

        $planUp = $sync->plan($rowsUp);
        $statsUp = $sync->apply($planUp);

        $this->assertSame($planUp['update'], $statsUp['updated']);
        $this->assertSame(2, $statsUp['updated']);

        $svcId->refresh();
        $svcIntl->refresh();
        $this->assertSame(ProgressivePricing::calculateSellPrice(26000, 'mobile-legends'), $svcId->sell_price);
        $this->assertSame(ProgressivePricing::calculateSellPrice(30000, 'mobile-legends-malaysia'), $svcIntl->sell_price);
        $this->assertGreaterThan(26000, $svcId->sell_price);
        $this->assertGreaterThan(30000, $svcIntl->sell_price);
        // Isolasi kategori INTL tidak tertimpa brand mentah
        $this->assertSame('Mobile Legends (Malaysia)', $svcIntl->category);
        $this->assertNull($svcIntl->service_category_id);

        // Harga coret & diskon TETAP tampil dan valid setelah modal naik!
        $promoUp = PromotionalDiscountDisplay::forService($svcId);
        $this->assertNotNull($promoUp);
        $this->assertGreaterThan($svcId->sell_price, $promoUp['referencePrice']);
        $this->assertGreaterThanOrEqual(1, $promoUp['percent']);

        // Simulasi modal TURUN (ID: 26000 -> 18500, INTL: 30000 -> 19500)
        $rowsDown = [
            $this->makeDigiflazzRow('mlbb-id-86', 'MOBILE LEGENDS', '86 Diamonds', 18500, 'Umum'),
            $this->makeDigiflazzRow('mlbb-my-86', 'MOBILE LEGENDS', '86 Diamonds MY', 19500, 'Malaysia'),
        ];

        $planDown = $sync->plan($rowsDown);
        $statsDown = $sync->apply($planDown);

        $this->assertSame($planDown['update'], $statsDown['updated']);
        $this->assertSame(ProgressivePricing::calculateSellPrice(18500, 'mobile-legends'), $svcId->fresh()->sell_price);
        $this->assertSame(ProgressivePricing::calculateSellPrice(19500, 'mobile-legends-malaysia'), $svcIntl->fresh()->sell_price);
    }

    public function test_unchanged_skus_do_not_trigger_db_updates_or_cache_invalidation(): void
    {
        $sync = new DigiflazzCatalogSync($this->createMock(DigiflazzClient::class));
        $rows = [
            $this->makeDigiflazzRow('sku-stable-1', 'MOBILE LEGENDS', '50 Diamonds', 14000, 'Umum'),
        ];

        // First sync creates
        $sync->apply($sync->plan($rows));

        // Seed search index cache sentinel
        $cacheKey = 'storefront.search_index.v1';
        Cache::put($cacheKey, ['sentinel' => true], 600);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $plan2 = $sync->plan($rows);
        $stats2 = $sync->apply($plan2);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame(0, $plan2['update']);
        $this->assertSame(0, $stats2['updated']);
        $this->assertSame(0, $stats2['created']);
        $this->assertSame(0, $stats2['price_history']);

        $vipServiceUpdates = array_filter($queries, static function (array $q): bool {
            $sql = strtolower((string) ($q['query'] ?? ''));

            return str_starts_with($sql, 'update') && str_contains($sql, 'vip_services');
        });

        $this->assertCount(0, $vipServiceUpdates, 'Unchanged SKUs must not execute UPDATE on vip_services.');
        $this->assertTrue(Cache::has($cacheKey), 'Storefront search cache must not be invalidated when nothing changed.');
    }

    public function test_promo_is_hidden_for_out_of_stock_products(): void
    {
        $svc = VipService::create([
            'provider'              => VipService::PROVIDER_DIGIFLAZZ,
            'kind'                  => VipService::KIND_GAME,
            'country_scope'         => VipService::SCOPE_ID,
            'code'                  => 'sku-oos-1',
            'category'              => 'FREE FIRE',
            'name'                  => '70 Diamonds',
            'price_basic'           => 9000,
            'price_premium'         => 9000,
            'price_special'         => 9000,
            'status'                => 'empty',
            'unlimited_stock'       => false,
            'stock'                 => 0,
            'buyer_product_status'  => true,
            'seller_product_status' => false,
            'is_active'             => true,
            'margin_type'           => 'flat',
            'margin_value'          => 200,
        ]);

        $this->assertNull(PromotionalDiscountDisplay::forService($svc));
        $this->assertNotNull(PromotionalDiscountDisplay::forService($svc, allowOutOfStock: true));
    }

    public function test_fx_order_summary_arithmetic_is_exact_across_all_five_currencies_and_idr(): void
    {
        $countries = [null, 'MY', 'TH', 'SG', 'JP', 'KR'];

        foreach ($countries as $country) {
            $idrSell = 26800;
            $idrRef = 29500;
            $idrFee = 750;
            $idrTotal = $idrSell + $idrFee;

            $brk = InternationalCurrency::buildBreakdown(
                $idrRef,
                $idrSell,
                $idrFee,
                $idrTotal,
                null,
                $country
            );

            $dec = $country === null ? 0 : (int) (InternationalCurrency::forCountry($country)['decimals'] ?? 2);
            $eps = 1 / (10 ** ($dec + 2));

            $this->assertEqualsWithDelta(
                $brk['subtotal'],
                round($brk['ref'] - $brk['discount'], $dec),
                $eps,
                "ref - discount must equal subtotal for country=" . ($country ?? 'ID')
            );

            $this->assertEqualsWithDelta(
                $brk['total'],
                round($brk['subtotal'] + $brk['fee'], $dec),
                $eps,
                "subtotal + fee must equal total for country=" . ($country ?? 'ID')
            );
        }
    }
}
