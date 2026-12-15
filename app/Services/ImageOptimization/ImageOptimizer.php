<?php

namespace App\Services\ImageOptimization;

use App\Models\ImageDerivative;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Satu-satunya pipeline optimasi gambar Admin (JPEG/PNG -> WebP berkualitas tinggi).
 * Dipakai bersama oleh:
 *   - unggahan/ubah gambar Admin (App\Services\ImageUploadService), dan
 *   - backfill gambar yang sudah ada (`php artisan media:optimize`).
 *
 * Prinsip:
 *   - BERKAS ASLI TIDAK PERNAH DIUBAH ATAU DIHAPUS oleh optimasi. Derivatif disimpan
 *     di sebelahnya ({dir}/optimized/{nama}.webp) di disk yang sama (R2 yang sudah ada).
 *   - Derivatif baru dianggap AKTIF hanya setelah ditulis, dibaca ulang, dan cocok
 *     persis (byte, MIME WebP, dimensi). Barulah catatan 'ready' dibuat di
 *     image_derivatives; App\Support\Media::publicUrl() hanya memakai yang 'ready'.
 *   - Idempoten: sumber yang ukuran/sidik jarinya tak berubah tidak diproses ulang.
 *   - Dikerjakan SEKALI (saat unggah / backfill), bukan pada setiap request frontend.
 *   - Gagal APA PUN => berkas asli tetap dipakai; tidak pernah melempar ke pemanggil
 *     unggahan (lihat ImageUploadService::optimizeOriginal).
 */
class ImageOptimizer
{
    private const CACHE_CONTROL = 'public, max-age=31536000, immutable';
    private const MAIN = 'optimized';

    private static ?bool $ledgerExists = null;

    public function __construct(private readonly ?DerivativeResolver $resolver = null)
    {
    }

    /** GD dengan WebP dibutuhkan. Tanpa itu optimasi dilewati (berkas asli dipakai). */
    public function supported(): bool
    {
        return extension_loaded('gd') && function_exists('imagewebp');
    }

    public function derivativePath(string $sourcePath): string
    {
        $dir  = dirname($sourcePath);
        $stem = pathinfo($sourcePath, PATHINFO_FILENAME);

        return ($dir === '.' || $dir === '' ? '' : $dir . '/') . 'optimized/' . $stem . '.webp';
    }

    /** Path varian responsif lebar tertentu: {dir}/optimized/{nama}-{lebar}w.webp (di sebelah derivatif utama). */
    public function variantPath(string $sourcePath, int $width): string
    {
        $dir  = dirname($sourcePath);
        $stem = pathinfo($sourcePath, PATHINFO_FILENAME);

        return ($dir === '.' || $dir === '' ? '' : $dir . '/') . 'optimized/' . $stem . '-' . $width . 'w.webp';
    }

    public function isExcluded(string $path): bool
    {
        $normalized = ltrim(str_replace('\\', '/', $path), '/');

        // Folder OG ikut dari config('media.article_og.folder') supaya tetap terkecualikan bila namanya diubah.
        $folders = array_merge((array) config('media.optimize.exclude_folders', []), [config('media.article_og.folder')]);

        foreach ($folders as $folder) {
            $folder = trim(str_replace('\\', '/', (string) $folder), '/');
            if ($folder !== '' && str_starts_with($normalized, $folder . '/')) {
                return true;
            }
        }

        return false;
    }

    /** Dry-run: baca sumber dan hitung hasilnya di memori. TIDAK menulis ke disk maupun DB. */
    public function plan(string $disk, string $path, bool $force = false, bool $verifyExisting = false): OptimizationResult
    {
        return $this->process($disk, $path, $force, true, $verifyExisting);
    }

    /**
     * Buat derivatif WebP (bila perlu), verifikasi, lalu catat. Aman dijalankan ulang.
     * $verifyExisting: derivatif 'ready' yang objeknya hilang/berbeda ukuran di disk diproses ulang.
     */
    public function optimize(string $disk, string $path, bool $force = false, bool $verifyExisting = false): OptimizationResult
    {
        try {
            return $this->process($disk, $path, $force, false, $verifyExisting);
        } catch (Throwable $e) {
            Log::warning('ImageOptimizer: gagal memproses gambar (' . $e::class . ').', ['path' => $path]);

            return new OptimizationResult('failed', $path, 'exception');
        }
    }

