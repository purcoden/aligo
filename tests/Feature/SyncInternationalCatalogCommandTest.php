<?php

namespace Tests\Feature;

use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use App\Models\ServiceCountryMapping;
use App\Models\VipService;
use App\Support\ProgressivePricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SyncInternationalCatalogCommandTest extends TestCase
{
    use RefreshDatabase;

    private string $tempManifest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempManifest = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'aligo_intl_manifest_' . uniqid('', true) . '.json';
    }

    protected function tearDown(): void
    {
        @unlink($this->tempManifest);
        parent::tearDown();
    }

    public function test_sync_international_catalog_handles_shared_global_skus_idempotently_and_preserves_indonesia(): void
    {
        CatalogFilter::create(['label' => 'Game', 'sort_order' => 1, 'is_active' => true]);

        // Indonesia category that must never be modified
        ServiceCategory::create([
            'kind'         => VipService::KIND_GAME,
            'country_code' => null,
            'name'         => 'PUBG Mobile',
            'label'        => 'PUBG Mobile',
            'slug'         => 'pubg-mobile',
            'input_type'   => 'game_id',
            'is_active'    => true,
        ]);

        // Shared Global SKU (mapped to MY + SG) and one OFF SKU
        VipService::create([
            'kind'                  => VipService::KIND_GAME,
            'provider'              => VipService::PROVIDER_DIGIFLAZZ,
            'code'                  => 'pre_global_60uc',
            'category'              => 'PUBG MOBILE',
            'provider_category'     => 'Games',
            'provider_type'         => 'Global',
            'country_scope'         => VipService::SCOPE_INTL,
            'name'                  => 'PUBG Mobile Global 60 UC',
            'price_basic'           => 16309,
            'price_premium'         => 16309,
            'price_special'         => 16309,
            'status'                => 'available',
            'buyer_product_status'  => true,
            'seller_product_status' => true,
            'is_active'             => false,
            'margin_type'           => 'flat',
            'margin_value'          => 0,
        ]);

        VipService::create([
            'kind'                  => VipService::KIND_GAME,
            'provider'              => VipService::PROVIDER_DIGIFLAZZ,
            'code'                  => 'pre_off_sku',
            'category'              => 'PUBG MOBILE',
            'provider_category'     => 'Games',
            'provider_type'         => 'Global',
            'country_scope'         => VipService::SCOPE_INTL,
            'name'                  => 'PUBG Mobile Global OFF',
            'price_basic'           => 50000,
            'price_premium'         => 50000,
            'price_special'         => 50000,
            'status'                => 'empty',
            'buyer_product_status'  => false,
            'seller_product_status' => true,
            'is_active'             => false,
            'margin_type'           => 'flat',
            'margin_value'          => 0,
        ]);

        file_put_contents($this->tempManifest, json_encode([
            'categories' => [
                [
                    'kind' => 'game', 'country_code' => 'MY', 'name' => 'PUBG Mobile (Malaysia)',
                    'provider_brand' => 'PUBG MOBILE', 'label' => 'Malaysia', 'publisher' => 'Level Infinite',
                    'input_type' => 'game_id', 'slug' => 'pubg-mobile-malaysia',
                    'image_path' => 'assets/images/catalog/pubg-mobile-malaysia.webp',
                    'image_thumb' => 'assets/images/catalog/thumbs/pubg-mobile-malaysia.webp',
                    'skus' => [
                        ['code' => 'pre_global_60uc', 'region_badge' => 'MY', 'region_note' => 'Global MY'],
                        ['code' => 'pre_off_sku', 'region_badge' => 'MY', 'region_note' => 'Global MY'],
                    ],
                ],
                [
                    'kind' => 'game', 'country_code' => 'SG', 'name' => 'PUBG Mobile (Singapore)',
                    'provider_brand' => 'PUBG MOBILE', 'label' => 'Singapore', 'publisher' => 'Level Infinite',
                    'input_type' => 'game_id', 'slug' => 'pubg-mobile-singapore',
                    'image_path' => 'assets/images/catalog/pubg-mobile-singapore.webp',
                    'image_thumb' => 'assets/images/catalog/thumbs/pubg-mobile-singapore.webp',
                    'skus' => [
                        ['code' => 'pre_global_60uc', 'region_badge' => 'SG', 'region_note' => 'Global SG'],
                    ],
                ],
            ],
            'skus' => [
                ['code' => 'pre_global_60uc', 'input_type' => 'game_id'],
                ['code' => 'pre_off_sku', 'input_type' => 'game_id'],
            ],
        ]));

        // Run twice for idempotency
        $this->artisan('international:sync-catalog', ['--apply' => true, '--manifest' => $this->tempManifest])->assertExitCode(0);
        $this->artisan('international:sync-catalog', ['--apply' => true, '--manifest' => $this->tempManifest])->assertExitCode(0);

        $myCat = ServiceCategory::where('slug', 'pubg-mobile-malaysia')->firstOrFail();
        $sgCat = ServiceCategory::where('slug', 'pubg-mobile-singapore')->firstOrFail();
        $idCat = ServiceCategory::where('slug', 'pubg-mobile')->firstOrFail();

        $this->assertTrue($myCat->is_active);
        $this->assertTrue($sgCat->is_active);
        $this->assertNull($idCat->country_code);

        // Shared Global SKU active in both MY and SG mappings without duplicating VipService
        $svc = VipService::where('code', 'pre_global_60uc')->firstOrFail();
        $this->assertTrue($svc->is_active);
        $this->assertSame('flat', $svc->margin_type);
        $this->assertSame(ProgressivePricing::calculateSellPrice(16309, 'game'), (int) $svc->sell_price);
        $this->assertSame(2, ServiceCountryMapping::where('vip_service_id', $svc->id)->where('is_active', true)->count());

        // OFF SKU stays inactive
        $offSvc = VipService::where('code', 'pre_off_sku')->firstOrFail();
        $this->assertFalse($offSvc->is_active);
        $this->assertSame(0, ServiceCountryMapping::where('vip_service_id', $offSvc->id)->where('is_active', true)->count());
    }
}
