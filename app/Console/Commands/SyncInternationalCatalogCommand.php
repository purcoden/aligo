<?php

namespace App\Console\Commands;

use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use App\Models\ServiceCountryMapping;
use App\Models\VipService;
use App\Support\ProgressivePricing;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sinkronisasi idempoten seluruh 16 kategori internasional (MY, TH, SG, JP)
 * dan 293 SKU whitelist terverifikasi dari `database/data/international_catalog_manifest.json`.
 *
 * Keamanan wajib:
 * - Hanya menyentuh kategori & SKU yang terdaftar di manifest whitelist.
 * - Tidak pernah menyentuh kategori Indonesia (`country_code` null / 'ID') atau SKU lain.
 * - SKU hanya diaktifkan (`is_active = true`) bila `buyer_product_status = true`,
 *   `seller_product_status = true`, `price_basic > 0`, dan `ProgressivePricing` > modal.
 * - Kategori internasional hanya aktif bila memiliki minimal 1 SKU aktif di `service_country_mappings`.
 * - Mendukung shared Global SKU yang dipetakan ke beberapa negara sekaligus tanpa duplikasi baris `vip_services`.
 */
class SyncInternationalCatalogCommand extends Command
{
    protected $signature = 'international:sync-catalog
        {--apply : Terapkan perubahan ke database secara transaksional}
        {--manifest= : Path alternatif berkas JSON manifest}';

    protected $description = 'Sinkronisasi idempoten 16 kategori internasional dan 293 SKU whitelist dari manifest.';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $manifestPath = (string) ($this->option('manifest') ?: database_path('data/international_catalog_manifest.json'));

        if (! ServiceCountryMapping::tableExists()) {
            $this->error('Tabel service_country_mappings belum ada. Jalankan php artisan migrate terlebih dahulu.');

            return self::FAILURE;
        }

        if (! is_file($manifestPath)) {
            $this->error("Manifest tidak ditemukan: {$manifestPath}");

            return self::FAILURE;
        }

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        if (! is_array($manifest) || ! is_array($manifest['categories'] ?? null)) {
            $this->error('Format manifest JSON tidak valid.');

            return self::FAILURE;
        }

        $allCodes = [];
        $skuInputMap = [];
        foreach ((array) ($manifest['skus'] ?? []) as $skuEntry) {
            $code = trim((string) ($skuEntry['code'] ?? ''));
            if ($code !== '') {
                $allCodes[] = $code;
                $skuInputMap[$code] = (string) ($skuEntry['input_type'] ?? 'game_id');
            }
        }
        $allCodes = array_values(array_unique($allCodes));

        $services = VipService::query()
            ->where('provider', VipService::PROVIDER_DIGIFLAZZ)
            ->whereIn('code', $allCodes)
            ->get()
            ->keyBy('code');

        $gameFilterId = CatalogFilter::query()
            ->where('key', 'game')
            ->orWhere('label', 'Game')
            ->value('id');

        // Evaluate eligibility per SKU
        $skuEligibility = [];
        $activeUniqueSkus = 0;
        $inactiveUniqueSkus = 0;
        $missingUniqueSkus = 0;

        foreach ($allCodes as $code) {
            /** @var VipService|null $svc */
            $svc = $services->get($code);
            if (! $svc) {
                $missingUniqueSkus++;
                $skuEligibility[$code] = ['exists' => false, 'can_activate' => false, 'modal' => 0, 'sell' => 0];
                continue;
            }

            $modal = (int) $svc->price_basic;
            $expectedSell = $modal > 0 ? ProgressivePricing::calculateSellPrice($modal, 'game') : 0;
            $canActivate = (bool) $svc->buyer_product_status
                && (bool) $svc->seller_product_status
                && $modal > 0
                && $expectedSell > $modal;

            if ($canActivate) {
                $activeUniqueSkus++;
            } else {
                $inactiveUniqueSkus++;
            }

            $skuEligibility[$code] = [
                'exists'       => true,
                'can_activate' => $canActivate,
                'modal'        => $modal,
                'sell'         => $expectedSell,
            ];
        }

        $summaryRows = [];
        $activeCatCount = 0;
        $totalActiveMappings = 0;

        foreach ($manifest['categories'] as $catDef) {
            $catActiveSkus = 0;
            $catTotalSkus = count((array) ($catDef['skus'] ?? []));
            foreach ((array) ($catDef['skus'] ?? []) as $m) {
                $code = (string) ($m['code'] ?? '');
                if (($skuEligibility[$code]['can_activate'] ?? false) === true) {
                    $catActiveSkus++;
                }
            }
            if ($catActiveSkus > 0) {
                $activeCatCount++;
                $totalActiveMappings += $catActiveSkus;
            }
            $summaryRows[] = [
                'country' => (string) $catDef['country_code'],
                'name'    => (string) $catDef['name'],
                'slug'    => (string) $catDef['slug'],
                'active'  => "{$catActiveSkus}/{$catTotalSkus}",
                'status'  => $catActiveSkus > 0 ? 'ON' : 'OFF',
            ];
        }

        $this->table(['Negara', 'Kategori', 'Slug', 'SKU Aktif', 'Status'], $summaryRows);
        $this->info("Ringkasan SKU unik: aktif={$activeUniqueSkus}, nonaktif={$inactiveUniqueSkus}, belum_di_db={$missingUniqueSkus} (total whitelist=" . count($allCodes) . ')');

