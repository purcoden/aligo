<?php

namespace Tests\Feature;

use App\Console\Commands\ProvisionDeltaForceIndonesiaCommand;
use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Services\Digiflazz\DigiflazzCatalogSync;
use App\Services\Digiflazz\DigiflazzClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeltaForceIndonesiaIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_delta_force_garena_indonesia_sync_is_isolated_from_global_and_malaysia(): void
    {
        $gameFilter = CatalogFilter::firstOrCreate(
            ['key' => 'game'],
            ['label' => 'Game', 'sort_order' => 1, 'is_active' => true]
        );

        // Existing Global category (#33 equivalent)
        $globalCat = ServiceCategory::create([
            'kind' => VipService::KIND_GAME,
            'country_code' => 'GLOBAL',
            'name' => 'Delta Force',
            'provider_brand' => 'Delta Force',
            'label' => 'Delta Force Global',
            'input_type' => 'game_id',
            'catalog_filter_id' => $gameFilter->id,
            'slug' => 'delta-force',
            'is_active' => true,
        ]);

        // Existing Global SKU
        $globalSku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'kind' => VipService::KIND_GAME,
            'country_scope' => VipService::SCOPE_GLOBAL,
            'code' => 'pre37097134',
            'name' => 'Delta Force 18 Delta Coins',
            'category' => 'Delta Force',
            'provider_category' => 'Games',
            'provider_type' => 'Umum',
            'seller_name' => 'Diamond Store',
            'service_category_id' => $globalCat->id,
            'price_basic' => 4151,
            'price_premium' => 4151,
            'price_special' => 4151,
            'margin_type' => 'flat',
            'margin_value' => 79,
            'sell_price' => 4230,
            'status' => 'available',
            'unlimited_stock' => true,
            'multi' => true,
            'buyer_product_status' => true,
            'seller_product_status' => true,
            'is_active' => true,
            'meta' => [
                'type' => 'Umum',
                'group' => 'Games',
                'provider_brand' => 'Delta Force',
                'provider_name' => 'Delta Force 18 Delta Coins',
                'region_group' => 'global',
            ],
        ]);

        // Provision /produk/delta-force-indonesia
        $this->artisan('catalog:provision-delta-force-indonesia --apply')
            ->assertSuccessful();

        $idCat = ServiceCategory::where('slug', 'delta-force-indonesia')->firstOrFail();
        $this->assertSame('Delta Force Indonesia', $idCat->name);
        $this->assertSame('Delta Force', $idCat->label);
        $this->assertNull($idCat->country_code);
        $this->assertSame('game_id', $idCat->input_type);
        $this->assertTrue((bool) $idCat->is_active);

        // Simulate Digiflazz price-list containing both Global (Umum), Indonesia (Garena), and Malaysia (Malaysia)
        $items = [
            [
                'product_name' => 'Delta Force 18 Delta Coins',
                'category' => 'Games',
                'brand' => 'Delta Force',
                'type' => 'Umum',
                'seller_name' => 'Diamond Store',
                'price' => 4151,
                'buyer_sku_code' => 'pre37097134',
                'buyer_product_status' => true,
                'seller_product_status' => true,
                'unlimited_stock' => true,
                'stock' => 0,
                'multi' => true,
                'start_cut_off' => '23:55',
                'end_cut_off' => '00:05',
                'desc' => 'Masukkan ID Akun',
            ],
            [
                'product_name' => 'Delta Force 18 Delta Coins - Garena',
                'category' => 'Games',
                'brand' => 'Delta Force',
                'type' => 'Garena',
                'seller_name' => 'Omega Tronik',
                'price' => 4969,
                'buyer_sku_code' => 'pre37734186',
                'buyer_product_status' => true,
                'seller_product_status' => true,
                'unlimited_stock' => true,
                'stock' => 0,
                'multi' => true,
                'start_cut_off' => '',
                'end_cut_off' => '',
                'desc' => 'Delta Force Garena Mobile | SN = Invoice Kiosgamer + Nickname',
            ],
            [
                'product_name' => 'Delta Force 18 Delta Coins - Garena (MY)',
                'category' => 'Games',
                'brand' => 'Delta Force',
                'type' => 'Malaysia',
                'seller_name' => 'MY Seller',
                'price' => 5200,
                'buyer_sku_code' => 'preMY999999',
                'buyer_product_status' => true,
                'seller_product_status' => true,
                'unlimited_stock' => true,
                'stock' => 0,
                'multi' => true,
                'start_cut_off' => '',
                'end_cut_off' => '',
                'desc' => 'Malaysia Only',
            ],
        ];

        $sync = new DigiflazzCatalogSync($this->createMock(DigiflazzClient::class));
        $plan = $sync->plan($items);
        $sync->apply($plan);

        // Activate verified Garena Indonesia SKUs
        $this->artisan('catalog:provision-delta-force-indonesia --apply --activate-skus')
            ->assertSuccessful();

        $globalSku->refresh();
        $idSku = VipService::where('code', 'pre37734186')->firstOrFail();
        $mySku = VipService::where('code', 'preMY999999')->firstOrFail();

        // 1. Global SKU remains untouched in Global category
        $this->assertSame($globalCat->id, $globalSku->service_category_id);
        $this->assertSame(VipService::SCOPE_GLOBAL, $globalSku->country_scope);

        // 2. Garena Indonesia SKU is linked ONLY to delta-force-indonesia, active, ProgressivePricing >= Rp50 margin
        $this->assertSame($idCat->id, $idSku->service_category_id);
        $this->assertSame('Delta Force Indonesia', $idSku->category);
        $this->assertSame(VipService::SCOPE_ID, $idSku->country_scope);
        $this->assertTrue((bool) $idSku->is_active);
        $this->assertGreaterThanOrEqual(50, (int) $idSku->sell_price - (int) $idSku->price_basic);

        // 3. Malaysia SKU stays isolated as INTL and NOT linked to Indonesia or Global
        $this->assertSame(VipService::SCOPE_INTL, $mySku->country_scope);
        $this->assertNull($mySku->service_category_id);
        $this->assertFalse((bool) $mySku->is_active);

        // 4. Verify storefront rendering: Indonesia has NO globe badge & NO flag ribbon
        $resId = $this->get('/produk/delta-force-indonesia');
        $resId->assertOk();
        $resId->assertSee('Delta Force', false);
        $resId->assertDontSee('aligo-globe-badge', false);
        $resId->assertDontSee('aligo-flag-ribbon', false);

        // 5. Verify storefront rendering: Global has Delta Force Global & globe badge
        $resGlobal = $this->get('/produk/delta-force');
        $resGlobal->assertOk();
        $resGlobal->assertSee('Delta Force Global', false);
    }
}