    /** Dry-run varian responsif: hitung di memori saja. */
    public function planVariant(string $disk, string $path, int $width, bool $force = false, bool $verifyExisting = false): OptimizationResult
    {
        return $this->process($disk, $path, $force, true, $verifyExisting, $width);
    }

    /**
     * Buat varian responsif $width px (WebP) dari gambar asli, dengan ledger/verifikasi/idempotensi yang sama
     * dengan derivatif utama. Varian hanya dipakai srcset setelah berstatus 'ready'. Tidak pernah menyentuh original.
     */
    public function optimizeVariant(string $disk, string $path, int $width, bool $force = false, bool $verifyExisting = false): OptimizationResult
    {
        try {
            return $this->process($disk, $path, $force, false, $verifyExisting, $width);
        } catch (Throwable $e) {
            Log::warning('ImageOptimizer: gagal membuat varian (' . $e::class . ').', ['path' => $path, 'width' => $width]);

            return (new OptimizationResult('failed', $path, 'exception'))->withVariant('w' . $width);
        }
    }

    /**
     * Hapus catatan + derivatif milik $path (dipanggil saat gambar asli memang dihapus
     * oleh Admin). Tidak menyentuh berkas asli.
     */
    public function forget(string $disk, string $path): void
    {
        try {
            if (!$this->ledgerAvailable()) {
                return;
            }

            $rows = ImageDerivative::query()->where('disk', $disk)->where('source_path', $path)->get();
            if ($rows->isEmpty()) {
                return;
            }

            $storage = Storage::disk($disk);
            foreach ($rows as $row) {
                if ($row->derivative_path && $storage->exists($row->derivative_path)) {
                    $storage->delete($row->derivative_path);
                }
                $row->delete();
            }
            $this->resolver()->forget($disk);
        } catch (Throwable $e) {
            Log::warning('ImageOptimizer: gagal membersihkan derivatif (' . $e::class . ').', ['path' => $path]);
        }
    }

    // ------------------------------------------------------------------------------------

    private function process(string $disk, string $path, bool $force, bool $dryRun, bool $verifyExisting = false, ?int $variantWidth = null): OptimizationResult
    {
        $result = $this->run($disk, $path, $force, $dryRun, $verifyExisting, $variantWidth);

        return $variantWidth ? $result->withVariant('w' . $variantWidth) : $result;
    }

