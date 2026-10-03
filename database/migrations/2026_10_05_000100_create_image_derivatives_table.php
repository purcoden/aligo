<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Buku catatan (ledger) derivatif gambar teroptimasi (WebP) untuk gambar Admin
| yang tersimpan di disk media (R2). TIDAK menyimpan gambar: berkas tetap di
| R2 dengan mekanisme yang ada. Tabel ini hanya mencatat "path sumber -> path
| derivatif WebP" beserta ukuran/dimensi sumber, supaya:
|
|   - optimasi idempoten (sumber tak berubah => tidak diproses ulang);
|   - frontend hanya memakai derivatif yang SUDAH dibuat dan diverifikasi
|     (status 'ready'); selain itu tetap memakai berkas asli;
|   - kolom gambar di tabel lain (image_path, dst.) tidak pernah diubah dan
|     berkas asli tidak pernah dihapus oleh proses optimasi.
|
| Lihat App\Services\ImageOptimization\ImageOptimizer dan `media:optimize`.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('image_derivatives', function (Blueprint $table) {
            $table->id();
            $table->string('disk', 24);
            $table->string('source_path', 191);
            $table->unsignedBigInteger('source_size');
            $table->char('source_sha1', 40)->nullable();
            $table->string('source_mime', 32)->nullable();
            $table->unsignedInteger('source_width')->nullable();
            $table->unsignedInteger('source_height')->nullable();
            $table->string('derivative_path', 191)->nullable();
            $table->unsignedBigInteger('derivative_size')->nullable();
            $table->unsignedInteger('derivative_width')->nullable();
            $table->unsignedInteger('derivative_height')->nullable();
            $table->unsignedTinyInteger('quality')->nullable();
            // ready   : derivatif ada, terverifikasi, boleh dipakai frontend
            // skipped : sumber sengaja dibiarkan (already-webp, no-gain, ...)
            // failed  : gagal; frontend tetap memakai berkas asli, boleh dicoba lagi
            $table->string('status', 16);
            $table->string('reason', 64)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->unique(['disk', 'source_path']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('image_derivatives');
    }
};
