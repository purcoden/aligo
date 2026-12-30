<?php

namespace Tests\Feature;

use App\Enums\FulfillmentResultType;
use App\Models\ServiceCategory;
use App\Models\ServiceCountryMapping;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Catalog\InternationalCatalogService;
use App\Services\Digiflazz\CustomerNoFormatter;
use App\Services\Fulfillment\FulfillmentMapping;
use App\Support\ProgressivePricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengujian Revisi Final Batch 1 Katalog Internasional per Negara Tujuan
 * (MY / TH / SG / JP):
 * - ZERO kategori "Global" (seluruh kategori memakai nama game + negara tujuan).
 * - SKU Global dipetakan ke beberapa negara sekaligus lewat service_country_mappings
 *   tanpa duplikasi baris di vip_services dan tanpa duplikasi di dalam satu negara.
 * - Badge bendera (MY/SG/TH/JP) hanya tampil pada kartu internasional dan tidak
 *   pernah bocor ke produk Indonesia.
 */
class InternationalCatalogBatch1Test extends TestCase
{
    use RefreshDatabase;

    private const COUNTRY_CATEGORIES = [
        'Mobile Legends (Malaysia)'              => ['code' => 'MY', 'input' => 'game_id_zone'],
        'Mobile Legends (Singapore)'             => ['code' => 'SG', 'input' => 'game_id_zone'],
        'Mobile Legends (Thailand)'              => ['code' => 'TH', 'input' => 'game_id_zone'],
        'Mobile Legends (Japan)'                 => ['code' => 'JP', 'input' => 'game_id_zone'],
        'PUBG Mobile (Malaysia)'                 => ['code' => 'MY', 'input' => 'game_id'],
        'PUBG Mobile (Thailand)'                 => ['code' => 'TH', 'input' => 'game_id'],
        'PUBG Mobile (Singapore)'                => ['code' => 'SG', 'input' => 'game_id'],
        'Free Fire (Malaysia)'                   => ['code' => 'MY', 'input' => 'game_id'],
        'Free Fire (Singapore)'                  => ['code' => 'SG', 'input' => 'game_id'],
        'Free Fire (Thailand)'                   => ['code' => 'TH', 'input' => 'game_id'],
        'Magic Chess (Malaysia)'                 => ['code' => 'MY', 'input' => 'game_id_zone'],
        'Valorant (Malaysia)'                    => ['code' => 'MY', 'input' => 'game_id'],
        'Valorant (Singapore)'                   => ['code' => 'SG', 'input' => 'game_id'],
        'Valorant (Thailand)'                    => ['code' => 'TH', 'input' => 'game_id'],
        'League of Legends Wild Rift (Malaysia)' => ['code' => 'MY', 'input' => 'game_id'],
        'Delta Force Garena (Malaysia)'          => ['code' => 'MY', 'input' => 'game_id'],
    ];

    public function test_all_15_country_categories_have_no_global_category_and_map_correctly(): void
    {
        $images = config('digiflazz.category_images', []);
        $byName = config('catalog_groups.by_name', []);

        // Tidak boleh ada kategori khusus bernama "Global" di konfigurasi Batch 1
        foreach (array_keys($images) as $key) {
            $this->assertStringNotContainsString('(Global', $key, "Kategori Global terlarang masih ada di category_images: {$key}");
        }
        foreach (array_keys($byName) as $key) {
            $this->assertStringNotContainsString('(global —', $key, "Kategori Global terlarang masih ada di catalog_groups: {$key}");
        }

        $usedIntlImages = [];
        foreach (self::COUNTRY_CATEGORIES as $name => $spec) {
            $cat = new ServiceCategory([
                'kind'         => VipService::KIND_GAME,
                'country_code' => $spec['code'],
                'name'         => $name,
            ]);
            $cat->id = 999990;

            $this->assertSame('topup-game', ServiceCategory::resolveGroupKey($cat), "Grup salah untuk {$name}");
            $this->assertSame($spec['input'], CustomerNoFormatter::inputTypeFor(VipService::KIND_GAME, $name, ['Games']), "Input type salah untuk {$name}");
            $this->assertArrayHasKey($name, $images, "category_images kosong untuk {$name}");
            $this->assertStringStartsWith('assets/images/catalog/', $images[$name], "Artwork harus memakai standar Production (assets/images/catalog/), bukan legacy: {$name}");
            $this->assertStringNotContainsString('-redesign.webp', $images[$name], "Artwork internasional harus hero unik, bukan duplikat artwork Indonesia: {$name}");
            $this->assertStringNotContainsString('-v5.webp', $images[$name], "Artwork internasional harus hero unik, bukan duplikat artwork Indonesia: {$name}");
            $usedIntlImages[] = $images[$name];
            $this->assertSame($spec['code'], $cat->country_badge['code'] ?? null, "Country badge salah untuk {$name}");
        }
        $this->assertCount(16, array_unique($usedIntlImages), 'Seluruh 16 kategori internasional (15 Batch 1 + 1 Batch 2) harus memiliki hero artwork unik.');

        // Produk Indonesia tidak boleh pernah memiliki country_badge
        $idCat = new ServiceCategory(['kind' => VipService::KIND_GAME, 'name' => 'MOBILE LEGENDS']);
        $this->assertNull($idCat->country_badge);
    }