    private function run(string $disk, string $path, bool $force, bool $dryRun, bool $verifyExisting, ?int $variantWidth): OptimizationResult
    {
        $variant = $variantWidth ? 'w' . $variantWidth : self::MAIN;
        if (!config('media.optimize.enabled', true)) {
            return new OptimizationResult('skipped', $path, 'disabled', dryRun: $dryRun);
        }

        // Bukti transfer (bucket privat) tidak pernah dioptimasi.
        if ($disk === 'r2_private' || $disk === config('payment.proof_disk')) {
            return new OptimizationResult('skipped', $path, 'private-disk', dryRun: $dryRun);
        }

        if ($this->isExcluded($path)) {
            return new OptimizationResult('skipped', $path, 'excluded', dryRun: $dryRun);
        }

        $storage = Storage::disk($disk);
        if (!$storage->exists($path)) {
            return new OptimizationResult('missing', $path, dryRun: $dryRun);
        }

        $size   = (int) $storage->size($path);
        $ledger = $this->ledgerAvailable()
            ? ImageDerivative::query()->where('disk', $disk)->where('source_path', $path)->where('variant', $variant)->first()
            : null;

        if (!$dryRun && !$this->ledgerAvailable()) {
            // Tanpa catatan, derivatif tidak bisa dianggap aktif dan tidak boleh ditulis yatim.
            return new OptimizationResult('skipped', $path, 'ledger-unavailable');
        }

        // Derivatif yang tercatat 'ready' tapi objeknya hilang/rusak di disk: jangan dianggap beres.
        $derivativeGone = $verifyExisting && $ledger && $ledger->status === ImageDerivative::READY
            && (!$ledger->derivative_path || !$storage->exists($ledger->derivative_path) || (int) $storage->size($ledger->derivative_path) !== (int) $ledger->derivative_size);

        if (!$force && !$derivativeGone && $ledger && $ledger->source_size === $size && $ledger->status !== ImageDerivative::FAILED) {
            return $ledger->status === ImageDerivative::READY
                ? new OptimizationResult('up-to-date', $path, null, $ledger->derivative_path, $size, $ledger->derivative_size,
                    $this->formatName($ledger->source_mime), $ledger->source_width, $ledger->source_height,
                    $ledger->derivative_width, $ledger->derivative_height, $dryRun)
                : new OptimizationResult('skipped', $path, $ledger->reason, null, $size, null,
                    $this->formatName($ledger->source_mime), $ledger->source_width, $ledger->source_height, dryRun: $dryRun);
        }

        if (!$this->supported()) {
            return new OptimizationResult('skipped', $path, 'gd-webp-unavailable', null, $size, dryRun: $dryRun);
        }

        $binary = $storage->get($path);
        if (!is_string($binary) || $binary === '') {
            return new OptimizationResult('failed', $path, 'unreadable-source', null, $size, dryRun: $dryRun);
        }

        $info = @getimagesizefromstring($binary);
        if (!$info) {
            return $this->finish($dryRun, $disk, $path, $size, $binary, null, 'failed', 'unreadable-image', variant: $variant);
        }

        [$w, $h] = [$info[0], $info[1]];
        $mime    = (string) ($info['mime'] ?? '');
        $format  = $this->formatName($mime);

        // Varian responsif boleh berasal dari WebP (mis. banner); derivatif utama tidak (hindari generasi kedua).
        $allowed = $variantWidth ? ['image/jpeg', 'image/png', 'image/webp'] : ['image/jpeg', 'image/png'];
        $skip = match (true) {
            !$variantWidth && $mime === 'image/webp'                              => 'already-webp',
            !in_array($mime, $allowed, true)                                      => 'unsupported-format',
            $variantWidth && $w <= $variantWidth                                  => 'source-not-larger',
            $size < (int) config('media.optimize.min_source_bytes', 3000)         => 'too-small',
            $w * $h > (int) config('media.optimize.max_pixels', 40_000_000)       => 'too-large',
            default                                                               => null,
        };
        if ($skip) {
            return $this->finish($dryRun, $disk, $path, $size, $binary, $info, 'skipped', $skip, variant: $variant);
        }

        // Kehabisan memori adalah fatal error yang tidak bisa di-catch: periksa SEBELUM decode.
        // Tidak dicatat di ledger (proses lain, mis. worker/CLI, bisa punya memori lebih besar).
        if (!$this->memoryFits($w, $h)) {
            return new OptimizationResult('skipped', $path, 'insufficient-memory', null, $size, null, $format, $w, $h, dryRun: $dryRun);
        }

        $encoded = $this->encode($binary, $info, $variantWidth, $path);
        if (is_string($encoded)) {
            return $this->finish($dryRun, $disk, $path, $size, $binary, $info, 'skipped', $encoded, variant: $variant);
        }

        [$webp, $outW, $outH] = $encoded;
        $threshold            = $size * (1 - (float) config('media.optimize.min_gain', 0.05));
        if (strlen($webp) >= $threshold) {
            return $this->finish($dryRun, $disk, $path, $size, $binary, $info, 'skipped', 'no-gain', strlen($webp), $outW, $outH, variant: $variant);
        }

        $derivative = $variantWidth ? $this->variantPath($path, $variantWidth) : $this->derivativePath($path);

        if ($dryRun) {
            return new OptimizationResult('converted', $path, null, $derivative, $size, strlen($webp), $format, $w, $h, $outW, $outH, true);
        }

        try {
            $storage->put($derivative, $webp, ['CacheControl' => self::CACHE_CONTROL]);

            if (!$this->verify($storage->get($derivative), $webp, $outW, $outH)) {
                $storage->delete($derivative);

                return $this->finish(false, $disk, $path, $size, $binary, $info, 'failed', 'verify-failed', variant: $variant);
            }
        } catch (Throwable $e) {
            Log::warning('ImageOptimizer: gagal menulis derivatif (' . $e::class . ').', ['path' => $path]);
            try {
                if ($storage->exists($derivative)) {
                    $storage->delete($derivative);
                }
            } catch (Throwable) {
                // dibiarkan: berkas asli tetap dipakai, catatan 'failed' dibuat di bawah
            }

            return $this->finish(false, $disk, $path, $size, $binary, $info, 'failed', 'write-failed', variant: $variant);
        }

        ImageDerivative::query()->updateOrCreate(
            ['disk' => $disk, 'source_path' => $path, 'variant' => $variant],
            [
                'source_size' => $size, 'source_sha1' => sha1($binary), 'source_mime' => $mime,
                'source_width' => $w, 'source_height' => $h,
                'derivative_path' => $derivative, 'derivative_size' => strlen($webp),
                'derivative_width' => $outW, 'derivative_height' => $outH,
                'quality' => $variantWidth ? $this->variantQuality($path) : (int) config('media.optimize.quality', 88),
                'status' => ImageDerivative::READY, 'reason' => null, 'verified_at' => now(),
            ]
        );
        $this->resolver()->forget($disk);

        // Admin bisa saja menghapus gambar asli selagi derivatif dibuat (job antrean): jangan tinggalkan yatim.
        if (!$storage->exists($path)) {
            $this->forget($disk, $path);

            return new OptimizationResult('skipped', $path, 'source-removed', null, $size, null, $format, $w, $h);
        }

        return new OptimizationResult('converted', $path, null, $derivative, $size, strlen($webp), $format, $w, $h, $outW, $outH);
    }

