<?php

namespace Tests\Unit;

use App\Enums\FulfillmentResultType;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Digiflazz\CatalogClassifier;
use App\Services\Digiflazz\CustomerNoFormatter;
use App\Services\Fulfillment\FulfillmentMapping;
use App\Support\DataTujuanField;
use App\Support\ProgressivePricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengujian kesiapan teknis & regresi untuk 44 brand game baru (Batch 1, 2, 3)
 * yang lolos verifikasi seller Tahap 1-2, termasuk pengujian khusus Zepeto,
 * Watcher of Realms, Soul Land New World, dan 15 brand server.
 */
class NewGameCatalogBatchTest extends TestCase
{
    use RefreshDatabase;

    private const BATCH_1_BRANDS = [
        'Where Winds Meet',
        'Speed Drifters',
        'Ragnarok M Classic',
        'Farlight 84',
        'Bleach Soul Resonance',
        'Football Master 2',
        'AU2 MOBILE',
    ];

    private const BATCH_2_BRANDS = [
        'Aniimo',
        'Dragon Raja SEA',
        'Ghost Story',
        'Guns of Glory',
        'Haikyu Fly High',
        'Heaven Burns Red',
        'King of Avalon',
        'Kings Choice',
        'Laplace M',
        'Lords Mobile',
        'MU ORIGIN 3',
        'Monster Hunter Outlanders',
        'Moonlight Blade M',
        'PUBG New State Mobile',
        'Ragnarok Twilight',
        'Revelation Infinite Journey',
        'Soul Land New World',
        'State of Survival',
        'Tomb Busters',
    ];

    private const BATCH_3_SERVER_DROPDOWN = [
        'Identity V',
        'Harry Potter Magic Awakened',
        'Snowbreak Containment Zone',
        'Duet Night Abyss',
    ];

    private const BATCH_3_SERVER_TEXT = [
        'Age of Empires Mobile',
        'Dragon Nest M Classic',
        'Heroes Evolved',
        'LifeAfter Credits',
        'Lineage2M',
        'NBA Infinite',
        'Octopath Traveler',
        'One Punch Man',
        'Petit Planet',
        'Sword of Justice',
        'The Ants Underground Kingdom',
    ];

    private const HOLD_AND_EXCLUDED_BRANDS = [
        'Rainbow Six Mobile',
    ];

    public function test_all_44_new_brands_classify_to_game_filter_and_correct_storefront_group(): void
    {
        $classifier = new CatalogClassifier();

        $topupGameBrands = array_merge(
            self::BATCH_1_BRANDS,
            self::BATCH_2_BRANDS,
            self::BATCH_3_SERVER_DROPDOWN,
            self::BATCH_3_SERVER_TEXT,
            ['Watcher of Realms']
        );

        foreach ($topupGameBrands as $brand) {
            $this->assertSame(
                CatalogClassifier::GAME,
                $classifier->filterKeyFor(VipService::KIND_GAME, $brand, ['Games']),
                "CatalogClassifier gagal untuk {$brand}"
            );

            $cat = new ServiceCategory(['kind' => VipService::KIND_GAME, 'name' => $brand]);
            $cat->id = 999900;
            $this->assertSame(
                'topup-game',
                ServiceCategory::resolveGroupKey($cat),
                "CatalogGroups gagal memetakan {$brand} ke topup-game"
            );
        }

        // Zepeto tetap dipetakan ke grup 'sosmed' sesuai CatalogGroupsTest existing
        $zepeto = new ServiceCategory(['kind' => VipService::KIND_GAME, 'name' => 'Zepeto']);
        $zepeto->id = 999901;
        $this->assertSame('sosmed', ServiceCategory::resolveGroupKey($zepeto));
    }

