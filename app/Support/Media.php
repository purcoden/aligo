<?php

namespace App\Support;

use App\Services\ImageOptimization\DerivativeResolver;
use Illuminate\Support\Facades\Storage;

/**
 * Satu titik untuk membangun URL publik aset yang tersimpan di disk
 * media (config media.disk; bawaan 'public' = storage/app/public di VPS, URL /storage/...).
 *
 * SENGAJA tidak ada method setara untuk disk bukti transfer (payment.proof_disk)
 * di sini — itu WAJIB lewat endpoint admin terotorisasi (lihat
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

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        $relative = ltrim($path, '/');

        if (str_starts_with($relative, 'assets/') && is_file(public_path($relative))) {
            if (app()->environment('local')) {
                return asset($relative);
            }

            $r2PublicUrl = rtrim((string) (config('filesystems.disks.r2.url') ?: config('filesystems.disks.r2_public.url')), '/');

            if ($r2PublicUrl !== '') {
                return $r2PublicUrl . '/' . $relative;
            }

            return asset($relative);
        }

        $disk = (string) config('media.disk', 'public');

        // Disk jarak jauh (S3/R2 lama) hanya dipakai bila memang dipilih lewat MEDIA_DISK dan bucket-nya ada.
        if ($disk !== 'public' && filled(config("filesystems.disks.{$disk}.bucket"))) {
            $resolved = (new DerivativeResolver())->resolve($disk, $path);

            return Storage::disk($disk)->url($resolved ?? $path);
        }

        // Disk lokal VPS: storage/app/public dilayani Nginx lewat symlink public/storage.
        // Derivatif WebP dipakai bila sudah dibuat DAN diverifikasi; kegagalan resolver = berkas asli.
        $candidates = array_filter([(new DerivativeResolver())->resolve('public', $path), $path]);

        foreach ($candidates as $candidate) {
            $rel = ltrim($candidate, '/');

            if (is_file(public_path($rel))) {
                return asset($rel);
            }

            if (is_file(public_path('storage/' . $rel))) {
                return asset('storage/' . $rel);
            }

            if (Storage::disk('public')->exists($rel)) {
                return Storage::disk('public')->url($rel);
            }
        }
        return null;
    }
}