    private function memoryFits(int $w, int $h): bool
    {
        $raw = trim((string) ini_get('memory_limit'));
        if ($raw === '' || $raw === '-1') {
            return true;
        }

        $limit = (int) $raw;
        $limit *= match (strtoupper(substr($raw, -1))) {
            'G'     => 1024 ** 3,
            'M'     => 1024 ** 2,
            'K'     => 1024,
            default => 1,
        };

        // Perkiraan kasar: decode (4 B/px) + kanvas hasil + buffer WebP.
        $need = $w * $h * (float) config('media.optimize.memory_factor', 6);

        return $need < ($limit - memory_get_usage(true));
    }

    /**
     * Catat hasil non-konversi (skipped/failed) agar tidak diproses ulang tiap kali,
     * lalu kembalikan hasilnya. Dry-run tidak menulis apa pun.
     */
    private function finish(bool $dryRun, string $disk, string $path, int $size, string $binary, ?array $info, string $status, string $reason, ?int $derivativeSize = null, ?int $outW = null, ?int $outH = null, string $variant = self::MAIN): OptimizationResult
    {
        $mime = $info['mime'] ?? null;

        if (!$dryRun) {
            ImageDerivative::query()->updateOrCreate(
                ['disk' => $disk, 'source_path' => $path, 'variant' => $variant],
                [
                    'source_size' => $size, 'source_sha1' => sha1($binary), 'source_mime' => $mime,
                    'source_width' => $info[0] ?? null, 'source_height' => $info[1] ?? null,
                    'derivative_path' => null, 'derivative_size' => null, 'derivative_width' => null, 'derivative_height' => null,
                    'quality' => null, 'status' => $status === 'failed' ? ImageDerivative::FAILED : ImageDerivative::SKIPPED,
                    'reason' => $reason, 'verified_at' => null,
                ]
            );
            $this->resolver()->forget($disk);
        }

        return new OptimizationResult($status, $path, $reason, null, $size, $derivativeSize, $this->formatName($mime),
            $info[0] ?? null, $info[1] ?? null, $outW, $outH, $dryRun);
    }

