<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Validasi konten biner gambar raster (JPEG, PNG, WebP) secara fail-closed dan lintas-OS.
 *
 * Menolak SVG, script PHP yang menyamar sebagai gambar, file palsu, file rusak,
 * dan file yang tidak dapat dibaca tanpa memicu HTTP 500 akibat warning finfo_file.
 */
class SafeRasterImage implements ValidationRule
{
    private const ALLOWED_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    private const ALLOWED_TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    public function __construct(
        private readonly string $message = 'Berkas harus berupa gambar (JPG/PNG/WebP).'
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            return;
        }

        $path = $value->getRealPath();
        if (! is_string($path) || $path === '' || ! is_readable($path)) {
            $fail($this->message);

            return;
        }

        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            $detected = false;

            if ($finfo !== false) {
                $detected = @finfo_file($finfo, $path);
                if (! is_string($detected) || $detected === '') {
                    $contents = @file_get_contents($path);
                    if (is_string($contents) && $contents !== '') {
                        $detected = @finfo_buffer($finfo, $contents);
                    }
                }
            }

            if (! is_string($detected) || ! in_array($detected, self::ALLOWED_MIMES, true)) {
                $fail($this->message);

                return;
            }
        }

        $imageInfo = @getimagesize($path);
        if ($imageInfo === false || ! in_array($imageInfo[2] ?? null, self::ALLOWED_TYPES, true)) {
            $fail($this->message);
        }
    }
}
