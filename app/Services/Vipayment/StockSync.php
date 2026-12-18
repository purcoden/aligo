<?php

namespace App\Services\Vipayment;

use App\Models\VipService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Penyegaran stok layanan game secara ROTASI.
 *
 * Berbeda dari ServiceCatalogSync yang menarik seluruh katalog dalam tiga
 * request, endpoint service-stock menerima satu kode layanan per request. Satu
 * putaran penuh katalog game = ~9.700 request, jadi yang dikerjakan di sini
 * adalah potongan kecil per jalan, diurutkan dari yang paling lama tidak dicek.
 *
 * Tiga tier antrean, diambil berurutan sampai kuota $limit habis:
 *
 *   1. stock_supported = true   layanan yang memang berstok — ini yang angkanya
 *                               benar-benar berubah, prioritas tertinggi.
 *   2. stock_supported IS NULL  penemuan. Sekali seumur hidup per layanan,
 *                               termasuk layanan baru hasil sync katalog.
 *   3. stock_supported = false  probe ulang jarang, kalau-kalau provider mulai
 *                               melacak stok untuk layanan itu.
 *
 * Tulisan ke DB ditahan sampai akhir jalan (lihat flush()). Alasannya bukan
 * performa: kalau provider menolak SEMUA permintaan karena IP belum di-whitelist
 * atau API key salah, penolakan itu terlihat persis seperti "layanan ini tidak
 * berstok" — menulisnya langsung akan menandai ratusan layanan
 * stock_supported = false atas dasar kesalahan konfigurasi. Guard di sync()
 * membatalkan seluruh jalan sebelum satu baris pun tersentuh.
 */
class StockSync
{
    /** Layanan berstok boleh dicek ulang paling cepat sekali per interval ini (detik). */
    public const SUPPORTED_GAP = 600;

    /** Layanan yang dinyatakan tidak berstok di-probe ulang paling cepat sekali sehari. */
    public const UNSUPPORTED_GAP = 86400;

    /**
     * Jalan dibatalkan bila sekian permintaan pertama SEMUANYA ditolak tanpa
     * satu pun berhasil. Penolakan wajar (layanan topup biasa) tersebar di
     * antara yang berhasil; deretan penolakan murni menandakan masalah
     * kredensial/IP, bukan urusan stok.
     */
    private const REJECTION_STREAK_ABORT = 12;

    /** Kegagalan jaringan beruntun: provider sedang tidak sehat, sudahi saja. */
    private const FAILURE_STREAK_ABORT = 5;

    /**
     * Penolakan yang menyebut layanan ini sendiri tidak mendukung cek stok
     * (mis. "Layanan tidak support untuk cek stock."). Jawaban spesifik per layanan
     * membuktikan kredensial dan IP diterima provider, jadi BUKAN gejala salah
     * konfigurasi global dan tidak dihitung ke REJECTION_STREAK_ABORT.
     */
    private const SERVICE_UNSUPPORTED_MARKER = 'tidak support';

    /** Kolom yang dibaca antrean — cukup untuk deteksi perubahan tanpa hydrate penuh. */
    private const COLUMNS = ['id', 'code', 'status', 'stock', 'stock_supported'];

    public function __construct(private readonly VipaymentClient $client) {}

    /**
     * @param  array<int, string> $codes Paksa kode tertentu, lewati antrean rotasi.
     * @return array{checked: int, supported: int, unsupported: int, changed: int, failed: int, timed_out: bool}
     */
    public function sync(int $limit = 60, int $budgetSeconds = 50, array $codes = []): array
    {
        $now      = Carbon::now();
        $deadline = $budgetSeconds > 0 ? microtime(true) + $budgetSeconds : null;
        $services = $codes === [] ? $this->queue($limit, $now) : $this->byCodes($codes);

        /** @var array<int, array{service: VipService, stock: int|null, supported: bool, status: string|null}> $writes */
        $writes  = [];
        $checked = $supported = $unsupported = $failed = 0;
        $rejectionStreak = $failureStreak = 0;
        $timedOut = false;

        foreach ($services as $service) {
            if ($deadline !== null && microtime(true) >= $deadline) {
                $timedOut = true;

                break;
            }

            $checked++;

            try {
                $row = $this->client->gameStock($service->code);
            } catch (VipaymentRejectedException $e) {
                // Provider MENJAWAB, jawabannya saja negatif. Untuk layanan
                // topup biasa ini normal: tidak ada stok yang dilacak.
                // Jawaban "layanan ini tidak support" adalah bukti provider
                // menerima kredensial kita: deretan seperti ini tidak boleh
                // menghentikan rotasi. Hanya penolakan yang tidak dikenal
                // (whitelist IP, kunci/signature salah, dst.) yang dihitung
                // sebagai tanda masalah global.
                if (stripos($e->getMessage(), self::SERVICE_UNSUPPORTED_MARKER) !== false) {
                    $rejectionStreak = 0;
                } else {
                    $rejectionStreak++;
                }

                if ($supported === 0 && $rejectionStreak >= self::REJECTION_STREAK_ABORT) {
                    throw new RuntimeException(
                        "Sinkronisasi stok dibatalkan: {$rejectionStreak} permintaan pertama semuanya ditolak provider "
                        . "(\"{$e->getMessage()}\"). Periksa whitelist IP dan kredensial VIP Reseller. "
                        . 'Tidak ada baris yang diubah.'
                    );
                }

                $writes[] = ['service' => $service, 'stock' => null, 'supported' => false, 'status' => null];
                $unsupported++;

                continue;
            } catch (Throwable $e) {
                // Jaringan putus / HTTP error. stock_checked_at sengaja TIDAK
                // disentuh supaya layanan ini tetap di depan antrean.
                $failed++;
                report($e);

                if (++$failureStreak >= self::FAILURE_STREAK_ABORT) {
                    break;
                }

                continue;
            }

            $failureStreak   = 0;
            $rejectionStreak = 0;

            $value = data_get($row, 'stock');
            $stock = is_numeric($value) ? (int) $value : null;

            if ($stock === null) {
                $writes[] = ['service' => $service, 'stock' => null, 'supported' => false, 'status' => null];
                $unsupported++;

                continue;
            }

            $writes[] = [
                'service'   => $service,
                'stock'     => $stock,
                'supported' => true,
                'status'    => $this->status($row, $stock),
            ];
            $supported++;
        }

        return [
            'checked'     => $checked,
            'supported'   => $supported,
            'unsupported' => $unsupported,
            'changed'     => $this->flush($writes),
            'failed'      => $failed,
            'timed_out'   => $timedOut,
        ];
    }

