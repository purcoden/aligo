<?php

namespace App\Console\Commands;

use App\Http\Controllers\Store\StorefrontController;
use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use App\Models\ServiceCountryMapping;
use App\Models\VipService;
use App\Services\Seo\SitemapGenerator;
use App\Support\GameRegionClassifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Memisahkan katalog GAME menjadi GLOBAL vs REGIONAL secara idempoten sesuai
 * hasil FINAL VALIDATION (317 SKU GLOBAL, 593 SKU REGIONAL, 0 duplikasi SKU,
 * 34 SKU MLBB/Magic Chess diluruskan ke 'indonesia', 7 kategori/43 SKU tetap
 * HOLD REGIONAL, 4 kategori kosong dinonaktifkan tanpa menghapus histori).
 *
 * Mode:
 * - Default (--dry-run): simulasi 100% read-only (0 write), angka identik dengan --apply.
 * - --apply            : menerapkan perubahan dalam DB transaction + mencatat migration journal.
 * - --rollback         : memulihkan seluruh kolom & relasi exact dari migration journal secara
 *                        transaksional dan idempoten tanpa menghapus/menimpa transaksi baru.
 */
class SeparateGlobalRegionalCatalogCommand extends Command
{
    protected $signature = 'catalog:separate-global-regional
        {--apply : Terapkan perubahan ke database dan simpan migration journal (default: dry-run)}
        {--rollback : Pulihkan seluruh perubahan secara exact dari migration journal}
        {--journal= : Path kustom file migration journal JSON}';

    protected $description = 'Pisahkan katalog game GLOBAL vs REGIONAL secara idempoten dengan migration journal & rollback';

    /**
     * 38 kategori game dari katalog ID yang tervalidasi resmi sebagai GLOBAL/multi-server (226 SKU).
     * 7 kategori SEA/unverified (Bleach Soul Resonance, Crystal of Atlan, Gangstar Mirage City,
     * Haikyu Fly High, Heartopia, Sword of Justice, Heaven Burns Red) SENGAJA tidak ada di sini (HOLD REGIONAL).
     *
     * @var list<string>
     */
    public const VALIDATED_GLOBAL_ID_SLUGS = [
        'afk-journey',
        'age-of-empires-mobile',
        'aniimo',
        'arena-breakout',
        'blood-strike',
        'delta-force',
        'eggy-party',
        'farlight-84',
        'fc-mobile',
        'football-master-2',
        'genshin-impact',
        'growtopia',
        'guns-of-glory',
        'harry-potter-magic-awakened',
        'honkai-star-rail',
        'honor-of-kings',
        'identity-v',
        'kings-choice',
        'lifeafter-credits',
        'lords-mobile',
        'marvel-rivals',
        'monster-hunter-outlanders',
        'nba-infinite',
        'petit-planet',
        'pubg-new-state-mobile',
        'punishing-gray-raven',
        'sausage-man',
        'state-of-survival',
        'stumble-guys',
        'super-sus',
        'the-ants-underground-kingdom',
        'tomb-busters',
        'watcher-of-realms',
        'where-winds-meet',
        'whiteout-survival-frost-star',
        'wuthering-waves',
        'zenless-zone-zero',
        'zepeto',
    ];

