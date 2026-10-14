<?php

namespace Tests\Feature;

use App\Models\VipTransaction;
use App\Support\CustomerOrderSummary;
use App\Support\DashboardCategoryTiles;
use App\Support\DashboardInfoFeed;
use Tests\Concerns\BuildsDashboardFixtures;
use Tests\TestCase;

/**
 * Beranda dashboard (tahap 4): ringkasan akun dengan definisi tegas, panel
 * informasi dari data nyata, dan tile kategori dari katalog aktif.
 */
class CustomerDashboardHomeTest extends TestCase
{
    use BuildsDashboardFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildDashboardSchema();
    }

    // ---------------------------------------------------------------- ringkasan

    public function test_summary_counts_only_this_customers_active_orders_by_the_documented_definition(): void
    {
        $me    = $this->dashCustomer();
        $other = $this->dashCustomer('orang.lain');
        $now   = now();

        // Aktif: menunggu bayar (belum kedaluwarsa dan tanpa batas waktu).
        $this->dashTrx($me, 'U1');
        $this->dashTrx($me, 'U2', ['payment_expired_at' => $now->copy()->addHour()]);
        // Tidak aktif: menunggu bayar tapi sudah kedaluwarsa.
        $this->dashTrx($me, 'U3', ['payment_expired_at' => $now->copy()->subMinute()]);
        // Aktif: menunggu verifikasi.
        $this->dashTrx($me, 'V1', ['payment_status' => VipTransaction::PAY_AWAITING_VERIFICATION]);
        // Aktif: pembayaran diterima, sedang berjalan.
        $this->dashTrx($me, 'P1', ['status' => VipTransaction::STATUS_PENDING, 'payment_status' => VipTransaction::PAY_PAID]);
        $this->dashTrx($me, 'P2', ['status' => VipTransaction::STATUS_WAITING, 'payment_status' => VipTransaction::PAY_PAID]);
        $this->dashTrx($me, 'P3', ['status' => VipTransaction::STATUS_PROCESSING, 'payment_status' => VipTransaction::PAY_PAID]);
        // Tidak aktif: final.
        $this->dashTrx($me, 'F1', ['status' => VipTransaction::STATUS_SUCCESS, 'payment_status' => VipTransaction::PAY_PAID]);
        $this->dashTrx($me, 'F2', ['status' => VipTransaction::STATUS_ERROR, 'payment_status' => VipTransaction::PAY_PAID]);
        $this->dashTrx($me, 'F3', ['status' => VipTransaction::STATUS_CANCELED]);
        // Milik orang lain tidak ikut.
        $this->dashTrx($other, 'O1');
        $this->dashTrx($other, 'O2', ['status' => VipTransaction::STATUS_PENDING, 'payment_status' => VipTransaction::PAY_PAID]);

        $s = CustomerOrderSummary::for($me, $now);

        $this->assertSame(2, $s['awaiting_payment']);
        $this->assertSame(1, $s['awaiting_verification']);
        $this->assertSame(3, $s['in_progress']);
        $this->assertSame(6, $s['active']);
    }

    public function test_summary_total_spent_is_paid_orders_in_the_last_30_days_only(): void
    {
        $me  = $this->dashCustomer();
        $now = now();

        $paid = fn (string $ref, int $price, string $pay, ?\Carbon\CarbonInterface $at = null) => tap(
            $this->dashTrx($me, $ref, ['sell_price' => $price, 'payment_status' => $pay, 'status' => VipTransaction::STATUS_SUCCESS]),
            function ($t) use ($at) {
                if ($at) {
                    $t->created_at = $at;
                    $t->saveQuietly();
                }
            }
        );

        $paid('A', 10000, VipTransaction::PAY_PAID);
        $paid('B', 5000, VipTransaction::PAY_MANUAL, $now->copy()->subDays(29));
        $paid('C', 7000, VipTransaction::PAY_PAID, $now->copy()->subDays(31));          // di luar rentang
        $paid('D', 3000, VipTransaction::PAY_REFUND);                                  // dikembalikan
        $this->dashTrx($me, 'E', ['sell_price' => 9000]);                              // belum dibayar

        $this->assertSame(15000, CustomerOrderSummary::for($me, $now)['spent']);
    }

    public function test_summary_is_zero_for_a_new_customer(): void
    {
        $s = CustomerOrderSummary::for($this->dashCustomer());

        $this->assertSame(0, $s['active']);
        $this->assertSame(0, $s['spent']);
    }

    // ------------------------------------------------------------ kategori

    public function test_category_tiles_come_from_active_catalog_filters_only(): void
    {
        $game    = $this->dashFilter('game', 'GAME', 1);
        $voucher = $this->dashFilter('voucher', 'VOUCHER', 2);
        $dead    = $this->dashFilter('mati', 'Filter Mati', 3, false);
        $empty   = $this->dashFilter('kosong', 'Kosong', 4);

        $a = $this->dashCategory(1, $game, ['label' => 'Game A', 'slug' => 'game-a']);
        $b = $this->dashCategory(2, $game, ['label' => 'Game B', 'slug' => 'game-b']);
        $v = $this->dashCategory(3, $voucher, ['label' => 'Voucher X', 'slug' => 'voucher-x']);
        $this->dashCategory(4, $dead, ['label' => 'Di filter mati', 'slug' => 'di-filter-mati']);
        $this->dashCategory(5, $game, ['label' => 'Nonaktif', 'slug' => 'nonaktif', 'is_active' => false]);
        $this->dashCategory(6, $game, ['label' => 'Via Login', 'slug' => 'via-login', 'name' => 'Game Vilog']);
        $this->dashCategory(7, $game, ['label' => 'Tanpa Layanan', 'slug' => 'tanpa-layanan']);

        foreach ([1, 2, 3, 4, 5, 6] as $id) {
            $this->dashService($id);
        }

        $this->actingAs($this->dashCustomer(), 'customer');
        $tabs = (new \ReflectionMethod(\App\Http\Controllers\Store\StorefrontController::class, 'catalogTabs'))
            ->invoke(app(\App\Http\Controllers\Store\StorefrontController::class));

        $tiles = collect(DashboardCategoryTiles::make($tabs))->keyBy('key');

        // Game: A, B (nonaktif/vilog/tanpa layanan tidak ikut); voucher: 1 -> langsung ke form.
        $this->assertSame(2, $tiles['game']['count']);
        $this->assertStringContainsString('/dashboard/order/game', $tiles['game']['href']);
        $this->assertStringNotContainsString('/game-a', $tiles['game']['href']);

        $this->assertSame(1, $tiles['voucher']['count']);
        // Filter berisi satu produk pun menuju katalog dulu (kartu sebelum detail).
        $this->assertStringEndsWith('/dashboard/order/voucher', $tiles['voucher']['href']);

        // Filter nonaktif / kosong tidak punya tile sendiri.
        $this->assertArrayNotHasKey('mati', $tiles->all());
        $this->assertArrayNotHasKey('kosong', $tiles->all());

        // Kategori di filter nonaktif jatuh ke fallback "Lainnya", seperti beranda publik.
        $this->assertTrue($tiles->has('lainnya'));
    }

    public function test_tile_icons_follow_the_visible_label_then_key_then_fallback(): void
    {
        $this->assertSame(['gamepad', 'blue'], DashboardCategoryTiles::iconFor('game', 'GAME'));
        $this->assertSame(['wallet', 'lime'], DashboardCategoryTiles::iconFor('streaming', 'E-Wallet'));   // key lama, label baru
        $this->assertSame(['bolt', 'amber'], DashboardCategoryTiles::iconFor('token-pln', 'Token PLN'));
        $this->assertSame(['signal', 'cyan'], DashboardCategoryTiles::iconFor('paket-internet', 'Paket Internet'));
        $this->assertSame(['ticket', 'yellow'], DashboardCategoryTiles::iconFor('voucher', 'Voucher'));
        $this->assertSame(['grid', 'neutral'], DashboardCategoryTiles::iconFor('baru', 'Sesuatu Baru'));
    }

    // ---------------------------------------------------------- panel informasi

    public function test_info_feed_has_at_least_four_real_entries_for_a_brand_new_customer(): void
    {
        $game = $this->dashFilter('game', 'GAME', 1);
        $this->dashCategory(1, $game, ['label' => 'Game A', 'slug' => 'game-a']);
        $this->dashCategory(2, $game, ['label' => 'Game B', 'slug' => 'game-b']);
        $this->dashService(1);
        $this->dashService(2);

        $customer = $this->dashCustomer();

        $feed = DashboardInfoFeed::build($customer, CustomerOrderSummary::for($customer));
        $keys = array_column($feed, 'key');

        $this->assertGreaterThanOrEqual(8, count($feed));
        foreach (['guide-order', 'guide-check-id', 'security', 'paid-pending', 'refund', 'contact', 'announcement-none'] as $key) {
            $this->assertContains($key, $keys);
        }

        // Tidak ada entri bersyarat bila syaratnya tidak terpenuhi.
        $this->assertNotContains('unpaid', $keys);
        $this->assertNotContains('flash', $keys);

        // Tanpa klaim jam layanan / "legal 100%" / kecepatan di mana pun.
        // ("7×24 jam" = batas waktu pengaduan refund dari Refund Policy, bukan klaim jam layanan.)
        $text = mb_strtolower(json_encode($feed, JSON_UNESCAPED_UNICODE));
        foreach (['aktif 24 jam', 'buka 24 jam', 'bantuan 24 jam', 'layanan 24 jam', 'selalu online'] as $claim) {
            $this->assertStringNotContainsString($claim, $text);
        }
        $this->assertStringNotContainsString('legal 100', $text);
        $this->assertStringNotContainsString('hitungan detik', $text);

        // Katalog produk bukan bagian dari feed dashboard (itu tugas halaman Order).
        $this->assertNotContains('catalog', $keys);
    }

    public function test_info_feed_unpaid_entry_appears_with_real_count_and_only_when_needed(): void
    {
        $customer = $this->dashCustomer();
        $this->dashTrx($customer, 'U1');
        $this->dashTrx($customer, 'U2');

        $feed  = DashboardInfoFeed::build($customer, CustomerOrderSummary::for($customer));
        $entry = collect($feed)->firstWhere('key', 'unpaid');

        $this->assertNotNull($entry);
        $this->assertSame('Penting', $entry['badge']);
        $this->assertStringContainsString('2 pesanan', $entry['body'][0]);
    }

    public function test_info_feed_shows_only_published_relevant_articles_and_announcements_first(): void
    {
        $this->dashArticle('esports-1', 'Esports, PUBG');
        $this->dashArticle('bola-1', 'Sepak Bola');
        $this->dashArticle('panduan-topup', 'Panduan, Top Up');
        $this->dashArticle('tips-aman', 'Tips Keamanan Akun');
        $this->dashArticle('info-game', 'Informasi Game');
        $this->dashArticle('pengumuman-1', 'Pengumuman');
        $this->dashArticle('draf', 'Panduan', ['is_active' => false]);
        $this->dashArticle('terjadwal', 'Panduan', ['published_at' => now()->addDay()]);
        $this->dashArticle('panduan-5', 'Panduan');
        $this->dashArticle('panduan-6', 'Panduan');

        $customer = $this->dashCustomer();
        $feed     = DashboardInfoFeed::build($customer, CustomerOrderSummary::for($customer));
        $keys     = array_column($feed, 'key');
        $articles = collect($feed)->filter(fn ($e) => str_starts_with($e['key'], 'article-') && $e['badge'] === 'Berita');

        $titles = $articles->pluck('title')->all();
        $this->assertNotContains('Artikel esports-1', $titles);
        $this->assertNotContains('Artikel bola-1', $titles);
        $this->assertNotContains('Artikel draf', $titles);
        $this->assertNotContains('Artikel terjadwal', $titles);
        $this->assertLessThanOrEqual(4, $articles->count());
        $this->assertGreaterThanOrEqual(3, $articles->count());

        // Pengumuman tampil, dengan badge sendiri, sebelum entri informasi umum & berita.
        $announce = collect($feed)->first(fn ($e) => $e['title'] === 'Artikel pengumuman-1');
        $this->assertNotNull($announce);
        $this->assertSame('Pengumuman', $announce['badge']);
        $this->assertLessThan(array_search('payment', $keys, true) === false ? PHP_INT_MAX : array_search('payment', $keys, true),
            array_search($announce['key'], $keys, true));
    }

    public function test_info_feed_with_no_relevant_articles_shows_none_and_does_not_pad_with_esports(): void
    {
        $this->dashArticle('esports-1', 'Esports, PUBG');
        $this->dashArticle('bola-1', 'Sepak Bola');

        $customer = $this->dashCustomer();
        $feed     = DashboardInfoFeed::build($customer, CustomerOrderSummary::for($customer));

        $this->assertEmpty(array_filter($feed, fn ($e) => str_starts_with($e['key'], 'article-')));
    }

    public function test_category_matching_is_case_insensitive_and_checks_each_comma_separated_label(): void
    {
        $this->assertTrue(DashboardInfoFeed::categoryMatches('Esports, Panduan Top Up', ['panduan']));
        $this->assertTrue(DashboardInfoFeed::categoryMatches('TIPS KEAMANAN', ['tips']));
        $this->assertFalse(DashboardInfoFeed::categoryMatches('Esports, PUBG Mobile', config('dashboard.info.article_categories')));
        $this->assertFalse(DashboardInfoFeed::categoryMatches(null, ['panduan']));
    }

    // -------------------------------------------------------------- halaman

    public function test_home_renders_banner_summary_info_panel_categories_and_recent_orders_in_order(): void
    {
        $game = $this->dashFilter('game', 'GAME', 1);
        $this->dashCategory(1, $game, ['label' => 'Game A', 'slug' => 'game-a']);
        $this->dashCategory(2, $game, ['label' => 'Game B', 'slug' => 'game-b']);
        $this->dashService(1);
        $this->dashService(2);

        $me = $this->dashCustomer();
        $this->actingAs($me, 'customer');
        $this->dashTrx($me, 'ALGHOME00001');

        $html = $this->get('/dashboard')->assertOk()->getContent();

        // Urutan DOM (sama di desktop dan mobile): banner → ringkasan → akses cepat → transaksi terbaru → informasi.
        $positions = array_map(fn (string $needle) => strpos($html, $needle), [
            'ag-home__banner', 'ag-home__summary', 'ag-home__quick', 'ag-home__recent', 'ag-home__info',
        ]);
        $this->assertNotContains(false, $positions);
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions);

        $this->assertStringContainsString('Pesanan aktif', $html);
        $this->assertStringContainsString('Total belanja', $html);
        $this->assertStringContainsString('Informasi Terbaru', $html);
        // Katalog produk tidak ditampilkan di dashboard (ada di halaman Order).
        $this->assertStringNotContainsString('Kategori produk', $html);
        $this->assertStringNotContainsString('ag-home__cats', $html);
        $this->assertStringContainsString('Menunggu bayar', $html);
        $this->assertStringContainsString('Sedang diproses', $html);
        $this->assertStringContainsString('aria-label="Akses cepat"', $html);
        $this->assertStringContainsString(route('storefront.dashboard.order'), $html);
        $this->assertStringContainsString('ALGHOME00001', $html);
        $this->assertStringContainsString('role="region" aria-label="Daftar informasi terbaru" tabindex="0"', $html);

        // Banner bawaan ALIGO tampil bila tidak ada banner aktif (sama seperti beranda publik).
        $this->assertStringContainsString('hero-banner.webp', $html);

        $this->assertStringNotContainsString('aktif 24 jam', $html);
        $this->assertStringNotContainsString('Saldo', $html);
        $this->assertStringNotContainsString('Level', $html);
    }

    public function test_home_for_a_customer_without_orders_or_catalog_still_renders_empty_states(): void
    {
        $this->actingAs($this->dashCustomer(), 'customer');

        $html = $this->get('/dashboard')->assertOk()->getContent();

        $this->assertStringContainsString('Tidak ada pesanan berjalan', $html);
        $this->assertStringNotContainsString('Belum ada produk yang tersedia', $html);
        $this->assertStringContainsString('Kamu belum punya transaksi.', $html);
    }

    public function test_home_banner_slide_counts_0_1_and_3(): void
    {
        $this->actingAs($this->dashCustomer(), 'customer');

        $banner = fn (int $i, bool $active = true) => \App\Models\Banner::query()->forceCreate([
            'title' => "B{$i}", 'link' => null, 'image_path' => "banners/{$i}.webp", 'priority' => $i, 'is_active' => $active,
        ]);

        // 0 banner aktif -> banner bawaan.
        $banner(9, false);
        $html0 = $this->get('/dashboard')->getContent();
        $this->assertSame(1, substr_count($html0, 'class="ag-banner__slide"'));
        $this->assertStringContainsString('hero-banner.webp', $html0);

        // 1 banner -> tanpa panah/indikator.
        $banner(1);
        $html1 = $this->get('/dashboard')->getContent();
        $this->assertSame(1, substr_count($html1, 'class="ag-banner__slide"'));
        $this->assertStringNotContainsString('data-role="carousel-dots"', $html1);

        // 3 banner -> carousel lengkap, slide non-pertama inert.
        $banner(2);
        $banner(3);
        $html3 = $this->get('/dashboard')->getContent();
        $this->assertSame(3, substr_count($html3, 'ag-banner__slide'));
        $this->assertSame(3, substr_count($html3, 'data-role="carousel-dot"'));
        // 2 slide non-pertama + 1 drawer mobile (inert saat tertutup).
        $this->assertSame(3, substr_count($html3, ' inert'));
    }

    public function test_status_colours_have_one_meaning_each_across_info_feed_and_badges(): void
    {
        // Promo = penanda promo (bukan status sukses); pengumuman = informasi (bukan peringatan).
        $customer = $this->dashCustomer();
        $this->dashTrx($customer, 'U1');
        $this->dashArticle('pengumuman-1', 'Pengumuman');

        $feed = DashboardInfoFeed::build($customer, CustomerOrderSummary::for($customer));
        $tones = collect($feed)->mapWithKeys(fn ($e) => [$e['key'] => $e['tone']]);

        $this->assertSame('warning', $tones['unpaid']);                       // menunggu pembayaran = peringatan
        $this->assertSame('info', $tones['article-1']);                       // pengumuman = informasi
        $this->assertSame('info', $tones['contact']);
        $this->assertSame('neutral', $tones['security']);

        $css = file_get_contents(public_path('assets/css/dashboard.css'));
        foreach (['--st-success', '--st-warning', '--st-info', '--st-danger'] as $var) {
            $this->assertStringContainsString($var . ':', $css);
        }

        // Badge status dashboard mengikuti palet status (bukan pink merek untuk error).
        $this->assertStringContainsString('.ag-dash-body .ag-badge--danger  { background: rgba(var(--st-danger)', $css);
        $this->assertStringNotContainsString('var(--ag-pink)', $css);
    }

    public function test_contact_entry_uses_the_validated_config_number_and_never_invents_one(): void
    {
        config(['storefront.whatsapp.number' => '6285123607821', 'storefront.whatsapp.link' => 'https://wa.me/6285123607821', 'storefront.email' => 'halo@aligo.id']);

        $this->assertSame('+62 851-2360-7821', DashboardInfoFeed::whatsappNumber());
        $this->assertSame('https://wa.me/6285123607821', DashboardInfoFeed::whatsappLink());

        $customer = $this->dashCustomer();
        $contact  = collect(DashboardInfoFeed::build($customer, CustomerOrderSummary::for($customer)))->firstWhere('key', 'contact');

        $this->assertContains('WhatsApp admin: +62 851-2360-7821', $contact['body']);
        $this->assertContains('Email: halo@aligo.id', $contact['body']);
        $this->assertSame('https://wa.me/6285123607821', $contact['link']['href']);

        // Konfigurasi tidak valid: nomor/tautan/email tidak ditampilkan (tidak ada fallback karangan).
        config(['storefront.whatsapp.number' => 'abc', 'storefront.whatsapp.link' => 'http://evil.test/x', 'storefront.email' => 'bukan-email']);

        $this->assertNull(DashboardInfoFeed::whatsappNumber());
        $this->assertNull(DashboardInfoFeed::whatsappLink());
        $this->assertNull(collect(DashboardInfoFeed::build($customer, CustomerOrderSummary::for($customer)))->firstWhere('key', 'contact'));
    }

    public function test_static_guides_cover_the_requested_topics_and_link_to_real_pages(): void
    {
        $customer = $this->dashCustomer();
        $feed = collect(DashboardInfoFeed::build($customer, CustomerOrderSummary::for($customer)))->keyBy('key');

        $this->assertStringContainsString('cara top up', mb_strtolower($feed['guide-order']['title']));
        $this->assertSame(route('storefront.refund'), $feed['refund']['link']['href']);
        $this->assertSame(route('storefront.payment-confirmation'), $feed['paid-pending']['link']['href']);
    }
}
