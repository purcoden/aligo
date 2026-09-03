<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Memproses gambar produk menjadi rasio 1:1 (persegi).
 * Memakai ekstensi GD bawaan PHP, tanpa paket tambahan.
 *
 * Alur: crop tengah menjadi persegi -> resize ke ukuran utama -> buat thumbnail.
 */
class ImageService
{
    /**
     * @return array{path:string, thumb:string}
     */
    public function storeSquare(UploadedFile $file, string $folder = 'products'): array
    {
        if (!extension_loaded('gd')) {
            throw new RuntimeException('Ekstensi PHP GD belum aktif, jadi gambar tidak bisa diproses.');
        }

        $size    = (int) config('woocommerce.image.size', 1200);
        $thumb   = (int) config('woocommerce.image.thumb', 400);
        $quality = (int) config('woocommerce.image.quality', 85);

        $source = $this->createFromFile($file->getRealPath());
        $square = $this->cropCenterSquare($source);
        imagedestroy($source);

        $name      = Str::uuid()->toString();
        $mainPath  = trim($folder, '/') . "/{$name}.jpg";
        $thumbPath = trim($folder, '/') . "/thumb/{$name}.jpg";

        $this->saveResized($square, $size, $mainPath, $quality);
        $this->saveResized($square, $thumb, $thumbPath, $quality);

        imagedestroy($square);

        return ['path' => $mainPath, 'thumb' => $thumbPath];
    }

    public function delete(?string ...$paths): void
    {
        foreach (array_filter($paths) as $path) {
            if (Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);
            }
        }
    }

    /** Unduh gambar dari URL (dipakai saat tarik data dari WooCommerce) lalu jadikan 1:1. */
    public function storeSquareFromUrl(string $url, string $folder = 'products'): ?array
    {
        try {
            $response = \Illuminate\Support\Facades\Http::timeout(30)->get($url);
            if (!$response->successful()) {
                return null;
            }
            $binary = $response->body();

            $tmp = tempnam(sys_get_temp_dir(), 'wooimg');
            file_put_contents($tmp, $binary);

            $upload = new UploadedFile($tmp, basename(parse_url($url, PHP_URL_PATH) ?: 'image.jpg'), null, null, true);
            $result = $this->storeSquare($upload, $folder);

            @unlink($tmp);

            return $result;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /* ================= internal ================= */

    protected function createFromFile(string $path)
    {
        $info = @getimagesize($path);
        if (!$info) {
            throw new RuntimeException('Berkas yang diunggah bukan gambar yang dikenali.');
        }

        $image = match ($info[2]) {
            IMAGETYPE_JPEG => imagecreatefromjpeg($path),
            IMAGETYPE_PNG  => imagecreatefrompng($path),
            IMAGETYPE_GIF  => imagecreatefromgif($path),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? imagecreatefromwebp($path) : null,
            IMAGETYPE_BMP  => function_exists('imagecreatefrombmp') ? imagecreatefrombmp($path) : null,
            default        => null,
        };

        if (!$image) {
            throw new RuntimeException('Format gambar belum didukung. Gunakan JPG, PNG, GIF, atau WEBP.');
        }

        return $this->fixOrientation($image, $path);
    }

    /** Putar gambar sesuai data EXIF supaya foto dari ponsel tidak miring. */
    protected function fixOrientation($image, string $path)
    {
        if (!function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $orientation = $exif['Orientation'] ?? null;

        return match ($orientation) {
            3       => imagerotate($image, 180, 0),
            6       => imagerotate($image, -90, 0),
            8       => imagerotate($image, 90, 0),
            default => $image,
        };
    }

    protected function cropCenterSquare($image)
    {
        $w    = imagesx($image);
        $h    = imagesy($image);
        $side = min($w, $h);
        $x    = (int) (($w - $side) / 2);
        $y    = (int) (($h - $side) / 2);

        $square = imagecreatetruecolor($side, $side);
        $white  = imagecolorallocate($square, 255, 255, 255);
        imagefill($square, 0, 0, $white);
        imagecopy($square, $image, 0, 0, $x, $y, $side, $side);

        return $square;
    }

    protected function saveResized($square, int $size, string $path, int $quality): void
    {
        $canvas = imagecreatetruecolor($size, $size);
        $white  = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopyresampled($canvas, $square, 0, 0, 0, 0, $size, $size, imagesx($square), imagesy($square));

        ob_start();
        imagejpeg($canvas, null, $quality);
        $binary = ob_get_clean();
        imagedestroy($canvas);

        Storage::disk('public')->put($path, $binary);
    }
}
