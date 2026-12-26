<?php

namespace Tests\Feature;

use App\Enums\FulfillmentResultType;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Services\Digiflazz\DigiflazzCatalogSync;
use App\Services\Digiflazz\DigiflazzClient;
use App\Services\Fulfillment\FulfillmentMapping;
use App\Support\GameRegionClassifier;
use App\Support\ProgressivePricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression test klasifikasi region per SKU (INDONESIA / GLOBAL / unverified)
 * untuk katalog GAME ALIGO. 100% mock/SQLite, tanpa transaksi Digiflazz nyata.
 */
class GameRegionGroupingTest extends TestCase
{
    use RefreshDatabase;

    public function test_region_classification_is_per_sku_and_excludes_unverified_skus(): void
    {
        $cat = ServiceCategory::create([
            'kind' => 'game', 'name' => 'MOBILE LEGENDS', 'label' => 'Mobile Legends',
            'slug' => 'mobile-legends', 'input_type' => 'game_id_zone', 'is_active' => true, 'sort_order' => 1,
        ]);

        $idSku = VipService::create([
            'kind' => 'game', 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $cat->id, 'code' => 'ml_id_1',
            'category' => 'MOBILE LEGENDS', 'provider_category' => 'Games',
            'name' => 'Mobile Legends 86 Diamonds', 'price_basic' => 20000,
            'margin_type' => 'flat', 'margin_value' => 500, 'sell_price' => 20500,
            'status' => 'available', 'is_active' => true,
            'meta' => ['region_group' => GameRegionClassifier::INDONESIA],
        ]);
        $glbSku = VipService::create([
            'kind' => 'game', 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $cat->id, 'code' => 'ml_glb_1',
            'category' => 'MOBILE LEGENDS', 'provider_category' => 'Games',
            'name' => 'Mobile Legends 3423 Diamonds', 'price_basic' => 823525,
            'margin_type' => 'flat', 'margin_value' => 10475, 'sell_price' => 834000,
            'status' => 'available', 'is_active' => true,
            'meta' => ['region_group' => GameRegionClassifier::GLOBAL],
        ]);
        $unverifiedSku = VipService::create([
            'kind' => 'game', 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $cat->id, 'code' => 'pre37441584',
            'category' => 'PUBG MOBILE', 'provider_category' => 'Games',
            'name' => 'PUBG Mobile 15 UC', 'price_basic' => 4865,
            'margin_type' => 'flat', 'margin_value' => 105, 'sell_price' => 4970,
            'status' => 'available', 'is_active' => true,
            'meta' => [],
        ]);

        $this->assertSame('indonesia', GameRegionClassifier::forService($idSku));
        $this->assertSame('global', GameRegionClassifier::forService($glbSku));
        $this->assertNull(GameRegionClassifier::forService($unverifiedSku));
        $this->assertFalse(GameRegionClassifier::isVerifiedForRegionGroup($unverifiedSku));

        // Fulfillment tetap STATUS_ONLY & harga sesuai ProgressivePricing
        $this->assertSame(FulfillmentResultType::STATUS_ONLY, app(FulfillmentMapping::class)->resolve($idSku)->type);
        $this->assertSame(ProgressivePricing::calculateSellPrice(20000, 'mobile-legends'), (int) $idSku->sell_price);
    }

    public function test_digiflazz_sync_preserves_per_sku_region_group_and_flat_progressive_pricing(): void
    {
        $cat = ServiceCategory::create([
            'kind' => 'game', 'name' => 'Racing Master', 'label' => 'Racing Master',
            'slug' => 'racing-master', 'input_type' => 'game_id', 'is_active' => true, 'sort_order' => 1,
        ]);

        $svc = VipService::create([
            'kind' => 'game', 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $cat->id, 'code' => 'rcm70',
            'category' => 'Racing Master', 'provider_category' => 'Games',
            'name' => 'Racing Master 70 Gems + Bonus', 'price_basic' => 12755,
            'margin_type' => 'flat', 'margin_value' => 445, 'sell_price' => 13200,
            'status' => 'available', 'is_active' => true,
            'meta' => ['region_group' => GameRegionClassifier::INDONESIA, 'provider_brand' => 'Racing Master'],
        ]);

        $sync = new DigiflazzCatalogSync(app(DigiflazzClient::class));
        $plan = $sync->plan([[
            'product_name'          => 'Racing Master 70 Gems + Bonus',
            'category'              => 'Games',
            'brand'                 => 'Racing Master',
            'type'                  => 'Umum',
            'seller_name'           => 'DA***',
            'price'                 => 15975,
            'buyer_sku_code'        => 'rcm70',
            'buyer_product_status'  => true,
            'seller_product_status' => true,
            'unlimited_stock'       => true,
            'stock'                 => 0,
            'multi'                 => true,
            'start_cut_off'         => '00:00',
            'end_cut_off'           => '00:00',
            'desc'                  => 'Game: Racing Master (SEA) | Format Transaksi, Contoh: User ID: 123456789',
        ]]);

        $sync->apply($plan);
        $fresh = $svc->fresh();

        $this->assertSame('indonesia', GameRegionClassifier::forService($fresh));
        $this->assertSame('flat', $fresh->margin_type);
        $this->assertSame(ProgressivePricing::calculateSellPrice(15975, 'racing-master'), (int) $fresh->sell_price);
    }

    public function test_excluded_sku_pre37441584_is_never_recreated_by_digiflazz_sync(): void
    {
        $sync = new DigiflazzCatalogSync(app(DigiflazzClient::class));
        $plan = $sync->plan([[
            'product_name'          => 'PUBG MOBILE 15 UC',
            'category'              => 'Games',
            'brand'                 => 'PUBG MOBILE',
            'type'                  => 'Umum',
            'seller_name'           => 'TM***',
            'price'                 => 4865,
            'buyer_sku_code'        => 'pre37441584',
            'buyer_product_status'  => true,
            'seller_product_status' => true,
            'unlimited_stock'       => true,
            'stock'                 => 0,
            'multi'                 => true,
            'start_cut_off'         => '00:00',
            'end_cut_off'           => '00:00',
            'desc'                  => 'PUBG Mobile 15 UC',
        ]]);

        $sync->apply($plan);
        $this->assertFalse(VipService::where('code', 'pre37441584')->exists());
    }
}