    public function test_global_sku_maps_to_multiple_country_categories_without_duplication_and_badge_does_not_leak_to_indonesia(): void
    {
        config(['digiflazz.enabled' => true]);

        $mlId = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => null, 'name' => 'MOBILE LEGENDS', 'provider_brand' => 'MOBILE LEGENDS',
            'label' => 'Mobile Legends', 'slug' => 'mobile-legends', 'input_type' => 'game_id_zone', 'is_active' => true,
        ]);
        $mlTh = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'TH', 'name' => 'Mobile Legends (Thailand)', 'provider_brand' => 'MOBILE LEGENDS',
            'label' => 'Mobile Legends (Thailand)', 'publisher' => 'Moonton · Thailand (TH)',
            'slug' => 'mobile-legends-thailand', 'input_type' => 'game_id_zone', 'is_active' => true,
        ]);
        $mlJp = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'JP', 'name' => 'Mobile Legends (Japan)', 'provider_brand' => 'MOBILE LEGENDS',
            'label' => 'Mobile Legends (Japan)', 'publisher' => 'Moonton · Japan (JP)',
            'slug' => 'mobile-legends-japan', 'input_type' => 'game_id_zone', 'is_active' => true,
        ]);
        $pubgMy = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'MY', 'name' => 'PUBG Mobile (Malaysia)', 'provider_brand' => 'PUBG MOBILE',
            'label' => 'PUBG Mobile (Malaysia)', 'publisher' => 'Level Infinite · Malaysia (MY)',
            'slug' => 'pubg-mobile-malaysia', 'input_type' => 'game_id', 'is_active' => true,
        ]);
        $pubgSg = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'SG', 'name' => 'PUBG Mobile (Singapore)', 'provider_brand' => 'PUBG MOBILE',
            'label' => 'PUBG Mobile (Singapore)', 'publisher' => 'Level Infinite · Singapore (SG)',
            'slug' => 'pubg-mobile-singapore', 'input_type' => 'game_id', 'is_active' => true,
        ]);

        // SKU Indonesia
        VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $mlId->id, 'code' => 'ml-id-86', 'category' => 'MOBILE LEGENDS',
            'provider_category' => 'Games', 'country_scope' => VipService::SCOPE_ID,
            'name' => 'MLBB 86 Diamonds ID', 'price_basic' => 20000, 'margin_type' => 'flat',
            'margin_value' => 500, 'sell_price' => 20500, 'status' => 'available', 'is_active' => true,
        ]);

        // 1 SKU MLBB Global -> dipetakan ke Thailand DAN Japan (tanpa duplikasi vip_services)
        $mlGlobalSku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $mlTh->id, 'code' => 'ml-gbl-86', 'category' => 'Mobile Legends (Thailand)',
            'provider_category' => 'Games', 'provider_type' => 'Global', 'country_scope' => VipService::SCOPE_INTL,
            'name' => 'MLBB 86 Diamonds Global', 'price_basic' => 21000, 'margin_type' => 'flat',
            'margin_value' => 800, 'sell_price' => ProgressivePricing::calculateSellPrice(21000, 'mobile-legends-thailand'),
            'status' => 'available', 'is_active' => true,
        ]);
        ServiceCountryMapping::create(['service_category_id' => $mlTh->id, 'vip_service_id' => $mlGlobalSku->id, 'country_code' => 'TH', 'region_badge' => 'Thailand', 'is_active' => true]);
        ServiceCountryMapping::create(['service_category_id' => $mlJp->id, 'vip_service_id' => $mlGlobalSku->id, 'country_code' => 'JP', 'region_badge' => 'Japan', 'is_active' => true]);

        // 1 SKU PUBG Global -> dipetakan ke Malaysia DAN Singapore
        $pubgGlobalSku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $pubgMy->id, 'code' => 'pubg-gbl-60', 'category' => 'PUBG Mobile (Malaysia)',
            'provider_category' => 'Games', 'provider_type' => 'Global', 'country_scope' => VipService::SCOPE_INTL,
            'name' => 'PUBG Mobile 60 UC', 'price_basic' => 14500, 'margin_type' => 'flat',
            'margin_value' => 400, 'sell_price' => ProgressivePricing::calculateSellPrice(14500, 'pubg-mobile-malaysia'),
            'status' => 'available', 'is_active' => true,
        ]);
        ServiceCountryMapping::create(['service_category_id' => $pubgMy->id, 'vip_service_id' => $pubgGlobalSku->id, 'country_code' => 'MY', 'region_badge' => 'Malaysia', 'is_active' => true]);
        ServiceCountryMapping::create(['service_category_id' => $pubgSg->id, 'vip_service_id' => $pubgGlobalSku->id, 'country_code' => 'SG', 'region_badge' => 'Singapore', 'is_active' => true]);

        // Halaman Indonesia: tampil SKU ID, tidak ada SKU Global, TIDAK ada aligo-flag-ribbon
        $this->get('/produk/mobile-legends')
            ->assertOk()
            ->assertSee('MLBB 86 Diamonds ID')
            ->assertDontSee('MLBB 86 Diamonds Global')
            ->assertDontSee('aligo-flag-ribbon');

        // Halaman Thailand & Japan: keduanya menampilkan SKU MLBB Global yang sama + ribbon bendera full-bleed (tanpa teks & tanpa border emas)
        $this->get('/produk/mobile-legends-thailand')
            ->assertOk()
            ->assertSee('Mobile Legends (Thailand)')
            ->assertSee('MLBB 86 Diamonds Global')
            ->assertSee('aligo-flag-ribbon', false)
            ->assertSee('data-country-code="TH"', false)
            ->assertDontSee('-gold"', false)
            ->assertDontSee('aligo-flag-badge__code')
            ->assertDontSee('MLBB 86 Diamonds ID');

        $this->get('/produk/mobile-legends-japan')
            ->assertOk()
            ->assertSee('Mobile Legends (Japan)')
            ->assertSee('MLBB 86 Diamonds Global')
            ->assertSee('aligo-flag-ribbon', false)
            ->assertSee('data-country-code="JP"', false)
            ->assertDontSee('aligo-flag-badge__code')
            ->assertDontSee('MLBB 86 Diamonds ID');

        // Halaman PUBG Malaysia & Singapore: keduanya menampilkan SKU PUBG Global yang sama + ribbon bendera (tanpa teks)
        $this->get('/produk/pubg-mobile-malaysia')
            ->assertOk()
            ->assertSee('PUBG Mobile (Malaysia)')
            ->assertSee('PUBG Mobile 60 UC')
            ->assertSee('aligo-flag-ribbon', false)
            ->assertSee('data-country-code="MY"', false);

        $this->get('/produk/pubg-mobile-singapore')
            ->assertOk()
            ->assertSee('PUBG Mobile (Singapore)')
            ->assertSee('PUBG Mobile 60 UC')
            ->assertSee('aligo-flag-ribbon', false)
            ->assertSee('data-country-code="SG"', false);

        // Audit jumlah SKU unik vs pemetaan negara
        $stats = app(InternationalCatalogService::class)->mappingStats();
        $this->assertSame(2, $stats['unique_skus']);
        $this->assertSame(4, $stats['total_mappings']);
        $this->assertSame(['JP' => 1, 'MY' => 1, 'SG' => 1, 'TH' => 1], $stats['by_country']);
    }

    public function test_regional_input_formatting_pricing_and_status_only_fulfillment(): void
    {
        $txMlJp = new VipTransaction(['kind' => VipService::KIND_GAME, 'category' => 'Mobile Legends (Japan)', 'target' => '12345678', 'zone' => '1234']);
        $txMlJp->setRelation('service', new VipService(['kind' => VipService::KIND_GAME, 'category' => 'Mobile Legends (Japan)', 'provider_category' => 'Games']));
        $this->assertSame('123456781234', CustomerNoFormatter::format($txMlJp));

        $txPubgSg = new VipTransaction(['kind' => VipService::KIND_GAME, 'category' => 'PUBG Mobile (Singapore)', 'target' => '5123456789']);
        $txPubgSg->setRelation('service', new VipService(['kind' => VipService::KIND_GAME, 'category' => 'PUBG Mobile (Singapore)', 'provider_category' => 'Games']));
        $this->assertSame('5123456789', CustomerNoFormatter::format($txPubgSg));

        $txValSg = new VipTransaction(['kind' => VipService::KIND_GAME, 'category' => 'Valorant (Singapore)', 'target' => 'PlayerSG#1234']);
        $txValSg->setRelation('service', new VipService(['kind' => VipService::KIND_GAME, 'category' => 'Valorant (Singapore)', 'provider_category' => 'Games']));
        $this->assertSame('PlayerSG#1234', CustomerNoFormatter::format($txValSg));

        $mapping = app(FulfillmentMapping::class);
        $svc = new VipService(['kind' => VipService::KIND_GAME, 'category' => 'Valorant (Malaysia)', 'provider_category' => 'Games', 'code' => 'pre-val-my', 'name' => 'Valorant 475 VP MY']);
        $this->assertSame(FulfillmentResultType::STATUS_ONLY, $mapping->resolve($svc)->type);
        $this->assertSame(66700, ProgressivePricing::calculateSellPrice(65000, 'valorant-malaysia'));
    }
}
