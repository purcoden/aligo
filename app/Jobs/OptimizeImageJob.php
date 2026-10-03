<?php

namespace App\Jobs;

use App\Services\ImageOptimization\ImageOptimizer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Membuat derivatif WebP (dan varian responsif bila diminta) untuk SATU gambar Admin setelah berkas
 * aslinya tersimpan.
 *
 * Dijalankan di luar request Admin (antrean `default`, diproses worker terjadwal), jadi
 * unggahan tidak menunggu GD/R2. Selama derivatif belum 'ready' frontend memakai berkas asli.
 *
 * Aman diulang/di-retry:
 *   - ImageOptimizer idempoten (sumber tak berubah => up-to-date), path derivatif deterministik,
 *     dan ledger unik per (disk, source_path): tidak ada duplikat derivatif.
 *   - Berkas asli tidak pernah disentuh. Gambar yang sudah dihapus Admin => no-op.
 *   - Kegagalan sementara (tulis/verifikasi/baca) dilempar agar di-retry; kegagalan permanen
 *     (gambar rusak, format tak didukung) tidak. Setelah habis percobaan, hanya dicatat di log.
 *
 * Sengaja TANPA WithoutOverlapping: butuh tabel cache_locks yang tidak ada di skema ini.
 */
class OptimizeImageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;
    public int $timeout = 120;

    private const TRANSIENT = ['write-failed', 'verify-failed', 'exception', 'unreadable-source'];

    /** @param array<int, int> $variants lebar varian responsif yang juga dibuat (mis. [1280] untuk banner) */
    public function __construct(public readonly string $disk, public readonly string $path, public readonly array $variants = [])
    {
    }

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(ImageOptimizer $optimizer): void
    {
        $results = [$optimizer->optimize($this->disk, $this->path)];

        // Varian responsif (opsional). Masing-masing idempoten dan punya catatan sendiri di ledger.
        foreach (isset($this->variants) ? $this->variants : [] as $width) {
            $results[] = $optimizer->optimizeVariant($this->disk, $this->path, (int) $width);
        }

        foreach ($results as $result) {
            if ($result->status === 'failed' && in_array($result->reason, self::TRANSIENT, true)) {
                throw new RuntimeException('Optimasi gambar gagal sementara: ' . $result->reason);
            }
        }
    }

    /** Job habis percobaan: berkas asli tetap valid dan dipakai frontend. Tidak ada yang dilempar. */
    public function failed(?Throwable $e): void
    {
        Log::warning('OptimizeImageJob: menyerah, berkas asli tetap dipakai.', [
            'disk' => $this->disk, 'path' => $this->path, 'error' => $e ? $e::class : null,
        ]);
    }
}
