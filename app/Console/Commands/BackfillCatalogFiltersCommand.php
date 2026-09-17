<?php

namespace App\Console\Commands;

use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use Illuminate\Console\Command;

/**
 * Isi service_categories.catalog_filter_id untuk kategori LAMA yang belum
 * pernah di-assign Admin (catalog_filter_id masih NULL), dipetakan dari grup
 * lama config/catalog_groups.php lewat ServiceCategory::group_key (accessor
 * yang sudah ada, TIDAK diubah oleh fitur Filter Katalog ini).
 *
 * config/catalog_groups.php dipertahankan SEMENTARA (per keputusan produk)
 * murni sebagai sumber data satu kali untuk command ini — storefront
 * (StorefrontController::catalogTabs()) TIDAK lagi membacanya sama sekali.
 *
 * Hanya 3 filter default yang punya padanan jelas di grup lama: GAME,
 * STREAMING, VOUCHER (lihat LEGACY_GROUP_MAP). Grup lama lain (sosmed, pulsa,
 * pulsa-intl, ewallet, pln, tv, apps, game-login-selain-topup, lainnya)
 * SENGAJA tidak dipetakan ke salah satu dari 3 default itu — jatuh ke
 * fallback "Lainnya" supaya Admin yang menentukan sendiri lewat
 * /admin/catalog-filters (bisa bikin filter "Sosial Media"/"Pulsa & Paket
 * Data"/dst sendiri lalu pindahkan kategorinya), bukan ditebak otomatis oleh
 * command ini.
 *
 * Idempotent: HANYA menyentuh baris `catalog_filter_id IS NULL`. Kategori
 * yang sudah di-assign (baik oleh backfill sebelumnya maupun manual oleh
 * Admin lewat UI) tidak pernah ditimpa — jalankan berkali-kali aman, dan
 * tidak pernah menimpa keputusan kurasi Admin yang sudah ada.
 */
class BackfillCatalogFiltersCommand extends Command
{
    protected $signature = 'catalog-filters:backfill {--dry-run : Tampilkan rencana tanpa menulis ke database}';

    protected $description = 'Isi catalog_filter_id kategori lama yang belum di-assign, dipetakan dari config/catalog_groups.php (grup lama)';

    /** grup lama (ServiceCategory::group_key) -> key filter default. Selain ini -> fallback "Lainnya". */
    private const LEGACY_GROUP_MAP = [
        'topup-game' => 'game',
        'game-login' => 'game',
        'streaming'  => 'streaming',
        'voucher'    => 'voucher',
        'retail'     => 'voucher',
    ];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $filters = CatalogFilter::ensureDefaults();
        $filtersByKey = collect($filters)->keyBy('key');
        $fallback = $filtersByKey->get(CatalogFilter::FALLBACK_KEY);

        $pending = ServiceCategory::query()->whereNull('catalog_filter_id')->get();

        if ($pending->isEmpty()) {
            $this->info('Tidak ada kategori yang perlu di-backfill — semua sudah punya catalog_filter_id.');

            return self::SUCCESS;
        }

        $plan = [];
        $counts = [];

        foreach ($pending as $category) {
            $legacyKey = $category->group_key; // accessor lama, config-driven, tidak diubah
            $filterKey = self::LEGACY_GROUP_MAP[$legacyKey] ?? CatalogFilter::FALLBACK_KEY;
            $filter = $filtersByKey->get($filterKey, $fallback);

            $plan[] = [$category->id, $category->kind, $category->name, $legacyKey, $filter->label];
            $counts[$filter->label] = ($counts[$filter->label] ?? 0) + 1;
        }

        $this->table(['id', 'kind', 'nama', 'grup lama', '-> filter baru'], $plan);

        $this->newLine();
        $this->line('<options=bold>Ringkasan:</>');
        $this->table(['Filter', 'Jumlah kategori'], collect($counts)->map(fn($n, $label) => [$label, $n])->values());

        if ($dryRun) {
            $this->newLine();
            $this->comment('DRY-RUN — tidak ada perubahan ditulis ke database.');

            return self::SUCCESS;
        }

        foreach ($pending as $category) {
            $legacyKey = $category->group_key;
            $filterKey = self::LEGACY_GROUP_MAP[$legacyKey] ?? CatalogFilter::FALLBACK_KEY;
            $filter = $filtersByKey->get($filterKey, $fallback);

            ServiceCategory::whereKey($category->id)->update(['catalog_filter_id' => $filter->id]);
        }

        $this->newLine();
        $this->info("{$pending->count()} kategori berhasil di-backfill.");

        return self::SUCCESS;
    }
}
