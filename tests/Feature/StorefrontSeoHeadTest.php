<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Services\FlashSale\FlashSalePricing;
use App\Support\StorefrontTicker;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsFlashSaleSchema;
use Tests\TestCase;

/**
 * Metadata SEO storefront: satu title/description/canonical/og per halaman,
 * robots hanya di halaman yang memang tidak boleh diindeks, JSON-LD valid.
 */
class StorefrontSeoHeadTest extends TestCase
{
    use BuildsFlashSaleSchema;

    protected function setUp(): void
    {
        parent::setUp();

        // Header memanggil ticker (query vip_transactions); migrasi penuh tidak
        // berjalan di sqlite, jadi ticker diganti kosong.
        $this->app->instance(StorefrontTicker::class, new class extends StorefrontTicker {
            public function items(): array
            {
                return [];
            }
        });
        Schema::dropIfExists('vip_transactions');
        Schema::dropIfExists('vip_services');
        Schema::dropIfExists('service_categories');
        Schema::dropIfExists('catalog_filters');
        Schema::create('catalog_filters', function (Blueprint $table) {
            $table->id();
            $table->string('key')->nullable();
            $table->string('label')->nullable();
            $table->timestamps();
        });
        Schema::create('service_categories', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16)->default('game');
            $table->string('name', 120);
            $table->string('label', 120)->nullable();
            $table->text('server_options')->nullable();
            $table->string('input_type', 64)->nullable();
            $table->string('slug', 190)->nullable();
            $table->unsignedBigInteger('catalog_filter_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        // Sidebar "Top Up Game" artikel menghitung penjualan lewat vip_transactions.
        Schema::create('vip_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vip_service_id')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });
        Schema::create('vip_services', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16)->default('game');
            $table->unsignedBigInteger('service_category_id')->nullable();
            $table->string('code', 64);
            $table->string('category', 120)->default('-');
            $table->string('name', 255);
            $table->text('note')->nullable();
            $table->string('server', 32)->nullable();
            $table->longText('meta')->nullable();
            $table->string('input_type', 64)->nullable();
            $table->integer('price_basic')->default(0);
            $table->integer('price_premium')->default(0);
            $table->integer('price_special')->default(0);
            $table->integer('sell_price')->default(0);
            $table->string('status', 16)->default('available');
            $table->boolean('is_active')->default(true);
            $table->string('margin_type', 8)->default('flat');
            $table->decimal('margin_value', 12, 2)->default(0);
            $table->timestamps();
        });

        $this->app->instance(FlashSalePricing::class, new class extends FlashSalePricing {
            public function itemsFor(\Illuminate\Support\Collection $services, ?string $ipHash = null): \Illuminate\Support\Collection
            {
                return collect();
            }
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('vip_transactions');
        Schema::dropIfExists('vip_services');
        Schema::dropIfExists('service_categories');
        Schema::dropIfExists('catalog_filters');
        Schema::dropIfExists('payment_settings');
        Schema::dropIfExists('manual_transfer_accounts');
        parent::tearDown();
    }

    private function headOf(string $html): string
    {
        return substr($html, 0, strpos($html, '</head>'));
    }

    public function test_static_pages_have_single_canonical_og_and_no_robots_by_default(): void
    {
        foreach (['/faq', '/kontak', '/refund-policy', '/syarat-ketentuan', '/calculator/winrate', '/calculator/zodiac'] as $uri) {
            $html = $this->get($uri)->assertOk()->getContent();
            $head = $this->headOf($html);

            $this->assertSame(1, substr_count($head, 'rel="canonical"'), "canonical {$uri}");
            $this->assertSame(1, substr_count($head, 'property="og:title"'), "og:title {$uri}");
            $this->assertSame(1, substr_count($head, 'property="og:url"'), "og:url {$uri}");
            $this->assertSame(1, substr_count($head, '<title>'), "title {$uri}");
            $this->assertStringNotContainsString('name="robots"', $head, "robots {$uri}");
            $this->assertSame(1, substr_count($html, '<h1'), "h1 {$uri}");
        }
    }

    public function test_home_intro_sits_right_below_the_banner_and_is_visible(): void
    {
        $this->buildFlashSaleSchema();
        // Beranda membaca banner & artikel; cukup tabel kosong untuk menguji urutan blok.
        foreach (['banners', 'articles'] as $table) {
            Schema::dropIfExists($table);
            Schema::create($table, function (Blueprint $t) {
                $t->id();
                $t->boolean('is_active')->default(true);
                $t->unsignedInteger('priority')->default(1);
                $t->dateTime('published_at')->nullable();
                $t->timestamps();
            });
        }
        Schema::table('catalog_filters', function (Blueprint $t) {
            $t->boolean('is_active')->default(true);
            $t->boolean('is_system')->default(false);
            $t->unsignedInteger('sort_order')->default(0);
        });
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(1, substr_count($html, 'class="ag-intro"'));

        $intro  = strpos($html, 'class="ag-intro"');
        $banner = strpos($html, 'class="ag-banner"');
        $this->assertGreaterThan($banner, $intro);
        // Tepat di bawah banner: section pertama setelah banner ditutup adalah intro.
        $bannerEnd = strpos($html, '</section>', $banner);
        $this->assertSame($intro - strlen('<section '), strpos($html, '<section', $bannerEnd));
        // Sebelum Flash Sale, katalog, berita, dan blok berikutnya.
        $this->assertLessThan(strpos($html, 'id="katalog"'), $intro);
        $this->assertLessThan(strpos($html, 'id="keunggulan"'), $intro);
        $this->assertLessThan(strpos($html, 'id="metode-bayar"') ?: PHP_INT_MAX, $intro);
        if (str_contains($html, 'id="kabar"')) {
            $this->assertLessThan(strpos($html, 'id="kabar"'), $intro);
        }
        // Blok intro tertutup rapi sebelum section berikutnya.
        $end   = strpos($html, '</section>', $intro);
        $block = substr($html, $intro, $end - $intro);
        // Teks persis dari config, tanpa duplikasi di tempat lain.
        $this->assertSame(1, substr_count($html, e(config('storefront.home_intro.lead'))));
        $this->assertSame(1, substr_count($html, e(config('storefront.home_intro.detail'))));

        // Tidak disembunyikan.
        $this->assertDoesNotMatchRegularExpression('#hidden|display:\s*none|visibility:\s*hidden|opacity:\s*0#i', $block);
        $this->assertStringContainsString(e(config('storefront.home_intro.h1')), $block);

        // Legalitas usaha: tampil di footer persis seperti dokumen OSS; tanpa klaim "PT".
        $this->assertStringContainsString('Legalitas &amp; Informasi Usaha', $html);
        foreach (['030148.01/DJAI.PSE/09/2026', '280926009153600000003', '2809260091536', '202609-2918-1739-2039-780'] as $no) {
            $this->assertStringContainsString($no, $html);
        }
        $this->assertDoesNotMatchRegularExpression('#PT\.?\s+ALIGO#i', $html);

        // Logo instansi penerbit: berkas ada di disk, catatan lama dihapus, aset lama diganti simbol BKPM saja,
        // dan logo OSS yang memuat Garuda tidak dipasang.
        foreach (['komdigi.webp', 'bkpm-simbol.webp'] as $file) {
            $this->assertFileExists(public_path('assets/images/legal/'.$file));
            $this->assertStringContainsString('assets/images/legal/'.$file, $html);
        }
        $this->assertFileDoesNotExist(public_path('assets/images/legal/bkpm-kementerian-investasi.svg'));
        $this->assertLessThan(15000, filesize(public_path('assets/images/legal/bkpm-simbol.webp')));
        $this->assertStringNotContainsString('bukan tanda kerja sama', $html);
        $this->assertStringNotContainsString('Logo ditampilkan hanya untuk', $html);

        // Lima kartu legalitas: Nomor Kegiatan Usaha (KBLI 47901) tepat di tengah (urutan ke-3 dari 5, featured).
        preg_match_all('#<div class="ag-bizlegal__item([^"]*)">\s*<dt>([^<]+)</dt>#', $html, $m);
        $this->assertCount(5, $m[2]);
        $this->assertSame('Nomor Kegiatan Usaha', $m[2][2]);
        $this->assertStringContainsString('ag-bizlegal__item--featured', $m[1][2]);
        $this->assertSame(1, substr_count($html, 'ag-bizlegal__item--featured'));
        $this->assertStringContainsString('KBLI 47901', $html);
        $this->assertStringNotContainsString('OSS-LOGO', $html);
        $this->assertStringNotContainsString('garuda', strtolower($html));
        $this->assertStringNotContainsString('terverifikasi', strtolower($html));
    }

    public function test_noindex_pages_emit_exactly_one_robots_meta(): void
    {
        foreach (['/masuk', '/daftar', '/invoices', '/konfirmasi-pembayaran', '/leaderboard', '/pembayaran/gagal', '/pembayaran/selesai'] as $uri) {
            $head = $this->headOf($this->get($uri)->getContent());
            $this->assertSame(1, substr_count($head, 'name="robots"'), "robots {$uri}");
            $this->assertStringContainsString('noindex', $head, $uri);
        }
    }

    public function test_robots_txt_does_not_block_noindex_pages(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));

        foreach (['/masuk', '/daftar', '/lupa-password', '/invoices', '/konfirmasi-pembayaran', '/produk', '/informasi', '/faq'] as $path) {
            $this->assertDoesNotMatchRegularExpression('#^Disallow: ' . preg_quote($path, '#') . '$#m', $robots, $path);
        }
    }

    private function createPaymentTables(): void
    {
        Schema::dropIfExists('payment_settings');
        Schema::dropIfExists('manual_transfer_accounts');
        if (!Schema::hasTable('users')) {
            Schema::create('users', fn ($t) => $t->id());
        }
        foreach ([
            '2026_09_04_000200_create_payment_settings_table.php', '2026_09_05_000100_add_credit_card_fields_to_payment_settings_table.php',
            '2026_09_08_000100_add_active_flags_to_payment_settings_table.php', '2026_09_19_000100_add_qris_manual_to_payment_settings_table.php',
            '2026_09_22_000200_split_tripay_fees_in_payment_settings.php', '2026_09_30_000100_add_per_channel_fees_to_payment_settings_table.php',
            '2026_09_30_000200_add_per_channel_visibility_to_payment_settings_table.php',
        ] as $file) {
            (require database_path("migrations/{$file}"))->up();
        }
        Schema::create('manual_transfer_accounts', function ($t) {
            $t->id();
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('priority')->default(0);
            $t->string('bank_name')->nullable();
            $t->string('account_number')->nullable();
            $t->string('account_holder')->nullable();
            $t->string('bank_code')->nullable();
            $t->string('note')->nullable();
            $t->timestamps();
        });
    }

    public function test_product_page_has_unique_metadata_and_valid_product_schema(): void
    {
        $this->createPaymentTables();

        try {
            ServiceCategory::query()->forceCreate([
                'id' => 1, 'kind' => 'game', 'name' => 'Mobile Legends', 'label' => 'Mobile Legends',
                'slug' => 'mobile-legends', 'is_active' => true,
            ]);
            foreach ([['86 Diamonds', 20000], ['172 Diamonds', 40000]] as $i => [$name, $price]) {
                VipService::query()->forceCreate([
                    'kind' => 'game', 'service_category_id' => 1, 'code' => "ML{$i}", 'name' => $name,
                    'price_basic' => $price, 'sell_price' => $price, 'status' => 'available', 'is_active' => true,
                ]);
            }

            $html = $this->get('/produk/mobile-legends')->assertOk()->getContent();
            $head = $this->headOf($html);

            $this->assertSame(1, substr_count($head, '<title>'));
            $this->assertSame(1, substr_count($head, 'property="og:title"'));
            $this->assertSame(1, substr_count($head, 'property="og:image"'));
            $this->assertSame(1, substr_count($head, 'rel="canonical"'));
            $this->assertStringContainsString('href="' . url('/produk/mobile-legends') . '"', $head);
            $this->assertStringNotContainsString('Termurah', $head);
            $this->assertStringNotContainsString('Murah', $head);
            $this->assertStringContainsString('Daftar Harga | ALIGO', $head);
            $this->assertStringContainsString('mulai Rp20.000', $head);
            $this->assertStringContainsString('Diamond &amp; Weekly Diamond Pass. 2 pilihan nominal mulai Rp20.000.', $head);
            $this->assertStringContainsString('Mobile Legends (ML) — Daftar Harga | ALIGO', $head);

            $this->assertSame(1, substr_count($html, 'application/ld+json'), 'tepat satu blok JSON-LD di halaman produk');
            preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $head, $m);
            $json = json_decode($m[1] ?? '', true);
            $this->assertIsArray($json);
            $this->assertSame('https://schema.org', $json['@context'] ?? null);
            $this->assertSame('Product', $json['@type']);
            $this->assertSame('20000', $json['offers']['lowPrice']);
            $this->assertSame('40000', $json['offers']['highPrice']);
            $this->assertSame(2, $json['offers']['offerCount']);
        } finally {
        }
    }

    public function test_manual_product_copy_adds_narrative_and_faq_but_never_overrides_serp_based_meta(): void
    {
        $this->createPaymentTables();

        ServiceCategory::query()->forceCreate([
            'id' => 1, 'kind' => 'game', 'name' => 'Mobile Legends B', 'label' => 'Mobile Legends ID',
            'slug' => 'mobile-legends-b', 'is_active' => true,
        ]);
        ServiceCategory::query()->forceCreate([
            'id' => 2, 'kind' => 'game', 'name' => 'Tanpa Narasi', 'label' => 'Tanpa Narasi',
            'slug' => 'tanpa-narasi', 'is_active' => true,
        ]);
        foreach ([1, 2] as $categoryId) {
            VipService::query()->forceCreate([
                'kind' => 'game', 'service_category_id' => $categoryId, 'code' => "C{$categoryId}", 'name' => '86 Diamonds',
                'price_basic' => 20000, 'sell_price' => 20000, 'status' => 'available', 'is_active' => true,
            ]);
        }

        $html = $this->get('/produk/mobile-legends-b')->assertOk()->getContent();
        $head = $this->headOf($html);

        // Title/description tetap dari SeoTitle (SERP), bukan dari config/product_copy.php.
        $this->assertStringContainsString('Mobile Legends ID (ML) — Daftar Harga | ALIGO</title>', $head);
        $this->assertStringContainsString('Daftar Harga | ALIGO', $head);
        $this->assertStringNotContainsString('Otomatis 24 Jam | ALIGO', $head);
        $this->assertStringContainsString('Diamond &amp; Weekly Diamond Pass.', $head);

        // Narasi + FAQ tampil, dan FAQPage JSON-LD valid & identik dengan FAQ yang terlihat.
        $this->assertStringContainsString('class="product-about"', $html);
        $this->assertStringContainsString('Berapa lama diamond Mobile Legends masuk setelah bayar?', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $head, $m);
        $types = array_map(fn ($raw) => json_decode($raw, true)['@type'] ?? null, $m[1]);
        sort($types);
        $this->assertSame(['FAQPage', 'Product'], $types);
        $faq = collect($m[1])->map(fn ($raw) => json_decode($raw, true))->firstWhere('@type', 'FAQPage');
        $this->assertSame('https://schema.org', $faq['@context']);
        $this->assertCount(count(config('product_copy.mobile-legends-b.faq')), $faq['mainEntity']);

        // Produk tanpa entri copy tidak mendapat blok narasi maupun FAQPage.
        $other = $this->get('/produk/tanpa-narasi')->assertOk()->getContent();
        $this->assertStringNotContainsString('class="product-about"', $other);
        $this->assertStringNotContainsString('FAQPage', $other);
    }

    public function test_article_pages_emit_valid_json_ld_without_duplicate_og(): void
    {
        Schema::dropIfExists('articles');
        if (!Schema::hasTable('users')) {
            Schema::create('users', fn ($t) => $t->id());
        }
        (require database_path('migrations/2026_09_04_000100_create_articles_table.php'))->up();

        try {
            \App\Models\Article::query()->forceCreate([
                'title' => 'Cara Top Up Diamond', 'slug' => 'cara-top-up-diamond', 'category' => 'Panduan',
                'excerpt' => 'Langkah singkat.', 'body' => '<p>Isi</p>', 'priority' => 1, 'image_path' => 'articles/x.webp',
                'is_active' => true, 'published_at' => now()->subDay(),
            ]);

            $index = $this->get('/informasi')->assertOk()->getContent();
            $show = $this->get('/informasi/cara-top-up-diamond')->assertOk()->getContent();

            foreach ([$index, $show] as $html) {
                $head = $this->headOf($html);
                $this->assertSame(1, substr_count($head, 'property="og:title"'));
                $this->assertSame(1, substr_count($head, 'name="twitter:card"'));
                $this->assertSame(1, substr_count($html, '<h1'));
                preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $head, $m);
                $this->assertNotEmpty($m[1]);
                foreach ($m[1] as $raw) {
                    $decoded = json_decode($raw, true);
                    $this->assertIsArray($decoded, 'JSON-LD harus valid');
                    // Blade punya directive @context; tanpa escape @@ kuncinya terkompilasi jadi kode PHP.
                    $this->assertSame('https://schema.org', $decoded['@context'] ?? null, 'JSON-LD harus punya @context');
                }
            }

            $this->assertStringContainsString('"@type":"CollectionPage"', $index);
            $this->assertStringContainsString('"@type":"Article"', $show);
            $this->assertStringContainsString('"@type":"BreadcrumbList"', $show);
            $this->assertStringContainsString('og:type" content="article"', $show);
        } finally {
            Schema::dropIfExists('articles');
        }
    }

    public function test_article_sidebar_lists_final_topup_games_in_fixed_order(): void
    {
        Schema::dropIfExists('articles');
        if (!Schema::hasTable('users')) {
            Schema::create('users', fn ($t) => $t->id());
        }
        (require database_path('migrations/2026_09_04_000100_create_articles_table.php'))->up();

        try {
            \App\Models\Article::query()->forceCreate([
                'title' => 'Cara Top Up Diamond', 'slug' => 'cara-top-up-diamond', 'category' => 'Panduan',
                'excerpt' => 'Langkah singkat.', 'body' => '<p>Isi</p>', 'priority' => 1, 'image_path' => 'articles/x.webp',
                'is_active' => true, 'published_at' => now()->subDay(),
            ]);

            // Urutan insert sengaja diacak; Genshin Impact dan "Lainnya" ada di katalog
            // tetapi tidak boleh tampil di widget.
            $rows = [
                [5, 'Valorant', 'game-valorant'], [3, 'Free Fire', 'game-free-fire'], [7, 'Genshin Impact', 'game-genshin-impact'],
                [1, 'Mobile Legends B', 'mobile-legends-b'], [9, 'Mobile Legends', 'mobile-legends'], [4, 'Honor of Kings Global', 'game-honor-of-kings-global'], [8, 'PLN', 'prepaid-pln'], [6, 'Lainnya', 'game-lain'],
                [2, 'PUBG Mobile (ID)', 'game-pubg-mobile-id'],
            ];
            foreach ($rows as [$id, $name, $slug]) {
                ServiceCategory::query()->forceCreate(['id' => $id, 'kind' => 'game', 'name' => $name, 'label' => $name, 'slug' => $slug, 'is_active' => true]);
                VipService::query()->forceCreate([
                    'kind' => 'game', 'service_category_id' => $id, 'code' => "T{$id}", 'name' => 'Paket',
                    'price_basic' => 1000, 'sell_price' => 1000, 'status' => 'available', 'is_active' => true,
                ]);
            }

            $html = $this->get('/informasi/cara-top-up-diamond')->assertOk()->getContent();
            preg_match('#<ul class="ag-article__topup">(.*?)</ul>#s', $html, $m);
            $list = $m[1] ?? '';

            $this->assertStringContainsString('Top Up Game', $html);
            preg_match_all('#<strong>(.*?)</strong>#', $list, $names);
            $this->assertSame(['Mobile Legends B', 'PUBG Mobile (ID)', 'Free Fire', 'Honor of Kings Global', 'Valorant'], $names[1]);
            foreach (['mobile-legends-b', 'game-pubg-mobile-id', 'game-free-fire', 'game-honor-of-kings-global', 'game-valorant'] as $slug) {
                $this->assertStringContainsString(route('storefront.product', $slug), $list);
            }
            $this->assertCount(5, $names[1]);
            $this->assertStringNotContainsString('/produk/mobile-legends"', $list);
            $this->assertStringNotContainsString('PLN', $list);
            $this->assertStringNotContainsString('prepaid-pln', $list);
            $this->assertStringNotContainsString('Genshin', $list);
            $this->assertStringNotContainsString('Lainnya', $list);
        } finally {
            Schema::dropIfExists('articles');
        }
    }

    public function test_articles_are_listed_newest_published_first_regardless_of_priority_or_id(): void
    {
        Schema::dropIfExists('articles');
        if (!Schema::hasTable('users')) {
            Schema::create('users', fn ($t) => $t->id());
        }
        (require database_path('migrations/2026_09_04_000100_create_articles_table.php'))->up();

        try {
            $make = fn (string $slug, int $priority, $at) => \App\Models\Article::query()->forceCreate([
                'title' => "Judul $slug", 'slug' => $slug, 'category' => 'Berita', 'excerpt' => 'x',
                'body' => '<p>Isi</p>', 'priority' => $priority, 'image_path' => 'articles/x.webp',
                'is_active' => true, 'published_at' => $at,
            ]);

            // ID besar + priority 1 tapi terbit paling lama; yang baru punya priority 99.
            $make('lama', 1, now()->subDays(5));
            $make('tengah', 50, now()->subDays(2));
            $make('baru', 99, now()->subHour());

            $html = $this->get('/informasi')->assertOk()->getContent();
            $this->assertLessThan(strpos($html, 'Judul tengah'), strpos($html, 'Judul baru'));
            $this->assertLessThan(strpos($html, 'Judul lama'), strpos($html, 'Judul tengah'));

            $show = $this->get('/informasi/lama')->assertOk()->getContent();
            $this->assertStringContainsString('Artikel Terkait', $show);
            $this->assertStringContainsString('data-copy-link', $show);
        } finally {
            Schema::dropIfExists('articles');
        }
    }
}
