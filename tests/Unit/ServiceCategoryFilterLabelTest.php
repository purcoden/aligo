<?php

namespace Tests\Unit;

use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * ServiceCategory::filter_label — SATU sumber kebenaran dengan tab beranda
 * (StorefrontController::catalogTabs()), dipakai search() dan judul halaman
 * produk (kindLabel). Kategori tanpa assignment atau assigned ke filter
 * nonaktif harus jatuh ke label fallback sistem "Lainnya" — aturan yang SAMA
 * dengan catalogTabs(), supaya labelnya tidak pernah berbeda antar halaman.
 */
class ServiceCategoryFilterLabelTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        CatalogFilter::forgetFallbackLabelCache();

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
            $table->string('publisher', 120)->nullable();
            $table->string('slug', 190)->nullable();
            $table->foreignId('catalog_filter_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('service_categories');
        Schema::dropIfExists('catalog_filters');
        CatalogFilter::forgetFallbackLabelCache();
        parent::tearDown();
    }

    private function category(int $id, array $attrs = []): ServiceCategory
    {
        return ServiceCategory::query()->forceCreate(array_merge([
            'id' => $id, 'kind' => 'game', 'name' => "Cat {$id}", 'label' => "Cat {$id}",
            'slug' => "cat-{$id}", 'is_active' => true,
        ], $attrs));
    }

    public function test_filter_label_returns_the_assigned_active_filter_label(): void
    {
        $game = CatalogFilter::create(['label' => 'GAME', 'is_active' => true, 'sort_order' => 1]);
        $category = $this->category(1, ['catalog_filter_id' => $game->id]);

        $this->assertSame('GAME', $category->filter_label);
    }

    public function test_filter_label_falls_back_to_lainnya_when_unassigned(): void
    {
        CatalogFilter::ensureDefaults();
        $category = $this->category(1); // catalog_filter_id null

        $this->assertSame('Voucher & Layanan', $category->filter_label);
    }

    public function test_filter_label_falls_back_to_lainnya_when_assigned_filter_is_inactive(): void
    {
        CatalogFilter::ensureDefaults();
        $custom = CatalogFilter::create(['label' => 'Custom Mati', 'is_active' => false, 'sort_order' => 1]);
        $category = $this->category(1, ['catalog_filter_id' => $custom->id]);

        $this->assertSame('Voucher & Layanan', $category->filter_label);
    }

    public function test_fallback_label_reflects_admin_rename_of_lainnya(): void
    {
        CatalogFilter::ensureDefaults();
        CatalogFilter::where('key', CatalogFilter::FALLBACK_KEY)->update(['label' => 'Lain-lain']);
        CatalogFilter::forgetFallbackLabelCache();

        $category = $this->category(1);

        $this->assertSame('Lain-lain', $category->filter_label);
    }

    public function test_fallback_label_is_cached_after_first_lookup(): void
    {
        CatalogFilter::ensureDefaults();

        $this->assertSame('Voucher & Layanan', CatalogFilter::fallbackLabel());

        // Ubah label langsung di DB tanpa lewat forgetFallbackLabelCache() —
        // hasil yang sudah di-cache statis harus tetap dipakai sampai
        // cache-nya sengaja direset (perilaku yang diharapkan: satu query per
        // request, bukan per kategori).
        CatalogFilter::where('key', CatalogFilter::FALLBACK_KEY)->update(['label' => 'Berubah']);

        $this->assertSame('Voucher & Layanan', CatalogFilter::fallbackLabel(), 'masih dari cache, belum di-reset');

        CatalogFilter::forgetFallbackLabelCache();
        $this->assertSame('Berubah', CatalogFilter::fallbackLabel(), 'setelah cache direset, baca ulang dari DB');
    }

    /**
     * subtitle (baris kedua kartu katalog/popular card + hero halaman produk)
     * mengikuti filter_label yang sama dengan search()/kindLabel — dulu
     * memakai group_label (config lama), sekarang harus konsisten dengan tab
     * beranda.
     */
    public function test_subtitle_uses_filter_label_when_publisher_is_empty(): void
    {
        $game = CatalogFilter::create(['label' => 'GAME', 'is_active' => true, 'sort_order' => 1]);
        $category = $this->category(1, ['catalog_filter_id' => $game->id]);

        $this->assertSame('GAME', $category->subtitle);
    }

    public function test_subtitle_falls_back_to_lainnya_when_unassigned(): void
    {
        CatalogFilter::ensureDefaults();
        $category = $this->category(1); // catalog_filter_id null

        $this->assertSame('Voucher & Layanan', $category->subtitle);
    }

    public function test_subtitle_falls_back_to_lainnya_when_assigned_filter_is_inactive(): void
    {
        CatalogFilter::ensureDefaults();
        $custom = CatalogFilter::create(['label' => 'Custom Mati', 'is_active' => false, 'sort_order' => 1]);
        $category = $this->category(1, ['catalog_filter_id' => $custom->id]);

        $this->assertSame('Voucher & Layanan', $category->subtitle);
    }

    public function test_subtitle_prefers_publisher_over_filter_label_when_admin_has_filled_it(): void
    {
        $game = CatalogFilter::create(['label' => 'GAME', 'is_active' => true, 'sort_order' => 1]);
        $category = $this->category(1, ['catalog_filter_id' => $game->id, 'publisher' => 'Moonton']);

        $this->assertSame('Moonton', $category->subtitle);
    }

    public function test_fallback_label_does_not_query_per_category(): void
    {
        CatalogFilter::ensureDefaults();

        $this->category(1);
        $this->category(2);
        $this->category(3);

        DB::enableQueryLog();
        DB::flushQueryLog();

        foreach (ServiceCategory::all() as $category) {
            $category->filter_label;
        }

        $catalogFilterQueries = collect(DB::getQueryLog())
            ->filter(fn(array $log) => str_contains($log['query'], 'catalog_filters'));

        DB::disableQueryLog();

        $this->assertLessThanOrEqual(
            1,
            $catalogFilterQueries->count(),
            'fallbackLabel() harus di-cache statis, bukan query ulang tiap kategori'
        );
    }
}
