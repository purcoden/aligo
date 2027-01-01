<?php

namespace Tests\Feature;

use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Support\H2hPricelistResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AlignRegionLockGlobalCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function seedPostMigrationState(): array
    {
        CatalogFilter::ensureDefaults();
        $gameFilter = CatalogFilter::where('key', 'game')->first();

        $mk = function (string $slug, string $name, string $label, ?string $cc, string $scope, string $code, string $status = 'available') use ($gameFilter): array {
            $cat = ServiceCategory::create([
                'kind'              => VipService::KIND_GAME,
                'country_code'      => $cc,
                'name'              => $name,
                'label'             => $label,
                'slug'              => $slug,
                'catalog_filter_id' => $gameFilter?->id,
                'is_active'         => true,
            ]);
            $svc = VipService::create([
                'kind'                => VipService::KIND_GAME,
                'provider'            => VipService::PROVIDER_DIGIFLAZZ,
                'service_category_id' => $cat->id,
                'code'                => $code,
                'category'            => $name,
                'provider_category'   => 'Games',
                'country_scope'       => $scope,
                'name'                => $name . ' Pack',
                'price_basic'         => 14000,
                'status'              => $status,
                'is_active'           => true,
                'unlimited_stock'     => $status === 'available',
                'stock'               => $status === 'available' ? null : 0,
                'multi'               => true,
            ]);

            return [$cat, $svc];
        };

        // 4 region-locked Global categories
        [$mlG, $mlGSku] = $mk('mobile-legends-global', 'Mobile Legends (Global)', 'Mobile Legends', 'GLOBAL', 'GLOBAL', 'pre37636939');
        [$pubgG, $pubgGSku] = $mk('pubg-mobile-global', 'PUBG Mobile (Global)', 'PUBG Mobile', 'GLOBAL', 'GLOBAL', 'pre37636711');
        [$ffG, $ffGSku] = $mk('free-fire-global', 'Free Fire (Global)', 'Free Fire', 'GLOBAL', 'GLOBAL', 'pre37636879');
        [$dfG, $dfGSku] = $mk('delta-force', 'Delta Force', 'Delta Force', 'GLOBAL', 'GLOBAL', 'pre37097134');

        // Non-region-lock + uncertain categories currently marked GLOBAL
        [$genshin, $genshinSku] = $mk('genshin-impact', 'Genshin Impact', 'Genshin Impact', 'GLOBAL', 'GLOBAL', 'gi60');
        [$aniimo, $aniimoSku] = $mk('aniimo', 'Aniimo', 'Aniimo', 'GLOBAL', 'GLOBAL', 'ani60');
        [$hp, $hpEmptySku] = $mk('harry-potter-magic-awakened', 'Harry Potter Magic Awakened', 'Harry Potter Magic Awakened', 'GLOBAL', 'GLOBAL', 'hp_empty', 'empty');
        $hpAvailSku = VipService::create([
            'kind'                => VipService::KIND_GAME,
            'provider'            => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $hp->id,
            'code'                => 'hp_avail',
            'category'            => 'Harry Potter Magic Awakened',
            'provider_category'   => 'Games',
            'country_scope'       => 'GLOBAL',
            'name'                => 'Harry Potter 60 Jewels',
            'price_basic'         => 15000,
            'status'              => 'available',
            'is_active'           => true,
            'unlimited_stock'     => true,
            'multi'               => true,
        ]);

        return compact(
            'mlG', 'mlGSku', 'pubgG', 'pubgGSku', 'ffG', 'ffGSku', 'dfG', 'dfGSku',
            'genshin', 'genshinSku', 'aniimo', 'aniimoSku', 'hp', 'hpEmptySku', 'hpAvailSku'
        );
    }

    public function test_align_command_dry_run_apply_idempotency_ui_h2h_and_exact_rollback(): void
    {
        $fx = $this->seedPostMigrationState();
        $journal = storage_path('framework/testing/test_align_region_lock_journal.json');
        @unlink($journal);

        // 1. Dry-run makes zero writes and matches apply counts
        $this->artisan('catalog:align-region-lock-global', ['--journal' => $journal])
            ->expectsOutputToContain('reverted_categories: 3')
            ->expectsOutputToContain('reverted_skus: 4')
            ->expectsOutputToContain('global_labels_updated: 4')
            ->expectsOutputToContain('retained_global_categories: 4')
            ->expectsOutputToContain('retained_global_skus: 4')
            ->assertSuccessful();

        $this->assertFileDoesNotExist($journal);
        $this->assertSame('GLOBAL', $fx['genshin']->fresh()->country_code);
        $this->assertSame('Mobile Legends', $fx['mlG']->fresh()->label);

        // 2. Apply #1
        $this->artisan('catalog:align-region-lock-global', ['--apply' => true, '--journal' => $journal])
            ->expectsOutputToContain('reverted_categories: 3')
            ->expectsOutputToContain('reverted_skus: 4')
            ->expectsOutputToContain('global_labels_updated: 4')
            ->assertSuccessful();

        $this->assertFileExists($journal);

        // 4 region-locked Global labels have "Global" suffix without parentheses + globe icon only
        $this->assertSame('Mobile Legends Global', $fx['mlG']->fresh()->display_label);
        $this->assertSame('PUBG Mobile Global', $fx['pubgG']->fresh()->display_label);
        $this->assertSame('Free Fire Global', $fx['ffG']->fresh()->display_label);
        $this->assertSame('Delta Force Global', $fx['dfG']->fresh()->display_label);
        $this->assertSame('delta-force', $fx['dfG']->fresh()->slug);

        $this->get('/produk/delta-force')
            ->assertOk()
            ->assertSee('aligo-global-badge__icon', false)
            ->assertDontSee('aligo-global-badge__text', false)
            ->assertSee('<h1 id="main-title" class="product-hero__title">Delta Force Global</h1>', false);

        // Non-region-lock & uncertain categories reverted to normal without globe icon
        $this->assertNull($fx['genshin']->fresh()->country_code);
        $this->assertSame('ID', $fx['genshinSku']->fresh()->country_scope);
        $this->assertNull($fx['aniimo']->fresh()->country_code);
        $this->assertNull($fx['hp']->fresh()->country_code);
        $this->assertSame('empty', $fx['hpEmptySku']->fresh()->status);

        $this->get('/produk/genshin-impact')
            ->assertOk()
            ->assertDontSee('aligo-global-badge', false)
            ->assertSee('Genshin Impact', false);

        // H2H reflects ONLY the 4 region-locked Global brands under GLOBAL
        $h2h = app(H2hPricelistResolver::class)->resolve(false);
        $globalBrands = collect($h2h['catalogBrands'])->where('country_code', 'GLOBAL')->pluck('name')->sort()->values()->all();
        $this->assertSame([
            'Delta Force Global',
            'Free Fire Global',
            'Mobile Legends Global',
            'PUBG Mobile Global',
        ], $globalBrands);

        // 3. Apply #2 (Idempotency)
        $this->artisan('catalog:align-region-lock-global', ['--apply' => true, '--journal' => $journal])
            ->expectsOutputToContain('reverted_categories: 0')
            ->expectsOutputToContain('reverted_skus: 0')
            ->expectsOutputToContain('global_labels_updated: 0')
            ->assertSuccessful();

        // 4. Insert post-apply transaction & rollback
        $txId = DB::table('vip_transactions')->insertGetId([
            'reference'      => 'ALG_ALIGN_ROLLBACK_TX',
            'trx_id'         => 'ALG_ALIGN_ROLLBACK_TX',
            'vip_service_id' => $fx['dfGSku']->id,
            'kind'           => VipService::KIND_GAME,
            'service_code'   => $fx['dfGSku']->code,
            'service_name'   => $fx['dfGSku']->name,
            'target'         => '123456',
            'sell_price'     => 15000,
            'status'         => 'success',
            'payment_status' => 'paid',
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);

        $this->artisan('catalog:align-region-lock-global', ['--rollback' => true, '--journal' => $journal])
            ->expectsOutputToContain('categories_restored: 7')
            ->expectsOutputToContain('services_restored: 4')
            ->assertSuccessful();

        $this->assertSame('GLOBAL', $fx['genshin']->fresh()->country_code);
        $this->assertSame('GLOBAL', $fx['genshinSku']->fresh()->country_scope);
        $this->assertSame('Mobile Legends', $fx['mlG']->fresh()->label);
        $this->assertSame('Delta Force', $fx['dfG']->fresh()->label);
        $this->assertTrue(DB::table('vip_transactions')->where('id', $txId)->exists());

        // 5. Rollback #2 (Idempotency)
        $this->artisan('catalog:align-region-lock-global', ['--rollback' => true, '--journal' => $journal])
            ->expectsOutputToContain('categories_restored: 0')
            ->expectsOutputToContain('services_restored: 0')
            ->assertSuccessful();

        @unlink($journal);
    }
}
