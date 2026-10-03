<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Menambahkan kolom `variant` pada image_derivatives untuk varian responsif (mis. banner 1280w).
|
| Migrasi 2026_10_05_000100_create_image_derivatives_table SUDAH berjalan di produksi dan tidak
| diubah; ini migrasi susulan.
|
|   variant = 'optimized' : derivatif utama (seukuran asli) — nilai bawaan, jadi SEMUA baris yang sudah
|                           ada otomatis menjadi 'optimized' tanpa UPDATE terpisah.
|   variant = 'w{lebar}'  : varian responsif untuk srcset (mis. 'w1280').
|
| Kunci unik berubah dari (disk, source_path) menjadi (disk, source_path, variant), supaya satu gambar
| bisa punya derivatif utama + beberapa varian.
|
| Aman di produksi:
|   - Additive: kolom NOT NULL dengan DEFAULT 'optimized'; kode lama yang tidak mengenal `variant`
|     tetap bisa menulis (nilai bawaan terisi) selama masa transisi deploy.
|   - Kunci unik BARU dibuat lebih dulu, baru yang lama dilepas: tidak ada saat tanpa jaminan keunikan.
|   - Idempoten: aman dijalankan ulang bila sempat berhenti di tengah (cek kolom/indeks sebelum mengubah).
|   - Tidak ada baris yang dihapus atau diubah pada up().
*/
return new class extends Migration
{
    private const TABLE = 'image_derivatives';

    public function up(): void
    {
        if (!Schema::hasColumn(self::TABLE, 'variant')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->string('variant', 16)->default('optimized')->after('source_path');
            });
        }

        // 1) kunci unik baru dulu
        if (!Schema::hasIndex(self::TABLE, ['disk', 'source_path', 'variant'], 'unique')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->unique(['disk', 'source_path', 'variant']);
            });
        }

        // 2) baru lepas kunci unik lama (disk, source_path)
        if (Schema::hasIndex(self::TABLE, ['disk', 'source_path'], 'unique')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropUnique(['disk', 'source_path']);
            });
        }
    }

    public function down(): void
    {
        // Varian bisa dibuat ulang kapan saja (media:optimize); hapus agar kunci unik lama bisa dipulihkan.
        if (Schema::hasColumn(self::TABLE, 'variant')) {
            DB::table(self::TABLE)->where('variant', '!=', 'optimized')->delete();
        }

        if (!Schema::hasIndex(self::TABLE, ['disk', 'source_path'], 'unique')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->unique(['disk', 'source_path']);
            });
        }

        if (Schema::hasIndex(self::TABLE, ['disk', 'source_path', 'variant'], 'unique')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropUnique(['disk', 'source_path', 'variant']);
            });
        }

        if (Schema::hasColumn(self::TABLE, 'variant')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropColumn('variant');
            });
        }
    }
};
