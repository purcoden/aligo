<?php

namespace Tests\Feature;

use App\Http\Controllers\Store\StorefrontController;
use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * StorefrontController::catalogTabs() sekarang dibangun dari CatalogFilter
 * (database), bukan lagi config('catalog_groups.groups'). Test ini
 * memverifikasi: tab hanya dari filter AKTIF (urut sort_order), kategori
 * tanpa assignment ATAU assignment ke filter nonaktif/terhapus selalu jatuh
 * ke fallback "Lainnya", dan fallback itu tidak pernah kosong dari tab
 * walau di-nonaktifkan langsung di DB.
 */
class CatalogTabsFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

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
            $table->foreignId('catalog_filter_id')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('vip_services', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 24)->default('digiflazz');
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

    private function tabs(): array
    {
        $method = new \ReflectionMethod(StorefrontController::class, 'catalogTabs');

        return $method->invoke(app(StorefrontController::class));
    }

    public function test_categories_are_bucketed_by_their_assigned_filter(): void
    {
        $game = CatalogFilter::create(['label' => 'GAME', 'is_active' => true, 'sort_order' => 1]);
        $voucher = CatalogFilter::create(['label' => 'VOUCHER', 'is_active' => true, 'sort_order' => 2]);

        $this->category(1, ['catalog_filter_id' => $game->id]);
        $this->sellableService(1);
        $this->category(2, ['catalog_filter_id' => $voucher->id]);
        $this->sellableService(2);

        $tabs = $this->tabs();

        $this->assertArrayHasKey('game', $tabs);
        $this->assertArrayHasKey('voucher', $tabs);
        $this->assertSame(1, $tabs['game']['categories']->pluck('id')->first());
        $this->assertSame(2, $tabs['voucher']['categories']->pluck('id')->first());
    }

    public function test_unassigned_category_falls_back_to_lainnya(): void
    {
        CatalogFilter::ensureDefaults();

        $this->category(1); // catalog_filter_id null
        $this->sellableService(1);

        $tabs = $this->tabs();

        $this->assertArrayHasKey(CatalogFilter::FALLBACK_KEY, $tabs);
        $this->assertSame([1], $tabs[CatalogFilter::FALLBACK_KEY]['categories']->pluck('id')->all());
    }

    public function test_category_assigned_to_an_inactive_filter_still_falls_back_to_lainnya(): void
    {
        $custom = CatalogFilter::create(['label' => 'Custom', 'is_active' => false, 'sort_order' => 1]);

        $this->category(1, ['catalog_filter_id' => $custom->id]);
        $this->sellableService(1);

        $tabs = $this->tabs();

        $this->assertArrayNotHasKey($custom->key, $tabs, 'filter nonaktif tidak boleh jadi tab sendiri');
        $this->assertArrayHasKey(CatalogFilter::FALLBACK_KEY, $tabs);
        $this->assertSame([1], $tabs[CatalogFilter::FALLBACK_KEY]['categories']->pluck('id')->all());
    }

    public function test_lainnya_tab_always_appears_even_if_toggled_inactive_directly_in_db(): void
    {
        // Guard normal ada di CatalogFilterController::toggle(); test ini
        // memastikan catalogTabs() SENDIRI tidak bergantung pada guard itu —
        // andai baris fallback nonaktif lewat jalur lain, kategori yang
        // jatuh ke sana tetap harus tampil, bukan hilang total.
        CatalogFilter::ensureDefaults();
        CatalogFilter::where('key', CatalogFilter::FALLBACK_KEY)->update(['is_active' => false]);

        $this->category(1); // tidak diassign apa pun
        $this->sellableService(1);

        $tabs = $this->tabs();

        $this->assertArrayHasKey(CatalogFilter::FALLBACK_KEY, $tabs);
        $this->assertSame([1], $tabs[CatalogFilter::FALLBACK_KEY]['categories']->pluck('id')->all());
    }

    public function test_inactive_filter_produces_no_tab_when_no_category_falls_back_to_it(): void
    {
        $game = CatalogFilter::create(['label' => 'GAME', 'is_active' => true, 'sort_order' => 1]);
        CatalogFilter::create(['label' => 'Sepi', 'is_active' => true, 'sort_order' => 2]);

        $this->category(1, ['catalog_filter_id' => $game->id]);
        $this->sellableService(1);

        $tabs = $this->tabs();

        $this->assertArrayHasKey('game', $tabs);
        $this->assertArrayNotHasKey('sepi', $tabs, 'tab tanpa kategori tidak boleh dirender');
    }

    public function test_tab_order_follows_filter_sort_order(): void
    {
        $b = CatalogFilter::create(['label' => 'B', 'is_active' => true, 'sort_order' => 2]);
        $a = CatalogFilter::create(['label' => 'A', 'is_active' => true, 'sort_order' => 1]);

        $this->category(1, ['catalog_filter_id' => $b->id]);
        $this->sellableService(1);
        $this->category(2, ['catalog_filter_id' => $a->id]);
        $this->sellableService(2);

        $keys = array_keys($this->tabs());

        $this->assertSame(['a', 'b'], $keys);
    }

    /**
     * catalogTabs() memberi makan kartu katalog di beranda (subtitle ->
     * filter_label untuk setiap kategori). Query kategori di dalamnya harus
     * eager-load `catalogFilter`, sama seperti StorefrontController::search()
     * — kalau tidak, memuat subtitle tiap kartu jadi N+1 di halaman yang
     * paling sering diakses.
     */
    public function test_categories_from_tabs_do_not_n_plus_one_when_reading_subtitle(): void
    {
        $game = CatalogFilter::create(['label' => 'GAME', 'is_active' => true, 'sort_order' => 1]);

        foreach (range(1, 5) as $i) {
            $this->category($i, ['catalog_filter_id' => $game->id]);
            $this->sellableService($i);
        }
        $this->category(6); // tanpa assignment -> lewat jalur fallbackLabel()
        $this->sellableService(6);

        $tabs = $this->tabs();
        $categories = collect($tabs)->flatMap(fn(array $tab) => $tab['categories']);

        \Illuminate\Support\Facades\DB::enableQueryLog();
        \Illuminate\Support\Facades\DB::flushQueryLog();

        $subtitles = $categories->map(fn(ServiceCategory $c) => $c->subtitle);

        $catalogFilterQueries = collect(\Illuminate\Support\Facades\DB::getQueryLog())
            ->filter(fn(array $log) => str_contains($log['query'], 'catalog_filters'));

        \Illuminate\Support\Facades\DB::disableQueryLog();

        $this->assertCount(6, $subtitles);
        $this->assertContains('GAME', $subtitles);
        $this->assertContains(CatalogFilter::fallbackLabel(), $subtitles);
        $this->assertLessThanOrEqual(
            1,
            $catalogFilterQueries->count(),
            'catalogTabs() harus eager-load catalogFilter, bukan query ulang tiap kartu'
        );
    }
}
