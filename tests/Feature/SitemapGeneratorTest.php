<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Services\Seo\SitemapGenerator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Sitemap/robots harus memuat semua halaman publik yang benar-benar bisa
 * dibuka storefront, dan mengecualikan halaman privat/aksi serta
 * produk/artikel yang tidak layak tampil. Lihat App\Services\Seo\SitemapGenerator.
 */
class SitemapGeneratorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('vip_services');
        Schema::dropIfExists('service_categories');
        Schema::dropIfExists('articles');

        Schema::create('service_categories', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16)->default('game');
            $table->string('name', 120);
            $table->string('label', 120)->nullable();
            $table->string('slug', 190)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('vip_services', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 24)->default('digiflazz');
            $table->string('kind', 16)->default('game');
            $table->unsignedBigInteger('service_category_id')->nullable();
            $table->string('code', 64);
            $table->string('name', 255);
            $table->longText('meta')->nullable();
            $table->integer('sell_price')->default(0);
            $table->string('status', 16)->default('available');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->string('title', 180);
            $table->string('slug', 200)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Config::set('vipayment.not_sellable', []);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('vip_services');
        Schema::dropIfExists('service_categories');
        Schema::dropIfExists('articles');
        parent::tearDown();
    }

    private function sellableCategory(int $id, string $slug): ServiceCategory
    {
        $category = ServiceCategory::query()->forceCreate([
            'id' => $id, 'kind' => 'game', 'name' => "Cat {$id}", 'slug' => $slug, 'is_active' => true,
        ]);

        VipService::query()->forceCreate([
            'kind' => 'game', 'service_category_id' => $id, 'code' => 'S' . $id,
            'name' => 'SKU', 'meta' => ['joki' => false],
            'status' => 'available', 'is_active' => true, 'sell_price' => 1000,
        ]);

        return $category;
    }

    public function test_sitemap_includes_static_public_pages(): void
    {
        $xml = (new SitemapGenerator('https://aligo.test'))->sitemap();

        $this->assertStringContainsString('<loc>https://aligo.test/</loc>', $xml);
        $this->assertStringContainsString('<loc>https://aligo.test/h2h</loc>', $xml);
        $this->assertStringContainsString('<priority>0.9</priority>', $xml);
        $this->assertStringContainsString('<loc>https://aligo.test/referral</loc>', $xml);
        $this->assertStringContainsString('<changefreq>weekly</changefreq>', $xml);
        $this->assertStringContainsString('<priority>0.8</priority>', $xml);
        $this->assertStringContainsString('<loc>https://aligo.test/informasi</loc>', $xml);
        $this->assertStringNotContainsString('/leaderboard', $xml);
        $this->assertStringContainsString('<loc>https://aligo.test/faq</loc>', $xml);
        $this->assertStringContainsString('<loc>https://aligo.test/kontak</loc>', $xml);
        $this->assertStringContainsString('<loc>https://aligo.test/refund-policy</loc>', $xml);
        $this->assertStringContainsString('<loc>https://aligo.test/calculator/winrate</loc>', $xml);
        $this->assertStringContainsString('<loc>https://aligo.test/syarat-ketentuan</loc>', $xml);
        $this->assertStringContainsString('<loc>https://aligo.test/kebijakan-privasi</loc>', $xml);
    }

    public function test_sitemap_includes_sellable_product_and_excludes_unsellable(): void
    {
        $this->sellableCategory(1, 'mobile-legends');

        // Kategori tidak aktif — tidak boleh tampil.
        ServiceCategory::query()->forceCreate([
            'id' => 2, 'kind' => 'game', 'name' => 'Cat 2', 'slug' => 'nonaktif', 'is_active' => false,
        ]);

        // Kategori diblok lewat config('vipayment.not_sellable').
        $this->sellableCategory(3, 'diblok');
        Config::set('vipayment.not_sellable', [3]);

        $xml = (new SitemapGenerator('https://aligo.test'))->sitemap();

        $this->assertStringContainsString('<loc>https://aligo.test/produk/mobile-legends</loc>', $xml);
        $this->assertStringNotContainsString('/produk/nonaktif', $xml);
        $this->assertStringNotContainsString('/produk/diblok', $xml);
    }

    public function test_sitemap_includes_published_article_and_excludes_draft_and_future(): void
    {
        Article::query()->forceCreate([
            'title' => 'Sudah Terbit', 'slug' => 'sudah-terbit', 'is_active' => true,
            'published_at' => now()->subDay(),
        ]);
        Article::query()->forceCreate([
            'title' => 'Draft', 'slug' => 'draft', 'is_active' => false,
            'published_at' => now()->subDay(),
        ]);
        Article::query()->forceCreate([
            'title' => 'Dijadwalkan', 'slug' => 'dijadwalkan', 'is_active' => true,
            'published_at' => now()->addDay(),
        ]);

        $xml = (new SitemapGenerator('https://aligo.test'))->sitemap();

        $this->assertStringContainsString('<loc>https://aligo.test/informasi/sudah-terbit</loc>', $xml);
        $this->assertStringNotContainsString('/informasi/draft', $xml);
        $this->assertStringNotContainsString('/informasi/dijadwalkan', $xml);
    }

    public function test_robots_disallows_private_paths_and_points_to_sitemap(): void
    {
        $robots = (new SitemapGenerator('https://aligo.test'))->robots();

        $this->assertStringContainsString("User-agent: *\nAllow: /", $robots);
        $this->assertStringContainsString('Disallow: /admin', $robots);
        $this->assertStringContainsString('Disallow: /dashboard', $robots);
        $this->assertStringContainsString('Disallow: /checkout', $robots);
        $this->assertStringContainsString('Disallow: /h2h/pricelist', $robots);
        // Halaman ber-noindex harus tetap bisa dirayapi agar noindex terbaca.
        $this->assertStringNotContainsString("Disallow: /masuk
", $robots);
        $this->assertStringNotContainsString("Disallow: /invoices
", $robots);
        $this->assertStringContainsString('Sitemap: https://aligo.test/sitemap.xml', $robots);
    }

    public function test_generate_command_refuses_non_https_base_url_without_writing_files(): void
    {
        $exitCode = Artisan::call('seo:generate', ['--url' => 'http://not-secure.test']);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('harus https', Artisan::output());
    }

    // ---------------------------------------------------------------------
    // Status admin -> keanggotaan sitemap (aturan identik dengan storefront)
    // ---------------------------------------------------------------------

    private function locs(?SitemapGenerator $g = null): array
    {
        $xml = ($g ?? new SitemapGenerator('https://aligo.test'))->sitemap();
        preg_match_all('#<loc>([^<]+)</loc>#', $xml, $m);

        return $m[1];
    }

    public function test_product_membership_follows_admin_status_both_ways(): void
    {
        $cat = $this->sellableCategory(1, 'mobile-legends');
        $url = 'https://aligo.test/produk/mobile-legends';
        $this->assertContains($url, $this->locs());

        // Kategori dinonaktifkan -> keluar; diaktifkan lagi -> masuk.
        $cat->update(['is_active' => false]);
        $this->assertNotContains($url, $this->locs());
        $cat->update(['is_active' => true]);
        $this->assertContains($url, $this->locs());

        // Semua layanan dinonaktifkan (halaman 404) -> keluar.
        VipService::query()->where('service_category_id', 1)->update(['is_active' => false]);
        $this->assertNotContains($url, $this->locs());
        VipService::query()->where('service_category_id', 1)->update(['is_active' => true]);
        $this->assertContains($url, $this->locs());

        // Hanya layanan joki -> halaman 404 -> keluar.
        VipService::query()->where('service_category_id', 1)->update(['meta' => json_encode(['joki' => true])]);
        $this->assertNotContains($url, $this->locs());
        VipService::query()->where('service_category_id', 1)->update(['meta' => json_encode(['joki' => false])]);

        // Stok habis di provider: halaman tetap terbuka (tampil "Habis") -> tetap ada.
        VipService::query()->where('service_category_id', 1)->update(['status' => 'empty']);
        $this->assertContains($url, $this->locs());

        // Nama Vilog (topup via login belum dijual) -> halaman 404 -> keluar.
        $cat->update(['name' => 'Mobile Legends Vilog']);
        $this->assertNotContains($url, $this->locs());
    }

    public function test_category_without_slug_or_services_never_appears(): void
    {
        // Lewat query builder: model mengisi slug otomatis saat dibuat, jadi data lama tanpa slug hanya bisa ada begini.
        \Illuminate\Support\Facades\DB::table('service_categories')->insert([
            'id' => 5, 'kind' => 'game', 'name' => 'Tanpa Slug', 'slug' => null, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        VipService::query()->forceCreate([
            'kind' => 'game', 'service_category_id' => 5, 'code' => 'S5', 'name' => 'SKU',
            'meta' => ['joki' => false], 'status' => 'available', 'is_active' => true, 'sell_price' => 1,
        ]);
        ServiceCategory::query()->forceCreate(['id' => 6, 'kind' => 'game', 'name' => 'Tanpa Layanan', 'slug' => 'tanpa-layanan', 'is_active' => true]);

        $locs = $this->locs();
        $this->assertNotContains('https://aligo.test/produk/tanpa-layanan', $locs);
        $this->assertSame([], array_values(array_filter($locs, fn ($l) => str_contains($l, '/produk/'))));
    }

    public function test_article_membership_follows_admin_status_both_ways(): void
    {
        $a = Article::query()->forceCreate(['title' => 'A', 'slug' => 'artikel-a', 'is_active' => true, 'published_at' => now()->subDay()]);
        $url = 'https://aligo.test/informasi/artikel-a';
        $this->assertContains($url, $this->locs());

        $a->update(['is_active' => false]);
        $this->assertNotContains($url, $this->locs());

        $a->update(['is_active' => true, 'published_at' => now()->addHour()]); // dijadwalkan
        $this->assertNotContains($url, $this->locs());

        $a->update(['published_at' => now()->subMinute()]); // terbit
        $this->assertContains($url, $this->locs());
    }

    // ---------------------------------------------------------------------
    // Validitas XML & aturan URL
    // ---------------------------------------------------------------------

    public function test_sitemap_is_valid_xml_with_unique_absolute_https_public_urls_only(): void
    {
        $this->sellableCategory(1, 'mobile-legends');
        Article::query()->forceCreate(['title' => 'A', 'slug' => 'artikel-a', 'is_active' => true, 'published_at' => now()->subDay()]);

        $xml = (new SitemapGenerator('https://aligo.test'))->sitemap();

        $dom = new \DOMDocument();
        $this->assertTrue($dom->loadXML($xml), 'sitemap.xml harus XML valid');
        $this->assertSame('urlset', $dom->documentElement->nodeName);
        $this->assertSame('http://www.sitemaps.org/schemas/sitemap/0.9', $dom->documentElement->namespaceURI);

        $locs = $this->locs();
        $this->assertSame(count($locs), count(array_unique($locs)), 'tidak boleh ada URL ganda');
        $this->assertLessThanOrEqual(50000, count($locs));

        foreach ($locs as $loc) {
            $this->assertMatchesRegularExpression('#^https://aligo\.test/#', $loc);
            $this->assertStringNotContainsString('?', $loc);
            $this->assertStringNotContainsString('#', $loc);
            $this->assertDoesNotMatchRegularExpression(
                '#/(admin|dashboard|checkout|pembayaran|pesanan|masuk|daftar|lupa-password|reset-password|verifikasi-email|invoices|konfirmasi-pembayaran|katalog|asisten|webhooks|api|leaderboard)(/|$)#',
                $loc,
                "URL privat/noindex tidak boleh ada di sitemap: {$loc}"
            );
        }
    }

    public function test_every_sitemap_url_matches_a_real_public_get_route(): void
    {
        $this->sellableCategory(1, 'mobile-legends');
        Article::query()->forceCreate(['title' => 'A', 'slug' => 'artikel-a', 'is_active' => true, 'published_at' => now()->subDay()]);

        $routes = app('router')->getRoutes();

        foreach ($this->locs() as $loc) {
            $path = parse_url($loc, PHP_URL_PATH);
            $route = $routes->match(Request::create($path, 'GET'));

            $this->assertNotContains('auth', $route->gatherMiddleware(), "{$path} butuh login");
            $this->assertNotContains('auth:sanctum', $route->gatherMiddleware(), "{$path} butuh login");
            $this->assertFalse(str_starts_with(ltrim($route->uri(), '/'), 'admin'), "{$path} adalah rute admin");
        }
    }

    // ---------------------------------------------------------------------
    // lastmod hanya untuk perubahan bermakna
    // ---------------------------------------------------------------------

    public function test_lastmod_uses_publish_date_and_ignores_unrelated_updated_at_churn(): void
    {
        $published = now()->subDays(3)->startOfSecond();
        $a = Article::query()->forceCreate(['title' => 'A', 'slug' => 'artikel-a', 'is_active' => true, 'published_at' => $published]);
        $this->sellableCategory(1, 'mobile-legends');

        $before = (new SitemapGenerator('https://aligo.test'))->sitemap();
        $this->assertStringContainsString('<lastmod>' . $published->toAtomString() . '</lastmod>', $before);

        // Pekerjaan massal yang menyentuh updated_at (mis. optimasi gambar) tidak boleh mengubah sitemap.
        Article::query()->whereKey($a->id)->update(['updated_at' => now()->addDay()]);
        ServiceCategory::query()->update(['updated_at' => now()->addDay()]);
        $this->assertSame($before, (new SitemapGenerator('https://aligo.test'))->sitemap());

        // Halaman produk/statis tidak mengarang lastmod: hanya satu <lastmod> (artikel).
        $this->assertSame(1, substr_count($before, '<lastmod>'));
    }

    // ---------------------------------------------------------------------
    // Satu sumber, penulisan hanya bila berubah, penanda perubahan
    // ---------------------------------------------------------------------

    private function useTempPublicDir(): string
    {
        $dir = sys_get_temp_dir() . '/aligo-sitemap-' . uniqid();
        File::makeDirectory($dir);
        $this->app->usePublicPath($dir);

        return $dir;
    }

    public function test_write_only_rewrites_files_when_content_changes(): void
    {
        $dir = $this->useTempPublicDir();
        $g = new SitemapGenerator('https://aligo.test');

        $this->assertSame(['sitemap' => true, 'robots' => true], $g->write());
        $this->assertSame($g->sitemap(), File::get("{$dir}/sitemap.xml"));
        $this->assertSame($g->robots(), File::get("{$dir}/robots.txt"));
        $this->assertFileDoesNotExist("{$dir}/sitemap.xml.tmp");

        touch("{$dir}/sitemap.xml", 1700000000);
        clearstatcache();
        $this->assertSame(['sitemap' => false, 'robots' => false], $g->write());
        clearstatcache();
        $this->assertSame(1700000000, filemtime("{$dir}/sitemap.xml"));

        $this->sellableCategory(1, 'mobile-legends');
        $this->assertSame(['sitemap' => true, 'robots' => false], $g->write());
        $this->assertStringContainsString('/produk/mobile-legends', File::get("{$dir}/sitemap.xml"));

        File::deleteDirectory($dir);
    }

    public function test_admin_status_change_marks_dirty_and_if_dirty_command_rebuilds_once(): void
    {
        $dir = $this->useTempPublicDir();
        Config::set('app.url', 'https://aligo.test');
        Cache::flush();
        SitemapGenerator::clearDirty();

        // Tanpa perubahan: --if-dirty tidak menulis apa pun.
        $this->assertSame(0, Artisan::call('seo:generate', ['--if-dirty' => true]));
        $this->assertFileDoesNotExist("{$dir}/sitemap.xml");

        // Admin menerbitkan artikel -> penanda menyala -> sitemap dibangun, penanda padam.
        $a = Article::query()->forceCreate(['title' => 'A', 'slug' => 'artikel-a', 'is_active' => true, 'published_at' => now()->subDay()]);
        $this->assertTrue(SitemapGenerator::isDirty());
        $this->assertSame(0, Artisan::call('seo:generate', ['--if-dirty' => true]));
        $this->assertFalse(SitemapGenerator::isDirty());
        $this->assertStringContainsString('/informasi/artikel-a', File::get("{$dir}/sitemap.xml"));

        // Admin menonaktifkan artikel -> sitemap ikut berubah tanpa edit XML manual.
        $a->update(['is_active' => false]);
        $this->assertTrue(SitemapGenerator::isDirty());
        Artisan::call('seo:generate', ['--if-dirty' => true]);
        $this->assertStringNotContainsString('/informasi/artikel-a', File::get("{$dir}/sitemap.xml"));

        // Perubahan yang tidak memengaruhi sitemap (hanya updated_at) tidak menyalakan penanda.
        $a->touch();
        $this->assertFalse(SitemapGenerator::isDirty());

        // Ganti judul = slug (URL) ikut berubah (hook Article::updating) -> sitemap harus ikut.
        $a->update(['title' => 'Judul baru', 'is_active' => true]);
        $this->assertSame('judul-baru', $a->slug);
        $this->assertTrue(SitemapGenerator::isDirty());

        File::deleteDirectory($dir);
    }

    public function test_full_generate_reports_unchanged_when_nothing_changed(): void
    {
        $dir = $this->useTempPublicDir();
        Config::set('app.url', 'https://aligo.test');

        Artisan::call('seo:generate');
        Artisan::call('seo:generate');

        $this->assertStringContainsString('tidak berubah', Artisan::output());

        File::deleteDirectory($dir);
    }

    public function test_scheduler_runs_dirty_check_every_minute_and_full_build_hourly(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($e) => str_contains($e->command, 'seo:generate'))
            ->mapWithKeys(fn ($e) => [trim(explode('seo:generate', $e->command)[1]) => $e->expression]);

        $this->assertSame('* * * * *', $events['--if-dirty']);
        $this->assertSame('0 * * * *', $events['']);
    }
}
