<?php

namespace App\Support;

/**
 * Ubah path relatif lama (VPS lokal) menjadi path relatif baru (R2)
 * berdasarkan pemetaan prefix folder di config/storage_paths.php.
 *
 * Idempotent lewat desain: kalau $path SUDAH berbentuk path baru (mis.
 * command migrasi sudah pernah jalan dan meng-update DB), map() langsung
 * mengembalikannya apa adanya — dipanggil ulang tidak pernah merusak path
 * yang sudah benar.
 */
class StoragePathMapper
{
    public static function map(string $path, string $oldPrefix, string $newPrefix): string
    {
        $path      = ltrim($path, '/');
        $oldPrefix = trim($oldPrefix, '/');
        $newPrefix = trim($newPrefix, '/');

        if (self::hasPrefix($path, $newPrefix)) {
            return $path;
        }

        if (self::hasPrefix($path, $oldPrefix)) {
            $rest = substr($path, strlen($oldPrefix));

            return $newPrefix . $rest;
        }

        // Bentuk path tidak dikenali (bukan old maupun new prefix) — biarkan
        // apa adanya, caller (command migrasi) yang memutuskan cara
        // melaporkannya sebagai anomali.
        return $path;
    }

    private static function hasPrefix(string $path, string $prefix): bool
    {
        return $path === $prefix || str_starts_with($path, $prefix . '/');
    }
}