        if (! $apply) {
            $this->info("[DRY-RUN] {$activeCatCount}/" . count($manifest['categories']) . " kategori dan {$totalActiveMappings} pemetaan negara siap diaktifkan. Tambahkan --apply untuk menyimpan.");

            return self::SUCCESS;
        }

        DB::transaction(function () use ($manifest, $services, $skuEligibility, $skuInputMap, $gameFilterId): void {
            $categoryModels = [];

            // 1. Upsert all 16 international categories (never touch ID categories)
            foreach ($manifest['categories'] as $catDef) {
                $slug = (string) $catDef['slug'];
                $name = (string) $catDef['name'];
                $countryCode = strtoupper((string) $catDef['country_code']);

                if ($countryCode === '' || $countryCode === 'ID') {
                    continue;
                }

                $catActiveSkus = 0;
                foreach ((array) ($catDef['skus'] ?? []) as $m) {
                    $code = (string) ($m['code'] ?? '');
                    if (($skuEligibility[$code]['can_activate'] ?? false) === true) {
                        $catActiveSkus++;
                    }
                }

                $category = ServiceCategory::query()
                    ->where('slug', $slug)
                    ->orWhere(function ($q) use ($name): void {
                        $q->where('kind', VipService::KIND_GAME)
                            ->where('name', $name);
                    })
                    ->first();

                if (! $category) {
                    $category = new ServiceCategory();
                }

                $category->fill([
                    'kind'              => (string) ($catDef['kind'] ?: VipService::KIND_GAME),
                    'country_code'      => $countryCode,
                    'name'              => $name,
                    'provider_brand'    => $catDef['provider_brand'] ?? null,
                    'label'             => (string) ($catDef['label'] ?: $countryCode),
                    'publisher'         => $catDef['publisher'] ?? null,
                    'input_type'        => (string) ($catDef['input_type'] ?: 'game_id'),
                    'catalog_filter_id' => $gameFilterId ?: $category->catalog_filter_id,
                    'slug'              => $slug,
                    'image_path'        => ltrim((string) ($catDef['image_path'] ?? ''), '/'),
                    'image_thumb'       => ltrim((string) ($catDef['image_thumb'] ?? ''), '/'),
                    'is_active'         => $catActiveSkus > 0,
                ]);
                $category->save();

                $categoryModels[$slug] = $category;
            }

            // 2. Update whitelisted VipService rows (never touch non-whitelisted / ID SKUs)
            $primaryCategoryBySku = [];
            foreach ($manifest['categories'] as $catDef) {
                $slug = (string) $catDef['slug'];
                if (! isset($categoryModels[$slug])) {
                    continue;
                }
                foreach ((array) ($catDef['skus'] ?? []) as $m) {
                    $code = (string) ($m['code'] ?? '');
                    if ($code !== '' && ! isset($primaryCategoryBySku[$code])) {
                        $primaryCategoryBySku[$code] = $categoryModels[$slug]->id;
                    }
                }
            }

            foreach ($services as $code => $svc) {
                $elig = $skuEligibility[$code] ?? null;
                if (! $elig || ! $elig['exists']) {
                    continue;
                }

                $modal = (int) $elig['modal'];
                $expectedSell = (int) $elig['sell'];
                $canActivate = (bool) $elig['can_activate'];

                $svc->fill([
                    'kind'                => VipService::KIND_GAME,
                    'service_category_id' => $primaryCategoryBySku[$code] ?? $svc->service_category_id,
                    'country_scope'       => VipService::SCOPE_INTL,
                    'input_type'          => $skuInputMap[$code] ?? $svc->input_type ?: 'game_id',
                    'margin_type'         => 'flat',
                    'margin_value'        => max(0, $expectedSell - $modal),
                    'is_active'           => $canActivate,
                ]);
                $svc->save();
            }

            // 3. Upsert ServiceCountryMapping rows
            foreach ($manifest['categories'] as $catDef) {
                $slug = (string) $catDef['slug'];
                $category = $categoryModels[$slug] ?? null;
                if (! $category) {
                    continue;
                }

                $countryCode = strtoupper((string) $catDef['country_code']);
                foreach ((array) ($catDef['skus'] ?? []) as $m) {
                    $code = (string) ($m['code'] ?? '');
                    /** @var VipService|null $svc */
                    $svc = $services->get($code);
                    if (! $svc) {
                        continue;
                    }

                    $canActivate = (bool) ($skuEligibility[$code]['can_activate'] ?? false);

                    ServiceCountryMapping::updateOrCreate(
                        [
                            'service_category_id' => $category->id,
                            'vip_service_id'      => $svc->id,
                            'country_code'        => $countryCode,
                        ],
                        [
                            'region_badge' => (string) ($m['region_badge'] ?: $countryCode),
                            'region_note'  => (string) ($m['region_note'] ?: $catDef['label']),
                            'is_active'    => $canActivate,
                        ]
                    );
                }
            }
        });

        $this->info("OK: {$activeCatCount}/" . count($manifest['categories']) . " kategori internasional & {$totalActiveMappings} pemetaan aktif berhasil disinkronkan secara idempoten.");

        return self::SUCCESS;
    }
}
