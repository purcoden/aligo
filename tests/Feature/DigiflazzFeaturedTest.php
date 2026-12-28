<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DigiflazzFeaturedTest extends TestCase
{
    use RefreshDatabase;

    private array $brands = ['G1', 'G2', 'G3', 'G4', 'G5'];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'digiflazz.fulfillment_enabled' => false,
            'vipayment.enabled' => false,
            'vipayment.not_sellable' => [],   // daftar ID database tetap tidak boleh memengaruhi fixture (auto-increment berbeda tiap DB)
            'storefront.featured_categories' => ['G1', 'G2', 'G3', 'G4', 'G5', 'P1', 'P2', 'P3', 'P4', 'P5'],
        ]);
    }

    private function seedCatalog(): void
    {
        foreach (array_merge($this->brands, ['P1', 'P2', 'P3', 'P4', 'P5']) as $i => $name) {
            $kind = str_starts_with($name, 'G') ? 'game' : 'prepaid';
            $cat = ServiceCategory::create(['kind' => $kind, 'name' => $name, 'label' => $name, 'slug' => strtolower($name), 'is_active' => true, 'sort_order' => $i + 1, 'input_type' => 'game_id_zone']);

            foreach ([6000, 9000, 12000] as $n => $cost) {
                VipService::create([
                    'kind' => $kind, 'provider' => 'digiflazz', 'service_category_id' => $cat->id, 'code' => "{$name}-{$n}", 'category' => $name, 'name' => "{$name} {$cost}",
                    'price_basic' => $cost, 'price_premium' => $cost, 'price_special' => $cost, 'margin_type' => 'percent', 'margin_value' => 10,
                    'status' => 'available', 'is_active' => true,
                ]);
            }
        }

        // Satu SKU kosong di provider dan satu nonaktif: tidak boleh tampil sebagai produk tersedia.
        VipService::where('code', 'G1-0')->update(['status' => 'empty']);
        VipService::where('code', 'G2-0')->update(['is_active' => false]);
    }

    public function test_homepage_has_separate_featured_and_new_sections_with_honest_label_without_sales_data(): void
    {
        $this->seedCatalog();
        Http::fake();

        $html = $this->get('/')->assertOk()->getContent();

        // Terlaris dan Baru Dirilis adalah section tersendiri (kurasi, bukan klaim penjualan).
        $this->assertStringContainsString('id="terlaris"', $html);
        $this->assertStringContainsString('id="baru-dirilis"', $html);
        $this->assertStringNotContainsString('data-tgz-tab="terlaris"', $html);
        $this->assertStringNotContainsString('transaksi terbanyak', $html);   // tidak mengklaim penjualan tanpa data

        preg_match('/id="terlaris".*?<\/section>/s', $html, $m);
        $links = array_unique(array_map(fn ($l) => $l, preg_split('/\s+/', implode(' ', array_map(fn ($x) => $x, preg_match_all('/href="[^"]*\/produk\/([a-z0-9\-]+)"/', $m[0] ?? '', $mm) ? $mm[1] : [])))));
        $this->assertCount(10, array_filter($links));                           // 10 produk berbeda, tautan ke detail produk

        foreach (array_filter($links) as $slug) {
            $this->get("/produk/{$slug}")->assertOk();
        }

        Http::assertNothingSent();
    }

    public function test_popular_label_returns_only_when_real_sales_exist(): void
    {
        $this->seedCatalog();
        $svc = VipService::where('code', 'G3-1')->first();
        VipTransaction::create([
            'reference' => 'REAL-1', 'vip_service_id' => $svc->id, 'provider' => 'digiflazz', 'kind' => 'game', 'service_code' => $svc->code, 'service_name' => 'x',
            'target' => '1', 'quantity' => 1, 'cost_price' => 9000, 'sell_price' => 9900, 'payment_status' => 'paid', 'status' => VipTransaction::STATUS_SUCCESS,
        ]);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('transaksi terbanyak', $html);
        preg_match('/id="terlaris".*?<a class="tgz-pcard"[^>]*href="[^"]*\/produk\/([a-z0-9\-]+)"/s', $html, $m);
        $this->assertSame($svc->serviceCategory->slug, $m[1] ?? null);   // kategori dengan penjualan nyata tampil paling depan
    }

    public function test_default_featured_categories_config_matches_curated_ten_terlaris_order(): void
    {
        // Muat nilai default asli dari config/storefront.php (bukan override setUp)
        $storefrontConfig = require config_path('storefront.php');
        $configured = $storefrontConfig['featured_categories'] ?? [];

        $expectedNames = [
            'MOBILE LEGENDS',
            'FREE FIRE',
            'Magic Chess',
            'PUBG MOBILE',
            'Free Fire Max',
            'Arena Breakout',
            'Call of Duty MOBILE',
            'PLN Pascabayar',
            'TELKOMSEL',
            'DANA',
        ];

        $this->assertSame($expectedNames, $configured);
        $this->assertCount(10, array_unique(array_map('mb_strtolower', $configured)));

        config(['storefront.featured_categories' => $configured]);

        $catalog = [
            ['name' => 'MOBILE LEGENDS', 'label' => 'MOBILE LEGENDS', 'slug' => 'mobile-legends', 'kind' => 'game'],
            ['name' => 'FREE FIRE', 'label' => 'FREE FIRE', 'slug' => 'free-fire', 'kind' => 'game'],
            ['name' => 'Magic Chess', 'label' => 'Magic Chess', 'slug' => 'magic-chess', 'kind' => 'game'],
            ['name' => 'PUBG MOBILE', 'label' => 'PUBG MOBILE', 'slug' => 'pubg-mobile', 'kind' => 'game'],
            ['name' => 'Free Fire Max', 'label' => 'Free Fire Max', 'slug' => 'free-fire-max', 'kind' => 'game'],
            ['name' => 'Arena Breakout', 'label' => 'Arena Breakout', 'slug' => 'arena-breakout', 'kind' => 'game'],
            ['name' => 'Call of Duty MOBILE', 'label' => 'Call of Duty MOBILE', 'slug' => 'call-of-duty-mobile', 'kind' => 'game'],
            ['name' => 'PLN Pascabayar', 'label' => 'Tagihan Listrik PLN', 'slug' => 'pln-pascabayar', 'kind' => 'prepaid'],
            ['name' => 'TELKOMSEL', 'label' => 'TELKOMSEL', 'slug' => 'telkomsel', 'kind' => 'prepaid'],
            ['name' => 'DANA', 'label' => 'DANA', 'slug' => 'dana', 'kind' => 'prepaid'],
            // Produk lama yang masih ada di katalog utama, namun tidak boleh tampil di section Terlaris
            ['name' => 'XL', 'label' => 'XL', 'slug' => 'xl', 'kind' => 'prepaid'],
            ['name' => 'OVO', 'label' => 'OVO', 'slug' => 'ovo', 'kind' => 'prepaid'],
            ['name' => 'INDOSAT', 'label' => 'INDOSAT', 'slug' => 'indosat', 'kind' => 'prepaid'],
        ];

        foreach ($catalog as $i => $item) {
            $cat = ServiceCategory::create([
                'kind' => $item['kind'],
                'name' => $item['name'],
                'label' => $item['label'],
                'slug' => $item['slug'],
                'is_active' => true,
                'sort_order' => $i + 1,
                'input_type' => $item['kind'] === 'game' ? 'game_id_zone' : 'phone',
            ]);
            VipService::create([
                'kind' => $item['kind'],
                'provider' => 'digiflazz',
                'service_category_id' => $cat->id,
                'code' => 'SKU-'.$i,
                'category' => $item['name'],
                'name' => $item['label'].' 10000',
                'price_basic' => 10000,
                'price_premium' => 10000,
                'price_special' => 10000,
                'margin_type' => 'percent',
                'margin_value' => 10,
                'status' => 'available',
                'is_active' => true,
            ]);
        }

        Http::fake();
        $html = $this->get('/')->assertOk()->getContent();

        preg_match('/id="terlaris".*?<\/section>/s', $html, $section);
        $this->assertNotEmpty($section[0] ?? '');

        preg_match_all('/href="[^"]*\/produk\/([a-z0-9\-]+)"/', $section[0], $matches);
        $actualSlugs = $matches[1] ?? [];

        $expectedSlugs = [
            'mobile-legends',
            'free-fire',
            'magic-chess',
            'pubg-mobile',
            'free-fire-max',
            'arena-breakout',
            'call-of-duty-mobile',
            'pln-pascabayar',
            'telkomsel',
            'dana',
        ];

        $this->assertSame($expectedSlugs, $actualSlugs);

        // Produk lama tetap tidak muncul di section Terlaris, tetapi halaman produknya tetap hidup di katalog utama
        foreach (['xl', 'ovo', 'indosat'] as $removedSlug) {
            $this->assertNotContains($removedSlug, $actualSlugs);
            $this->get("/produk/{$removedSlug}")->assertOk();
        }

        // Semua 10 route produk Terlaris valid (HTTP 200)
        foreach ($expectedSlugs as $slug) {
            $this->get("/produk/{$slug}")->assertOk();
        }
    }
}
