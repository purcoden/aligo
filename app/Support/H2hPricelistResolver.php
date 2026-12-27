<?php

namespace App\Support;

use App\Models\CatalogSyncRun;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Services\Digiflazz\DigiflazzClient;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Resolver daftar produk, status, dan harga untuk halaman /h2h.
 *
 * Mapping status mengikuti dokumentasi resmi Digiflazz Price List:
 * - buyer_product_status === false || seller_product_status === false -> "Tidak Tersedia"
 *   (API Digiflazz tidak membedakan gangguan teknis vs penonaktifan seller).
 * - unlimited_stock === false && stock <= 0 -> "Habis".
 * - Waktu WIB berada di rentang start_cut_off..end_cut_off (bila berbeda) -> "Tidak Tersedia".
 * - Selain itu -> "Tersedia".
 */
class H2hPricelistResolver
{
    public const STATUS_AVAILABLE   = 'available';
    public const STATUS_OUT_OF_STOCK = 'out_of_stock';
    public const STATUS_UNAVAILABLE = 'unavailable';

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
            return ['code' => self::STATUS_UNAVAILABLE, 'label' => 'Tidak Tersedia'];
        }

        $unlimited = (bool) ($row['unlimited_stock'] ?? false);
        $stock     = (int) ($row['stock'] ?? 0);

        if (!$unlimited && $stock <= 0) {
            return ['code' => self::STATUS_OUT_OF_STOCK, 'label' => 'Habis'];
        }

        $startCut = trim((string) ($row['start_cut_off'] ?? ''));
        $endCut   = trim((string) ($row['end_cut_off'] ?? ''));

        if ($startCut !== '' && $endCut !== '' && $startCut !== $endCut && self::isInCutOffWindow($startCut, $endCut, $nowWib)) {
            return ['code' => self::STATUS_UNAVAILABLE, 'label' => 'Tidak Tersedia'];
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
        if ($service->status === 'available' && !$service->is_out_of_stock) {
            return ['code' => self::STATUS_AVAILABLE, 'label' => 'Tersedia'];
        }

        if ($service->unlimited_stock === false && $service->stock !== null && (int) $service->stock <= 0) {
            return ['code' => self::STATUS_OUT_OF_STOCK, 'label' => 'Habis'];
        }

        return ['code' => self::STATUS_UNAVAILABLE, 'label' => 'Tidak Tersedia'];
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
        $categories = ServiceCategory::query()
            ->where('is_active', true)
            ->whereHas('services', fn ($q) => $q->where('is_active', true))
            ->with(['services' => fn ($q) => $q
                ->where('is_active', true)
                ->orderBy('sell_price')
                ->orderBy('name')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $assigned = app(CatalogGroups::class)->assign($categories);
        $filterLabels = CatalogGroups::filters();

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
                ->where('status', 'ok')
                ->latest('finished_at')
                ->value('finished_at')
                ?? VipService::query()->where('provider', VipService::PROVIDER_DIGIFLAZZ)->max('updated_at');

            $fetchedAt = $lastSync
                ? Carbon::parse($lastSync)->timezone('Asia/Jakarta')->format('d M Y, H:i') . ' WIB'
                : null;
        }

        $nowWib = Carbon::now('Asia/Jakarta');

        $catalogBrands = $categories->map(function (ServiceCategory $cat) use ($assigned, $filterLabels, $apiMap, $nowWib): array {
            $groupKeys = $assigned[$cat->id] ?? [];
            $groupLabel = isset($groupKeys[0], $filterLabels[$groupKeys[0]])
                ? $filterLabels[$groupKeys[0]]
                : 'Layanan Digital';

            return [
                'slug'  => $cat->slug,
                'name'  => $cat->name,
                'group' => $groupLabel,
                'items' => $cat->services->map(function (VipService $s) use ($cat, $apiMap, $nowWib): array {
                    $apiRow = $apiMap[$s->code] ?? null;

                    $status = $apiRow !== null
                        ? self::resolveStatusFromApiRow($apiRow, $nowWib)
                        : self::resolveStatusFromDb($s);

                    // Satu harga jual ALIGO: selalu gunakan vip_services.sell_price
                    // (live API supplier hanya untuk status ketersediaan & stok).
                    $price = (int) $s->sell_price;

                    return [
                        'code'         => (string) $s->code,
                        'name'         => ServiceLabel::clean((string) $s->name),
                        'price'        => $price,
                        'status_code'  => $status['code'],
                        'status_label' => $status['label'],
                    ];
                })->values()->all(),
            ];
        })->values()->all();

        return [
            'totalBrands'   => $categories->count(),
            'totalSkus'     => $categories->sum(fn (ServiceCategory $c) => $c->services->count()),
            'catalogBrands' => $catalogBrands,
            'source'        => $source,
            'cached'        => $cached,
            'fetchedAt'     => $fetchedAt,
            'apiError'      => $apiError,
        ];
    }
}
