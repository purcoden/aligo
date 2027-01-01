<?php

namespace App\Support;

use App\Models\CatalogSyncRun;
use App\Models\ServiceCategory;
use App\Models\ServiceCountryMapping;
use App\Models\VipService;
use App\Services\Digiflazz\DigiflazzClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Resolver daftar produk, status, wilayah, dan harga untuk halaman /h2h.
 *
 * Mapping status publik H2H hanya memiliki dua kemungkinan (Tersedia / Habis)
 * berdasarkan ketersediaan aktual dari Digiflazz Price List:
 * - buyer_product_status === false || seller_product_status === false -> "Habis".
 * - unlimited_stock === false && stock <= 0 -> "Habis".
 * - Waktu WIB berada di rentang start_cut_off..end_cut_off (bila berbeda) -> "Habis".
 * - Selain itu -> "Tersedia".
 *
 * Pemetaan wilayah (country) bersumber dari `service_categories.country_code`,
 * `vip_services.country_scope`, dan `service_country_mappings` (bukan dari nama
 * kategori dan tanpa fallback diam-diam ke Indonesia untuk data tidak valid).
 */
class H2hPricelistResolver
{
    public const STATUS_AVAILABLE    = 'available';
    public const STATUS_OUT_OF_STOCK = 'out_of_stock';

    public const INVALID_REGION_LABEL = 'Wilayah Tidak Valid';

    /**
     * Registry kode negara yang valid beserta label tampilannya dari konfigurasi
     * resmi ALIGO (`config/international_catalog.php` & `UserCountryResolver::OPTIONS`).
     *
     * @return array<string, string>
     */
    public static function countryRegistry(): array
    {
        $registry = [
            VipService::SCOPE_ID     => 'Indonesia',
            VipService::SCOPE_GLOBAL => (string) config('international_catalog.global.name', 'Global'),
        ];

        $disabled = [];
        $configuredCountries = (array) config('international_catalog.countries', []);
        foreach ($configuredCountries as $code => $meta) {
            $upper = strtoupper(trim((string) $code));
            if ($upper === '' || $upper === VipService::SCOPE_ID || ! is_array($meta)) {
                continue;
            }

            if (($meta['enabled'] ?? false) === true) {
                $name = trim((string) ($meta['name'] ?? ''));
                if ($name !== '') {
                    $registry[$upper] = $name;
                }
            } else {
                $disabled[$upper] = true;
            }
        }

        foreach (UserCountryResolver::OPTIONS as $code => $meta) {
            $upper = strtoupper(trim((string) $code));
            if ($upper === '' || isset($registry[$upper]) || isset($disabled[$upper])) {
                continue;
            }

            $name = trim((string) ($meta['name'] ?? ''));
            if ($name !== '') {
                $registry[$upper] = $name;
            }
        }

        return $registry;
    }

    /**
     * Resolusi metadata wilayah untuk satu item produk secara ketat tanpa
     * fallback diam-diam ke Indonesia ketika country/mapping tidak valid.
     *
     * @param  array<string, string>|null  $registry
     * @return array{country_code: ?string, country_label: string, region_valid: bool}
     */
    public static function resolveItemRegion(
        ServiceCategory $category,
        VipService $service,
        bool $fromMapping,
        bool $hasMappingsTable,
        ?array $registry = null
    ): array {
        $registry ??= self::countryRegistry();
        $invalid = [
            'country_code'  => null,
            'country_label' => self::INVALID_REGION_LABEL,
            'region_valid'  => false,
        ];

        $rawCatCountry = strtoupper(trim((string) ($category->country_code ?? '')));
        $serviceScope = strtoupper(trim((string) ($service->country_scope ?? '')));
        $isIndonesiaCategory = ($rawCatCountry === '' || $rawCatCountry === VipService::SCOPE_ID);

        if ($isIndonesiaCategory) {
            if ($serviceScope === '' || $serviceScope === VipService::SCOPE_ID) {
                return [
                    'country_code'  => VipService::SCOPE_ID,
                    'country_label' => $registry[VipService::SCOPE_ID] ?? 'Indonesia',
                    'region_valid'  => true,
                ];
            }

            return $invalid;
        }

        if ($rawCatCountry === VipService::SCOPE_GLOBAL) {
            if ($serviceScope === VipService::SCOPE_GLOBAL) {
                return [
                    'country_code'  => VipService::SCOPE_GLOBAL,
                    'country_label' => $registry[VipService::SCOPE_GLOBAL] ?? 'Global',
                    'region_valid'  => true,
                ];
            }

            return $invalid;
        }

        if (! isset($registry[$rawCatCountry])) {
            return $invalid;
        }

        if ($fromMapping) {
            $pivotCountry = strtoupper(trim((string) ($service->pivot->country_code ?? '')));
            if ($pivotCountry === '' || $pivotCountry !== $rawCatCountry) {
                return $invalid;
            }

            return [
                'country_code'  => $rawCatCountry,
                'country_label' => $registry[$rawCatCountry],
                'region_valid'  => true,
            ];
        }

        // Kategori internasional tanpa baris aktif di service_country_mappings:
        // bila tabel mapping tersedia, wajib gagal secara transparan (bukan fallback Indonesia).
        if ($hasMappingsTable) {
            return $invalid;
        }

        if ($serviceScope !== '' && $serviceScope !== VipService::SCOPE_INTL) {
            return $invalid;
        }

        return [
            'country_code'  => $rawCatCountry,
            'country_label' => $registry[$rawCatCountry],
            'region_valid'  => true,
        ];
    }

