<?php

namespace App\Services\Seo;

use App\Models\Article;
use App\Models\ServiceCategory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

/**
 * Menyusun sitemap.xml dan robots.txt dari seluruh halaman publik storefront.
 * SATU-SATUNYA sumber sitemap: menu Config > SEO (unduh), perintah
 * `php artisan seo:generate`, dan observer status (App\Observers\SitemapSourceObserver)
 * semuanya memakai kelas ini. public/sitemap.xml adalah KELUARAN, bukan berkas
 * yang disunting tangan.
 *
 * Aturan produk/artikel sengaja identik dengan yang ditegakkan storefront:
 *   produk  = ServiceCategory::storefront() (sama dengan 404 di StorefrontController::sellableServices)
 *   artikel = Article::published()           (sama dengan 404 di StorefrontController::articleShow)
 */
class SitemapGenerator
{
    /** Penanda "ada perubahan status di admin": dibaca `seo:generate --if-dirty` oleh scheduler. */
    public const DIRTY_KEY = 'seo.sitemap.dirty';

    /**
     * Waktu terakhir penanda ditulis oleh proses ini. Sinkronisasi provider menyimpan
     * ribuan VipService; jangan tulis cache tiap kali. Jeda 30 dtk (bukan permanen)
     * agar worker berumur panjang tetap menyalakan ulang penanda yang sudah dihapus
     * `seo:generate` di proses lain.
     */
    private static int $markedAt = 0;

    public static function markDirty(): void
    {
        if (time() - self::$markedAt < 30) {
            return;
        }

        self::$markedAt = time();
        Cache::put(self::DIRTY_KEY, true, now()->addDay());
    }

    public static function isDirty(): bool
    {
        return (bool) Cache::get(self::DIRTY_KEY, false);
    }

    public static function clearDirty(): void
    {
        self::$markedAt = 0;
        Cache::forget(self::DIRTY_KEY);
    }

    private const STATIC_PAGES = [
        ['/', 'daily', '1.0'],
        ['/h2h', 'weekly', '0.9'],
        ['/referral', 'weekly', '0.8'],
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
        '/h2h/pricelist', '/webhooks', '/*/cek-id',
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
        $static = count(self::STATIC_PAGES);
        $products = $this->productQuery()->count();
        $articles = $this->articleQuery()->count();

        return compact('static', 'products', 'articles') + ['total' => $static + $products + $articles];
    }

    public function sitemap(): string
    {
        $urls = $this->urls()->map(fn (array $u) => $this->entry($u));

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n"
            .$urls->implode("\n")."\n"
            .'</urlset>'."\n";
    }

    /**
     * Tulis public/sitemap.xml dan public/robots.txt (atomik) HANYA bila isinya
     * berbeda dari berkas yang ada, supaya mtime/ETag tidak berubah tanpa alasan.
     *
     * @return array{sitemap:bool, robots:bool} true = berkas ditulis ulang
     */
    public function write(?string $dir = null): array
    {
        $dir = rtrim($dir ?? public_path(), '/\\');
        $changed = [];

        foreach (['sitemap' => ['sitemap.xml', $this->sitemap()], 'robots' => ['robots.txt', $this->robots()]] as $key => [$file, $content]) {
            $path = "{$dir}/{$file}";
            $changed[$key] = ! is_file($path) || File::get($path) !== $content;

            if (! $changed[$key]) {
                continue;
            }

            if (is_writable($dir)) {
                $tmp = "{$path}.tmp." . getmypid() . '.' . bin2hex(random_bytes(4));
                try {
                    if (File::put($tmp, $content) === false) {
                        throw new \RuntimeException("Gagal menulis berkas sementara {$tmp}");
                    }
                    File::move($tmp, $path);
                } catch (\Throwable $e) {
                    if (is_file($tmp)) {
                        @unlink($tmp);
                    }
                    throw new \RuntimeException(
                        "Gagal memperbarui {$path} secara atomik (berkas lama dipertahankan): {$e->getMessage()}",
                        0,
                        $e
                    );
                }
            } elseif (is_file($path) && is_writable($path)) {
                // Fallback saat direktori public tidak writable oleh www-data tetapi
                // berkas target (sitemap.xml / robots.txt) sudah writable dengan LOCK_EX.
                File::put($path, $content, true);
            } else {
                // Jangan sentuh atau potong berkas lama bila izin tidak memadai.
                throw new \RuntimeException(
                    "Izin tulis tidak memadai untuk memperbarui {$path} (direktori {$dir} dan berkas target tidak writable; berkas lama dipertahankan)."
                );
            }
        }

        return $changed;
    }

    /**
     * AI search crawlers yang diizinkan secara eksplisit untuk indeks & sitasi pencarian AI
     * (acuan: OpenAI Crawlers / OAI-SearchBot & Bing/AI Search Guidelines), tetap tunduk
     * pada batas area privat DISALLOW yang sama dengan User-agent: *.
     *
     * @var array<int, string>
     */
    private const AI_SEARCH_CRAWLERS = [
        'OAI-SearchBot',
        'ChatGPT-User',
        'PerplexityBot',
        'Claude-SearchBot',
    ];

    public function robots(): string
    {
        $disallowBlock = collect(self::DISALLOW)->map(fn ($p) => "Disallow: {$p}")->implode("\n");

        $blocks = [
            "User-agent: *\nAllow: /\n{$disallowBlock}",
        ];

        foreach (self::AI_SEARCH_CRAWLERS as $bot) {
            $blocks[] = "User-agent: {$bot}\nAllow: /\n{$disallowBlock}";
        }

        return implode("\n\n", $blocks)."\n\nSitemap: {$this->base}/sitemap.xml\n";
    }

    private function urls(): Collection
    {
        $static = collect(self::STATIC_PAGES)->map(fn ($p) => [
            'loc' => $p[0] === '/' ? $this->base.'/' : $this->base.$p[0],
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
            ->get(['slug', 'published_at'])
            ->map(fn ($a) => [
                'loc' => "{$this->base}/informasi/{$a->slug}",
                // published_at, bukan updated_at: updated_at ikut berubah oleh
                // pekerjaan massal (optimasi gambar, backfill) yang bukan
                // perubahan konten. Tanggal terbit stabil dan jujur.
                'lastmod' => $a->published_at, 'changefreq' => 'weekly', 'priority' => '0.6',
            ]);

        return $static->concat($products)->concat($articles)->unique('loc')->values();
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
        $lines = ['  <url>', '    <loc>'.htmlspecialchars($u['loc'], ENT_XML1).'</loc>'];
        if ($u['lastmod']) {
            $lines[] = '    <lastmod>'.$u['lastmod']->toAtomString().'</lastmod>';
        }
        $lines[] = "    <changefreq>{$u['changefreq']}</changefreq>";
        $lines[] = "    <priority>{$u['priority']}</priority>";
        $lines[] = '  </url>';

        return implode("\n", $lines);
    }
}
