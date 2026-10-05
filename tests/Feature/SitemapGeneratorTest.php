<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Services\Seo\SitemapGenerator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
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
}
