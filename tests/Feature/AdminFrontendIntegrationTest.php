<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\CatalogFilter;
use App\Models\Role;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminFrontendIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Digiflazz = satu-satunya provider operasional; fulfillment dibuka hanya di test ini.
        config(['digiflazz.fulfillment_enabled' => true]);
    }

    private function createAdminWithModules(array $slugs): User
    {
        $role = Role::create(['name' => 'Administrator']);

        foreach ($slugs as $slug) {
            $moduleId = DB::table('modules')->where('slug', $slug)->value('id');
            if (!$moduleId) {
                $moduleId = DB::table('modules')->insertGetId([
                    'name' => ucfirst($slug),
                    'slug' => $slug,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('role_permissions')->updateOrInsert(
                ['role_id' => $role->id, 'module_id' => $moduleId],
                [
                    'can_view' => 1,
                    'can_create' => 1,
                    'can_edit' => 1,
                    'can_delete' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }

        return User::factory()->create(['role_id' => $role->id]);
    }

    public function test_banner_changes_in_database_reflect_immediately_on_storefront(): void
    {
        $banner = Banner::create([
            'title' => 'Promo Akhir Tahun FAVOR',
            'link' => 'https://favor.test/promo',
            'image_path' => '/assets/topupgamez/banners/hero-1.webp',
            'priority' => 1,
            'is_active' => true,
        ]);

        // Slider /topup kini memakai lima banner promo FAVOR (config/favor_banners.php);
        // banner lama dari database tidak lagi dirender di area slider.
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('Promo Akhir Tahun FAVOR', $html);
        $this->assertStringNotContainsString('https://favor.test/promo', $html);
        $this->assertSame(4, preg_match_all('/class="fpc__slide/', $html));
        foreach (['topup-game', 'mobile-legends', 'game-populer', 'promo-favor'] as $key) {
            $this->assertStringContainsString("banner-{$key}-desktop.webp", $html);
            $this->assertStringContainsString("banner-{$key}-mobile.webp", $html);
        }
        $this->assertStringNotContainsString('banner-pulsa-data-desktop.webp', $html);
        $this->assertStringNotContainsString('banner-pulsa-data-mobile.webp', $html);
        $this->assertStringNotContainsString('banner-wdp-aligo-desktop.webp', $html);
        $this->assertStringNotContainsString('banner-wdp-aligo-mobile.webp', $html);

        $banner->update(['is_active' => false]);
        $this->get('/')->assertOk()->assertDontSee('Promo Akhir Tahun FAVOR');
    }

    public function test_product_category_filter_and_price_updates_reflect_on_storefront_and_product_page(): void
    {
        $filter = CatalogFilter::create([
            'key' => 'voucher-eksklusif',
            'label' => 'Voucher Eksklusif',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $category = ServiceCategory::create([
            'kind' => 'game',
            'slug' => 'favor-legends-test',
            'name' => 'Favor Legends',
            'label' => 'Favor Legends',
            'publisher' => 'Game',
            'image_path' => '/assets/topupgamez/products/mobile-legends-indonesia.webp',
            'image_thumb' => '/assets/topupgamez/products/mobile-legends-indonesia.webp',
            'catalog_filter_id' => $filter->id,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $service = VipService::create([
            'kind' => 'game',
            'provider' => 'digiflazz',
            'service_category_id' => $category->id,
            'code' => 'FAVOR_LEG_100',
            'category' => 'Favor Legends',
            'name' => '100 Diamonds Favor',
            'price_basic' => 20000,
            'price_premium' => 21000,
            'price_special' => 20500,
            'margin_type' => 'flat',
            'margin_value' => 5000,
            'status' => 'available',
            'is_active' => true,
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('Favor Legends');

        $this->get('/produk/favor-legends-test')
            ->assertOk()
            ->assertSee('100 Diamonds Favor')
            ->assertSee('25.000');

        // Simulasi perubahan margin harga oleh Admin -> sell_price otomatis dihitung ulang
        $service->update(['margin_value' => 9500]);

        $this->get('/produk/favor-legends-test')
            ->assertOk()
            ->assertSee('29.500');
    }

    public function test_admin_auth_permissions_and_transaction_invoice_lookup_integration(): void
    {
        // Guest tidak boleh mengakses halaman admin
        $this->get('/admin/dashboard')->assertRedirect('/admin/login');

        // Admin dengan permission dapat membuka modul admin utama
        $admin = $this->createAdminWithModules([
            'dashboard',
            'banners',
            'catalog-filters',
            'transactions',
        ]);

        $this->actingAs($admin)->get('/admin/banners')->assertOk();
        $this->actingAs($admin)->get('/admin/catalog-filters')->assertOk();
        $this->actingAs($admin)->get('/admin/transactions')->assertOk();

        // Transaksi di database terbaca oleh halaman Cek Transaksi publik
        $trx = VipTransaction::create([
            'reference' => 'FVR-TEST-99001',
            'kind' => 'game',
            'service_code' => 'MLBB_TEST',
            'service_name' => 'Weekly Diamond Pass',
            'category' => 'Mobile Legends Indonesia',
            'target' => '123456789',
            'target_extra' => '1234',
            'quantity' => 1,
            'cost_price' => 25000,
            'sell_price' => 28000,
            'profit' => 3000,
            'payment_method' => 'QRIS',
            'payment_status' => 'PAID',
            'status' => 'success',
        ]);

        $this->get('/invoices')
            ->assertOk()
            ->assertSee('Cek Transaksi');

        $this->getJson('/invoices/cari?reference=' . $trx->reference)
            ->assertOk();
    }
}