    /**
     * Status dari respons stok. Endpoint service-stock dan endpoint katalog
     * membaca sumber yang sama, jadi nilai di sini lebih baru daripada yang
     * ditulis sync katalog — aman menimpa. Angka nol menang atas apa pun yang
     * dikatakan provider: stok habis berarti tidak boleh dijual.
     */
    private function status(array $row, int $stock): ?string
    {
        if ($stock <= 0) {
            return 'empty';
        }

        $status = strtolower(trim((string) data_get($row, 'status')));

        return in_array($status, ['available', 'empty'], true) ? $status : null;
    }

    /**
     * @param  array<int, array{service: VipService, stock: int|null, supported: bool, status: string|null}> $writes
     * @return int jumlah baris yang nilainya benar-benar berubah
     */
    private function flush(array $writes): int
    {
        if ($writes === []) {
            return 0;
        }

        $now = Carbon::now();

        return DB::transaction(function () use ($writes, $now) {
            $changed = 0;

            foreach ($writes as $write) {
                $service = $write['service'];

                $payload = [
                    'stock'            => $write['stock'],
                    'stock_supported'  => $write['supported'],
                    'stock_checked_at' => $now,
                ];

                if ($write['status'] !== null) {
                    $payload['status'] = $write['status'];
                }

                // Dibandingkan di PHP, bukan lewat WHERE: perbandingan NULL di
                // SQL tidak pernah bernilai true, jadi `stock != NULL` akan
                // diam-diam menghitung nol perubahan.
                $isChanged = $service->stock !== $write['stock']
                    || $service->stock_supported !== $write['supported']
                    || ($write['status'] !== null && $service->status !== $write['status']);

                // Query builder, bukan save(): hook saving() hanya menghitung
                // ulang sell_price, dan stok tidak menyentuh harga. Baris yang
                // nilainya sama tetap ditulis supaya stempel waktunya maju —
                // tanpa itu ia terus muncul di depan antrean rotasi.
                VipService::whereKey($service->getKey())->update($payload);

                $changed += $isChanged ? 1 : 0;
            }

            return $changed;
        });
    }

    /** @return Collection<int, VipService> */
    private function queue(int $limit, Carbon $now): Collection
    {
        $picked = $this->tier(
            fn(Builder $q) => $q
                ->where('stock_supported', true)
                ->where(fn(Builder $w) => $w
                    ->whereNull('stock_checked_at')
                    ->orWhere('stock_checked_at', '<=', $now->copy()->subSeconds(self::SUPPORTED_GAP))),
            'stock_checked_at',
            $limit
        );

        if ($picked->count() < $limit) {
            $picked = $picked->concat($this->tier(
                fn(Builder $q) => $q->whereNull('stock_supported'),
                'id',
                $limit - $picked->count()
            ));
        }

        if ($picked->count() < $limit) {
            $picked = $picked->concat($this->tier(
                fn(Builder $q) => $q
                    ->where('stock_supported', false)
                    ->where('stock_checked_at', '<=', $now->copy()->subSeconds(self::UNSUPPORTED_GAP)),
                'stock_checked_at',
                $limit - $picked->count()
            ));
        }

        return $picked;
    }

    /**
     * @param  callable(Builder): Builder $filter
     * @return Collection<int, VipService>
     */
    private function tier(callable $filter, string $order, int $limit): Collection
    {
        return $filter($this->pollable())->orderBy($order)->limit($limit)->get();
    }

    /**
     * @param  array<int, string> $codes
     * @return Collection<int, VipService>
     */
    private function byCodes(array $codes): Collection
    {
        return VipService::query()
            ->kind(VipService::KIND_GAME)
            ->where('provider', VipService::PROVIDER_VIPAYMENT)
            ->whereIn('code', $codes)
            ->select(self::COLUMNS)
            ->get();
    }

    /**
     * Yang layak dipoll: katalog game, aktif, bukan joki, dan kategorinya tidak
     * diblokir dari penjualan (topup via-login + kategori uji internal). Filter
     * kategori ditulis ulang di sini alih-alih memakai
     * ServiceCategory::scopeStorefront() — scope itu membawa whereHas('services')
     * bersarang, terlalu mahal untuk query yang jalan tiap menit.
     */
    private function pollable(): Builder
    {
        return VipService::query()
            ->kind(VipService::KIND_GAME)
            ->where('provider', VipService::PROVIDER_VIPAYMENT)
            ->listable()
            ->where(fn(Builder $q) => $q
                ->whereNull('service_category_id')
                ->orWhereHas('serviceCategory', fn(Builder $c) => $c
                    ->where('is_active', true)
                    ->whereNotIn('id', config('vipayment.not_sellable', []))
                    ->where('name', 'not like', '%vilog%')))
            ->select(self::COLUMNS);
    }
}
