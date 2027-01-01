<?php

namespace App\Console\Commands;

use App\Http\Controllers\Store\StorefrontController;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Services\Seo\SitemapGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Menyelaraskan katalog GLOBAL berdasarkan hasil Audit Final Region-Lock:
 * - Hanya 4 kategori yang terbukti memiliki aturan top-up region-lock yang mempertahankan
 *   `country_code = 'GLOBAL'` + ikon globe, dengan format label `Nama Game Global` tanpa tanda kurung:
 *     1. mobile-legends-global -> Mobile Legends Global (53 SKU)
 *     2. pubg-mobile-global    -> PUBG Mobile Global (30 SKU)
 *     3. free-fire-global      -> Free Fire Global (8 SKU)
 *     4. delta-force           -> Delta Force Global (10 SKU)
 * - 37 kategori lainnya (33 non-region-lock + 4 belum terverifikasi = 216 SKU) dikembalikan
 *   menjadi katalog normal tanpa logo globe (`country_code = null`, `country_scope = 'ID'`),
 *   tanpa mengubah slug, harga, seller, margin, status (`empty` tetap `empty`), maupun transaksi historis.
 *
 * Mendukung --dry-run (default, 0 write), --apply (+ migration journal JSON), dan --rollback idempoten.
 */
class AlignRegionLockGlobalCatalogCommand extends Command
{
    protected $signature = 'catalog:align-region-lock-global
        {--apply : Terapkan perubahan ke database dan simpan migration journal (default: dry-run)}
        {--rollback : Pulihkan seluruh perubahan secara exact dari migration journal}
        {--journal= : Path kustom file migration journal JSON}';

    protected $description = 'Selaraskan logo globe & label Global khusus 4 game terbukti region-lock (37 kategori kembali normal)';

    /**
     * 4 kategori Global yang terbukti memiliki aturan top-up region-lock (101 SKU).
     *
     * @var array<string, string> slug => label bersih format `Nama Game Global`
     */
    public const REGION_LOCKED_GLOBAL_LABELS = [
        'mobile-legends-global' => 'Mobile Legends Global',
        'pubg-mobile-global'    => 'PUBG Mobile Global',
        'free-fire-global'      => 'Free Fire Global',
        'delta-force'           => 'Delta Force Global',
    ];

    /**
     * 33 kategori non-region-lock + 4 kategori belum dapat dipastikan (216 SKU)
     * yang dikembalikan ke tampilan katalog normal tanpa logo globe & label Global.
     *
     * @var list<string>
     */
    public const REVERT_TO_NORMAL_SLUGS = [
        // 33 non-region-lock
        'afk-journey',
        'age-of-empires-mobile',
        'arena-breakout',
        'blood-strike',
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
        'nba-infinite',
        'pubg-new-state-mobile',
        'punishing-gray-raven',
        'sausage-man',
        'state-of-survival',
        'stumble-guys',
        'super-sus',
        'the-ants-underground-kingdom',
        'watcher-of-realms',
        'where-winds-meet',
        'whiteout-survival-frost-star',
        'wuthering-waves',
        'zenless-zone-zero',
        'zepeto',
        // 4 belum dapat dipastikan
        'aniimo',
        'monster-hunter-outlanders',
        'petit-planet',
        'tomb-busters',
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
            $journalPath = storage_path('app/migrations/align_region_lock_global_journal.json');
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
            'reverted_categories'        => 0,
            'reverted_skus'              => 0,
            'global_labels_updated'      => 0,
            'retained_global_categories' => 0,
            'retained_global_skus'       => 0,
        ];

        $journal = $this->loadExistingJournal($journalPath);
        $journalChanged = false;

