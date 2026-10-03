<?php

namespace App\Services\ImageOptimization;

use App\Models\ImageDerivative;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Menjawab "adakah derivatif WebP yang siap dipakai untuk path ini?" untuk
 * App\Support\Media::publicUrl().
 *
 * Hanya derivatif berstatus 'ready' (sudah dibuat DAN diverifikasi) yang dikembalikan.
 * Peta source_path => derivative_path dimuat sekali (cache aplikasi + memo per proses
 * 60 detik), bukan satu query per gambar. Kegagalan APA PUN (tabel belum ada, cache
 * bermasalah) berarti null, yaitu berkas asli dipakai: URL gambar tidak boleh rusak
 * karena fitur optimasi.
 */
class DerivativeResolver
{
    private const MEMO_SECONDS = 60;

    /** @var array<string, array{at: int, map: array<string, string>}> */
    private static array $memo = [];

    public function resolve(string $disk, ?string $path): ?string
    {
        if (!$path || !config('media.optimize.serve', true)) {
            return null;
        }

        try {
            return $this->map($disk)[$path] ?? null;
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

    /** @return array<string, string> */
    private function map(string $disk): array
    {
        $entry = self::$memo[$disk] ?? null;
        if ($entry && (time() - $entry['at']) < self::MEMO_SECONDS) {
            return $entry['map'];
        }

        $map = Cache::remember($this->cacheKey($disk), (int) config('media.optimize.cache_ttl', 300), function () use ($disk) {
            if (!Schema::hasTable('image_derivatives')) {
                return [];
            }

            return ImageDerivative::query()
                ->where('disk', $disk)
                ->where('status', ImageDerivative::READY)
                ->whereNotNull('derivative_path')
                ->pluck('derivative_path', 'source_path')
                ->all();
        });

        self::$memo[$disk] = ['at' => time(), 'map' => $map];

        return $map;
    }

    private function cacheKey(string $disk): string
    {
        return 'media.derivatives.ready.' . $disk;
    }
}
