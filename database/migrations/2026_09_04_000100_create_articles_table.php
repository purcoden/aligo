<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Modul Informasi & Berita (halaman "Kabar" storefront, konten sebelumnya
| statis lewat config('storefront.news') — lihat catatan di
| App\Http\Controllers\ArticleController). Struktur mengikuti pola
| `banners` (priority, is_active, image_path/image_thumb, ImageUploadService)
| ditambah kolom khusus artikel: slug untuk URL detail, excerpt untuk kartu
| listing, body untuk isi lengkap, dan field SEO terpisah supaya admin bisa
| menulis meta title/description berbeda dari judul/isi artikel tanpa
| memaksakan satu teks untuk dua kebutuhan (dibaca manusia vs muncul di hasil
| pencarian).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->string('title', 180);
            $table->string('slug', 200)->unique();
            $table->string('category', 60);
            $table->string('excerpt', 300);
            $table->longText('body');
            $table->string('image_path');
            $table->string('image_thumb')->nullable();

            // SEO — dipisah dari title/excerpt: judul artikel yang bagus untuk
            // dibaca manusia ("Promo Akhir Tahun Sudah Dimulai!") sering bukan
            // judul yang bagus untuk hasil pencarian ("Promo Top Up Game Akhir
            // Tahun 2026 - Diskon hingga 30% | ALIGO"). Nullable: kalau
            // dikosongkan, fallback ke title/excerpt saat merender <head>
            // (lihat Article::getSeoTitleAttribute() dst).
            $table->string('meta_title', 70)->nullable();
            $table->string('meta_description', 160)->nullable();
            // og_image terpisah dari image_path: gambar Open Graph idealnya
            // rasio 1.91:1 (1200x630), beda dari gambar kartu artikel yang
            // mengikuti rasio kartu berita di storefront (lihat config/media.php
            // 'article'). Nullable — fallback ke image_path kalau kosong.
            $table->string('og_image_path')->nullable();

            $table->unsignedInteger('priority')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamp('published_at')->nullable();

            $table->foreignId('created_by')->nullable()
                ->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index(['is_active', 'priority']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('articles');
    }
};