    /**
     * 3 kategori GLOBAL baru untuk menampung 91 SKU Global dari katalog INTL tanpa duplikasi.
     *
     * @var array<string, array<string, mixed>>
     */
    public const NEW_GLOBAL_CATEGORIES = [
        'mobile-legends-global' => [
            'name'           => 'Mobile Legends (Global)',
            'label'          => 'Mobile Legends',
            'provider_brand' => 'MOBILE LEGENDS',
            'publisher'      => 'Moonton',
            'input_type'     => 'uid_zone',
            'image_path'     => 'assets/images/catalog/mobile-legends-global.webp',
            'image_thumb'    => 'assets/images/catalog/thumbs/mobile-legends-global.webp',
            'match_brand'    => 'MOBILE LEGENDS',
            'match_needle'   => '(global)',
        ],
        'pubg-mobile-global' => [
            'name'           => 'PUBG Mobile (Global)',
            'label'          => 'PUBG Mobile',
            'provider_brand' => 'PUBG MOBILE',
            'publisher'      => 'Tencent Games',
            'input_type'     => 'uid',
            'image_path'     => 'assets/images/catalog/pubg-mobile-global.webp',
            'image_thumb'    => 'assets/images/catalog/thumbs/pubg-mobile-global.webp',
            'match_brand'    => 'PUBG MOBILE',
            'match_needle'   => 'pubg mobile global',
        ],
        'free-fire-global' => [
            'name'           => 'Free Fire (Global)',
            'label'          => 'Free Fire',
            'provider_brand' => 'FREE FIRE',
            'publisher'      => 'Garena',
            'input_type'     => 'uid',
            'image_path'     => 'assets/images/catalog/free-fire-global.webp',
            'image_thumb'    => 'assets/images/catalog/thumbs/free-fire-global.webp',
            'match_brand'    => 'FREE FIRE',
            'match_needle'   => '(global)',
        ],
    ];

    /**
     * 4 kategori regional yang menjadi 0 SKU setelah 91 SKU Global dipindahkan.
     * Dinonaktifkan (is_active = false), TIDAK dihapus permanen, dan di-301 redirect via ProductCopy.
     *
     * @var list<string>
     */
    public const EMPTY_REGIONAL_SLUGS = [
        'mobile-legends-japan',
        'pubg-mobile-malaysia',
        'pubg-mobile-singapore',
        'pubg-mobile-thailand',
    ];

    /**
     * 2 kategori Regional ID yang memiliki 34 SKU bermetadata lama region_group='global'.
     *
     * @var list<string>
     */
    public const REGIONAL_ID_META_FIX_SLUGS = [
        'mobile-legends',
        'magic-chess',
    ];

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $rollback = (bool) $this->option('rollback');

        if ($apply && $rollback) {
            $this->error('Opsi --apply dan --rollback tidak boleh dipakai bersamaan.');

            return self::FAILURE;
        }

        $journalPath = trim((string) ($this->option('journal') ?? ''));
        if ($journalPath === '') {
            $journalPath = storage_path('app/migrations/global_regional_journal.json');
        }

        if ($rollback) {
            return $this->handleRollback($journalPath);
        }

