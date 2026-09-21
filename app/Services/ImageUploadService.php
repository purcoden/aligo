<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Penyimpan gambar berukuran tetap (banner, ikon kategori, artikel).
 *
 * Berkas asli disimpan apa adanya (ukuran sudah dikunci validasi `dimensions:`),
 * thumbnail selalu di-encode ke WebP bila GD mendukung — lebih kecil dari
 * JPG/PNG dengan transparansi tetap terjaga.
 *
 * Nama berkas UUID dan tidak pernah ditimpa, jadi aman diberi Cache-Control
 * immutable 1 tahun di R2/Cloudflare.
 */
class ImageUploadService
{
    private const CACHE_CONTROL = 'public, max-age=31536000, immutable';
    private const WEBP_QUALITY = 80;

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
        $name        = Str::uuid()->toString();

        $path = $file->storeAs($folder, "{$name}.{$this->extension($file)}", [
            'disk'         => $disk,
            'CacheControl' => self::CACHE_CONTROL,
        ]);

        $thumb = $thumbWidth
            ? $this->makeThumb((string) file_get_contents($file->getRealPath()), "{$thumbFolder}/{$name}", $thumbWidth, $disk)
            : null;

        return ['path' => $path, 'thumb' => $thumb];
    }

    /**
     * Buat thumbnail dari isi biner gambar. $target tanpa ekstensi — ekstensi
     * ditentukan format hasil (webp, atau format asli bila GD tanpa WebP).
     * Gagal membuat thumbnail tidak boleh membatalkan unggahan: return null.
     */
    public function makeThumb(string $binary, string $target, int $width, string $disk = 'r2_public'): ?string
    {
        if ($binary === '' || !extension_loaded('gd')) {
            return null;
        }

        $info  = @getimagesizefromstring($binary);
        $image = $info ? @imagecreatefromstring($binary) : false;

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

        [$extension, $encode] = match (true) {
            function_exists('imagewebp')  => ['webp', fn() => imagewebp($canvas, null, self::WEBP_QUALITY)],
            $info[2] === IMAGETYPE_PNG    => ['png', fn() => imagepng($canvas, null, 6)],
            default                       => ['jpg', fn() => imagejpeg($canvas, null, 82)],
        };

        ob_start();
        $encode();
        $output = ob_get_clean();
        imagedestroy($canvas);

        if (!$output) {
            return null;
        }

        $path = "{$target}.{$extension}";

        Storage::disk($disk)->put($path, $output, ['CacheControl' => self::CACHE_CONTROL]);

        return $path;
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
}