    public function test_input_type_resolution_and_customer_no_formatting_for_all_batches(): void
    {
        foreach (array_merge(self::BATCH_1_BRANDS, self::BATCH_2_BRANDS) as $brand) {
            $this->assertSame(
                'game_id',
                CustomerNoFormatter::inputTypeFor(VipService::KIND_GAME, $brand, ['Games']),
                "Input type Batch 1/2 salah untuk {$brand}"
            );
        }

        foreach (self::BATCH_3_SERVER_DROPDOWN as $brand) {
            $this->assertSame(
                'game_id_server',
                CustomerNoFormatter::inputTypeFor(VipService::KIND_GAME, $brand, ['Games']),
                "Input type server dropdown salah untuk {$brand}"
            );
        }

        foreach (self::BATCH_3_SERVER_TEXT as $brand) {
            $this->assertSame(
                'game_id_server_text',
                CustomerNoFormatter::inputTypeFor(VipService::KIND_GAME, $brand, ['Games']),
                "Input type server text salah untuk {$brand}"
            );
        }

        $this->assertSame('game_id_zone', CustomerNoFormatter::inputTypeFor(VipService::KIND_GAME, 'Watcher of Realms', ['Games']));
        $this->assertSame('game_username', CustomerNoFormatter::inputTypeFor(VipService::KIND_GAME, 'Zepeto', ['Games']));
    }

    public function test_41_pass_brands_registered_in_category_images_and_hold_brands_excluded(): void
    {
        $images = config('digiflazz.category_images', []);
        $inputs = config('digiflazz.category_input_types.brands', []);

        $all41Pass = array_merge(
            self::BATCH_1_BRANDS,
            self::BATCH_2_BRANDS,
            self::BATCH_3_SERVER_DROPDOWN,
            self::BATCH_3_SERVER_TEXT,
            ['Watcher of Realms', 'Zepeto']
        );

        $this->assertCount(43, $all41Pass);

        foreach ($all41Pass as $brand) {
            $this->assertArrayHasKey($brand, $images, "Brand PASS {$brand} belum terdaftar di config digiflazz.category_images");
            $this->assertStringStartsWith('assets/images/catalog/', $images[$brand]);
        }

        foreach (self::HOLD_AND_EXCLUDED_BRANDS as $blocked) {
            $this->assertArrayNotHasKey($blocked, $images, "Brand HOLD/EXCLUDED {$blocked} tidak boleh terdaftar di category_images");
            $this->assertArrayNotHasKey($blocked, $inputs, "Brand HOLD/EXCLUDED {$blocked} tidak boleh terdaftar di category_input_types");
        }
    }

    public function test_special_cases_zepeto_watcher_of_realms_soul_land_and_identity_v(): void
    {
        // 1. Zepeto (game_username): trim spasi tanpa prefix '@'
        $zepetoSpec = DataTujuanField::spec('game_username');
        $this->assertSame('game_username', $zepetoSpec['key']);
        $this->assertFalse($zepetoSpec['hasZone']);
        $txZepeto = $this->makeTx('zepeto', 'Zepeto', 'game_username', '  aligo_user  ', null);
        $this->assertSame('aligo_user', CustomerNoFormatter::format($txZepeto));

        // 2. Watcher of Realms (game_id_zone): UserID + 5-digit ZoneID, tanpa ubah zone_min_length MLBB
        $zoneSpec = DataTujuanField::spec('game_id_zone');
        $this->assertSame(4, $zoneSpec['zoneMinLength']);
        $txWor = $this->makeTx('watcher-of-realms', 'Watcher of Realms', 'game_id_zone', '12345678', '50001');
        $this->assertSame('1234567850001', CustomerNoFormatter::format($txWor));

        // 3. Identity V (game_id_server): UID|Server
        $txIdv = $this->makeTx('identity-v', 'Identity V', 'game_id_server', '78787878', 'Asia');
        $this->assertSame('78787878|Asia', CustomerNoFormatter::format($txIdv));

        // 4. Soul Land New World (game_id + STATUS_ONLY, bukan CODE)
        $txSl = $this->makeTx('soul-land-new-world', 'Soul Land New World', 'game_id', '99887766', null, 'Soul Land Voucher 1');
        $this->assertSame('99887766', CustomerNoFormatter::format($txSl));
        $decision = (new FulfillmentMapping())->resolve($txSl->service);
        $this->assertSame(FulfillmentResultType::STATUS_ONLY, $decision->type);
    }

