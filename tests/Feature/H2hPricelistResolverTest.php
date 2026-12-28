<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Services\Digiflazz\DigiflazzClient;
use App\Services\Digiflazz\DigiflazzException;
use App\Support\H2hPricelistResolver;
use App\Support\ProgressivePricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Mockery;
use Tests\TestCase;

class H2hPricelistResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_official_digiflazz_status_mapping_never_fabricates_gangguan(): void
    {
        $midday = Carbon::create(2026, 12, 27, 12, 0, 0, 'Asia/Jakarta');
        $cutoffTime = Carbon::create(2026, 12, 27, 23, 45, 0, 'Asia/Jakarta');

        // 1. Available (unlimited)
        $this->assertSame(
            ['code' => 'available', 'label' => 'Tersedia'],
            H2hPricelistResolver::resolveStatusFromApiRow([
                'buyer_product_status' => true, 'seller_product_status' => true,
                'unlimited_stock' => true, 'stock' => 0, 'start_cut_off' => '00:00', 'end_cut_off' => '00:00',
            ], $midday)
        );

        // 2. Out of stock (explicit stock = 0, unlimited = false)
        $this->assertSame(
            ['code' => 'out_of_stock', 'label' => 'Habis'],
            H2hPricelistResolver::resolveStatusFromApiRow([
                'buyer_product_status' => true, 'seller_product_status' => true,
                'unlimited_stock' => false, 'stock' => 0, 'start_cut_off' => '00:00', 'end_cut_off' => '00:00',
            ], $midday)
        );

        // 3. Seller product status false -> "Habis" (publik hanya Tersedia / Habis)
        $this->assertSame(
            ['code' => 'out_of_stock', 'label' => 'Habis'],
            H2hPricelistResolver::resolveStatusFromApiRow([
                'buyer_product_status' => true, 'seller_product_status' => false,
                'unlimited_stock' => true, 'stock' => 10, 'start_cut_off' => '00:00', 'end_cut_off' => '00:00',
            ], $midday)
        );

        // 4. Buyer product status false -> "Habis"
        $this->assertSame(
            ['code' => 'out_of_stock', 'label' => 'Habis'],
            H2hPricelistResolver::resolveStatusFromApiRow([
                'buyer_product_status' => false, 'seller_product_status' => true,
                'unlimited_stock' => true, 'stock' => 10, 'start_cut_off' => '00:00', 'end_cut_off' => '00:00',
            ], $midday)
        );

        // 5. Cut-off window across midnight (23:30 - 00:15) -> "Habis"
        $this->assertSame(
            ['code' => 'out_of_stock', 'label' => 'Habis'],
            H2hPricelistResolver::resolveStatusFromApiRow([
                'buyer_product_status' => true, 'seller_product_status' => true,
                'unlimited_stock' => true, 'stock' => 0, 'start_cut_off' => '23:30', 'end_cut_off' => '00:15',
            ], $cutoffTime)
        );
    }

    public function test_h2h_pricelist_endpoint_returns_live_api_overlay_without_exposing_cost_or_secrets(): void
    {
        $cat = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'name' => 'FREE FIRE', 'label' => 'FREE FIRE',
            'slug' => 'free-fire', 'is_active' => true, 'sort_order' => 1,
        ]);
        $catPln = ServiceCategory::create([
            'kind' => VipService::KIND_PREPAID, 'name' => 'TAGIHAN LISTRIK PLN', 'label' => 'TAGIHAN LISTRIK PLN',
            'slug' => 'pln-pascabayar', 'is_active' => true, 'sort_order' => 2,
        ]);
        $ff = VipService::create([
            'kind' => VipService::KIND_GAME, 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $cat->id, 'code' => 'ff70', 'category' => 'FREE FIRE',
            'provider_category' => 'Games', 'name' => 'Free Fire 70 Diamonds',
            'price_basic' => 7000, 'margin_type' => 'flat', 'margin_value' => 200,
            'sell_price' => 7200, 'status' => 'available', 'is_active' => true, 'unlimited_stock' => true,
        ]);
        $plnPost = VipService::create([
            'kind' => VipService::KIND_PREPAID, 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $catPln->id, 'code' => 'post816850', 'category' => 'PLN PASCABAYAR',
            'provider_category' => 'Pascabayar', 'name' => 'Tagihan Listrik PLN',
            'price_basic' => 2000, 'margin_type' => 'percent', 'margin_value' => 0,
            'sell_price' => 2000, 'status' => 'available', 'is_active' => true, 'unlimited_stock' => true,
        ]);

        $mock = Mockery::mock(DigiflazzClient::class);
        // Pengunjung publik tidak boleh mem-bypass cache meski mengirim ?refresh=1
        $mock->shouldReceive('priceList')->once()->with([], false)->andReturn([
            'items' => [
                [
                    'buyer_sku_code' => 'ff70',
                    'price' => 8000,
                    'buyer_product_status' => true,
                    'seller_product_status' => true,
                    'unlimited_stock' => false,
                    'stock' => 0,
                    'start_cut_off' => '00:00',
                    'end_cut_off' => '00:00',
                ],
                [
                    'buyer_sku_code' => 'post816850',
                    'price' => 2000,
                    'buyer_product_status' => true,
                    'seller_product_status' => true,
                    'unlimited_stock' => true,
                    'stock' => 0,
                    'start_cut_off' => '00:00',
                    'end_cut_off' => '00:00',
                ],
            ],
            'cached' => false,
            'fetched_at' => time(),
        ]);
        $this->app->instance(DigiflazzClient::class, $mock);

        $resp = $this->getJson('/h2h/pricelist?refresh=1')->assertOk();
        $resp->assertJsonPath('source', 'live');
        $resp->assertJsonPath('api_error', null);
        // Satu harga jual: selalu mengikuti vip_services.sell_price DB, bukan hitung ulang live modal
        $resp->assertJsonPath('brands.0.items.0.price', (int) $ff->sell_price);
        $resp->assertJsonPath('brands.0.items.0.status_code', 'out_of_stock');
        $resp->assertJsonPath('brands.0.items.0.status_label', 'Habis');
        // Pascabayar PLN juga mengikuti sell_price DB (2000), bukan ProgressivePricing prepaid (2100)
        $resp->assertJsonPath('brands.1.items.0.price', (int) $plnPost->sell_price);
        $resp->assertJsonPath('brands.1.items.0.status_code', 'available');

        $raw = $resp->getContent();
        $this->assertStringNotContainsString('price_basic', $raw);
        $this->assertStringNotContainsString('margin_value', $raw);
        $this->assertStringNotContainsString('Gangguan', $raw);
        $this->assertStringNotContainsStringIgnoringCase('digiflazz', $raw);
        $this->assertStringNotContainsStringIgnoringCase('duitku', $raw);
        $this->assertStringNotContainsStringIgnoringCase('vip-reseller', $raw);
    }

    public function test_h2h_pricelist_endpoint_handles_api_failure_honestly_with_db_fallback(): void
    {
        $cat = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'name' => 'FREE FIRE', 'label' => 'FREE FIRE',
            'slug' => 'free-fire', 'is_active' => true, 'sort_order' => 1,
        ]);
        VipService::create([
            'kind' => VipService::KIND_GAME, 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $cat->id, 'code' => 'ff12', 'category' => 'FREE FIRE',
            'provider_category' => 'Games', 'name' => 'Free Fire 12 Diamonds',
            'price_basic' => 1800, 'margin_type' => 'flat', 'margin_value' => 100,
            'sell_price' => 1900, 'status' => 'empty', 'is_active' => true, 'unlimited_stock' => true,
        ]);

        $mock = Mockery::mock(DigiflazzClient::class);
        $mock->shouldReceive('priceList')->once()->with([], false)->andThrow(new DigiflazzException('RC 83 rate limit'));
        $this->app->instance(DigiflazzClient::class, $mock);

        $resp = $this->getJson('/h2h/pricelist?refresh=1')->assertOk();
        $resp->assertJsonPath('source', 'database_fallback');
        $this->assertNotEmpty($resp->json('api_error'));
        $resp->assertJsonPath('brands.0.items.0.status_code', 'out_of_stock');
        $resp->assertJsonPath('brands.0.items.0.status_label', 'Habis');
        $this->assertStringNotContainsString('Tidak Tersedia', $resp->getContent());
    }

    public function test_h2h_pricelist_auto_refresh_endpoint_uses_same_resolver_and_binary_status(): void
    {
        $cat = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'name' => 'MOBILE LEGENDS', 'label' => 'MOBILE LEGENDS',
            'slug' => 'mobile-legends', 'is_active' => true, 'sort_order' => 1,
        ]);
        VipService::create([
            'kind' => VipService::KIND_GAME, 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $cat->id, 'code' => 'ml86', 'category' => 'MOBILE LEGENDS',
            'provider_category' => 'Games', 'name' => 'Mobile Legends 86 Diamonds',
            'price_basic' => 22000, 'margin_type' => 'flat', 'margin_value' => 800,
            'sell_price' => 22800, 'status' => 'available', 'is_active' => true, 'unlimited_stock' => true,
        ]);

        $mock = Mockery::mock(DigiflazzClient::class);
        $mock->shouldReceive('priceList')->once()->with([], false)->andReturn([
            'items' => [
                [
                    'buyer_sku_code' => 'ml86',
                    'price' => 22000,
                    'buyer_product_status' => true,
                    'seller_product_status' => true,
                    'unlimited_stock' => true,
                    'stock' => 0,
                    'start_cut_off' => '00:00',
                    'end_cut_off' => '00:00',
                ],
            ],
            'cached' => true,
            'fetched_at' => time(),
        ]);
        $this->app->instance(DigiflazzClient::class, $mock);

        $resp = $this->getJson('/h2h/pricelist')->assertOk();
        $resp->assertJsonPath('source', 'cache');
        $resp->assertJsonPath('brands.0.items.0.price', 22800);
        $resp->assertJsonPath('brands.0.items.0.status_code', 'available');
        $resp->assertJsonPath('brands.0.items.0.status_label', 'Tersedia');
    }
}
