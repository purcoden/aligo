<?php

namespace App\Services\ImageOptimization;

use App\Models\ImageDerivative;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Menjawab "adakah derivatif/varian WebP yang siap dipakai untuk path ini?" untuk
 * App\Support\Media::publicUrl() (derivatif utama) dan App\Models\Banner::srcset (varian responsif).
 *
 * Hanya yang berstatus 'ready' (sudah dibuat DAN diverifikasi) yang dikembalikan, jadi srcset tidak
 * pernah memuat kandidat yang belum ada (tidak ada 404). Peta dimuat sekali (cache aplikasi + memo per
 * proses 60 detik), bukan satu query per gambar. Kegagalan APA PUN (tabel belum ada, cache bermasalah)
 * berarti null/kosong, yaitu berkas asli dipakai: URL gambar tidak boleh rusak karena fitur optimasi.
 */
class DerivativeResolver
{
    private const MEMO_SECONDS = 60;
    private const MAIN = 'optimized';

    /** @var array<string, array{at: int, map: array{main: array<string, string>, variants: array<string, array<int, string>>, widths: array<string, int>}}> */
    private static array $memo = [];

    /** Derivatif utama (seukuran asli) untuk $path, atau null. */
    public function resolve(string $disk, ?string $path): ?string
    {
        if (!$path || !config('media.optimize.serve', true)) {
            return null;
        }

        try {
            return $this->map($disk)['main'][$path] ?? null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Varian responsif yang SUDAH ready untuk $path: [lebar px => path varian], urut naik.
     *
     * @return array<int, string>
     */
    public function variants(string $disk, ?string $path): array
    {
        if (!$path || !config('media.optimize.serve', true)) {
            return [];
        }

        try {
            return $this->map($disk)['variants'][$path] ?? [];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Lebar NYATA berkas $path bila sudah tercatat di ledger (dari backfill `media:optimize`), selain itu null.
     * Dipakai agar descriptor srcset mengikuti ukuran file sebenarnya, bukan asumsi config.
     */
    public function knownWidth(string $disk, ?string $path): ?int
    {
        if (!$path || !config('media.optimize.serve', true)) {
            return null;
        }

        try {
            $width = $this->map($disk)['widths'][$path] ?? null;

            return $width ? (int) $width : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function forget(string $disk): void
    {
        unset(self::$memo[$disk]);

        try {
            Cache::forget($this->cacheKey($disk));
        } catch (Throwable) {
            // cache tidak tersedia: memo/TTL yang menyelesaikannya
        }
    }

    public static function flushMemo(): void
    {
        self::$memo = [];
    }

    /** @return array{main: array<string, string>, variants: array<string, array<int, string>>, widths: array<string, int>} */
    private function map(string $disk): array
    {
        $entry = self::$memo[$disk] ?? null;
        if ($entry && (time() - $entry['at']) < self::MEMO_SECONDS) {
            return $entry['map'];
        }

        $map = Cache::remember($this->cacheKey($disk), (int) config('media.optimize.cache_ttl', 300), function () use ($disk) {
            $out = ['main' => [], 'variants' => [], 'widths' => []];

            if (!Schema::hasTable('image_derivatives')) {
                return $out;
            }

            $rows = ImageDerivative::query()
                ->where('disk', $disk)
                ->where('status', ImageDerivative::READY)
                ->whereNotNull('derivative_path')
                ->get(['source_path', 'variant', 'derivative_path', 'derivative_width']);

            foreach ($rows as $row) {
                if ($row->variant === self::MAIN) {
                    $out['main'][$row->source_path] = $row->derivative_path;
                } elseif ($row->derivative_width) {
                    $out['variants'][$row->source_path][(int) $row->derivative_width] = $row->derivative_path;
                }
            }

            foreach ($out['variants'] as &$byWidth) {
                ksort($byWidth);
            }
            unset($byWidth);

            // Lebar nyata sumber (apa pun statusnya, termasuk 'skipped'): hasil pemeriksaan header oleh media:optimize.
            $out['widths'] = ImageDerivative::query()
                ->where('disk', $disk)
                ->where('variant', self::MAIN)
                ->whereNotNull('source_width')
                ->pluck('source_width', 'source_path')
                ->map(fn($w) => (int) $w)
                ->all();

            return $out;
        });

        self::$memo[$disk] = ['at' => time(), 'map' => $map];

        return $map;
    }

    private function cacheKey(string $disk): string
    {
        return 'media.derivatives.ready.v3.' . $disk;
    }
}