    /**
     * Resolusi ringkasan wilayah untuk level brand berdasarkan daftar itemnya.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{country_code: ?string, country_label: string, region_valid: bool}
     */
    private static function resolveBrandRegion(array $items): array
    {
        if ($items === []) {
            return [
                'country_code'  => null,
                'country_label' => self::INVALID_REGION_LABEL,
                'region_valid'  => false,
            ];
        }

        $firstCode = $items[0]['country_code'] ?? null;
        $firstLabel = (string) ($items[0]['country_label'] ?? self::INVALID_REGION_LABEL);

        foreach ($items as $item) {
            if (($item['region_valid'] ?? false) !== true || ($item['country_code'] ?? null) !== $firstCode) {
                return [
                    'country_code'  => null,
                    'country_label' => self::INVALID_REGION_LABEL,
                    'region_valid'  => false,
                ];
            }
        }

        return [
            'country_code'  => is_string($firstCode) && $firstCode !== '' ? $firstCode : null,
            'country_label' => $firstLabel,
            'region_valid'  => is_string($firstCode) && $firstCode !== '',
        ];
    }

    /**
     * Tentukan status & label berdasarkan field resmi Digiflazz Price List.
     *
     * @param  array<string, mixed>  $row
     * @return array{code: string, label: string}
     */
    public static function resolveStatusFromApiRow(array $row, ?Carbon $nowWib = null): array
    {
        $buyerOk  = (bool) ($row['buyer_product_status'] ?? false);
        $sellerOk = (bool) ($row['seller_product_status'] ?? false);

        if (!$buyerOk || !$sellerOk) {
            return ['code' => self::STATUS_OUT_OF_STOCK, 'label' => 'Habis'];
        }

        $unlimited = (bool) ($row['unlimited_stock'] ?? false);
        $stock     = (int) ($row['stock'] ?? 0);

        if (!$unlimited && $stock <= 0) {
            return ['code' => self::STATUS_OUT_OF_STOCK, 'label' => 'Habis'];
        }

        $startCut = trim((string) ($row['start_cut_off'] ?? ''));
        $endCut   = trim((string) ($row['end_cut_off'] ?? ''));

        if ($startCut !== '' && $endCut !== '' && $startCut !== $endCut && self::isInCutOffWindow($startCut, $endCut, $nowWib)) {
            return ['code' => self::STATUS_OUT_OF_STOCK, 'label' => 'Habis'];
        }

        return ['code' => self::STATUS_AVAILABLE, 'label' => 'Tersedia'];
    }

    /**
     * Fallback status dari database bila API live tidak dapat dihubungi.
     *
     * @return array{code: string, label: string}
     */
    public static function resolveStatusFromDb(VipService $service): array
    {
        if (
            $service->status === 'available'
            && !$service->is_out_of_stock
            && !($service->unlimited_stock === false && $service->stock !== null && (int) $service->stock <= 0)
        ) {
            return ['code' => self::STATUS_AVAILABLE, 'label' => 'Tersedia'];
        }

        return ['code' => self::STATUS_OUT_OF_STOCK, 'label' => 'Habis'];
    }

