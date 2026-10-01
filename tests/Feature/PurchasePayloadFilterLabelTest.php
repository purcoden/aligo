<?php

namespace Tests\Feature;

use App\Http\Controllers\Store\StorefrontController;
use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsFlashSaleSchema;
use Tests\TestCase;

/**
 * purchasePayload()['kindLabel'] (dipakai judul halaman produk & og:title —
 * lihat resources/views/store/product.blade.php) sekarang harus mengikuti
 * ServiceCategory::filter_label (CatalogFilter), SATU sumber kebenaran dengan
 * tab beranda dan search(), bukan lagi group_label config lama.
 *
 * Kategori/layanan dibangun sebagai objek murni (tanpa DB) — pola sama dengan
 * PurchasePayloadDataTujuanTest. Hanya path fallback (kategori belum
 * di-assign) yang butuh tabel catalog_filters nyata karena
 * CatalogFilter::fallbackLabel() melakukan query.
 */
class PurchasePayloadFilterLabelTest extends TestCase
{
    use BuildsFlashSaleSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFlashSaleSchema();

        CatalogFilter::forgetFallbackLabelCache();

        // purchasePayload() ikut memanggil PaymentChannelCatalog::forStorefront()
        // -> PaymentSetting::current() (tabel kosong cukup, jatuh ke instance
        // default) dan grup Transfer Manual membaca manual_transfer_accounts
        // (tabel kosong -> daftar rekening kosong, tidak masalah untuk test ini).
        Schema::dropIfExists('payment_settings');
        Schema::create('payment_settings', fn(Blueprint $table) => $table->id());

        Schema::dropIfExists('manual_transfer_accounts');
        Schema::create('manual_transfer_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('priority')->default(1);
            $table->boolean('is_active')->default(true);
        });

        Schema::dropIfExists('catalog_filters');
        Schema::create('catalog_filters', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('label', 120);
            $table->unsignedInteger('sort_order')->default(1);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('payment_settings');
        Schema::dropIfExists('manual_transfer_accounts');
        Schema::dropIfExists('catalog_filters');
        CatalogFilter::forgetFallbackLabelCache();
        parent::tearDown();
    }

    private function payload(ServiceCategory $category, VipService ...$services): array
    {
        $method = new \ReflectionMethod(StorefrontController::class, 'purchasePayload');
        $method->setAccessible(true);

        return $method->invoke(app(StorefrontController::class), $category, new Collection($services));
    }

    private function category(array $attrs): ServiceCategory
    {
        $c = new ServiceCategory(array_merge(['kind' => 'game', 'label' => 'Test', 'slug' => 'test-cat'], $attrs));
        $c->id = $attrs['id'] ?? 900001;

        return $c;
    }

    private function service(int $categoryId, array $attrs = []): VipService
    {
        $s = new VipService(array_merge([
            'kind' => 'game', 'code' => 'X1', 'category' => 'Test', 'name' => '100 Diamonds',
            'price_basic' => 1000, 'sell_price' => 1100, 'status' => 'available', 'is_active' => true,
            'margin_type' => 'flat', 'margin_value' => 0,
        ], $attrs));
        $s->service_category_id = $categoryId;

        return $s;
    }

    public function test_kind_label_uses_the_assigned_active_catalog_filter(): void
    {
        $filter = new CatalogFilter(['label' => 'GAME', 'is_active' => true]);

        $category = $this->category(['id' => 900020, 'label' => 'Mobile Legends A', 'input_type' => 'game_id']);
        $category->setRelation('catalogFilter', $filter);

        $payload = $this->payload($category, $this->service(900020));

        $this->assertSame('GAME', $payload['kindLabel']);
    }

    public function test_kind_label_falls_back_to_lainnya_when_category_has_no_active_filter(): void
    {
        CatalogFilter::ensureDefaults();

        $category = $this->category(['id' => 900021, 'label' => 'Kategori Baru', 'input_type' => 'game_id']);
        $category->setRelation('catalogFilter', null);

        $payload = $this->payload($category, $this->service(900021));

        $this->assertSame('Lainnya', $payload['kindLabel']);
    }

    public function test_kind_label_ignores_an_inactive_assigned_filter(): void
    {
        CatalogFilter::ensureDefaults();
        $inactive = new CatalogFilter(['label' => 'Custom Mati', 'is_active' => false]);

        $category = $this->category(['id' => 900022, 'label' => 'Kategori Lama', 'input_type' => 'game_id']);
        $category->setRelation('catalogFilter', $inactive);

        $payload = $this->payload($category, $this->service(900022));

        $this->assertSame('Lainnya', $payload['kindLabel']);
    }
}
