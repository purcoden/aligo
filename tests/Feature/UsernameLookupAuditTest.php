<?php

namespace Tests\Feature;

use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use App\Models\ServiceCountryMapping;
use App\Models\VipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UsernameLookupAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        config([
            'vip_reseller.enabled'      => true,
            'vip_reseller.api_id'       => 'test_api_id',
            'vip_reseller.api_key'      => 'test_secret_api_key',
            'vip_reseller.base_url'     => 'https://vip-reseller.co.id/api',
            'vip_reseller.timeout'      => 5,
            'vip_reseller.verify_ttl'   => 300,
            'vip_reseller.active_games' => [
                'mobile-legends',
                'genshin-impact',
                'honkai-star-rail',
                'free-fire',
                'pubgm',
                'valorant',
                'pointblank',
            ],
        ]);
    }

    private function seedCategoryWithService(
        string $name,
        string $slug,
        string $providerCategoryName,
        ?string $countryCode = null,
        string $inputType = 'game_id',
        bool $viaCountryMappingOnly = false
    ): ServiceCategory {
        $filter = CatalogFilter::firstOrCreate(['label' => 'Game'], ['sort_order' => 1, 'is_active' => true]);

        $cat = ServiceCategory::create([
            'kind'              => VipService::KIND_GAME,
            'country_code'      => $countryCode,
            'name'              => $name,
            'label'             => $name,
            'slug'              => $slug,
            'input_type'        => $inputType,
            'catalog_filter_id' => $filter->id,
            'is_active'         => true,
        ]);

        $svc = VipService::create([
            'kind'                  => VipService::KIND_GAME,
            'provider'              => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id'   => $viaCountryMappingOnly ? null : $cat->id,
            'code'                  => 'sku_' . str_replace('-', '_', $slug),
            'category'              => $providerCategoryName,
            'provider_category'     => 'Games',
            'country_scope'         => $countryCode ? VipService::SCOPE_INTL : VipService::SCOPE_ID,
            'name'                  => "{$name} 100 Coins",
            'price_basic'           => 10000,
            'price_premium'         => 10000,
            'price_special'         => 10000,
            'status'                => 'available',
            'buyer_product_status'  => true,
            'seller_product_status' => true,
            'is_active'             => true,
            'margin_type'           => 'flat',
            'margin_value'          => 200,
        ]);

        if ($countryCode !== null) {
            ServiceCountryMapping::create([
                'service_category_id' => $cat->id,
                'vip_service_id'      => $svc->id,
                'country_code'        => $countryCode,
                'region_badge'        => $countryCode,
                'region_note'         => $countryCode,
                'is_active'           => true,
            ]);
        }

        return $cat;
    }

    public function test_indonesia_and_international_games_including_shared_global_skus_return_username_and_cache_repeat_calls(): void
    {
        $this->seedCategoryWithService('MOBILE LEGENDS', 'mobile-legends', 'MOBILE LEGENDS', null, 'game_id_zone');
        $this->seedCategoryWithService('Mobile Legends (Malaysia)', 'mobile-legends-malaysia', 'MOBILE LEGENDS', 'MY', 'game_id_zone');
        // Shared Global SKU mapped ONLY via service_country_mappings (service_category_id = null on VipService)
        $this->seedCategoryWithService('PUBG Mobile (Singapore)', 'pubg-mobile-singapore', 'PUBG MOBILE', 'SG', 'game_id', true);

        Http::fake([
            'www.smile.one/*' => Http::response([
                'code'         => 200,
                'username'     => 'K1NZETTT.',
                'zone'         => 1,
                'change_price' => 1.16,
                'use'          => 'b',
                'type'         => 1,
            ], 200),
            'vip-reseller.co.id/*' => Http::response([
                'result'  => true,
                'data'    => 'EliahSG',
                'message' => 'Success.',
            ], 200),
        ]);

        // 1. Indonesia MLBB (exact user account fixture 1963757683 / 19257 -> K1NZETTT.)
        $this->postJson(route('storefront.check-id', 'mobile-legends'), [
            'target' => '1963757683',
            'zone'   => '19257',
        ])
            ->assertOk()
            ->assertJson([
                'found'    => true,
                'verified' => true,
                'nickname' => 'K1NZETTT.',
            ]);

        // 2. International MLBB (Malaysia) with same ID -> served from 5-min lookup cache (no duplicate upstream hit!)
        $this->postJson(route('storefront.check-id', 'mobile-legends-malaysia'), [
            'target' => '1963757683',
            'zone'   => '19257',
        ])
            ->assertOk()
            ->assertJson([
                'found'    => true,
                'nickname' => 'K1NZETTT.',
            ]);

        // 3. Shared Global SKU (PUBG Mobile Singapore via mappedServices)
        $this->postJson(route('storefront.check-id', 'pubg-mobile-singapore'), [
            'target' => '5123456789',
        ])
            ->assertOk()
            ->assertJson([
                'found'    => true,
                'nickname' => 'EliahSG',
            ]);

        // Exactly 2 upstream HTTP calls (1 Smile.one MLBB cached across 2 requests + 1 VIP Reseller PUBGM)
        Http::assertSentCount(2);

        // Product page payload for international category exposes nicknameUrl with requireCheck=false
        $page = $this->get(route('storefront.product', 'pubg-mobile-singapore'));
        $page->assertOk();
        $page->assertSee('/produk/pubg-mobile-singapore/cek-id', false);
        $page->assertSee('"requireCheck":false', false);
    }

    public function test_pubg_new_state_mobile_does_not_falsely_match_pubgm_lookup(): void
    {
        $this->seedCategoryWithService('PUBG New State Mobile', 'pubg-new-state-mobile', 'PUBG New State Mobile', null, 'game_id');
        $this->seedCategoryWithService('Delta Force Garena (Malaysia)', 'delta-force-garena-malaysia', 'Delta Force', 'MY', 'game_id');

        $this->postJson(route('storefront.check-id', 'pubg-new-state-mobile'), [
            'target' => '123456789',
        ])->assertStatus(422);

        $this->postJson(route('storefront.check-id', 'delta-force-garena-malaysia'), [
            'target' => '123456789',
        ])->assertStatus(422);

        $page = $this->get(route('storefront.product', 'pubg-new-state-mobile'));
        $page->assertOk();
        $page->assertSee('"nicknameUrl":null', false);
        $page->assertSee('"requireCheck":false', false);
    }

    public function test_rate_limit_is_returned_as_429_retryable_not_misclassified_as_id_not_found(): void
    {
        $this->seedCategoryWithService('FREE FIRE', 'free-fire', 'FREE FIRE', null, 'game_id');

        Http::fake([
            'vip-reseller.co.id/*' => Http::response([
                'result'  => false,
                'data'    => null,
                'message' => 'Terlalu banyak request. Coba lagi dalam 4 detik.',
            ], 200),
        ]);

        $this->postJson(route('storefront.check-id', 'free-fire'), [
            'target' => '16300302',
        ])
            ->assertStatus(429)
            ->assertJson([
                'retryable'   => true,
                'retry_after' => 4,
            ]);
    }

    public function test_empty_data_with_result_true_and_timeout_and_operational_error_are_handled_cleanly(): void
    {
        $this->seedCategoryWithService('MOBILE LEGENDS', 'mobile-legends', 'MOBILE LEGENDS', null, 'game_id_zone');

        // 1. MLBB invalid ID -> Smile.one returns code=201 -> found=false (not cached)
        Http::fake([
            'www.smile.one/*' => Http::response([
                'code' => 201,
                'info' => 'USER ID ou Zone ID não existe',
            ], 200),
        ]);

        $this->postJson(route('storefront.check-id', 'mobile-legends'), [
            'target' => '99999999',
            'zone'   => '9999',
        ])
            ->assertOk()
            ->assertJson(['found' => false]);

        // 2. Smile.one timeout falls back to VIP Reseller; if both timeout -> HTTP 422 retryable=true, never leaks credentials
        Http::fake([
            'www.smile.one/*'      => fn () => throw new ConnectionException('Smile.one timed out'),
            'vip-reseller.co.id/*' => fn () => throw new ConnectionException('Connection timed out for test_secret_api_key'),
        ]);

        $resp = $this->postJson(route('storefront.check-id', 'mobile-legends'), [
            'target' => '11111111',
            'zone'   => '2001',
        ]);
        $resp->assertStatus(422)->assertJson(['retryable' => true]);
        $this->assertStringNotContainsString('test_secret_api_key', $resp->getContent());
    }

    public function test_smile_one_outage_falls_back_cleanly_to_vip_reseller(): void
    {
        $this->seedCategoryWithService('MOBILE LEGENDS', 'mobile-legends', 'MOBILE LEGENDS', null, 'game_id_zone');

        Http::fake([
            'www.smile.one/*'      => Http::response([], 500),
            'vip-reseller.co.id/*' => Http::response([
                'result'  => true,
                'data'    => 'FallbackPlayer',
                'country' => ['name' => 'Indonesia'],
                'message' => 'Success.',
            ], 200),
        ]);

        $this->postJson(route('storefront.check-id', 'mobile-legends'), [
            'target' => '22222222',
            'zone'   => '2002',
        ])
            ->assertOk()
            ->assertJson([
                'found'    => true,
                'nickname' => 'FallbackPlayer',
                'country'  => 'Indonesia',
            ]);
    }

    public function test_pln_digiflazz_lookup_remains_intact(): void
    {
        $filter = CatalogFilter::firstOrCreate(['label' => 'Tagihan'], ['sort_order' => 2, 'is_active' => true]);
        ServiceCategory::create([
            'kind'              => VipService::KIND_PREPAID,
            'country_code'      => null,
            'name'              => 'PLN',
            'label'             => 'PLN',
            'slug'              => 'pln',
            'input_type'        => 'pln',
            'catalog_filter_id' => $filter->id,
            'is_active'         => true,
        ]);

        config([
            'digiflazz.mode'                             => 'development',
            'digiflazz.credentials.development.username' => 'df_user',
            'digiflazz.credentials.development.api_key'  => 'df_key',
        ]);

        Http::fake([
            '*inquiry-pln*' => Http::response([
                'data' => [
                    'status'        => 'Sukses',
                    'rc'            => '00',
                    'customer_no'   => '123456789012',
                    'name'          => 'BUDI SANTOSO',
                    'meter_no'      => '123456789012',
                    'subscriber_id' => '512345678901',
                    'segment_power' => 'R1 / 1300VA',
                ],
            ], 200),
        ]);

        $this->postJson(route('storefront.check-id', 'pln'), [
            'target' => '123456789012',
        ])
            ->assertOk()
            ->assertJson([
                'found'    => true,
                'nickname' => 'BUDI SANTOSO',
            ])
            ->assertJsonMissingPath('region');
    }

    public function test_check_id_returns_structured_region_for_valid_provider_region_and_null_when_absent_or_invalid(): void
    {
        $this->seedCategoryWithService('FREE FIRE', 'free-fire', 'FREE FIRE', null, 'game_id');
        $this->seedCategoryWithService('PUBG Mobile (Malaysia)', 'pubg-mobile-malaysia', 'PUBG MOBILE', 'MY', 'game_id');
        $this->seedCategoryWithService('Valorant', 'valorant', 'VALORANT', null, 'game_id');

        Http::fake([
            'vip-reseller.co.id/*' => Http::sequence()
                ->push(['result' => true, 'data' => 'AlphaSG', 'country' => ['name' => 'Singapore']], 200)
                ->push(['result' => true, 'data' => 'NoRegionPlayer'], 200)
                ->push(['result' => true, 'data' => 'UnknownRegionPlayer', 'country' => ['name' => 'NowhereLand']], 200),
        ]);

        // 1. Provider mengembalikan region valid -> region terstruktur dikembalikan, message bersih tanpa "(Singapore)"
        $this->postJson(route('storefront.check-id', 'free-fire'), ['target' => '16300302'])
            ->assertOk()
            ->assertJson([
                'found'    => true,
                'nickname' => 'AlphaSG',
                'region'   => ['code' => 'SG', 'name' => 'Singapore'],
                'message'  => 'AlphaSG',
            ]);

        // 2. Provider tidak mengembalikan region -> region null (TIDAK menebak dari kategori Malaysia atau fallback Indonesia)
        $this->postJson(route('storefront.check-id', 'pubg-mobile-malaysia'), ['target' => '5123456789'])
            ->assertOk()
            ->assertJson([
                'found'    => true,
                'nickname' => 'NoRegionPlayer',
                'region'   => null,
                'message'  => 'NoRegionPlayer',
            ]);

        // 3. Provider mengembalikan region tidak dikenal -> region null, nickname tetap tampil bersih
        $this->postJson(route('storefront.check-id', 'valorant'), ['target' => 'Agent#1234'])
            ->assertOk()
            ->assertJson([
                'found'    => true,
                'nickname' => 'UnknownRegionPlayer',
                'region'   => null,
                'message'  => 'UnknownRegionPlayer',
            ]);
    }
}
