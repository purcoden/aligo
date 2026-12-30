<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\ServiceCountryMapping;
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
        $resp->assertJsonPath('brands.0.country_code', 'ID');
        $resp->assertJsonPath('brands.0.country_label', 'Indonesia');
        $resp->assertJsonPath('brands.0.region_valid', true);
        $resp->assertJsonPath('brands.0.items.0.country_code', 'ID');
        $resp->assertJsonPath('brands.0.items.0.country_label', 'Indonesia');
        $resp->assertJsonPath('brands.0.items.0.region_valid', true);
    }

    public function test_h2h_pricelist_maps_indonesia_and_all_active_international_countries_including_shared_global_skus(): void
    {
        $catId = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => null,
            'name' => 'Mobile Legends', 'label' => 'Mobile Legends',
            'slug' => 'mobile-legends', 'is_active' => true, 'sort_order' => 1,
        ]);
        VipService::create([
            'kind' => VipService::KIND_GAME, 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $catId->id, 'country_scope' => VipService::SCOPE_ID,
            'code' => 'ml_id_86', 'category' => 'Mobile Legends',
            'provider_category' => 'Games', 'name' => 'Mobile Legends 86 Diamonds',
            'price_basic' => 22000, 'margin_type' => 'flat', 'margin_value' => 800,
            'sell_price' => 22800, 'status' => 'available', 'is_active' => true, 'unlimited_stock' => true,
        ]);

        // Seluruh negara internasional aktif dari config/international_catalog.php (MY, TH, SG, JP)
        $intlSpecs = [
            'MY' => ['name' => 'Mobile Legends (Malaysia)', 'slug' => 'mobile-legends-malaysia', 'label' => 'Malaysia', 'sku' => 'ml_my_86'],
            'TH' => ['name' => 'Mobile Legends (Thailand)', 'slug' => 'mobile-legends-thailand', 'label' => 'Thailand', 'sku' => 'ml_th_86'],
            'SG' => ['name' => 'Mobile Legends (Singapore)', 'slug' => 'mobile-legends-singapore', 'label' => 'Singapore', 'sku' => 'ml_sg_86'],
            'JP' => ['name' => 'Mobile Legends (Japan)', 'slug' => 'mobile-legends-japan', 'label' => 'Japan', 'sku' => 'ml_jp_86'],
        ];

        $sort = 2;
        foreach ($intlSpecs as $cc => $spec) {
            $cat = ServiceCategory::create([
                'kind' => VipService::KIND_GAME, 'country_code' => $cc,
                'name' => $spec['name'], 'label' => $spec['name'],
                'slug' => $spec['slug'], 'is_active' => true, 'sort_order' => $sort++,
            ]);
            $svc = VipService::create([
                'kind' => VipService::KIND_GAME, 'provider' => VipService::PROVIDER_DIGIFLAZZ,
                'service_category_id' => $cat->id, 'country_scope' => VipService::SCOPE_INTL,
                'code' => $spec['sku'], 'category' => $spec['name'],
                'provider_category' => 'Games', 'name' => $spec['name'] . ' 86 Diamonds',
                'price_basic' => 23000, 'margin_type' => 'flat', 'margin_value' => 800,
                'sell_price' => 23800, 'status' => 'available', 'is_active' => true, 'unlimited_stock' => true,
            ]);
            ServiceCountryMapping::create([
                'service_category_id' => $cat->id,
                'vip_service_id' => $svc->id,
                'country_code' => $cc,
                'region_badge' => $cc,
                'region_note' => $spec['label'],
                'is_active' => true,
            ]);
        }

        // Shared Global SKU: satu baris vip_services dipetakan ke PUBG MY, SG, dan TH sekaligus
        $catPubgMy = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'MY',
            'name' => 'PUBG Mobile (Malaysia)', 'label' => 'PUBG Mobile (Malaysia)',
            'slug' => 'pubg-mobile-malaysia', 'is_active' => true, 'sort_order' => 10,
        ]);
        $catPubgSg = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'SG',
            'name' => 'PUBG Mobile (Singapore)', 'label' => 'PUBG Mobile (Singapore)',
            'slug' => 'pubg-mobile-singapore', 'is_active' => true, 'sort_order' => 11,
        ]);
        $catPubgTh = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'TH',
            'name' => 'PUBG Mobile (Thailand)', 'label' => 'PUBG Mobile (Thailand)',
            'slug' => 'pubg-mobile-thailand', 'is_active' => true, 'sort_order' => 12,
        ]);
        $sharedPubg = VipService::create([
            'kind' => VipService::KIND_GAME, 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $catPubgMy->id, 'country_scope' => VipService::SCOPE_INTL,
            'code' => 'pubg_global_60', 'category' => 'PUBG Mobile',
            'provider_category' => 'Games', 'name' => 'PUBG Mobile 60 UC (Global)',
            'price_basic' => 14000, 'margin_type' => 'flat', 'margin_value' => 600,
            'sell_price' => 14600, 'status' => 'available', 'is_active' => true, 'unlimited_stock' => true,
        ]);
        foreach ([['cat' => $catPubgMy, 'cc' => 'MY'], ['cat' => $catPubgSg, 'cc' => 'SG'], ['cat' => $catPubgTh, 'cc' => 'TH']] as $m) {
            ServiceCountryMapping::create([
                'service_category_id' => $m['cat']->id,
                'vip_service_id' => $sharedPubg->id,
                'country_code' => $m['cc'],
                'region_badge' => $m['cc'],
                'region_note' => $m['cc'],
                'is_active' => true,
            ]);
        }

        $mock = Mockery::mock(DigiflazzClient::class);
        $mock->shouldReceive('priceList')->once()->with([], false)->andReturn([
            'items' => [],
            'cached' => true,
            'fetched_at' => time(),
        ]);
        $this->app->instance(DigiflazzClient::class, $mock);

        $resp = $this->getJson('/h2h/pricelist')->assertOk();
        $brandsBySlug = collect($resp->json('brands'))->keyBy('slug');

        // Indonesia
        $this->assertSame('ID', $brandsBySlug['mobile-legends']['country_code']);
        $this->assertSame('Indonesia', $brandsBySlug['mobile-legends']['country_label']);
        $this->assertTrue($brandsBySlug['mobile-legends']['region_valid']);
        $this->assertSame('Indonesia', $brandsBySlug['mobile-legends']['items'][0]['country_label']);

        // MY, TH, SG, JP
        foreach ($intlSpecs as $cc => $spec) {
            $brand = $brandsBySlug->get($spec['slug']);
            $this->assertNotNull($brand, "Brand {$spec['slug']} harus ada di H2H");
            $this->assertSame($cc, $brand['country_code']);
            $this->assertSame($spec['label'], $brand['country_label']);
            $this->assertTrue($brand['region_valid']);
            $this->assertSame($cc, $brand['items'][0]['country_code']);
            $this->assertSame($spec['label'], $brand['items'][0]['country_label']);
            $this->assertTrue($brand['items'][0]['region_valid']);
        }

        // Shared Global SKU tampil di MY, SG, dan TH dengan label wilayah masing-masing
        $this->assertSame('Malaysia', $brandsBySlug['pubg-mobile-malaysia']['items'][0]['country_label']);
        $this->assertSame('Singapore', $brandsBySlug['pubg-mobile-singapore']['items'][0]['country_label']);
        $this->assertSame('Thailand', $brandsBySlug['pubg-mobile-thailand']['items'][0]['country_label']);
        $this->assertSame('pubg_global_60', $brandsBySlug['pubg-mobile-singapore']['items'][0]['code']);
        $this->assertSame('pubg_global_60', $brandsBySlug['pubg-mobile-thailand']['items'][0]['code']);
    }

    public function test_h2h_pricelist_handles_invalid_country_or_mapping_safely_without_falling_back_to_indonesia(): void
    {
        // 1. Kode negara tidak dikenal ('XX')
        $catUnknown = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'XX',
            'name' => 'Mystery Game', 'label' => 'Mystery Game',
            'slug' => 'mystery-game', 'is_active' => true, 'sort_order' => 1,
        ]);
        VipService::create([
            'kind' => VipService::KIND_GAME, 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $catUnknown->id, 'country_scope' => VipService::SCOPE_INTL,
            'code' => 'myst_1', 'category' => 'Mystery Game',
            'provider_category' => 'Games', 'name' => 'Mystery 100 Coins',
            'price_basic' => 10000, 'margin_type' => 'flat', 'margin_value' => 500,
            'sell_price' => 10500, 'status' => 'available', 'is_active' => true, 'unlimited_stock' => true,
        ]);

        // 2. Kategori internasional valid ('MY') tetapi tanpa baris aktif di service_country_mappings
        $catUnmappedMy = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'MY',
            'name' => 'Unmapped Game (Malaysia)', 'label' => 'Unmapped Game (Malaysia)',
            'slug' => 'unmapped-game-my', 'is_active' => true, 'sort_order' => 2,
        ]);
        VipService::create([
            'kind' => VipService::KIND_GAME, 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $catUnmappedMy->id, 'country_scope' => VipService::SCOPE_INTL,
            'code' => 'unmap_my_1', 'category' => 'Unmapped Game',
            'provider_category' => 'Games', 'name' => 'Unmapped 50 Coins',
            'price_basic' => 10000, 'margin_type' => 'flat', 'margin_value' => 500,
            'sell_price' => 10500, 'status' => 'available', 'is_active' => true, 'unlimited_stock' => true,
        ]);

        // 3. SKU ber-scope INTL yang nyasar di kategori Indonesia (country_code null)
        $catIdLeak = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => null,
            'name' => 'Leaked Scope Game', 'label' => 'Leaked Scope Game',
            'slug' => 'leaked-scope-game', 'is_active' => true, 'sort_order' => 3,
        ]);
        VipService::create([
            'kind' => VipService::KIND_GAME, 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $catIdLeak->id, 'country_scope' => VipService::SCOPE_INTL,
            'code' => 'leak_intl_1', 'category' => 'Leaked Scope Game',
            'provider_category' => 'Games', 'name' => 'Leaked INTL 10 Coins',
            'price_basic' => 10000, 'margin_type' => 'flat', 'margin_value' => 500,
            'sell_price' => 10500, 'status' => 'available', 'is_active' => true, 'unlimited_stock' => true,
        ]);

        // 4. Mismatch antara service_categories.country_code ('MY') dan service_country_mappings.country_code ('TH')
        $catMismatch = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'MY',
            'name' => 'Mismatch Mapping Game', 'label' => 'Mismatch Mapping Game',
            'slug' => 'mismatch-mapping-game', 'is_active' => true, 'sort_order' => 4,
        ]);
        $svcMismatch = VipService::create([
            'kind' => VipService::KIND_GAME, 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $catMismatch->id, 'country_scope' => VipService::SCOPE_INTL,
            'code' => 'mismatch_1', 'category' => 'Mismatch Mapping Game',
            'provider_category' => 'Games', 'name' => 'Mismatch 10 Coins',
            'price_basic' => 10000, 'margin_type' => 'flat', 'margin_value' => 500,
            'sell_price' => 10500, 'status' => 'available', 'is_active' => true, 'unlimited_stock' => true,
        ]);
        ServiceCountryMapping::create([
            'service_category_id' => $catMismatch->id,
            'vip_service_id' => $svcMismatch->id,
            'country_code' => 'TH',
            'region_badge' => 'TH',
            'region_note' => 'Thailand',
            'is_active' => true,
        ]);

        $mock = Mockery::mock(DigiflazzClient::class);
        $mock->shouldReceive('priceList')->once()->with([], false)->andReturn([
            'items' => [],
            'cached' => true,
            'fetched_at' => time(),
        ]);
        $this->app->instance(DigiflazzClient::class, $mock);

        $resp = $this->getJson('/h2h/pricelist')->assertOk();
        $brandsBySlug = collect($resp->json('brands'))->keyBy('slug');

        foreach (['mystery-game', 'unmapped-game-my', 'leaked-scope-game', 'mismatch-mapping-game'] as $slug) {
            $brand = $brandsBySlug->get($slug);
            $this->assertNotNull($brand, "Brand {$slug} tetap harus ditangani secara transparan");
            $this->assertNull($brand['country_code'], "{$slug} tidak boleh fallback ke ID");
            $this->assertSame(H2hPricelistResolver::INVALID_REGION_LABEL, $brand['country_label']);
            $this->assertFalse($brand['region_valid']);
            $this->assertNotSame('Indonesia', $brand['items'][0]['country_label']);
            $this->assertNull($brand['items'][0]['country_code']);
            $this->assertFalse($brand['items'][0]['region_valid']);
        }
    }

    public function test_h2h_pricelist_cleans_country_and_global_labels_from_nominals_without_modifying_db_or_sku(): void
    {
        $catId = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => null,
            'name' => 'Mobile Legends', 'label' => 'Mobile Legends',
            'slug' => 'mobile-legends', 'is_active' => true, 'sort_order' => 1,
        ]);
        $svcId1 = VipService::create([
            'kind' => VipService::KIND_GAME, 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $catId->id, 'country_scope' => VipService::SCOPE_ID,
            'code' => 'ml_wdp_id', 'category' => 'Mobile Legends',
            'provider_category' => 'Games', 'name' => 'Mobile Legends Weekly Diamond Pass (Indonesia)',
            'price_basic' => 27000, 'margin_type' => 'flat', 'margin_value' => 800,
            'sell_price' => 27800, 'status' => 'available', 'is_active' => true, 'unlimited_stock' => true,
        ]);
        $svcId2 = VipService::create([
            'kind' => VipService::KIND_GAME, 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $catId->id, 'country_scope' => VipService::SCOPE_ID,
            'code' => 'hi3_65_id', 'category' => 'Honkai Impact 3',
            'provider_category' => 'Games', 'name' => 'Honkai Impact 3 65 Crystals (ID)',
            'price_basic' => 15000, 'margin_type' => 'flat', 'margin_value' => 500,
            'sell_price' => 15500, 'status' => 'available', 'is_active' => true, 'unlimited_stock' => true,
        ]);

        $catMy = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'MY',
            'name' => 'PUBG Mobile (Malaysia)', 'label' => 'PUBG Mobile (Malaysia)',
            'slug' => 'pubg-mobile-malaysia', 'is_active' => true, 'sort_order' => 2,
        ]);
        $cases = [
            ['code' => 'pubg_60_g', 'raw' => 'PUBG Mobile Global 60 UC', 'expected' => 'PUBG Mobile 60 UC'],
            ['code' => 'ff_25_my', 'raw' => 'Free Fire Malaysia 25 Diamond', 'expected' => 'Free Fire 25 Diamond'],
            ['code' => 'ff_wm_sg', 'raw' => 'Free Fire Singapura Weekly Membership', 'expected' => 'Free Fire Weekly Membership'],
            ['code' => 'df_19_my', 'raw' => 'Delta Force - 19 (18+1) Delta Coins - Garena (MY)', 'expected' => 'Delta Force - 19 (18+1) Delta Coins - Garena'],
            ['code' => 'val_th', 'raw' => 'Valorant 475 VP (Thailand)', 'expected' => 'Valorant 475 VP'],
            ['code' => 'jp_50', 'raw' => '50 Coins Japan', 'expected' => '50 Coins'],
            ['code' => 'kr_100', 'raw' => '100 Gems South Korea', 'expected' => '100 Gems'],
        ];
        $created = [];
        foreach ($cases as $i => $c) {
            $svc = VipService::create([
                'kind' => VipService::KIND_GAME, 'provider' => VipService::PROVIDER_DIGIFLAZZ,
                'service_category_id' => $catMy->id, 'country_scope' => VipService::SCOPE_INTL,
                'code' => $c['code'], 'category' => 'PUBG Mobile (Malaysia)',
                'provider_category' => 'Games', 'name' => $c['raw'],
                'price_basic' => 10000 + ($i * 1000), 'margin_type' => 'flat', 'margin_value' => 500,
                'sell_price' => 10500 + ($i * 1000), 'status' => 'available', 'is_active' => true, 'unlimited_stock' => true,
            ]);
            ServiceCountryMapping::create([
                'service_category_id' => $catMy->id,
                'vip_service_id' => $svc->id,
                'country_code' => 'MY',
                'region_badge' => 'MY',
                'region_note' => 'Malaysia',
                'is_active' => true,
            ]);
            $created[$c['code']] = $svc;
        }

        $mock = Mockery::mock(DigiflazzClient::class);
        $mock->shouldReceive('priceList')->once()->with([], false)->andReturn([
            'items' => [],
            'cached' => true,
            'fetched_at' => time(),
        ]);
        $this->app->instance(DigiflazzClient::class, $mock);

        $resp = $this->getJson('/h2h/pricelist')->assertOk();
        $brandsBySlug = collect($resp->json('brands'))->keyBy('slug');

        // Nama brand internasional tetap mempertahankan penanda wilayah agar tidak tertukar
        $this->assertSame('PUBG Mobile (Malaysia)', $brandsBySlug['pubg-mobile-malaysia']['name']);
        $this->assertSame('MY', $brandsBySlug['pubg-mobile-malaysia']['country_code']);

        // Nama nominal Indonesia bersih dari (Indonesia) & (ID)
        $idItems = collect($brandsBySlug['mobile-legends']['items'])->keyBy('code');
        $this->assertSame('Mobile Legends Weekly Diamond Pass', $idItems['ml_wdp_id']['name']);
        $this->assertSame('Honkai Impact 3 65 Crystals', $idItems['hi3_65_id']['name']);

        // Nama nominal internasional bersih dari negara & Global, kode SKU utuh
        $myItems = collect($brandsBySlug['pubg-mobile-malaysia']['items'])->keyBy('code');
        foreach ($cases as $c) {
            $this->assertSame($c['expected'], $myItems[$c['code']]['name']);
            $this->assertSame($c['code'], $myItems[$c['code']]['code']);
            $this->assertSame('MY', $myItems[$c['code']]['country_code']);
            $this->assertSame('Malaysia', $myItems[$c['code']]['country_label']);
        }

        // Nama asli di database TIDAK berubah sama sekali
        $this->assertSame('Mobile Legends Weekly Diamond Pass (Indonesia)', $svcId1->fresh()->name);
        $this->assertSame('Honkai Impact 3 65 Crystals (ID)', $svcId2->fresh()->name);
        $this->assertSame('PUBG Mobile Global 60 UC', $created['pubg_60_g']->fresh()->name);
    }

    public function test_h2h_pricelist_sorts_all_filters_alphabetically_a_to_z_case_insensitive(): void
    {
        $specs = [
            ['slug' => 'wetv', 'name' => 'WeTV', 'kind' => VipService::KIND_PREPAID, 'cc' => null, 'sort' => 1],
            ['slug' => 'i-saku', 'name' => 'i.saku', 'kind' => VipService::KIND_PREPAID, 'cc' => null, 'sort' => 2],
            ['slug' => 'ml-th', 'name' => 'Mobile Legends (Thailand)', 'kind' => VipService::KIND_GAME, 'cc' => 'TH', 'sort' => 3],
            ['slug' => 'alpha-game', 'name' => 'alpha game', 'kind' => VipService::KIND_GAME, 'cc' => null, 'sort' => 4],
            ['slug' => 'ml-jp', 'name' => 'Mobile Legends (Japan)', 'kind' => VipService::KIND_GAME, 'cc' => 'JP', 'sort' => 5],
            ['slug' => '8-ball-pool', 'name' => '8 Ball Pool', 'kind' => VipService::KIND_GAME, 'cc' => null, 'sort' => 6],
            ['slug' => 'delta-my', 'name' => 'Delta Force Garena (Malaysia)', 'kind' => VipService::KIND_GAME, 'cc' => 'MY', 'sort' => 7],
        ];

        foreach ($specs as $i => $sp) {
            $cat = ServiceCategory::create([
                'kind' => $sp['kind'], 'country_code' => $sp['cc'],
                'name' => $sp['name'], 'label' => $sp['name'],
                'slug' => $sp['slug'], 'is_active' => true, 'sort_order' => $sp['sort'],
            ]);
            $svc = VipService::create([
                'kind' => $sp['kind'], 'provider' => VipService::PROVIDER_DIGIFLAZZ,
                'service_category_id' => $cat->id,
                'country_scope' => $sp['cc'] ? VipService::SCOPE_INTL : VipService::SCOPE_ID,
                'code' => 'sku_' . $i, 'category' => $sp['name'],
                'provider_category' => $sp['kind'] === VipService::KIND_GAME ? 'Games' : 'E-Money',
                'name' => $sp['name'] . ' 100',
                'price_basic' => 10000, 'margin_type' => 'flat', 'margin_value' => 500,
                'sell_price' => 10500, 'status' => 'available', 'is_active' => true, 'unlimited_stock' => true,
            ]);
            if ($sp['cc'] !== null) {
                ServiceCountryMapping::create([
                    'service_category_id' => $cat->id,
                    'vip_service_id' => $svc->id,
                    'country_code' => $sp['cc'],
                    'region_badge' => $sp['cc'],
                    'region_note' => $sp['cc'],
                    'is_active' => true,
                ]);
            }
        }

        $mock = Mockery::mock(DigiflazzClient::class);
        $mock->shouldReceive('priceList')->once()->with([], false)->andReturn([
            'items' => [],
            'cached' => true,
            'fetched_at' => time(),
        ]);
        $this->app->instance(DigiflazzClient::class, $mock);

        $resp = $this->getJson('/h2h/pricelist')->assertOk();

        // 1. Brand terurut A-Z case-insensitive (8 -> alpha -> Delta -> i.saku -> Mobile Legends (Japan) -> Mobile Legends (Thailand) -> WeTV)
        $brandNames = collect($resp->json('brands'))->pluck('name')->all();
        $this->assertSame([
            '8 Ball Pool',
            'alpha game',
            'Delta Force Garena (Malaysia)',
            'i.saku',
            'Mobile Legends (Japan)',
            'Mobile Legends (Thailand)',
            'WeTV',
        ], $brandNames);

        // 2. Wilayah terurut A-Z case-insensitive
        $regionLabels = collect($resp->json('regions'))->pluck('label')->all();
        $this->assertSame(['Indonesia', 'Japan', 'Malaysia', 'Thailand'], $regionLabels);

        // 3. Kategori (group) terurut A-Z case-insensitive
        $groups = $resp->json('groups');
        $sortedGroups = $groups;
        usort($sortedGroups, static fn (string $a, string $b): int => strcasecmp($a, $b));
        $this->assertSame($sortedGroups, $groups);
        $this->assertNotEmpty($groups);
    }
}
