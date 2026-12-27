<?php

namespace Tests\Unit;

use App\Models\CatalogFilter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Model CatalogFilter (Filter Katalog) — 3 default (GAME/STREAMING/VOUCHER) +
 * fallback sistem "Lainnya" dibuat otomatis & idempotent, urutan/geser
 * mengikuti pola ManualTransferAccount/Banner persis.
 */
class CatalogFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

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
        Schema::dropIfExists('catalog_filters');
        parent::tearDown();
    }

    public function test_ensure_defaults_creates_exactly_the_three_defaults_plus_fallback(): void
    {
        $filters = CatalogFilter::ensureDefaults();

        $this->assertCount(5, $filters);
        $this->assertSame(5, CatalogFilter::count());

        $byKey = collect($filters)->keyBy('key');

        $this->assertSame('Semua', $byKey['semua']->label);
        $this->assertSame('Game', $byKey['game']->label);
        $this->assertSame('E-Wallet', $byKey['e-wallet']->label);
        $this->assertSame('Internet & Pulsa', $byKey['internet-pulsa']->label);
        $this->assertSame('Voucher & Layanan', $byKey[CatalogFilter::FALLBACK_KEY]->label);

        foreach ($byKey as $filter) {
            $this->assertTrue($filter->is_system, "{$filter->key} harus is_system");
            $this->assertTrue($filter->is_active, "{$filter->key} harus aktif secara default");
        }

        $this->assertTrue($byKey[CatalogFilter::FALLBACK_KEY]->is_fallback);
        $this->assertFalse($byKey['game']->is_fallback);
    }

    public function test_ensure_defaults_is_idempotent_and_never_overwrites_admin_changes(): void
    {
        CatalogFilter::ensureDefaults();

        // Admin mengubah label & menonaktifkan GAME.
        CatalogFilter::where('key', 'game')->update(['label' => 'Game & Streaming', 'is_active' => false]);

        CatalogFilter::ensureDefaults();
        CatalogFilter::ensureDefaults();

        $this->assertSame(5, CatalogFilter::count(), 'panggilan berulang tidak boleh membuat duplikat');

        $game = CatalogFilter::where('key', 'game')->first();
        $this->assertSame('Game & Streaming', $game->label, 'perubahan Admin tidak boleh ditimpa ulang');
        $this->assertFalse($game->is_active);
    }

    public function test_custom_filter_gets_a_unique_slug_key_from_its_label(): void
    {
        CatalogFilter::ensureDefaults();

        $filter = CatalogFilter::create(['label' => 'Sosial Media', 'is_active' => true, 'sort_order' => 1]);
        $this->assertSame('sosial-media', $filter->key);
        $this->assertFalse($filter->is_system);
        $this->assertFalse($filter->is_fallback);

        // Nama sama -> key kedua tidak boleh bentrok (unique constraint).
        $second = CatalogFilter::create(['label' => 'Sosial Media', 'is_active' => true, 'sort_order' => 2]);
        $this->assertSame('sosial-media-2', $second->key);
    }

    public function test_key_stays_fixed_after_label_is_renamed(): void
    {
        $filter = CatalogFilter::create(['label' => 'Voucher Belanja', 'is_active' => true, 'sort_order' => 1]);
        $originalKey = $filter->key;

        $filter->update(['label' => 'Voucher Belanja & Retail']);

        $this->assertSame($originalKey, $filter->fresh()->key);
    }

    public function test_move_swaps_sort_order_with_the_nearest_neighbour(): void
    {
        $a = CatalogFilter::create(['label' => 'A', 'is_active' => true, 'sort_order' => 1]);
        $b = CatalogFilter::create(['label' => 'B', 'is_active' => true, 'sort_order' => 2]);
        $c = CatalogFilter::create(['label' => 'C', 'is_active' => true, 'sort_order' => 3]);

        $this->assertTrue($b->move('up'));
        $this->assertSame(1, $b->fresh()->sort_order);
        $this->assertSame(2, $a->fresh()->sort_order);
        $this->assertSame(3, $c->fresh()->sort_order);

        $this->assertFalse($b->move('up'), 'B sudah menjadi paling atas setelah ditukar dengan A');
    }

    public function test_move_returns_false_at_the_boundary(): void
    {
        $a = CatalogFilter::create(['label' => 'A', 'is_active' => true, 'sort_order' => 1]);
        CatalogFilter::create(['label' => 'B', 'is_active' => true, 'sort_order' => 2]);

        $this->assertFalse($a->move('up'), 'sudah di urutan teratas');
    }

    public function test_resequence_removes_gaps_and_duplicates(): void
    {
        CatalogFilter::create(['label' => 'A', 'is_active' => true, 'sort_order' => 5]);
        CatalogFilter::create(['label' => 'B', 'is_active' => true, 'sort_order' => 5]);
        CatalogFilter::create(['label' => 'C', 'is_active' => true, 'sort_order' => 10]);

        CatalogFilter::resequence();

        $orders = CatalogFilter::query()->ordered()->pluck('sort_order')->all();
        $this->assertSame([1, 2, 3], $orders);
    }
}
