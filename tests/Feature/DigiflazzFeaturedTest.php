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
}