        $work = function () use ($apply, &$stats, &$journal, &$journalChanged): void {
            // 1. Kembalikan 37 kategori non-region-lock / belum pasti ke katalog normal (tanpa globe).
            $revertCats = ServiceCategory::query()
                ->where('kind', VipService::KIND_GAME)
                ->whereIn('slug', self::REVERT_TO_NORMAL_SLUGS)
                ->get();

            foreach ($revertCats as $cat) {
                if (strtoupper((string) ($cat->country_code ?? '')) === VipService::SCOPE_GLOBAL) {
                    $stats['reverted_categories']++;
                    if ($apply) {
                        $this->recordCategoryBefore($journal, $cat, $journalChanged);
                        DB::table('service_categories')
                            ->where('id', $cat->id)
                            ->update([
                                'country_code' => null,
                                'updated_at'   => now(),
                            ]);
                    }
                }

                $skus = VipService::query()
                    ->where('service_category_id', $cat->id)
                    ->where('kind', VipService::KIND_GAME)
                    ->where('country_scope', VipService::SCOPE_GLOBAL)
                    ->get();

                foreach ($skus as $svc) {
                    $stats['reverted_skus']++;
                    if ($apply) {
                        $this->recordServiceBefore($journal, $svc, $journalChanged);
                        DB::table('vip_services')
                            ->where('id', $svc->id)
                            ->update([
                                'country_scope' => VipService::SCOPE_ID,
                                'updated_at'    => now(),
                            ]);
                    }
                }
            }

            // 2. Pastikan 4 kategori terbukti region-lock memakai country_code='GLOBAL' + label `Nama Game Global`.
            foreach (self::REGION_LOCKED_GLOBAL_LABELS as $slug => $targetLabel) {
                $cat = ServiceCategory::query()
                    ->where('kind', VipService::KIND_GAME)
                    ->where('slug', $slug)
                    ->first();

                if ($cat === null) {
                    continue;
                }

                $stats['retained_global_categories']++;
                $stats['retained_global_skus'] += VipService::query()
                    ->where('service_category_id', $cat->id)
                    ->where('kind', VipService::KIND_GAME)
                    ->where('is_active', true)
                    ->count();

                $needsUpdate = strtoupper((string) ($cat->country_code ?? '')) !== VipService::SCOPE_GLOBAL
                    || (string) $cat->label !== $targetLabel;

                if ($needsUpdate) {
                    $stats['global_labels_updated']++;
                    if ($apply) {
                        $this->recordCategoryBefore($journal, $cat, $journalChanged);
                        DB::table('service_categories')
                            ->where('id', $cat->id)
                            ->update([
                                'country_code' => VipService::SCOPE_GLOBAL,
                                'label'        => $targetLabel,
                                'updated_at'   => now(),
                            ]);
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
        $projectedGlobal = $stats['retained_global_skus'];
        $projectedNormalRegional = max(0, $totalGameSkus - $projectedGlobal);

        $this->info("[{$mode}] Penyelarasan Region-Lock GLOBAL (4 kategori) vs Normal/Regional:");
        foreach ($stats as $k => $v) {
            $this->line("  - {$k}: {$v}");
        }
        $this->line("  - total_game_skus: {$totalGameSkus}");
        $this->line("  - projected_global_skus: {$projectedGlobal}");
        $this->line("  - projected_normal_and_regional_skus: {$projectedNormalRegional}");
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
            $this->error("Migration journal tidak valid: {$journalPath}");

            return self::FAILURE;
        }

        $stats = [
            'categories_restored' => 0,
            'services_restored'   => 0,
        ];

        VipService::$suppressCacheFlush = true;
        try {
            DB::transaction(function () use ($decoded, &$stats): void {
                foreach ((array) ($decoded['categories_updated'] ?? []) as $catId => $entry) {
                    $before = (array) ($entry['before'] ?? []);
                    $row = DB::table('service_categories')->where('id', (int) $catId)->first();
                    if ($row === null) {
                        continue;
                    }

                    $needsUpdate = ($row->country_code !== ($before['country_code'] ?? null))
                        || ((string) $row->label !== (string) ($before['label'] ?? $row->label));

                    if ($needsUpdate) {
                        DB::table('service_categories')
                            ->where('id', (int) $catId)
                            ->update([
                                'country_code' => $before['country_code'] ?? null,
                                'label'        => $before['label'] ?? $row->label,
                                'updated_at'   => now(),
                            ]);
                        $stats['categories_restored']++;
                    }
                }

                foreach ((array) ($decoded['services_updated'] ?? []) as $svcId => $entry) {
                    $before = (array) ($entry['before'] ?? []);
                    $row = DB::table('vip_services')->where('id', (int) $svcId)->first();
                    if ($row === null) {
                        continue;
                    }

                    if ((string) $row->country_scope !== (string) ($before['country_scope'] ?? $row->country_scope)) {
                        DB::table('vip_services')
                            ->where('id', (int) $svcId)
                            ->update([
                                'country_scope' => $before['country_scope'] ?? $row->country_scope,
                                'updated_at'    => now(),
                            ]);
                        $stats['services_restored']++;
                    }
                }
            });
        } finally {
            VipService::$suppressCacheFlush = false;
            StorefrontController::forgetSearchIndexCache();
            SitemapGenerator::markDirty();
        }

        $this->info('[ROLLBACK] Pemulihan penyelarasan Region-Lock GLOBAL selesai:');
        foreach ($stats as $k => $v) {
            $this->line("  - {$k}: {$v}");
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
                    'categories_updated' => [],
                    'services_updated'   => [],
                ];
            }
        }

        return [
            'version'            => 1,
            'created_at'         => now()->toIso8601String(),
            'categories_updated' => [],
            'services_updated'   => [],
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

        $journal['services_updated'][$key] = [
            'code'   => $svc->code,
            'before' => [
                'country_scope' => $svc->country_scope,
            ],
        ];
        $dirty = true;
    }
}
