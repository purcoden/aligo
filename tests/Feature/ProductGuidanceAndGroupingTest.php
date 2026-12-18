<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductGuidanceAndGroupingTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_legends_groups_passes_and_diamonds_separately_with_account_guide(): void
    {
        $category = ServiceCategory::create([
            'kind'      => VipService::KIND_GAME,
            'name'      => 'MOBILE LEGENDS',
            'slug'      => 'mobile-legends',
            'label'     => 'Mobile Legends',
            'is_active' => true,
        ]);

        foreach ([
            ['code' => 'ML5', 'name' => 'MOBILE LEGENDS 5 Diamond', 'price' => 1800],
            ['code' => 'MLWDP', 'name' => 'MOBILE LEGENDS Weekly Diamond Pass', 'price' => 28000],
            ['code' => 'MLTWP', 'name' => 'Mobile Legends Twilight Pass (Indonesia)', 'price' => 150000],
        ] as $row) {
            VipService::create([
                'provider'            => VipService::PROVIDER_DIGIFLAZZ,
                'kind'                => VipService::KIND_GAME,
                'service_category_id' => $category->id,
                'category'            => $category->name,
                'code'                => $row['code'],
                'name'                => $row['name'],
                'price_basic'         => $row['price'] - 500,
                'sell_price'          => $row['price'],
                'status'              => 'available',
                'is_active'           => true,
                'unlimited_stock'     => true,
            ]);
        }

        $res = $this->get('/produk/mobile-legends');
        $res->assertOk();

        $detail = $res->viewData('detail');
        $this->assertIsArray($detail['accountGuide'] ?? null);
        $this->assertStringContainsString('Mobile Legends', $detail['accountGuide']['title']);
        $this->assertNotEmpty($detail['accountGuide']['steps']);

        $labels = array_column($detail['categories'], 'label');
        $this->assertSame(['Weekly Diamond Pass', 'Twilight Pass', 'Diamond'], $labels);
        $totalItems = array_sum(array_map(fn($g) => count($g['items']), $detail['categories']));
        $this->assertSame(3, $totalItems);
    }

    public function test_telkomsel_separates_pulsa_paket_data_and_telepon(): void
    {
        $category = ServiceCategory::create([
            'kind'      => VipService::KIND_PREPAID,
            'name'      => 'TELKOMSEL',
            'slug'      => 'telkomsel-2',
            'label'     => 'Telkomsel',
            'is_active' => true,
        ]);

        foreach ([
            ['code' => 'TSEL10', 'name' => 'Telkomsel 10.000', 'price' => 11500, 'type' => 'Umum'],
            ['code' => 'TSELD2', 'name' => 'Telkomsel Data 2 GB 30 Hari', 'price' => 25000, 'type' => 'Umum'],
            ['code' => 'TSELTEL', 'name' => 'Telkomsel Telepon Pas 10.000', 'price' => 12000, 'type' => 'Telepon Pas'],
        ] as $row) {
            VipService::create([
                'provider'            => VipService::PROVIDER_DIGIFLAZZ,
                'kind'                => VipService::KIND_PREPAID,
                'service_category_id' => $category->id,
                'category'            => $category->name,
                'code'                => $row['code'],
                'name'                => $row['name'],
                'price_basic'         => $row['price'] - 500,
                'sell_price'          => $row['price'],
                'status'              => 'available',
                'is_active'           => true,
                'unlimited_stock'     => true,
                'meta'                => ['type' => $row['type']],
            ]);
        }

        $res = $this->get('/produk/telkomsel-2');
        $res->assertOk();

        $detail = $res->viewData('detail');
        $this->assertStringContainsString('Telkomsel', $detail['accountGuide']['title']);

        $labels = array_column($detail['categories'], 'label');
        $this->assertSame(['Pulsa Reguler', 'Paket Data', 'Paket Telepon & SMS'], $labels);
    }
}
