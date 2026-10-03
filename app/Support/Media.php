<?php

namespace App\Support;

use App\Services\ImageOptimization\DerivativeResolver;
use Illuminate\Support\Facades\Storage;

/**
 * Satu titik untuk membangun URL publik aset yang tersimpan di disk
 * 'r2_public' (Cloudflare R2, domain kustom R2_PUBLIC_URL / image.aligo.id).
 *
 * SENGAJA tidak ada method setara untuk disk 'r2_private' (bukti transfer)
 * di sini — itu WAJIB lewat presigned temporaryUrl per pemanggilan (lihat
 * VipTransaction::getPaymentProofUrlAttribute()), bukan URL publik statis.
 * Memisahkan class ini murni untuk publik mencegah kesalahan pakai
 * Media::publicUrl() secara tidak sengaja untuk path bukti transfer.
 */
class Media
{
    public static function publicUrl(?string $path): ?string
    {
        if (!$path) {
            return null;
        }

        // Pakai derivatif WebP bila sudah dibuat DAN diverifikasi (image_derivatives); jika tidak,
        // berkas asli. Kegagalan resolver selalu berarti berkas asli.
        $resolved = (new DerivativeResolver())->resolve('r2_public', $path);

        return Storage::disk('r2_public')->url($resolved ?? $path);
    }
}
