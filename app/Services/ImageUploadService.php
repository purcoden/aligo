<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Penyimpan gambar berukuran tetap (banner, ikon kategori).
 *
 * Berbeda dengan App\Services\ImageService yang memaksa rasio 1:1 untuk
 * produk: di sini ukuran sudah dikunci oleh aturan validasi `dimensions:`,
 * jadi berkas asli disimpan apa adanya dan hanya thumbnail yang dibuat.
 * Transparansi PNG/WebP dipertahankan.
 *
 * Disk default 'r2_public' (Cloudflare R2) — unggahan BARU langsung ke R2,
 * tidak pernah ke VPS lokal lagi. Berkas lama yang masih di VPS dipindahkan
 * terpisah lewat storage:migrate-r2 (lihat config/storage_paths.php).
 */
class ImageUploadService
{
    /**
     * @return array{path: string, thumb: string|null}
     */
    public function store(
        UploadedFile $file,
        string $folder,
        ?int $thumbWidth = null,
        ?string $thumbFolder = null,
        string $disk = 'r2_public'
    ): array {
        $folder      = trim($folder, '/');
        $thumbFolder = $thumbFolder !== null ? trim($thumbFolder, '/') : "{$folder}/thumb";
        $extension   = $this->extension($file);
        $name        = Str::uuid()->toString();

        $path = $file->storeAs($folder, "{$name}.{$extension}", $disk);

        $thumb = $thumbWidth
            ? $this->makeThumb($file->getRealPath(), "{$thumbFolder}/{$name}.{$extension}", $thumbWidth, $disk)
            : null;

        return ['path' => $path, 'thumb' => $thumb];
    }

    public function delete(?string ...$paths): void
    {
        $this->deleteFromDisk('r2_public', ...$paths);
    }

    public function deleteFromDisk(string $disk, ?string ...$paths): void
    {
        $storage = Storage::disk($disk);

        foreach (array_filter($paths) as $path) {
            if ($storage->exists($path)) {
                $storage->delete($path);
            }
        }
    }

    private function extension(UploadedFile $file): string
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: (string) $file->guessExtension());

        return in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true) ? $extension : 'jpg';
    }

    /** Thumbnail gagal tidak boleh membatalkan unggahan — gambar utama tetap dipakai. */
    private function makeThumb(string $source, string $target, int $width, string $disk): ?string
    {
        if (!extension_loaded('gd')) {
            return null;
        }

        $info = @getimagesize($source);

        if (!$info) {
            return null;
        }

        $image = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($source),
            IMAGETYPE_PNG  => @imagecreatefrompng($source),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($source) : null,
            default        => null,
        };

        if (!$image) {
            return null;
        }

        $sourceWidth  = imagesx($image);
        $sourceHeight = imagesy($image);
        $thumbWidth   = min($width, $sourceWidth);
        $thumbHeight  = max(1, (int) round($sourceHeight * ($thumbWidth / $sourceWidth)));

        $canvas = imagecreatetruecolor($thumbWidth, $thumbHeight);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $thumbWidth, $thumbHeight, $sourceWidth, $sourceHeight);
        imagedestroy($image);

        ob_start();

        match ($info[2]) {
            IMAGETYPE_PNG  => imagepng($canvas, null, 6),
            IMAGETYPE_WEBP => imagewebp($canvas, null, 85),
            default        => imagejpeg($canvas, null, 85),
        };

        $binary = ob_get_clean();
        imagedestroy($canvas);

        if (!$binary) {
            return null;
        }

        Storage::disk($disk)->put($target, $binary);

        return $target;
    }
}