    public function test_verified_tahap2_progressive_pricing_samples_match_authoritative_calculator(): void
    {
        $samples = [
            // [slug, modal_seller_valid, expected_sell, expected_margin]
            ['where-winds-meet',      16340, 16900, 560],
            ['speed-drifters',         8200,  8400, 200],
            ['bleach-soul-resonance', 14133, 14500, 367], // seller #1 Americas Rp11.842 ditolak -> seller #2 Rp14.133
            ['soul-land-new-world',   13810, 14200, 390],
            ['watcher-of-realms',     75347, 77300, 1953],
            ['zepeto',                 5900,  6100, 200],
            ['identity-v',            13990, 14400, 410],
            ['lifeafter-credits',     13638, 14000, 362], // seller #1 NA Rp13.589 ditolak -> seller #2 Rp13.638
        ];

        foreach ($samples as [$slug, $cost, $expectedSell, $expectedMargin]) {
            $sell = ProgressivePricing::calculateSellPrice($cost, $slug);
            $this->assertSame($expectedSell, $sell, "Harga jual salah untuk {$slug}");
            $this->assertSame($expectedMargin, $sell - $cost, "Margin salah untuk {$slug}");
        }
    }

    public function test_crystal_of_atlan_subbatch_a1_config_pricing_input_and_fulfillment(): void
    {
        $brand = 'Crystal of Atlan';

        // 1. Catalog classifier & storefront group
        $classifier = new CatalogClassifier();
        $this->assertSame(CatalogClassifier::GAME, $classifier->filterKeyFor(VipService::KIND_GAME, $brand, ['Games']));
        $cat = new ServiceCategory(['kind' => VipService::KIND_GAME, 'name' => $brand]);
        $cat->id = 999910;
        $this->assertSame('topup-game', ServiceCategory::resolveGroupKey($cat));

        // 2. Brand-level image mapping & local asset existence
        $images = config('digiflazz.category_images', []);
        $this->assertSame('assets/images/catalog/crystal-of-atlan.webp', $images[$brand] ?? null);
        $this->assertFileExists(public_path('assets/images/catalog/crystal-of-atlan.webp'));
        $this->assertFileExists(public_path('assets/images/catalog/thumbs/crystal-of-atlan.webp'));

        // 3. HOLD / CONDITIONAL Sub-Batch A1 brands remain excluded from category_images
        $this->assertArrayNotHasKey('Destiny M', $images);
        $this->assertArrayNotHasKey('Pixel Gun 3D', $images);

        // 4. Input type game_id & STATUS_ONLY fulfillment
        $this->assertSame('game_id', CustomerNoFormatter::inputTypeFor(VipService::KIND_GAME, $brand, ['Games']));
        $tx = $this->makeTx('crystal-of-atlan', $brand, 'game_id', '12345678', null, 'Crystal of Atlan 60 Opals + 9 Bonus');
        $this->assertSame('12345678', CustomerNoFormatter::format($tx));
        $this->assertSame(FulfillmentResultType::STATUS_ONLY, (new FulfillmentMapping())->resolve($tx->service)->type);

        // 5. ProgressivePricing parity for all 11 VERIFIED Yokcash SKUs
        $coaPricing = [
            [39508, 40700],
            [68461, 70200],
            [14488, 14900],
            [71094, 72900],
            [223758, 228000],
            [429066, 436000],
            [715090, 724000],
            [1429278, 1444000],
            [4287788, 4307000],
            [7146294, 7166000],
            [14292562, 14312000],
        ];
        foreach ($coaPricing as [$modal, $expectedSell]) {
            $this->assertSame($expectedSell, ProgressivePricing::calculateSellPrice($modal, 'crystal-of-atlan'));
        }
    }

    private function makeTx(
        string $slug,
        string $name,
        string $inputType,
        string $target,
        ?string $zone,
        string $skuName = 'Test Nominal'
    ): VipTransaction {
        $cat = ServiceCategory::create([
            'name' => $name,
            'label' => $name,
            'slug' => $slug,
            'kind' => VipService::KIND_GAME,
            'input_type' => $inputType,
            'is_active' => true,
        ]);

        $svc = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $cat->id,
            'category' => $name,
            'code' => 'test_' . $slug,
            'name' => $skuName,
            'kind' => VipService::KIND_GAME,
            'price_basic' => 15000,
            'margin_type' => 'flat',
            'margin_value' => 400,
            'sell_price' => 15400,
            'status' => 'available',
            'is_active' => true,
        ]);

        $tx = new VipTransaction([
            'kind' => VipService::KIND_GAME,
            'target' => $target,
            'zone' => $zone,
        ]);
        $tx->setRelation('service', $svc);

        return $tx;
    }
}
