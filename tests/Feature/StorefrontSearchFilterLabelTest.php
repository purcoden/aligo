<?php

namespace Tests\Feature;

use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsFlashSaleSchema;
use Tests\TestCase;

/**
 * GET /katalog/cari (StorefrontController::search()) — tag "kind" pada hasil
 * pencarian sekarang harus mengikuti CatalogFilter (App\Models\CatalogFilter),
 * SATU sumber kebenaran dengan tab beranda, bukan lagi group_label
 * (config('catalog_groups.php')). Juga memverifikasi eager-load
 * `catalogFilter` benar-benar mencegah N+1 atas banyak kategori sekaligus.
 */
class StorefrontSearchFilterLabelTest extends TestCase
{
    use BuildsFlashSaleSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFlashSaleSchema(); // search() menempelkan lencana Flash Sale di luar cache

        CatalogFilter::forgetFallbackLabelCache();
        Cache::forget('storefront.search-index');
        Config::set('vipayment.not_sellable', []);

        Schema::dropIfExists('vip_services');
        Schema::dropIfExists('service_categories');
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

        Schema::create('service_categories', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16)->default('game');
            $table->string('name', 120);
            $table->string('label', 120)->nullable();
            $table->string('slug', 190)->nullable();
            $table->string('image_path', 255)->nullable();
            $table->string('image_thumb', 255)->nullable();
            $table->foreignId('catalog_filter_id')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('vip_services', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16)->default('game');
            $table->unsignedBigInteger('service_category_id')->nullable();
            $table->string('code', 64);
            $table->string('category', 120)->default('-');
            $table->string('name', 255);
            $table->longText('meta')->nullable();
            $table->integer('sell_price')->default(0);
            $table->string('status', 16)->default('available');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('vip_services');
        Schema::dropIfExists('service_categories');
        Schema::dropIfExists('catalog_filters');
        CatalogFilter::forgetFallbackLabelCache();
        Cache::forget('storefront.search-index');
        parent::tearDown();
    }

    private function category(int $id, array $attrs = []): ServiceCategory
    {
        return ServiceCategory::query()->forceCreate(array_merge([
            'id' => $id, 'kind' => 'game', 'name' => "Cat {$id}", 'label' => "Cat {$id}",
            'slug' => "cat-{$id}", 'is_active' => true,
        ], $attrs));
    }

    private function sellableService(int $categoryId): void
    {
        VipService::query()->forceCreate([
            'kind' => 'game', 'service_category_id' => $categoryId, 'code' => 'S' . uniqid(),
            'name' => 'SKU', 'meta' => ['joki' => false],
            'status' => 'available', 'is_active' => true, 'sell_price' => 1000,
        ]);
    }

    public function test_search_kind_tag_uses_the_assigned_catalog_filter_label(): void
    {
        $game = CatalogFilter::create(['label' => 'GAME', 'is_active' => true, 'sort_order' => 1]);

        $this->category(1, ['label' => 'Mobile Legends A', 'catalog_filter_id' => $game->id]);
        $this->sellableService(1);

        $response = $this->getJson(route('storefront.search'));

        $response->assertOk();
        $item = collect($response->json())->firstWhere('slug', 'cat-1');

        $this->assertNotNull($item);
        $this->assertSame('GAME', $item['kind']);
    }

    public function test_search_kind_tag_falls_back_to_lainnya_for_unassigned_category(): void
    {
        CatalogFilter::ensureDefaults();

        $this->category(1, ['label' => 'Kategori Baru']);
        $this->sellableService(1);

        $response = $this->getJson(route('storefront.search'));

        $item = collect($response->json())->firstWhere('slug', 'cat-1');

        $this->assertNotNull($item);
        $this->assertSame('Lainnya', $item['kind']);
    }

    public function test_search_does_not_n_plus_one_the_catalog_filter_relation(): void
    {
        $game = CatalogFilter::create(['label' => 'GAME', 'is_active' => true, 'sort_order' => 1]);
        $voucher = CatalogFilter::create(['label' => 'VOUCHER', 'is_active' => true, 'sort_order' => 2]);

        foreach (range(1, 10) as $i) {
            $this->category($i, ['catalog_filter_id' => $i % 2 === 0 ? $game->id : $voucher->id]);
            $this->sellableService($i);
        }
        // Satu kategori tanpa assignment sekalian, supaya jalur fallbackLabel() ikut teruji.
        $this->category(11);
        $this->sellableService(11);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $response = $this->getJson(route('storefront.search'));

        $catalogFilterQueries = collect(DB::getQueryLog())
            ->filter(fn(array $log) => str_contains($log['query'], 'catalog_filters'));

        DB::disableQueryLog();

        $response->assertOk();
        $this->assertCount(11, $response->json());
        $this->assertLessThanOrEqual(
            2,
            $catalogFilterQueries->count(),
            'eager-load catalogFilter harus menghasilkan query flat, bukan satu per kategori (11 kategori di sini)'
        );
    }

    public function test_search_index_exposes_keywords_without_touching_price_or_sku_fields(): void
    {
        $this->category(1, ['name' => 'Mobile Legends A', 'label' => 'Mobile Legends A', 'slug' => 'mobile-legends-a']);
        $this->sellableService(1);

        $item = collect($this->getJson(route('storefront.search'))->json())->firstWhere('slug', 'mobile-legends-a');

        $this->assertNotNull($item);
        $this->assertContains('mlbb', $item['keywords']);
        $this->assertContains('diamond ml', $item['keywords']);
        $this->assertSame(['name', 'slug', 'kind', 'image', 'url', 'keywords', 'flash'], array_keys($item));
    }

    public function test_aliases_never_make_ineligible_categories_searchable_or_purchasable(): void
    {
        // Alias dipetakan dari NAMA (kesiapan); kelayakan tampil ditentukan ServiceCategory::storefront().
        $this->category(1, ['name' => 'Free Fire', 'label' => 'Free Fire', 'slug' => 'ff-aktif']);
        $this->sellableService(1);

        $this->category(2, ['name' => 'Mobile Legends Nonaktif', 'label' => 'Mobile Legends Nonaktif', 'slug' => 'ml-nonaktif', 'is_active' => false]);
        $this->sellableService(2);

        $this->category(3, ['name' => 'Free Fire Vilog', 'label' => 'Free Fire Vilog', 'slug' => 'ff-vilog']);
        $this->sellableService(3);

        $this->category(4, ['name' => 'Valorant Tanpa Layanan', 'label' => 'Valorant Tanpa Layanan', 'slug' => 'valo-kosong']); // tak ada layanan

        $this->category(5, ['name' => 'PUBG Diblokir', 'label' => 'PUBG Diblokir', 'slug' => 'pubg-blokir']);
        $this->sellableService(5);
        Config::set('vipayment.not_sellable', [5]);
        Cache::forget('storefront.search-index');

        $slugs = collect($this->getJson(route('storefront.search'))->json())->pluck('slug')->all();

        $this->assertSame(['ff-aktif'], $slugs);

        // Alias tetap terhitung untuk produk aktif, dan halaman produk nonaktif/terblokir tidak bisa dibuka.
        $item = collect($this->getJson(route('storefront.search'))->json())->firstWhere('slug', 'ff-aktif');
        $this->assertContains('diamond ff', $item['keywords']);
        $this->get('/produk/ml-nonaktif')->assertNotFound();
        $this->get('/produk/pubg-blokir')->assertNotFound();
    }
}