        return $this->handleApplyOrDryRun($apply, $journalPath);
    }

    private function handleApplyOrDryRun(bool $apply, string $journalPath): int
    {
        $mode = $apply ? 'APPLY' : 'DRY-RUN';

        $stats = [
            'global_id_categories_updated' => 0,
            'global_id_skus_updated'       => 0,
            'new_global_categories_ready'  => 0,
            'intl_global_skus_moved'       => 0,
            'duplicate_mappings_disabled'  => 0,
            'regional_meta_fixed'          => 0,
            'empty_categories_disabled'    => 0,
        ];

        // Load existing journal if present (preserves original pre-migration values on idempotent re-runs)
        $journal = $this->loadExistingJournal($journalPath);
        $journalChanged = false;

        $projectedGlobalSvcIds = [];
        $disabledMappingSvcIds = [];

        $work = function () use ($apply, &$stats, &$journal, &$journalChanged, &$projectedGlobalSvcIds, &$disabledMappingSvcIds): void {
            $gameFilterId = CatalogFilter::query()->where('key', 'game')->value('id');
            $hasMappings = ServiceCountryMapping::tableExists();

            // 1. Pindahkan 38 kategori Global dari ID ke country_code='GLOBAL' (slug tetap utuh).
            $idGlobalCats = ServiceCategory::query()
                ->where('kind', VipService::KIND_GAME)
                ->whereIn('slug', self::VALIDATED_GLOBAL_ID_SLUGS)
                ->get();

            foreach ($idGlobalCats as $cat) {
                $needsCatUpdate = strtoupper((string) ($cat->country_code ?? '')) !== VipService::SCOPE_GLOBAL;
                if ($needsCatUpdate) {
                    $stats['global_id_categories_updated']++;
                    if ($apply) {
                        $this->recordCategoryBefore($journal, $cat, $journalChanged);
                        $cat->country_code = VipService::SCOPE_GLOBAL;
                        $cat->save();
                    }
                }

                $skus = VipService::query()
                    ->where('service_category_id', $cat->id)
                    ->where('kind', VipService::KIND_GAME)
                    ->get();

                foreach ($skus as $svc) {
                    $projectedGlobalSvcIds[$svc->id] = true;
                    $meta = (array) ($svc->meta ?? []);
                    $needsSvcUpdate = $svc->country_scope !== VipService::SCOPE_GLOBAL
                        || ($meta['region_group'] ?? null) !== GameRegionClassifier::GLOBAL;

                    if ($needsSvcUpdate) {
                        $stats['global_id_skus_updated']++;
                        if ($apply) {
                            $this->recordServiceBefore($journal, $svc, $journalChanged);
                            $meta['region_group'] = GameRegionClassifier::GLOBAL;
                            DB::table('vip_services')
                                ->where('id', $svc->id)
                                ->update([
                                    'country_scope' => VipService::SCOPE_GLOBAL,
                                    'meta'          => json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                                    'updated_at'    => now(),
                                ]);
                        }
                    }
                }
            }

            // 2. Buat/pastikan 3 kategori Global baru & pindahkan 91 SKU Global dari INTL (zero duplicate).
            $maxOrder = (int) ServiceCategory::query()->where('kind', VipService::KIND_GAME)->max('sort_order');

            foreach (self::NEW_GLOBAL_CATEGORIES as $slug => $def) {
                $cat = ServiceCategory::query()->where('slug', $slug)->first();

                $matchingSkus = VipService::query()
                    ->where('kind', VipService::KIND_GAME)
                    ->whereIn('country_scope', [VipService::SCOPE_INTL, VipService::SCOPE_GLOBAL])
                    ->get()
                    ->filter(function (VipService $s) use ($def): bool {
                        $nameLower = mb_strtolower((string) $s->name);
                        $brandUpper = strtoupper(trim((string) (data_get($s->meta, 'provider_brand') ?: $s->category)));
                        $brandMatches = str_contains($brandUpper, strtoupper((string) $def['match_brand']))
                            || str_contains($nameLower, mb_strtolower((string) $def['match_brand']));

                        return $brandMatches && str_contains($nameLower, mb_strtolower((string) $def['match_needle']));
                    })
                    ->values();

                if ($matchingSkus->isEmpty()) {
                    continue;
                }

                $stats['new_global_categories_ready']++;
                if ($apply) {
                    if ($cat === null) {
                        $cat = ServiceCategory::create([
                            'kind'              => VipService::KIND_GAME,
                            'country_code'      => VipService::SCOPE_GLOBAL,
                            'name'              => $def['name'],
                            'label'             => $def['label'],
                            'provider_brand'    => $def['provider_brand'],
                            'publisher'         => $def['publisher'],
                            'input_type'        => $def['input_type'],
                            'catalog_filter_id' => $gameFilterId,
                            'slug'              => $slug,
                            'image_path'        => $def['image_path'],
                            'image_thumb'       => $def['image_thumb'],
                            'sort_order'        => ++$maxOrder,
                            'is_active'         => true,
                        ]);
                        if (! in_array($cat->id, $journal['categories_created'], true)) {
                            $journal['categories_created'][] = $cat->id;
                            $journalChanged = true;
                        }
                    } else {
                        $needsExistingCatUpdate = strtoupper((string) ($cat->country_code ?? '')) !== VipService::SCOPE_GLOBAL
                            || $cat->label !== $def['label']
                            || $cat->image_path !== $def['image_path']
                            || $cat->image_thumb !== $def['image_thumb']
                            || ! $cat->is_active;

                        if ($needsExistingCatUpdate) {
                            $this->recordCategoryBefore($journal, $cat, $journalChanged);
                            $cat->fill([
                                'country_code' => VipService::SCOPE_GLOBAL,
                                'label'        => $def['label'],
                                'image_path'   => $def['image_path'],
                                'image_thumb'  => $def['image_thumb'],
                                'is_active'    => true,
                            ])->save();
                        }
                    }
                }

                foreach ($matchingSkus as $svc) {
                    $projectedGlobalSvcIds[$svc->id] = true;
                    $meta = (array) ($svc->meta ?? []);
                    $alreadyMoved = $cat !== null
                        && (int) $svc->service_category_id === (int) $cat->id
                        && $svc->country_scope === VipService::SCOPE_GLOBAL
                        && ($meta['region_group'] ?? null) === GameRegionClassifier::GLOBAL;

                    if (! $alreadyMoved) {
                        $stats['intl_global_skus_moved']++;
                        if ($apply && $cat !== null) {
                            $this->recordServiceBefore($journal, $svc, $journalChanged);
                            $meta['region_group'] = GameRegionClassifier::GLOBAL;
                            DB::table('vip_services')
                                ->where('id', $svc->id)
                                ->update([
                                    'service_category_id' => $cat->id,
                                    'category'            => $cat->name,
                                    'country_scope'       => VipService::SCOPE_GLOBAL,
                                    'meta'                => json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                                    'updated_at'          => now(),
                                ]);
                        }
                    }

                    if ($hasMappings) {
                        $activeMaps = ServiceCountryMapping::query()
                            ->where('vip_service_id', $svc->id)
                            ->where('is_active', true)
                            ->get();

                        if ($activeMaps->isNotEmpty()) {
                            $stats['duplicate_mappings_disabled'] += $activeMaps->count();
                            $disabledMappingSvcIds[] = $svc->id;

                            if ($apply) {
                                foreach ($activeMaps as $mapRow) {
                                    $this->recordMappingBefore($journal, $mapRow, $journalChanged);
                                }
                                ServiceCountryMapping::query()
                                    ->whereIn('id', $activeMaps->pluck('id'))
                                    ->update(['is_active' => false, 'updated_at' => now()]);
                            }
                        }
                    }
                }
            }

            // 3. Luruskan 34 SKU MLBB (#11) & Magic Chess (#24): meta.region_group 'global' -> 'indonesia'.
            $fixCatIds = ServiceCategory::query()
                ->where('kind', VipService::KIND_GAME)
                ->whereIn('slug', self::REGIONAL_ID_META_FIX_SLUGS)
                ->where(function ($q) {
                    $q->whereNull('country_code')
                        ->orWhere('country_code', '')
                        ->orWhere('country_code', VipService::SCOPE_ID);
                })
                ->pluck('id');

            if ($fixCatIds->isNotEmpty()) {
                $regionalSkus = VipService::query()
                    ->whereIn('service_category_id', $fixCatIds)
                    ->where('country_scope', VipService::SCOPE_ID)
                    ->get();

                foreach ($regionalSkus as $svc) {
                    $meta = (array) ($svc->meta ?? []);
                    if (($meta['region_group'] ?? null) === GameRegionClassifier::GLOBAL) {
                        $stats['regional_meta_fixed']++;
                        if ($apply) {
                            $this->recordServiceBefore($journal, $svc, $journalChanged);
                            $meta['region_group'] = GameRegionClassifier::INDONESIA;
                            DB::table('vip_services')
                                ->where('id', $svc->id)
                                ->update([
                                    'meta'       => json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                                    'updated_at' => now(),
                                ]);
                        }
                    }
                }
            }

            // 4. Nonaktifkan 4 kategori regional yang menjadi 0 SKU (TIDAK dihapus permanen).
            // MED-01 fix: dalam mode --dry-run, perhitungkan $disabledMappingSvcIds hasil simulasi Step 2
            // sehingga output --dry-run 100% konsisten dengan --apply tanpa melakukan write apa pun.
            $emptyCats = ServiceCategory::query()
                ->where('kind', VipService::KIND_GAME)
                ->whereIn('slug', self::EMPTY_REGIONAL_SLUGS)
                ->where('is_active', true)
                ->get();

            $disabledSvcIdsUnique = array_values(array_unique($disabledMappingSvcIds));

            foreach ($emptyCats as $emptyCat) {
                $hasRemainingActiveMapping = $hasMappings && ServiceCountryMapping::query()
                    ->where('service_category_id', $emptyCat->id)
                    ->where('is_active', true)
                    ->when($disabledSvcIdsUnique !== [], fn ($q) => $q->whereNotIn('vip_service_id', $disabledSvcIdsUnique))
                    ->exists();

                if (! $hasRemainingActiveMapping) {
                    $stats['empty_categories_disabled']++;
                    if ($apply) {
                        $this->recordCategoryBefore($journal, $emptyCat, $journalChanged);
                        $emptyCat->is_active = false;
                        $emptyCat->save();
                    }
                }
            }
        };

        if ($apply) {
            VipService::$suppressCacheFlush = true;
            try {
                DB::transaction($work);
                if ($journalChanged) {
                    $this->writeJournal($journalPath, $journal);
                }
            } finally {
                VipService::$suppressCacheFlush = false;
                StorefrontController::forgetSearchIndexCache();
                SitemapGenerator::markDirty();
            }
        } else {
            $work();
        }

        $totalGameSkus = VipService::query()->where('kind', VipService::KIND_GAME)->count();
        $projectedGlobalCount = count($projectedGlobalSvcIds);
        $projectedRegionalCount = max(0, $totalGameSkus - $projectedGlobalCount);

        $this->info("[{$mode}] Pemisahan katalog GAME GLOBAL vs REGIONAL:");
        foreach ($stats as $key => $value) {
            $this->line("  - {$key}: {$value}");
        }
        $this->line("  - total_game_skus: {$totalGameSkus}");
        $this->line("  - projected_global_skus: {$projectedGlobalCount}");
        $this->line("  - projected_regional_skus: {$projectedRegionalCount}");
        if ($apply) {
            $this->line("  - journal_path: {$journalPath}");
        }

        return self::SUCCESS;
    }

    private function handleRollback(string $journalPath): int
    {
        if (! is_file($journalPath)) {
            $this->error("Migration journal tidak ditemukan di: {$journalPath}");

            return self::FAILURE;
        }

        $decoded = json_decode((string) File::get($journalPath), true);
        if (! is_array($decoded)) {
            $this->error("Migration journal tidak valid (JSON rusak): {$journalPath}");

            return self::FAILURE;
        }

        $stats = [
            'services_restored'         => 0,
            'mappings_restored'         => 0,
            'categories_restored'       => 0,
            'created_categories_removed'=> 0,
            'created_categories_kept'   => 0,
        ];

        VipService::$suppressCacheFlush = true;
        try {
            DB::transaction(function () use ($decoded, &$stats): void {
                // 1. Kembalikan seluruh vip_services yang tercatat di journal (category, service_category_id, country_scope, meta.region_group)
                // Menggunakan query builder langsung agar tidak menyentuh harga/margin/seller/transaksi baru.
                foreach ((array) ($decoded['services_updated'] ?? []) as $svcId => $entry) {
                    $before = (array) ($entry['before'] ?? []);
                    $row = DB::table('vip_services')->where('id', (int) $svcId)->first();
                    if ($row === null) {
                        continue;
                    }

                    $currentMeta = is_string($row->meta) ? (json_decode($row->meta, true) ?: []) : (is_array($row->meta) ? $row->meta : []);
                    $restoredMeta = $currentMeta;
                    if ((bool) ($before['meta_has_region_group'] ?? false)) {
                        $restoredMeta['region_group'] = $before['meta_region_group'] ?? null;
                    } else {
                        unset($restoredMeta['region_group']);
                    }

                    $restoredMetaJson = $restoredMeta === [] && $row->meta === null
                        ? null
                        : json_encode($restoredMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                    $needsUpdate = (int) ($row->service_category_id ?? 0) !== (int) ($before['service_category_id'] ?? 0)
                        || (string) $row->category !== (string) ($before['category'] ?? '')
                        || (string) $row->country_scope !== (string) ($before['country_scope'] ?? '')
                        || $currentMeta != $restoredMeta;

                    if ($needsUpdate) {
                        DB::table('vip_services')
                            ->where('id', (int) $svcId)
                            ->update([
                                'service_category_id' => $before['service_category_id'] ?? null,
                                'category'            => $before['category'] ?? $row->category,
                                'country_scope'       => $before['country_scope'] ?? $row->country_scope,
                                'meta'                => $restoredMetaJson,
                                'updated_at'          => now(),
                            ]);
                        $stats['services_restored']++;
                    }
                }

                // 2. Kembalikan seluruh 212 service_country_mappings ke nilai awal is_active.
                if (ServiceCountryMapping::tableExists()) {
                    foreach ((array) ($decoded['mappings_disabled'] ?? []) as $mapId => $entry) {
                        $beforeActive = (bool) ($entry['before_is_active'] ?? true);
                        $row = DB::table('service_country_mappings')->where('id', (int) $mapId)->first();
                        if ($row !== null && (bool) $row->is_active !== $beforeActive) {
                            DB::table('service_country_mappings')
                                ->where('id', (int) $mapId)
                                ->update([
                                    'is_active'  => $beforeActive,
                                    'updated_at' => now(),
                                ]);
                            $stats['mappings_restored']++;
                        }
                    }
                }

                // 3. Kembalikan seluruh service_categories yang diubah (country_code, label, image_path, image_thumb, is_active).
                foreach ((array) ($decoded['categories_updated'] ?? []) as $catId => $entry) {
                    $before = (array) ($entry['before'] ?? []);
                    $row = DB::table('service_categories')->where('id', (int) $catId)->first();
                    if ($row === null) {
                        continue;
                    }

                    $needsUpdate = ($row->country_code !== ($before['country_code'] ?? null))
                        || ((string) $row->label !== (string) ($before['label'] ?? $row->label))
                        || ($row->image_path !== ($before['image_path'] ?? null))
                        || ($row->image_thumb !== ($before['image_thumb'] ?? null))
                        || ((bool) $row->is_active !== (bool) ($before['is_active'] ?? true));

                    if ($needsUpdate) {
                        DB::table('service_categories')
                            ->where('id', (int) $catId)
                            ->update([
                                'country_code' => $before['country_code'] ?? null,
                                'label'        => $before['label'] ?? $row->label,
                                'image_path'   => $before['image_path'] ?? null,
                                'image_thumb'  => $before['image_thumb'] ?? null,
                                'is_active'    => (bool) ($before['is_active'] ?? true),
                                'updated_at'   => now(),
                            ]);
                        $stats['categories_restored']++;
                    }
                }

                // 4. Tangani 3 kategori Global baru yang dibuat saat --apply:
                // Hapus hanya bila tidak lagi dirujuk service/mapping mana pun; jika ada referensi baru, cukup nonaktifkan.
                foreach ((array) ($decoded['categories_created'] ?? []) as $createdCatId) {
                    $id = (int) $createdCatId;
                    $exists = DB::table('service_categories')->where('id', $id)->exists();
                    if (! $exists) {
                        continue;
                    }

                    $hasServices = DB::table('vip_services')->where('service_category_id', $id)->exists();
                    $hasMaps = ServiceCountryMapping::tableExists()
                        && DB::table('service_country_mappings')->where('service_category_id', $id)->exists();

                    if (! $hasServices && ! $hasMaps) {
                        DB::table('service_categories')->where('id', $id)->delete();
                        $stats['created_categories_removed']++;
                    } else {
                        DB::table('service_categories')->where('id', $id)->update(['is_active' => false, 'updated_at' => now()]);
                        $stats['created_categories_kept']++;
                    }
                }
            });
        } finally {
            VipService::$suppressCacheFlush = false;
            StorefrontController::forgetSearchIndexCache();
            SitemapGenerator::markDirty();
        }

        $this->info('[ROLLBACK] Pemulihan katalog GAME GLOBAL vs REGIONAL selesai:');
        foreach ($stats as $key => $value) {
            $this->line("  - {$key}: {$value}");
        }

        return self::SUCCESS;
    }

    /** @return array<string, mixed> */
    private function loadExistingJournal(string $journalPath): array
    {
        if (is_file($journalPath)) {
            $decoded = json_decode((string) File::get($journalPath), true);
            if (is_array($decoded)) {
                return $decoded + [
                    'version'            => 1,
                    'created_at'         => now()->toIso8601String(),
                    'categories_created' => [],
                    'categories_updated' => [],
                    'services_updated'   => [],
                    'mappings_disabled'  => [],
                ];
            }
        }

        return [
            'version'            => 1,
            'created_at'         => now()->toIso8601String(),
            'categories_created' => [],
            'categories_updated' => [],
            'services_updated'   => [],
            'mappings_disabled'  => [],
        ];
    }

    private function writeJournal(string $journalPath, array $journal): void
    {
        $journal['updated_at'] = now()->toIso8601String();
        $dir = dirname($journalPath);
        if (! is_dir($dir)) {
            File::makeDirectory($dir, 0755, true);
        }
        File::put($journalPath, json_encode($journal, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function recordCategoryBefore(array &$journal, ServiceCategory $cat, bool &$dirty): void
    {
        $key = (string) $cat->id;
        if (isset($journal['categories_updated'][$key])) {
            return;
        }

        $journal['categories_updated'][$key] = [
            'slug'   => $cat->slug,
            'before' => [
                'country_code' => $cat->country_code,
                'label'        => $cat->label,
                'image_path'   => $cat->image_path,
                'image_thumb'  => $cat->image_thumb,
                'is_active'    => (bool) $cat->is_active,
            ],
        ];
        $dirty = true;
    }

    private function recordServiceBefore(array &$journal, VipService $svc, bool &$dirty): void
    {
        $key = (string) $svc->id;
        if (isset($journal['services_updated'][$key])) {
            return;
        }

        $meta = (array) ($svc->meta ?? []);
        $journal['services_updated'][$key] = [
            'code'   => $svc->code,
            'before' => [
                'service_category_id'   => $svc->service_category_id,
                'category'              => $svc->category,
                'country_scope'         => $svc->country_scope,
                'meta_has_region_group' => array_key_exists('region_group', $meta),
                'meta_region_group'     => $meta['region_group'] ?? null,
            ],
        ];
        $dirty = true;
    }

    private function recordMappingBefore(array &$journal, ServiceCountryMapping $mapRow, bool &$dirty): void
    {
        $key = (string) $mapRow->id;
        if (isset($journal['mappings_disabled'][$key])) {
            return;
        }

        $journal['mappings_disabled'][$key] = [
            'service_category_id' => $mapRow->service_category_id,
            'vip_service_id'      => $mapRow->vip_service_id,
            'country_code'        => $mapRow->country_code,
            'before_is_active'    => (bool) $mapRow->is_active,
        ];
        $dirty = true;
    }
}
