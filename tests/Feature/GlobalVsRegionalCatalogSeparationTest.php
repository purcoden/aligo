<?php

namespace Tests\Feature;

use App\Console\Commands\SeparateGlobalRegionalCatalogCommand;
use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use App\Models\ServiceCountryMapping;
use App\Models\VipService;
use App\Services\Seo\SitemapGenerator;
use App\Support\CatalogGroups;
use App\Support\GameRegionClassifier;
use App\Support\H2hPricelistResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GlobalVsRegionalCatalogSeparationTest extends TestCase
{
    use RefreshDatabase;

    private function seedCatalogFixture(): array
    {
        CatalogFilter::ensureDefaults();
        $gameFilter = CatalogFilter::where('key', 'game')->first();

        // 1. Validated Global game currently in ID (Genshin Impact + Harry Potter with empty SKUs)
        $genshin = ServiceCategory::create([
            'kind' => VipService::KIND_GAME,
            'country_code' => null,
            'name' => 'Genshin Impact',
            'label' => 'Genshin Impact',
            'slug' => 'genshin-impact',
            'catalog_filter_id' => $gameFilter?->id,
            'is_active' => true,
        ]);
        $genshinSku = VipService::create([
            'kind' => VipService::KIND_GAME,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $genshin->id,
            'code' => 'gi_60gc',
            'category' => 'Genshin Impact',
            'provider_category' => 'Games',
            'country_scope' => VipService::SCOPE_ID,
            'name' => 'Genshin Impact 60 Genesis Crystals',
            'price_basic' => 14000,
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
            'multi' => true,
            'meta' => ['region_group' => GameRegionClassifier::GLOBAL],
        ]);

        $hp = ServiceCategory::create([
            'kind' => VipService::KIND_GAME,
            'country_code' => null,
            'name' => 'Harry Potter Magic Awakened',
            'label' => 'Harry Potter Magic Awakened',
            'slug' => 'harry-potter-magic-awakened',
            'catalog_filter_id' => $gameFilter?->id,
            'is_active' => true,
        ]);
        $hpAvail = VipService::create([
            'kind' => VipService::KIND_GAME,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $hp->id,
            'code' => 'hp_avail',
            'category' => 'Harry Potter Magic Awakened',
            'provider_category' => 'Games',
            'country_scope' => VipService::SCOPE_ID,
            'name' => 'Harry Potter 60 Jewels',
            'price_basic' => 15000,
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
            'multi' => true,
        ]);
        $hpEmpty = VipService::create([
            'kind' => VipService::KIND_GAME,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $hp->id,
            'code' => 'hp_empty',
            'category' => 'Harry Potter Magic Awakened',
            'provider_category' => 'Games',
            'country_scope' => VipService::SCOPE_ID,
            'name' => 'Harry Potter 300 Jewels',
            'price_basic' => 75000,
            'status' => 'empty',
            'is_active' => true,
            'unlimited_stock' => false,
            'stock' => 0,
            'multi' => true,
        ]);

        // 2. HOLD REGIONAL game (Crystal of Atlan - must NOT move to GLOBAL)
        $coa = ServiceCategory::create([
            'kind' => VipService::KIND_GAME,
            'country_code' => null,
            'name' => 'Crystal of Atlan',
            'label' => 'Crystal of Atlan',
            'slug' => 'crystal-of-atlan',
            'catalog_filter_id' => $gameFilter?->id,
            'is_active' => true,
        ]);
        $coaSku = VipService::create([
            'kind' => VipService::KIND_GAME,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $coa->id,
            'code' => 'coa_60',
            'category' => 'Crystal of Atlan',
            'provider_category' => 'Games',
            'country_scope' => VipService::SCOPE_ID,
            'name' => 'Crystal of Atlan 60 Opals',
            'price_basic' => 15000,
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
            'multi' => true,
        ]);

        // 3. Regional ID MLBB with misclassified meta.region_group='global'
        $mlbbId = ServiceCategory::create([
            'kind' => VipService::KIND_GAME,
            'country_code' => null,
            'name' => 'MOBILE LEGENDS',
            'label' => 'MOBILE LEGENDS',
            'slug' => 'mobile-legends',
            'catalog_filter_id' => $gameFilter?->id,
            'is_active' => true,
        ]);
        $mlbbIdMis = VipService::create([
            'kind' => VipService::KIND_GAME,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $mlbbId->id,
            'code' => 'ml12',
            'category' => 'MOBILE LEGENDS',
            'provider_category' => 'Games',
            'country_scope' => VipService::SCOPE_ID,
            'name' => 'MOBILE LEGENDS 12 Diamond',
            'price_basic' => 3698,
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
            'multi' => true,
            'meta' => ['region_group' => GameRegionClassifier::GLOBAL],
        ]);

        // 4. INTL shared Global SKUs duplicated across JP+TH (MLBB) and MY+SG+TH (PUBG) and MY+SG (FF)
        $mlbbJp = ServiceCategory::create([
            'kind' => VipService::KIND_GAME,
            'country_code' => 'JP',
            'name' => 'Mobile Legends (Japan)',
            'label' => 'Mobile Legends (Japan)',
            'slug' => 'mobile-legends-japan',
            'catalog_filter_id' => $gameFilter?->id,
            'is_active' => true,
        ]);
        $mlbbTh = ServiceCategory::create([
            'kind' => VipService::KIND_GAME,
            'country_code' => 'TH',
            'name' => 'Mobile Legends (Thailand)',
            'label' => 'Mobile Legends (Thailand)',
            'slug' => 'mobile-legends-thailand',
            'catalog_filter_id' => $gameFilter?->id,
            'is_active' => true,
        ]);
        $mlbbGlobalSku = VipService::create([
            'kind' => VipService::KIND_GAME,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $mlbbJp->id,
            'code' => 'pre37636939',
            'category' => 'Mobile Legends (Japan)',
            'provider_category' => 'Games',
            'country_scope' => VipService::SCOPE_INTL,
            'name' => 'Mobile Legends Weekly Diamond Pass (Global)',
            'price_basic' => 28000,
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
            'multi' => true,
            'meta' => ['provider_brand' => 'MOBILE LEGENDS'],
        ]);
        $mlbbThPure = VipService::create([
            'kind' => VipService::KIND_GAME,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $mlbbTh->id,
            'code' => 'pre37637107',
            'category' => 'Mobile Legends (Thailand)',
            'provider_category' => 'Games',
            'country_scope' => VipService::SCOPE_INTL,
            'name' => 'Mobile Legends 14 Diamonds (Thailand)',
            'price_basic' => 4500,
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
            'multi' => true,
            'meta' => ['provider_brand' => 'MOBILE LEGENDS'],
        ]);

        ServiceCountryMapping::create([
            'vip_service_id' => $mlbbGlobalSku->id,
            'service_category_id' => $mlbbJp->id,
            'country_code' => 'JP',
            'is_active' => true,
        ]);
        ServiceCountryMapping::create([
            'vip_service_id' => $mlbbGlobalSku->id,
            'service_category_id' => $mlbbTh->id,
            'country_code' => 'TH',
            'is_active' => true,
        ]);
        ServiceCountryMapping::create([
            'vip_service_id' => $mlbbThPure->id,
            'service_category_id' => $mlbbTh->id,
            'country_code' => 'TH',
            'is_active' => true,
        ]);

        $pubgMy = ServiceCategory::create([
            'kind' => VipService::KIND_GAME,
            'country_code' => 'MY',
            'name' => 'PUBG Mobile (Malaysia)',
            'label' => 'PUBG Mobile (Malaysia)',
            'slug' => 'pubg-mobile-malaysia',
            'catalog_filter_id' => $gameFilter?->id,
            'is_active' => true,
        ]);
        $pubgGlobalSku = VipService::create([
            'kind' => VipService::KIND_GAME,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $pubgMy->id,
            'code' => 'pre37636711',
            'category' => 'PUBG Mobile (Malaysia)',
            'provider_category' => 'Games',
            'country_scope' => VipService::SCOPE_INTL,
            'name' => 'PUBG Mobile Global 60 UC',
            'price_basic' => 14500,
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
            'multi' => true,
            'meta' => ['provider_brand' => 'PUBG MOBILE'],
        ]);
        ServiceCountryMapping::create([
            'vip_service_id' => $pubgGlobalSku->id,
            'service_category_id' => $pubgMy->id,
            'country_code' => 'MY',
            'is_active' => true,
        ]);

        return compact(
            'genshin', 'genshinSku', 'hp', 'hpAvail', 'hpEmpty',
            'coa', 'coaSku', 'mlbbId', 'mlbbIdMis',
            'mlbbJp', 'mlbbTh', 'mlbbGlobalSku', 'mlbbThPure',
            'pubgMy', 'pubgGlobalSku'
        );
    }

    public function test_separation_command_is_idempotent_with_zero_duplicate_skus_and_preserves_hold_regional(): void
    {
        $fx = $this->seedCatalogFixture();

        // Dry-run makes zero changes AND accurately reports empty_categories_disabled (MED-01 fix)
        $journalPath = storage_path('framework/testing/test_global_regional_journal.json');
        @unlink($journalPath);

        $this->artisan('catalog:separate-global-regional', ['--journal' => $journalPath])
            ->expectsOutputToContain('global_id_categories_updated: 2')
            ->expectsOutputToContain('intl_global_skus_moved: 2')
            ->expectsOutputToContain('duplicate_mappings_disabled: 3')
            ->expectsOutputToContain('regional_meta_fixed: 1')
            ->expectsOutputToContain('empty_categories_disabled: 2')
            ->assertSuccessful();
        $this->assertFileDoesNotExist($journalPath);
        $this->assertNull($fx['genshin']->fresh()->country_code);
        $this->assertSame(VipService::SCOPE_ID, $fx['genshinSku']->fresh()->country_scope);

        // Apply separation with journal
        $this->artisan('catalog:separate-global-regional', ['--apply' => true, '--journal' => $journalPath])
            ->expectsOutputToContain('empty_categories_disabled: 2')
            ->assertSuccessful();
        $this->assertFileExists($journalPath);

        // 1. Genshin & Harry Potter moved to GLOBAL (slug preserved)
        $this->assertSame(VipService::SCOPE_GLOBAL, $fx['genshin']->fresh()->country_code);
        $this->assertSame('genshin-impact', $fx['genshin']->fresh()->slug);
        $this->assertSame(VipService::SCOPE_GLOBAL, $fx['genshinSku']->fresh()->country_scope);
        $this->assertSame(GameRegionClassifier::GLOBAL, data_get($fx['genshinSku']->fresh()->meta, 'region_group'));

        // Harry Potter EMPTY SKU stays empty (not forced available)
        $this->assertSame('empty', $fx['hpEmpty']->fresh()->status);

        // 2. HOLD REGIONAL (Crystal of Atlan) stays in Regional ID
        $this->assertNull($fx['coa']->fresh()->country_code);
        $this->assertSame(VipService::SCOPE_ID, $fx['coaSku']->fresh()->country_scope);

        // 3. MLBB ID misclassified metadata fixed to 'indonesia'
        $this->assertNull($fx['mlbbId']->fresh()->country_code);
        $this->assertSame(GameRegionClassifier::INDONESIA, data_get($fx['mlbbIdMis']->fresh()->meta, 'region_group'));

        // 4. INTL Global SKUs moved to dedicated GLOBAL categories & duplicate mappings disabled (zero duplicates)
        $mlbbGlobalCat = ServiceCategory::where('slug', 'mobile-legends-global')->firstOrFail();
        $pubgGlobalCat = ServiceCategory::where('slug', 'pubg-mobile-global')->firstOrFail();
        $this->assertSame(VipService::SCOPE_GLOBAL, $mlbbGlobalCat->country_code);
        $this->assertSame(VipService::SCOPE_GLOBAL, $pubgGlobalCat->country_code);
        $this->assertSame($mlbbGlobalCat->id, $fx['mlbbGlobalSku']->fresh()->service_category_id);
        $this->assertSame(VipService::SCOPE_GLOBAL, $fx['mlbbGlobalSku']->fresh()->country_scope);
        $this->assertSame(0, ServiceCountryMapping::where('vip_service_id', $fx['mlbbGlobalSku']->id)->where('is_active', true)->count());
        $this->assertSame(0, ServiceCountryMapping::where('vip_service_id', $fx['pubgGlobalSku']->id)->where('is_active', true)->count());

        // MLBB TH retains ONLY its pure regional TH SKU
        $this->assertSame(1, ServiceCountryMapping::where('service_category_id', $fx['mlbbTh']->id)->where('is_active', true)->count());

        // 5. Empty regional categories disabled (not hard-deleted)
        $this->assertFalse($fx['mlbbJp']->fresh()->is_active);
        $this->assertFalse($fx['pubgMy']->fresh()->is_active);

        // 6. Idempotent on second run
        $this->artisan('catalog:separate-global-regional', ['--apply' => true, '--journal' => $journalPath])
            ->expectsOutputToContain('global_id_categories_updated: 0')
            ->expectsOutputToContain('intl_global_skus_moved: 0')
            ->expectsOutputToContain('duplicate_mappings_disabled: 0')
            ->expectsOutputToContain('regional_meta_fixed: 0')
            ->expectsOutputToContain('empty_categories_disabled: 0')
            ->assertSuccessful();

        // 7. Full rollback restores exact pre-migration state & is idempotent without touching new transactions
        $txId = \Illuminate\Support\Facades\DB::table('vip_transactions')->insertGetId([
            'reference'      => 'ALG_TEST_ROLLBACK_TX',
            'trx_id'         => 'ALG_TEST_ROLLBACK_TX',
            'vip_service_id' => $fx['mlbbGlobalSku']->id,
            'kind'           => VipService::KIND_GAME,
            'service_code'   => $fx['mlbbGlobalSku']->code,
            'service_name'   => $fx['mlbbGlobalSku']->name,
            'target'         => '123456',
            'sell_price'     => 28900,
            'status'         => 'success',
            'payment_status' => 'paid',
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);

        $this->artisan('catalog:separate-global-regional', ['--rollback' => true, '--journal' => $journalPath])
            ->expectsOutputToContain('mappings_restored: 3')
            ->expectsOutputToContain('created_categories_removed: 2')
            ->assertSuccessful();

        $this->assertNull($fx['genshin']->fresh()->country_code);
        $this->assertSame(VipService::SCOPE_ID, $fx['genshinSku']->fresh()->country_scope);
        $this->assertSame(GameRegionClassifier::GLOBAL, data_get($fx['mlbbIdMis']->fresh()->meta, 'region_group'));
        $this->assertSame($fx['mlbbJp']->id, $fx['mlbbGlobalSku']->fresh()->service_category_id);
        $this->assertSame('Mobile Legends (Japan)', $fx['mlbbGlobalSku']->fresh()->category);
        $this->assertSame(VipService::SCOPE_INTL, $fx['mlbbGlobalSku']->fresh()->country_scope);
        $this->assertSame(2, ServiceCountryMapping::where('vip_service_id', $fx['mlbbGlobalSku']->id)->where('is_active', true)->count());
        $this->assertTrue($fx['mlbbJp']->fresh()->is_active);
        $this->assertTrue($fx['pubgMy']->fresh()->is_active);
        $this->assertNull(ServiceCategory::where('slug', 'mobile-legends-global')->first());
        $this->assertTrue(\Illuminate\Support\Facades\DB::table('vip_transactions')->where('id', $txId)->exists());

        // Rollback idempotency on second run
        $this->artisan('catalog:separate-global-regional', ['--rollback' => true, '--journal' => $journalPath])
            ->expectsOutputToContain('services_restored: 0')
            ->expectsOutputToContain('mappings_restored: 0')
            ->expectsOutputToContain('categories_restored: 0')
            ->expectsOutputToContain('created_categories_removed: 0')
            ->assertSuccessful();

        @unlink($journalPath);
    }

    public function test_global_badge_filters_h2h_redirects_sitemap_and_empty_sku_protection(): void
    {
        $fx = $this->seedCatalogFixture();
        $this->artisan('catalog:separate-global-regional', ['--apply' => true])->assertSuccessful();

        // A. CatalogGroups::splitGameRegions strictly separates GLOBAL vs REGIONAL (zero overlap)
        $storefrontCats = ServiceCategory::storefront()->get();
        $split = CatalogGroups::splitGameRegions($storefrontCats);
        $globalIds = $split['global']->pluck('slug')->all();
        $regionalIds = $split['regional']->pluck('slug')->all();

        $this->assertContains('genshin-impact', $globalIds);
        $this->assertContains('mobile-legends-global', $globalIds);
        $this->assertContains('pubg-mobile-global', $globalIds);
        $this->assertContains('mobile-legends', $regionalIds);
        $this->assertContains('crystal-of-atlan', $regionalIds);
        $this->assertContains('mobile-legends-thailand', $regionalIds);
        $this->assertSame([], array_values(array_intersect($globalIds, $regionalIds)));

        // Storefront homepage keeps existing filters with NO extra Global/Regional sub-filter tabs
        $this->get('/')
            ->assertOk()
            ->assertDontSee('data-game-region-tab', false)
            ->assertDontSee('tgz-game-region-bar', false);

        // B. Icon-only globe badge rendered on Global product page (NO "GLOBAL" text), clean brand name without "(Global)"
        $this->get('/produk/mobile-legends-global')
            ->assertOk()
            ->assertSee('aligo-global-badge', false)
            ->assertSee('aligo-global-badge__icon', false)
            ->assertSee('data-country-code="GLOBAL"', false)
            ->assertDontSee('aligo-global-badge__text', false)
            ->assertSee('<h1 id="main-title" class="product-hero__title">Mobile Legends</h1>', false);

        $this->assertSame('Mobile Legends', ServiceCategory::where('slug', 'mobile-legends-global')->firstOrFail()->display_label);
        $this->assertSame('PUBG Mobile', ServiceCategory::where('slug', 'pubg-mobile-global')->firstOrFail()->display_label);

        $this->get('/produk/mobile-legends-thailand')
            ->assertOk()
            ->assertSee('aligo-flag-circle--th', false)
            ->assertDontSee('aligo-global-badge', false);

        $this->get('/produk/mobile-legends')
            ->assertOk()
            ->assertDontSee('aligo-global-badge', false)
            ->assertDontSee('aligo-flag-circle', false);

        // C. 301 Redirects for empty regional categories -> Global equivalents
        $this->get('/produk/mobile-legends-japan')
            ->assertStatus(301)
            ->assertRedirect(route('storefront.product', ['category' => 'mobile-legends-global']));

        $this->get('/produk/pubg-mobile-malaysia')
            ->assertStatus(301)
            ->assertRedirect(route('storefront.product', ['category' => 'pubg-mobile-global']));

        // D. Sitemap excludes disabled empty regional categories & includes new Global categories
        $sitemap = (new SitemapGenerator('https://aligo.id'))->sitemap();
        $this->assertStringContainsString('/produk/mobile-legends-global', $sitemap);
        $this->assertStringContainsString('/produk/pubg-mobile-global', $sitemap);
        $this->assertStringContainsString('/produk/genshin-impact', $sitemap);
        $this->assertStringNotContainsString('/produk/mobile-legends-japan', $sitemap);
        $this->assertStringNotContainsString('/produk/pubg-mobile-malaysia', $sitemap);

        // E. H2H resolver recognizes GLOBAL region & marks EMPTY SKU as out_of_stock ('Habis')
        $h2h = app(H2hPricelistResolver::class)->resolve(false);
        $brandsBySlug = collect($h2h['catalogBrands'])->keyBy('slug');

        $this->assertTrue($brandsBySlug->has('mobile-legends-global'));
        $this->assertSame('GLOBAL', $brandsBySlug['mobile-legends-global']['country_code']);
        $this->assertSame('Global', $brandsBySlug['mobile-legends-global']['country_label']);
        $this->assertTrue($brandsBySlug['mobile-legends-global']['region_valid']);

        // Zero duplicate: pre37636939 appears ONLY in mobile-legends-global, NOT in mobile-legends-thailand
        $thCodes = collect($brandsBySlug['mobile-legends-thailand']['items'])->pluck('code')->all();
        $this->assertNotContains('pre37636939', $thCodes);
        $this->assertContains('pre37637107', $thCodes);

        // Harry Potter EMPTY SKU is marked out_of_stock / Habis in H2H
        $hpItems = collect($brandsBySlug['harry-potter-magic-awakened']['items'])->keyBy('code');
        $this->assertSame(H2hPricelistResolver::STATUS_OUT_OF_STOCK, $hpItems['hp_empty']['status_code']);
        $this->assertSame('Habis', $hpItems['hp_empty']['status_label']);
        $this->assertSame(H2hPricelistResolver::STATUS_AVAILABLE, $hpItems['hp_avail']['status_code']);
    }
}
