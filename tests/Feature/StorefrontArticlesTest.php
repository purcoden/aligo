<?php

namespace Tests\Feature;

use App\Models\Article;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontArticlesTest extends TestCase
{
    use RefreshDatabase;

    public function test_articles_index_and_detail_render_with_favor_branding_and_related_articles(): void
    {
        $main = Article::create([
            'title' => 'Panduan Top Up Diamond FAVOR Cepat dan Aman',
            'slug' => 'panduan-top-up-diamond-favor-cepat',
            'category' => 'Panduan',
            'excerpt' => 'Langkah mudah top up game otomatis 24 jam di FAVOR.',
            'body' => '<h2>Cara Memesan</h2><p>Pilih game, masukkan ID, lalu selesaikan pembayaran.</p>',
            'image_path' => 'assets/aligo/banners/banner-topup-game-desktop.webp',
            'is_active' => true,
            'published_at' => now()->subHours(2),
        ]);

        $related = Article::create([
            'title' => 'Tips Mengamankan Akun Game Sebelum Top Up',
            'slug' => 'tips-mengamankan-akun-game-favor',
            'category' => 'Panduan',
            'excerpt' => 'Pastikan ID dan server akun sudah sesuai.',
            'body' => '<p>Periksa kembali nickname sebelum checkout.</p>',
            'image_path' => 'assets/aligo/banners/banner-topup-game-desktop.webp',
            'is_active' => true,
            'published_at' => now()->subHours(5),
        ]);

        $draft = Article::create([
            'title' => 'Draft Artikel Tidak Aktif',
            'slug' => 'draft-artikel-tidak-aktif-favor',
            'category' => 'Promo',
            'excerpt' => 'Tidak boleh tampil ke publik.',
            'body' => '<p>Draft.</p>',
            'image_path' => 'assets/aligo/banners/banner-topup-game-desktop.webp',
            'is_active' => false,
            'published_at' => now()->subDay(),
        ]);

        // 1. Halaman daftar artikel (/informasi)
        $indexRes = $this->get(route('storefront.articles.index'));
        $indexRes->assertOk();
        $indexRes->assertSee('Informasi &amp; Berita', false);
        $indexRes->assertSee($main->title);
        $indexRes->assertSee($related->title);
        $indexRes->assertDontSee($draft->title);
        $indexRes->assertSee(config('storefront.brand', 'ALIGO'));

        // 2. Halaman detail artikel (/informasi/{slug})
        $showRes = $this->get(route('storefront.articles.show', $main->slug));
        $showRes->assertOk();
        $showRes->assertSee($main->title);
        $showRes->assertSee('Tim ' . config('storefront.brand', 'ALIGO'));
        $showRes->assertSee('Berita Terbaru');
        $showRes->assertSee('Artikel Terkait');
        $showRes->assertSee($related->title);
        $showRes->assertSee('data-copy-link', false);
        $showRes->assertSee(config('storefront.brand', 'ALIGO'));

        // 3. Artikel draft mengembalikan 404
        $this->get(route('storefront.articles.show', $draft->slug))->assertNotFound();
    }
}
