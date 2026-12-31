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
        $this->assertSame(['Weekly Diamond Pass', 'Diamond'], $labels);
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

    public function test_account_guide_help_button_is_compact_minimalist_question_icon_across_desktop_and_mobile(): void
    {
        $js = file_get_contents(public_path('assets/js/purchase-panel.js'));
        $this->assertIsString($js);
        $this->assertStringContainsString('pp-guide-trigger pp-guide-trigger--icon', $js);
        $this->assertStringContainsString('pp-guide-trigger__icon', $js);
        $this->assertStringContainsString('data-role="pp-guide-open"', $js);
        $this->assertStringContainsString('openAccountGuideModal(guide)', $js);

        $css = file_get_contents(public_path('assets/css/storefront.css'));
        $this->assertIsString($css);
        $this->assertStringContainsString('.pp-guide-trigger--icon', $css);
        $this->assertStringContainsString('.pp-guide-trigger--icon::after', $css);
        $this->assertStringContainsString('.ag-scope .pp-guide-trigger--icon', $css);
        $this->assertStringNotContainsString(".ag-scope .pp-guide-trigger {\n        min-width: 36px;", $css);

        $minCss = file_get_contents(public_path('assets/dist/storefront.min.css'));
        $this->assertIsString($minCss);
        $this->assertStringContainsString('.pp-guide-trigger--icon', $minCss);
    }

    public function test_delta_force_garena_malaysia_catalog_artwork_meets_aligo_webp_dimensions(): void
    {
        $master = public_path('assets/images/catalog/delta-force-garena-malaysia-v2.webp');
        $thumb = public_path('assets/images/catalog/thumbs/delta-force-garena-malaysia-v2.webp');

        $this->assertFileExists($master);
        $this->assertFileExists($thumb);

        $masterInfo = getimagesize($master);
        $thumbInfo = getimagesize($thumb);

        $this->assertSame(1005, $masterInfo[0]);
        $this->assertSame(1350, $masterInfo[1]);
        $this->assertSame('image/webp', $masterInfo['mime']);

        $this->assertSame(320, $thumbInfo[0]);
        $this->assertSame(430, $thumbInfo[1]);
        $this->assertSame('image/webp', $thumbInfo['mime']);
    }
}
