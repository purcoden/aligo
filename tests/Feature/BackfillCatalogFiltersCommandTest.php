<?php

namespace Tests\Feature;

use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * `php artisan catalog-filters:backfill` — mengisi catalog_filter_id kategori
 * LAMA (belum di-assign Admin) dari grup config/catalog_groups.php lewat
 * ServiceCategory::group_key. HANYA menyentuh baris catalog_filter_id NULL —
 * idempotent, dan tidak pernah menimpa assignment manual Admin.
 *
 * Kategori dipilih dari id yang MEMANG terdaftar eksplisit di
 * config/catalog_groups.php 'by_id' (1 Mobile Legends -> topup-game,
 * 106 Netflix Premium -> streaming, 4 Voucher Roblox -> voucher,
 * 77 Likee -> sosmed, 45 eFootball 2023 Vilog -> game-login,
 * 154 BAKMI GM -> retail) supaya resolusi group_key deterministik tanpa
 * menyentuh cabang meta-type prepaid (butuh query vip_services nyata).
 */
class BackfillCatalogFiltersCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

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
            $table->text('server_options')->nullable();
            $table->string('input_type', 64)->nullable();
            $table->foreignId('catalog_filter_id')->nullable();
            $table->string('slug', 190)->nullable();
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
        parent::tearDown();
    }

    private function category(int $id, string $kind, string $name): ServiceCategory
    {
        return ServiceCategory::query()->forceCreate([
            'id' => $id, 'kind' => $kind, 'name' => $name, 'label' => $name,
            'slug' => 'cat-' . $id, 'is_active' => true,
        ]);
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->category(1, 'game', 'Mobile Legends');

        $this->artisan('catalog-filters:backfill --dry-run')
            ->assertExitCode(0)
            ->expectsOutputToContain('DRY-RUN');

        $this->assertNull(ServiceCategory::find(1)->catalog_filter_id);
    }

    public function test_dry_run_also_creates_the_default_filters_so_the_plan_can_be_previewed(): void
    {
        $this->artisan('catalog-filters:backfill --dry-run')->assertExitCode(0);

        $this->assertSame(4, CatalogFilter::count(), 'dry-run tetap butuh filter default untuk menyusun rencana');
    }

    public function test_apply_maps_known_legacy_groups_to_the_matching_default_filter(): void
    {
        $this->category(1, 'game', 'Mobile Legends');            // topup-game -> game
        $this->category(106, 'game', 'Netflix Premium');         // streaming  -> streaming
        $this->category(4, 'game', 'Voucher Roblox');             // voucher    -> voucher
        $this->category(154, 'prepaid', 'BAKMI GM');              // retail     -> voucher
        $this->category(45, 'game', 'eFootball 2023 Vilog');      // game-login -> game

        $this->artisan('catalog-filters:backfill')->assertExitCode(0);

        $game = CatalogFilter::where('key', 'game')->first();
        $streaming = CatalogFilter::where('key', 'streaming')->first();
        $voucher = CatalogFilter::where('key', 'voucher')->first();

        $this->assertSame($game->id, ServiceCategory::find(1)->catalog_filter_id);
        $this->assertSame($streaming->id, ServiceCategory::find(106)->catalog_filter_id);
        $this->assertSame($voucher->id, ServiceCategory::find(4)->catalog_filter_id);
        $this->assertSame($voucher->id, ServiceCategory::find(154)->catalog_filter_id);
        $this->assertSame($game->id, ServiceCategory::find(45)->catalog_filter_id);
    }

    public function test_apply_sends_unmapped_legacy_groups_to_the_fallback(): void
    {
        $this->category(77, 'social', 'Likee'); // sosmed -> tidak ada di LEGACY_GROUP_MAP

        $this->artisan('catalog-filters:backfill')->assertExitCode(0);

        $fallback = CatalogFilter::where('key', 'lainnya')->first();
        $this->assertSame($fallback->id, ServiceCategory::find(77)->catalog_filter_id);
    }

    public function test_apply_is_idempotent(): void
    {
        $this->category(1, 'game', 'Mobile Legends');

        $this->artisan('catalog-filters:backfill')->assertExitCode(0);
        $firstAssignment = ServiceCategory::find(1)->catalog_filter_id;

        $this->artisan('catalog-filters:backfill')
            ->expectsOutputToContain('Tidak ada kategori yang perlu di-backfill')
            ->assertExitCode(0);

        $this->assertSame($firstAssignment, ServiceCategory::find(1)->catalog_filter_id);
        $this->assertSame(4, CatalogFilter::count(), 'tidak boleh membuat filter duplikat pada run kedua');
    }

    public function test_apply_never_overwrites_a_category_already_assigned_manually(): void
    {
        $custom = CatalogFilter::create(['label' => 'Sosial Media', 'is_active' => true, 'sort_order' => 1]);
        $this->category(1, 'game', 'Mobile Legends')->update(['catalog_filter_id' => $custom->id]);

        $this->artisan('catalog-filters:backfill')->assertExitCode(0);

        $this->assertSame($custom->id, ServiceCategory::find(1)->catalog_filter_id, 'assignment manual Admin tidak boleh ditimpa backfill');
    }
}