    /**
     * @return array{0: string, 1: int, 2: int}|string  [biner WebP, lebar, tinggi] atau alasan dilewati
     */
    private function encode(string $binary, array $info, ?int $targetWidth = null, string $path = ''): array|string
    {
        $image = @imagecreatefromstring($binary);
        if (!$image) {
            return 'decode-failed';
        }

        // Pertahankan orientasi EXIF: browser memutar JPEG sesuai EXIF, derivatif WebP tanpa EXIF tidak.
        if (($info[2] ?? null) === IMAGETYPE_JPEG) {
            $orientation = $this->exifOrientation($binary);

            if ($orientation === null) {
                imagedestroy($image);

                return 'exif-unreadable';
            }
            if (in_array($orientation, [2, 4, 5, 7], true)) {
                imagedestroy($image);

                return 'exif-mirrored';
            }

            $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
            if ($angle !== 0) {
                $rotated = imagerotate($image, $angle, 0);
                if ($rotated) {
                    imagedestroy($image);
                    $image = $rotated;
                }
            }
        }

        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        $w    = imagesx($image);
        $h    = imagesy($image);
        $edge = (int) config('media.optimize.max_edge', 2560);

        // Varian responsif: lebar target persis (tidak pernah diperbesar); derivatif utama: batas sisi terpanjang.
        $resize = $targetWidth ? $w > $targetWidth : ($edge > 0 && max($w, $h) > $edge);

        if ($resize) {
            $scale  = $targetWidth ? $targetWidth / $w : $edge / max($w, $h);
            $newW   = max(1, (int) round($w * $scale));
            $newH   = max(1, (int) round($h * $scale));
            $canvas = imagecreatetruecolor($newW, $newH);
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
            imagecopyresampled($canvas, $image, 0, 0, 0, 0, $newW, $newH, $w, $h);
            imagedestroy($image);
            $image = $canvas;
            [$w, $h] = [$newW, $newH];
        }

        // Transparansi dipertahankan (PNG ber-alpha tetap ber-alpha di WebP).
        imagealphablending($image, false);
        imagesavealpha($image, true);

        ob_start();
        $ok  = imagewebp($image, null, $targetWidth ? $this->variantQuality($path) : (int) config('media.optimize.quality', 88));
        $out = ob_get_clean();
        imagedestroy($image);

        if (!$ok || !is_string($out) || $out === '') {
            return 'encode-failed';
        }

        return [$out, $w, $h];
    }

    /** Kualitas varian: override per folder original (media.optimize.variant_quality_by_folder), selain itu variant_quality. */
    private function variantQuality(string $path): int
    {
        foreach ((array) config('media.optimize.variant_quality_by_folder', []) as $folder => $quality) {
            if (str_starts_with(ltrim($path, '/'), trim((string) $folder, '/') . '/')) {
                return (int) $quality;
            }
        }

        return (int) config('media.optimize.variant_quality', 88);
    }

    /** 1 = normal; null = tidak bisa dipastikan (jangan dikonversi). */
    private function exifOrientation(string $binary): ?int
    {
        if (!str_contains($binary, "Exif\0\0")) {
            return 1;
        }

        if (!function_exists('exif_read_data')) {
            return null;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($binary));

        return is_array($exif) && isset($exif['Orientation']) ? (int) $exif['Orientation'] : 1;
    }

    private function verify(mixed $readBack, string $expected, int $w, int $h): bool
    {
        if (!is_string($readBack) || $readBack !== $expected) {
            return false;
        }

        $info = @getimagesizefromstring($readBack);

        return $info && ($info['mime'] ?? '') === 'image/webp' && $info[0] === $w && $info[1] === $h;
    }

    private function formatName(?string $mime): ?string
    {
        return match ($mime) {
            'image/jpeg' => 'JPEG',
            'image/png'  => 'PNG',
            'image/webp' => 'WebP',
            null         => null,
            default      => strtoupper(str_replace('image/', '', $mime)),
        };
    }

    private function ledgerAvailable(): bool
    {
        return self::$ledgerExists ??= Schema::hasTable('image_derivatives');
    }

    /** Untuk test (skema dibuat setelah pengecekan pertama). */
    public static function resetLedgerCheck(): void
    {
        self::$ledgerExists = null;
    }

    private function resolver(): DerivativeResolver
    {
        return $this->resolver ?? new DerivativeResolver();
    }
}
