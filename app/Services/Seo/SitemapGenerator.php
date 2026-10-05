<?php

namespace App\Services\Seo;

use App\Models\Article;
use App\Models\ServiceCategory;
use Illuminate\Support\Collection;

/**
 * Menyusun sitemap.xml dan robots.txt dari seluruh halaman publik storefront.
 * Dipakai oleh menu Config > SEO dan perintah `php artisan seo:generate`.
 */
class SitemapGenerator
{
    private const STATIC_PAGES = [
        ['/', 'daily', '1.0'],
        ['/informasi', 'daily', '0.7'],
        ['/calculator/winrate', 'monthly', '0.5'],
        ['/calculator/magic-wheel', 'monthly', '0.5'],
        ['/calculator/zodiac', 'monthly', '0.5'],
        ['/syarat-ketentuan', 'yearly', '0.3'],
        ['/kebijakan-privasi', 'yearly', '0.3'],
        ['/refund-policy', 'yearly', '0.3'],
        ['/faq', 'monthly', '0.4'],
        ['/kontak', 'yearly', '0.4'],
    ];

    /*
     * Sengaja TIDAK masuk sitemap (dan alasannya):
     *   /leaderboard  noindex — datanya dummy (LeaderboardBoard), bukan transaksi nyata
     *   /invoices, /konfirmasi-pembayaran, /masuk, /daftar, /lupa-password
     *                 utilitas/auth: meta noindex, tidak punya nilai pencarian
     *   /pembayaran/*, /dashboard/*, /admin/*  privat per pengguna
     *   /?page=N di /informasi  halaman paginasi: bisa dirayapi lewat tautan, tidak perlu di sitemap
     */

    /*
     * robots.txt hanya menutup area privat/teknis. Halaman yang memakai meta
     * noindex (/masuk, /daftar, /lupa-password, /invoices, /konfirmasi-pembayaran)
     * SENGAJA tidak di-Disallow: crawler harus bisa membaca noindex-nya, kalau
     * tidak URL yang sudah terlanjur terindeks tetap muncul tanpa bisa dikeluarkan.
     * robots.txt BUKAN mekanisme keamanan; akses dijaga auth/signed URL di aplikasi.
     */
    private const DISALLOW = [
        '/admin', '/dashboard', '/checkout', '/pembayaran', '/pesanan',
        '/reset-password', '/keluar', '/katalog/cari', '/invoices/cari',
        '/asisten', '/webhooks', '/*/cek-id',
    ];

    private string $base;

    public function __construct(?string $baseUrl = null)
    {
        $this->base = rtrim($baseUrl ?: config('app.url'), '/');
    }

    public function baseUrl(): string
    {
        return $this->base;
    }

    public function isSecure(): bool
    {
        return str_starts_with($this->base, 'https://');
    }

    /** @return array{static:int, products:int, articles:int, total:int} */
    public function stats(): array
    {
        $static   = count(self::STATIC_PAGES);
        $products = $this->productQuery()->count();
        $articles = $this->articleQuery()->count();

        return compact('static', 'products', 'articles') + ['total' => $static + $products + $articles];
    }

    public function sitemap(): string
    {
        $urls = $this->urls()->map(fn (array $u) => $this->entry($u));

        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n"
            . $urls->implode("\n") . "\n"
            . '</urlset>' . "\n";
    }

    public function robots(): string
    {
        return "User-agent: *\nAllow: /\n"
            . collect(self::DISALLOW)->map(fn ($p) => "Disallow: {$p}")->implode("\n")
            . "\n\nSitemap: {$this->base}/sitemap.xml\n";
    }

    private function urls(): Collection
    {
        $static = collect(self::STATIC_PAGES)->map(fn ($p) => [
            'loc' => $p[0] === '/' ? $this->base . '/' : $this->base . $p[0],
            'lastmod' => null, 'changefreq' => $p[1], 'priority' => $p[2],
        ]);

        // Syarat yang sama dengan halaman produk bisa dibuka — tidak ada URL 404.
        $products = $this->productQuery()
            ->orderBy('slug')
            ->get(['service_categories.id', 'slug'])
            ->map(fn ($c) => [
                // Tanpa lastmod: updated_at kategori ikut berubah oleh sinkronisasi
                // provider (bukan perubahan konten yang bermakna bagi pengguna).
                'loc' => "{$this->base}/produk/{$c->slug}",
                'lastmod' => null, 'changefreq' => 'daily', 'priority' => '0.9',
            ]);

        $articles = $this->articleQuery()
            ->orderByDesc('published_at')
            ->get(['slug', 'published_at', 'updated_at'])
            ->map(fn ($a) => [
                'loc' => "{$this->base}/informasi/{$a->slug}",
                'lastmod' => $a->updated_at ?? $a->published_at, 'changefreq' => 'weekly', 'priority' => '0.6',
            ]);

        return $static->concat($products)->concat($articles);
    }

    private function productQuery()
    {
        return ServiceCategory::storefront()->whereNotNull('slug');
    }

    private function articleQuery()
    {
        return Article::published()->whereNotNull('slug');
    }

    private function entry(array $u): string
    {
        $lines = ['  <url>', '    <loc>' . htmlspecialchars($u['loc'], ENT_XML1) . '</loc>'];
        if ($u['lastmod']) {
            $lines[] = '    <lastmod>' . $u['lastmod']->toAtomString() . '</lastmod>';
        }
        $lines[] = "    <changefreq>{$u['changefreq']}</changefreq>";
        $lines[] = "    <priority>{$u['priority']}</priority>";
        $lines[] = '  </url>';

        return implode("\n", $lines);
    }
}
