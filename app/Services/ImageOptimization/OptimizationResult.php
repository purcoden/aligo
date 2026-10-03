<?php

namespace App\Services\ImageOptimization;

/**
 * Hasil satu pemrosesan gambar (nyata maupun dry-run).
 *
 * status:
 *   converted  derivatif WebP dibuat dan diverifikasi (atau, di dry-run, AKAN dibuat)
 *   up-to-date sudah ada derivatif 'ready' dan sumber tidak berubah
 *   skipped    sengaja dibiarkan; lihat $reason (already-webp, no-gain, too-small, excluded, ...)
 *   missing    berkas sumber tidak ada di disk
 *   failed     gagal; berkas asli tetap dipakai
 */
final class OptimizationResult
{
    public function __construct(
        public readonly string $status,
        public readonly string $sourcePath,
        public readonly ?string $reason = null,
        public readonly ?string $derivativePath = null,
        public readonly ?int $sourceSize = null,
        public readonly ?int $derivativeSize = null,
        public readonly ?string $sourceFormat = null,
        public readonly ?int $width = null,
        public readonly ?int $height = null,
        public readonly ?int $outWidth = null,
        public readonly ?int $outHeight = null,
        public readonly bool $dryRun = false,
    ) {
    }

    public function savedBytes(): int
    {
        if ($this->sourceSize === null) {
            return 0;
        }

        if (in_array($this->status, ['converted', 'up-to-date'], true) && $this->derivativeSize !== null) {
            return max(0, $this->sourceSize - $this->derivativeSize);
        }

        return 0;
    }
}