    public static function isInCutOffWindow(string $start, string $end, ?Carbon $nowWib = null): bool
    {
        if (!preg_match('/^\d{2}:\d{2}$/', $start) || !preg_match('/^\d{2}:\d{2}$/', $end)) {
            return false;
        }

        $now = ($nowWib ?? Carbon::now('Asia/Jakarta'))->format('H:i');

        if ($start < $end) {
            return $now >= $start && $now < $end;
        }

        // Melewati tengah malam (mis. 23:30 - 00:15)
        return $now >= $start || $now < $end;
    }

    /**
     * Muat katalog H2H dari backend Laravel: mencoba DigiflazzClient::priceList()
     * (menghormati cache 5 menit / RC 83 Digiflazz), dengan fallback jujur ke DB bila gagal.
     *
     * @return array<string, mixed>
     */
    public function resolve(bool $forceRefresh = false): array
    {
        $hasMappingsTable = ServiceCountryMapping::tableExists();

        $categoriesQuery = ServiceCategory::query()
            ->where('is_active', true)
            ->with([
                'services' => fn ($q) => $q
                    ->where('is_active', true)
                    ->orderBy('sell_price')
                    ->orderBy('name'),
            ])
            ->orderBy('sort_order')
            ->orderBy('name');

        if ($hasMappingsTable) {
            $categoriesQuery
                ->with([
                    'mappedServices' => fn ($q) => $q
                        ->where('vip_services.is_active', true)
                        ->orderBy('vip_services.sell_price')
                        ->orderBy('vip_services.name'),
                ])
                ->where(function ($q) {
                    $q->whereHas('services', fn ($s) => $s->where('is_active', true))
                      ->orWhereHas('mappedServices', fn ($m) => $m->where('vip_services.is_active', true));
                });
        } else {
            $categoriesQuery->whereHas('services', fn ($s) => $s->where('is_active', true));
        }

        $categories = $categoriesQuery->get();

        $assigned = app(CatalogGroups::class)->assign($categories);
        $filterLabels = CatalogGroups::filters();
        $registry = self::countryRegistry();

        $apiMap = [];
        $source = 'database_fallback';
        $cached = false;
        $fetchedAt = null;
        $apiError = null;

        try {
            $res = app(DigiflazzClient::class)->priceList([], $forceRefresh);
            foreach ($res['items'] as $row) {
                $code = trim((string) ($row['buyer_sku_code'] ?? ''));
                if ($code !== '') {
                    $apiMap[$code] = $row;
                }
            }
            $source = $res['cached'] ? 'cache' : 'live';
            $cached = (bool) $res['cached'];
            $fetchedAt = $res['fetched_at']
                ? Carbon::createFromTimestamp($res['fetched_at'], 'Asia/Jakarta')->format('d M Y, H:i:s') . ' WIB'
                : Carbon::now('Asia/Jakarta')->format('d M Y, H:i:s') . ' WIB';
        } catch (Throwable $e) {
            $apiError = 'Data terbaru dari sistem katalog belum berhasil diperbarui saat ini. Menampilkan data sinkronisasi terakhir.';
            $lastSync = CatalogSyncRun::query()
                ->where('provider', VipService::PROVIDER_DIGIFLAZZ)
                ->where('status', 'success')
                ->latest('finished_at')
                ->value('finished_at')
                ?? VipService::query()->where('provider', VipService::PROVIDER_DIGIFLAZZ)->max('updated_at');

            $fetchedAt = $lastSync
                ? Carbon::parse($lastSync)->timezone('Asia/Jakarta')->format('d M Y, H:i') . ' WIB'
                : null;
        }

        $nowWib = Carbon::now('Asia/Jakarta');

        $catalogBrands = $categories->map(function (ServiceCategory $cat) use ($assigned, $filterLabels, $apiMap, $nowWib, $hasMappingsTable, $registry): array {
            $groupKeys = $assigned[$cat->id] ?? [];
            $groupLabel = isset($groupKeys[0], $filterLabels[$groupKeys[0]])
                ? $filterLabels[$groupKeys[0]]
                : 'Layanan Digital';

            $rawCatCountry = strtoupper(trim((string) ($cat->country_code ?? '')));
            $isIndonesiaCategory = ($rawCatCountry === '' || $rawCatCountry === VipService::SCOPE_ID);
            $isGlobalCategory = ($rawCatCountry === VipService::SCOPE_GLOBAL);

            $fromMapping = false;
            /** @var Collection<int, VipService> $services */
            if ($isGlobalCategory) {
                $services = $cat->services->filter(
                    fn (VipService $s): bool => strtoupper(trim((string) ($s->country_scope ?? ''))) === VipService::SCOPE_GLOBAL
                )->values();
            } elseif (! $isIndonesiaCategory && $hasMappingsTable && $cat->relationLoaded('mappedServices') && $cat->mappedServices->isNotEmpty()) {
                $services = $cat->mappedServices;
                $fromMapping = true;
            } else {
                $services = $cat->services;
            }

            $items = $services->map(function (VipService $s) use ($cat, $apiMap, $nowWib, $fromMapping, $hasMappingsTable, $registry): array {
                $apiRow = $apiMap[$s->code] ?? null;

                $status = $apiRow !== null
                    ? self::resolveStatusFromApiRow($apiRow, $nowWib)
                    : self::resolveStatusFromDb($s);

                // Satu harga jual ALIGO: selalu gunakan vip_services.sell_price
                // (live API supplier hanya untuk status ketersediaan & stok).
                $price = (int) $s->sell_price;
                $region = self::resolveItemRegion($cat, $s, $fromMapping, $hasMappingsTable, $registry);

                return [
                    'code'          => (string) $s->code,
                    'name'          => ServiceLabel::cleanH2hNominalName((string) $s->name),
                    'price'         => $price,
                    'status_code'   => $status['code'],
                    'status_label'  => $status['label'],
                    'country_code'  => $region['country_code'],
                    'country_label' => $region['country_label'],
                    'region_valid'  => $region['region_valid'],
                ];
            })->values()->all();

            $brandRegion = self::resolveBrandRegion($items);

            return [
                'slug'          => $cat->slug,
                'name'          => $isGlobalCategory ? $cat->display_label : $cat->name,
                'group'         => $groupLabel,
                'country_code'  => $brandRegion['country_code'],
                'country_label' => $brandRegion['country_label'],
                'region_valid'  => $brandRegion['region_valid'],
                'items'         => $items,
            ];
        })->filter(fn (array $brand): bool => $brand['items'] !== [])->values()->all();

        // Urutkan seluruh daftar brand H2H secara alfabetis A-Z (case-insensitive)
        usort($catalogBrands, static function (array $a, array $b): int {
            $cmp = strcasecmp(trim((string) $a['name']), trim((string) $b['name']));
            if ($cmp !== 0) {
                return $cmp;
            }

            return strcasecmp((string) $a['slug'], (string) $b['slug']);
        });

        // Bangun opsi filter Wilayah (Negara) dan Kategori (Group) terurut A-Z (case-insensitive)
        $regionMap = [];
        $groupMap = [];
        foreach ($catalogBrands as $brand) {
            if (($brand['region_valid'] ?? false) === true && is_string($brand['country_code']) && $brand['country_code'] !== '') {
                $regionMap[$brand['country_code']] = (string) $brand['country_label'];
            }
            $grp = trim((string) ($brand['group'] ?? ''));
            if ($grp !== '') {
                $groupMap[mb_strtolower($grp)] = $grp;
            }
        }

        $regionOptions = [];
        foreach ($regionMap as $code => $label) {
            $regionOptions[] = [
                'code'  => $code,
                'label' => $label,
            ];
        }
        usort($regionOptions, static fn (array $a, array $b): int => strcasecmp($a['label'], $b['label']));

        $groupOptions = array_values($groupMap);
        usort($groupOptions, static fn (string $a, string $b): int => strcasecmp($a, $b));

        $totalSkus = array_reduce(
            $catalogBrands,
            static fn (int $carry, array $brand): int => $carry + count($brand['items']),
            0
        );

        return [
            'totalBrands'   => count($catalogBrands),
            'totalSkus'     => $totalSkus,
            'catalogBrands' => $catalogBrands,
            'regionOptions' => $regionOptions,
            'groupOptions'  => $groupOptions,
            'source'        => $source,
            'cached'        => $cached,
            'fetchedAt'     => $fetchedAt,
            'apiError'      => $apiError,
        ];
    }
}
