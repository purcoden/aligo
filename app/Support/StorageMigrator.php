<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Logika inti "pastikan berkas ada di disk tujuan, salin dari disk sumber
 * kalau belum ada" — dipisah dari App\Console\Commands\MigrateStorageToR2Command
 * supaya bisa diuji tanpa database (command itu sendiri butuh tabel Eloquent
 * sungguhan untuk query barisnya; logika salin-berkas di sini tidak).
 *
 * TIDAK PERNAH menghapus apa pun dari disk sumber — murni copy.
 */
class StorageMigrator
{
    public const ALREADY_PRESENT = 'already';
    public const COPIED          = 'copied';
    public const MISSING_SOURCE  = 'missing_source';

    /**
     * @return self::ALREADY_PRESENT|self::COPIED|self::MISSING_SOURCE
     */
    public static function ensureCopied(
        string $sourceDisk,
        string $sourcePath,
        string $targetDisk,
        string $targetPath,
        bool $dryRun = false
    ): string {
        if (Storage::disk($targetDisk)->exists($targetPath)) {
            return self::ALREADY_PRESENT;
        }

        if (!Storage::disk($sourceDisk)->exists($sourcePath)) {
            return self::MISSING_SOURCE;
        }

        if (!$dryRun) {
            $stream = Storage::disk($sourceDisk)->readStream($sourcePath);

            if ($stream === false || $stream === null) {
                throw new RuntimeException("Gagal membuka stream baca untuk '{$sourcePath}'.");
            }

            Storage::disk($targetDisk)->writeStream($targetPath, $stream);

            if (is_resource($stream)) {
                fclose($stream);
            }

            // Verifikasi eksplisit setelah upload, SEBELUM caller (command
            // migrasi) boleh menganggap ini sukses dan meng-update DB.
            // writeStream() dengan 'throw' => true (config/filesystems.php)
            // sudah melempar exception kalau API R2 menolak permintaannya,
            // tapi itu tidak membuktikan objeknya benar-benar bisa dibaca
            // balik — baris ini yang jadi bukti positif urutan
            // "upload -> verify -> update DB" benar-benar ditegakkan.
            if (!Storage::disk($targetDisk)->exists($targetPath)) {
                throw new RuntimeException(
                    "Upload ke '{$targetDisk}:{$targetPath}' tidak melempar error tapi objeknya tidak ditemukan saat diverifikasi ulang."
                );
            }
        }

        return self::COPIED;
    }
}
