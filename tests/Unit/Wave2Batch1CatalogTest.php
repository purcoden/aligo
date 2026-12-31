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
 * Pengujian kesiapan teknis & regresi Wave 2 Batch 1 — 4 Game APPROVED (33 SKU):
 * Crossfire (14), Heartopia (10), Gangstar Mirage City (6), Legends of Runeterra (3).
 */
class Wave2Batch1CatalogTest extends TestCase
{
    use RefreshDatabase;

    private const WAVE2_BRANDS = [
        'Crossfire'            => ['slug' => 'crossfire', 'input_type' => 'game_id'],
        'Heartopia'            => ['slug' => 'heartopia', 'input_type' => 'game_id_server'],
        'Gangstar Mirage City' => ['slug' => 'gangstar-mirage-city', 'input_type' => 'game_id_server'],
        'Legends of Runeterra' => ['slug' => 'legends-of-runeterra', 'input_type' => 'game_id'],
    ];

    public function test_wave2_batch1_brands_classify_to_game_and_topup_game_group(): void
    {
        $classifier = new CatalogClassifier();

        foreach (array_keys(self::WAVE2_BRANDS) as $brand) {
            $this->assertSame(
                CatalogClassifier::GAME,
                $classifier->filterKeyFor(VipService::KIND_GAME, $brand, ['Games']),
                "CatalogClassifier gagal untuk {$brand}"
            );

            $cat = new ServiceCategory(['kind' => VipService::KIND_GAME, 'name' => $brand]);
            $cat->id = 999950;
            $this->assertSame(
                'topup-game',
                ServiceCategory::resolveGroupKey($cat),
                "CatalogGroups gagal memetakan {$brand} ke topup-game"
            );
        }
    }

    public function test_wave2_batch1_input_types_and_customer_no_formatting(): void
    {
        foreach (self::WAVE2_BRANDS as $brand => $meta) {
            $this->assertSame(
                $meta['input_type'],
                CustomerNoFormatter::inputTypeFor(VipService::KIND_GAME, $brand, ['Games']),
                "input_type salah untuk {$brand}"
            );
        }

        // Crossfire: single User ID
        $txCf = new VipTransaction(['kind' => VipService::KIND_GAME, 'category' => 'Crossfire', 'target' => '23882488']);
        $txCf->setRelation('service', new VipService(['kind' => VipService::KIND_GAME, 'category' => 'Crossfire', 'provider_category' => 'Games']));
        $this->assertSame('23882488', CustomerNoFormatter::format($txCf));

        // Heartopia: UID|Server (corrected from game_id to game_id_server)
        $txHt = new VipTransaction(['kind' => VipService::KIND_GAME, 'category' => 'Heartopia', 'target' => 'ajxf2c3', 'zone' => 'SEA']);
        $txHt->setRelation('service', new VipService(['kind' => VipService::KIND_GAME, 'category' => 'Heartopia', 'provider_category' => 'Games']));
        $this->assertSame('ajxf2c3|SEA', CustomerNoFormatter::format($txHt));
        $htSpec = DataTujuanField::spec('game_id_server');
        $this->assertTrue($htSpec['hasZone']);
        $this->assertTrue($htSpec['zoneRequired']);
        $this->assertTrue($htSpec['zoneDropdown']);

        // Gangstar Mirage City: UID|Server
        $txGmc = new VipTransaction(['kind' => VipService::KIND_GAME, 'category' => 'Gangstar Mirage City', 'target' => '136373', 'zone' => 'SouthEastAsia']);
        $txGmc->setRelation('service', new VipService(['kind' => VipService::KIND_GAME, 'category' => 'Gangstar Mirage City', 'provider_category' => 'Games']));
        $this->assertSame('136373|SouthEastAsia', CustomerNoFormatter::format($txGmc));

        // Legends of Runeterra: Riot ID (Name#Tag)
        $txLor = new VipTransaction(['kind' => VipService::KIND_GAME, 'category' => 'Legends of Runeterra', 'target' => 'testuser#123']);
        $txLor->setRelation('service', new VipService(['kind' => VipService::KIND_GAME, 'category' => 'Legends of Runeterra', 'provider_category' => 'Games']));
        $this->assertSame('testuser#123', CustomerNoFormatter::format($txLor));
    }

    public function test_wave2_batch1_category_images_and_local_webp_files_exist(): void
    {
        $images = config('digiflazz.category_images', []);
        $pending = config('digiflazz.category_images_pending', []);

        $this->assertArrayNotHasKey('Heartopia', $pending);

        foreach (self::WAVE2_BRANDS as $brand => $meta) {
            $slug = $meta['slug'];
            $expected = "assets/images/catalog/{$slug}.webp";
            $this->assertSame($expected, $images[$brand] ?? null, "category_images tidak sesuai untuk {$brand}");
            $this->assertFileExists(public_path($expected), "Master WebP tidak ditemukan untuk {$brand}");
            $this->assertFileExists(public_path("assets/images/catalog/thumbs/{$slug}.webp"), "Thumbnail WebP tidak ditemukan untuk {$brand}");
        }
    }

    public function test_wave2_batch1_pricing_and_status_only_fulfillment(): void
    {
        $samples = [
            ['brand' => 'Crossfire', 'modal' => 2308, 'expected_sell' => 2380],
            ['brand' => 'Crossfire', 'modal' => 1458793, 'expected_sell' => 1474000],
            ['brand' => 'Heartopia', 'modal' => 7985, 'expected_sell' => 8200],
            ['brand' => 'Heartopia', 'modal' => 1702297, 'expected_sell' => 1720000],
            ['brand' => 'Gangstar Mirage City', 'modal' => 14925, 'expected_sell' => 15300],
            ['brand' => 'Gangstar Mirage City', 'modal' => 1412893, 'expected_sell' => 1428000],
            ['brand' => 'Legends of Runeterra', 'modal' => 51878, 'expected_sell' => 53400],
            ['brand' => 'Legends of Runeterra', 'modal' => 207211, 'expected_sell' => 211500],
        ];

        $mapping = app(FulfillmentMapping::class);

        foreach ($samples as $s) {
            $sell = ProgressivePricing::calculateSellPrice($s['modal'], self::WAVE2_BRANDS[$s['brand']]['slug']);
            $this->assertSame($s['expected_sell'], $sell, "ProgressivePricing mismatch untuk {$s['brand']} modal {$s['modal']}");
            $this->assertGreaterThan($s['modal'], $sell);

            $svc = new VipService([
                'kind' => VipService::KIND_GAME,
                'category' => $s['brand'],
                'provider_category' => 'Games',
                'code' => 'pre-test-' . $s['modal'],
                'name' => $s['brand'] . ' Test',
            ]);
            $this->assertSame(FulfillmentResultType::STATUS_ONLY, $mapping->resolve($svc)->type);
        }
    }
}
