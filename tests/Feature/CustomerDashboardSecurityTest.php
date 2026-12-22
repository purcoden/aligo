<?php

namespace Tests\Feature;

use App\Models\VipTransaction;
use Tests\Concerns\BuildsDashboardFixtures;
use Tests\TestCase;

/**
 * Keamanan dashboard pelanggan: isolasi data antar pelanggan (IDOR), tidak ada
 * field internal bocor, XSS, parameter berbahaya, akses tamu, dan rute transaksi
 * yang tidak berubah.
 */
class CustomerDashboardSecurityTest extends TestCase
{
    use BuildsDashboardFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildDashboardSchema();
    }

    private function flat(string $html): string
    {
        return preg_replace('/\s+/', ' ', $html);
    }

    private function seedCatalog(array $categoryAttrs = [], array $serviceAttrs = []): void
    {
        $game = $this->dashFilter('game', 'GAME', 1);
        $this->dashCategory(1, $game, array_merge(['label' => 'Game A', 'slug' => 'game-a'], $categoryAttrs));
        $this->dashCategory(2, $game, ['label' => 'Game B', 'slug' => 'game-b']);
        $this->dashService(1, array_merge(['sell_price' => 22500], $serviceAttrs));
        $this->dashService(2, ['sell_price' => 15000]);
    }

    // ------------------------------------------------------------------ 1. IDOR

    public function test_customer_a_never_sees_customer_b_transactions_anywhere(): void
    {
        $a = $this->dashCustomer('pelanggan.a');
        $b = $this->dashCustomer('pelanggan.b');

        foreach (range(1, 12) as $i) {
            $this->dashTrx($a, 'ALGAAAA' . str_pad((string) $i, 5, '0', STR_PAD_LEFT), [
                'status' => VipTransaction::STATUS_SUCCESS, 'payment_status' => VipTransaction::PAY_PAID, 'sell_price' => 1000,
            ]);
        }
        foreach (range(1, 12) as $i) {
            $this->dashTrx($b, 'ALGBBBB' . str_pad((string) $i, 5, '0', STR_PAD_LEFT), [
                'status' => VipTransaction::STATUS_SUCCESS, 'payment_status' => VipTransaction::PAY_PAID,
                'sell_price' => 987654, 'service_name' => 'RAHASIA-B', 'target' => 'TARGET-RAHASIA-B',
            ]);
        }

        $this->actingAs($a, 'customer');

        $urls = [
            '/dashboard',
            '/dashboard/history',
            '/dashboard/history?page=2',
            '/dashboard/history?per_page=100',
            '/dashboard/history?status=success',
            '/dashboard/history?payment_status=paid',
            '/dashboard/history?q=ALGBBBB',
            '/dashboard/history?q=RAHASIA-B',
            '/dashboard/history?q=TARGET-RAHASIA-B&per_page=100',
            '/dashboard/report',
            '/dashboard/report?from=2000-01-01&to=2100-01-01',
        ];

        foreach ($urls as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            // Harga milik B dan nomor invoice lengkap milik B tidak pernah muncul.
            foreach (['987.654', '987654'] as $secret) {
                $this->assertStringNotContainsString($secret, $html, "{$url} membocorkan data pelanggan lain ({$secret})");
            }
            $this->assertDoesNotMatchRegularExpression('/ALGBBBB\d{5}/', $html, "{$url} membocorkan invoice pelanggan lain");

            // Nama layanan/tujuan B hanya boleh muncul bila A sendiri yang mengetiknya di kolom cari (echo).
            if (! str_contains($url, 'RAHASIA')) {
                $this->assertStringNotContainsString('RAHASIA-B', $html, "{$url} membocorkan layanan pelanggan lain");
            }
        }

        // Pencarian invoice milik B tidak mengembalikan apa pun untuk A.
        $search = $this->flat($this->get('/dashboard/history?q=ALGBBBB00001')->assertOk()->getContent());
        $this->assertStringContainsString('Tidak ada transaksi yang cocok dengan filter ini.', $search);

        // Data milik A sendiri tetap tampil.
        $own = $this->get('/dashboard/history?per_page=100')->assertOk()->getContent();
        $this->assertStringContainsString('ALGAAAA00001', $own);
    }

    public function test_detail_json_contains_only_the_logged_in_customers_rows(): void
    {
        $a = $this->dashCustomer('pelanggan.a');
        $b = $this->dashCustomer('pelanggan.b');

        $this->dashTrx($a, 'ALGOWN000001');
        $this->dashTrx($b, 'ALGOTHER0001', ['service_name' => 'LAYANAN-MILIK-B']);

        $this->actingAs($a, 'customer');

        $html = $this->get('/dashboard/history')->assertOk()->getContent();

        preg_match_all("/data-detail='([^']*)'/", $html, $m);
        $this->assertNotEmpty($m[1]);

        foreach ($m[1] as $json) {
            $this->assertStringNotContainsString('ALGOTHER0001', $json);
            $this->assertStringNotContainsString('LAYANAN-MILIK-B', $json);
        }
    }

    // ------------------------------------------------- 2. Tidak ada field internal

    public function test_history_html_does_not_leak_internal_provider_fields(): void
    {
        $me = $this->dashCustomer();
        $this->actingAs($me, 'customer');

        $this->dashTrx($me, 'ALGLEAK00001', [
            'status' => VipTransaction::STATUS_SUCCESS, 'payment_status' => VipTransaction::PAY_PAID,
            'trx_id' => 'VP-SECRET-TRX-ID', 'service_code' => 'SECRET-SERVICE-CODE', 'cost_price' => 7777777,
            'note' => 'catatan-internal-rahasia',
            'meta' => ['provider_note' => 'meta-internal-rahasia', 'tripay_reference' => 'T-INTERNAL-REF'],
            'paid_at' => now(),
        ]);

        foreach (['/dashboard', '/dashboard/history', '/dashboard/history?per_page=100'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            foreach (['VP-SECRET-TRX-ID', 'SECRET-SERVICE-CODE', '7777777', '7.777.777', 'catatan-internal-rahasia', 'meta-internal-rahasia', 'T-INTERNAL-REF'] as $secret) {
                $this->assertStringNotContainsString($secret, $html, "{$url} membocorkan {$secret}");
            }
        }

        // Tabel DAN kartu sama-sama ada, dan keduanya bersih (diperiksa di atas lewat HTML penuh).
        $html = $this->get('/dashboard/history')->getContent();
        $this->assertStringContainsString('ag-trx-table', $html);
        $this->assertStringContainsString('ag-trx-list', $html);
    }

    // -------------------------------------------------------------------- 3. XSS

    public function test_hostile_strings_are_inert_in_history_and_detail_attribute(): void
    {
        $evil = "<script>alert('x')</script>\"'><img src=x onerror=alert(1)>";

        $me = $this->dashCustomer();
        $this->actingAs($me, 'customer');

        $this->dashTrx($me, 'ALGXSS000001', [
            'service_name' => 'Item ' . $evil, 'target' => 'T' . $evil, 'zone' => 'Z' . $evil,
        ]);

        foreach (['/dashboard/history', '/dashboard'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertStringNotContainsString("<script>alert('x')</script>", $html, $url);
            $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $html, $url);
            $this->assertStringNotContainsString('</script><img', $html, $url);
        }

        $html = $this->get('/dashboard/history')->getContent();

        // Atribut data-detail tidak boleh terpotong oleh tanda kutip dari data.
        $this->assertSame(
            substr_count($html, "data-detail='"),
            preg_match_all("/data-detail='[^'<>]*'/", $html),
            'setiap data-detail harus utuh (tanpa < > \' di dalamnya)'
        );

        preg_match_all("/data-detail='([^']*)'/", $html, $m);
        foreach ($m[1] as $json) {
            $decoded = json_decode($json, true);
            $this->assertIsArray($decoded);
            $this->assertStringContainsString('<script>', json_encode($decoded), 'nilai asli tetap utuh sebagai data');
        }

        // Tidak ada atribut event handler yang lahir dari data (diperiksa lewat DOM).
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        foreach ((new \DOMXPath($dom))->query('//*') as $el) {
            foreach ($el->attributes as $attr) {
                $this->assertStringStartsNotWith('on', strtolower($attr->name), "handler inline {$attr->name} pada <{$el->nodeName}>");
            }
        }
        $this->assertSame(0, $dom->getElementsByTagName('img')->length === 0 ? 0 : count(array_filter(
            iterator_to_array($dom->getElementsByTagName('img')),
            fn ($img) => $img->getAttribute('src') === 'x'
        )), 'tidak ada <img src=x> hasil injeksi');
    }

    public function test_hostile_customer_name_is_escaped_in_the_dashboard_shell(): void
    {
        $evil = "<script>alert('nama')</script>";

        $me = \App\Models\Customer::create([
            'name' => $evil, 'username' => 'xss.user', 'email' => 'xss@example.test',
            'phone' => '081200000000', 'password' => 'secret-password', 'is_active' => true,
        ]);
        $this->actingAs($me, 'customer');

        foreach (['/dashboard', '/dashboard/history', '/dashboard/profile', '/dashboard/report'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertStringNotContainsString("<script>alert('nama')</script>", $html, $url);
        }
    }

    public function test_hostile_article_title_and_category_label_are_escaped(): void
    {
        $evil = "<script>alert('judul')</script>";

        $game = $this->dashFilter('game', 'GAME <b>x</b>', 1);
        $this->dashCategory(1, $game, ['label' => 'Game ' . $evil, 'slug' => 'game-a']);
        $this->dashCategory(2, $game, ['label' => 'Game B', 'slug' => 'game-b']);
        $this->dashService(1);
        $this->dashService(2);

        $this->dashArticle('panduan-evil', 'Panduan', ['title' => $evil, 'excerpt' => $evil]);
        $this->dashArticle('peng-evil', 'Pengumuman', ['title' => $evil, 'excerpt' => $evil]);

        $this->actingAs($this->dashCustomer(), 'customer');

        $html = $this->get('/dashboard')->assertOk()->getContent();
        $this->assertStringNotContainsString("<script>alert('judul')</script>", $html);
        $this->assertStringNotContainsString('GAME <b>x</b>', $html);

        // /dashboard/order/game kini diarahkan aman ke storefront publik.
        $this->get('/dashboard/order/game')->assertRedirect(route('storefront.home'));
    }

    public function test_order_form_product_data_cannot_close_its_script_block(): void
    {
        $this->seedCatalog(
            ['label' => "Game </script><script>alert('p')</script>", 'publisher' => '</script><b>pub</b>'],
            ['name' => "100 </script><script>alert('n')</script> Diamonds"]
        );

        $this->actingAs($this->dashCustomer(), 'customer');

        // /dashboard/order/game/game-a diarahkan aman ke storefront publik /produk/game-a.
        $this->get('/dashboard/order/game/game-a')
            ->assertRedirect(route('storefront.product', ['category' => 'game-a']));

        $html = $this->get(route('storefront.product', ['category' => 'game-a']))->assertOk()->getContent();

        $this->assertStringNotContainsString("<script>alert('p')</script>", $html);
        $this->assertStringNotContainsString("<script>alert('n')</script>", $html);

        // Tepat satu blok JSON data produk, dan isinya JSON valid.
        $this->assertSame(1, substr_count($html, 'id="product-data"'));
        $this->assertSame(1, preg_match('#<script type="application/json" id="product-data">\s*(.*?)\s*</script>#s', $html, $m));
        $this->assertIsArray(json_decode($m[1], true, flags: JSON_THROW_ON_ERROR));
    }

    // ------------------------------------------------------ 4. Parameter berbahaya

    public function test_malicious_query_parameters_never_cause_a_server_error_or_leak_data(): void
    {
        $a = $this->dashCustomer('pelanggan.a');
        $b = $this->dashCustomer('pelanggan.b');

        $this->dashTrx($a, 'ALGMINE00001');
        $this->dashTrx($b, 'ALGOTHER9999', ['service_name' => 'MILIK-B-RAHASIA']);

        $this->actingAs($a, 'customer');

        $queries = [
            'per_page=1000000',
            'per_page=-5',
            'per_page=abc',
            'page=-1',
            'page=0',
            'page=99999999999999999999',
            'page[]=1',
            'status=bogus',
            'status[]=success',
            'payment_status=x',
            'from=bukan-tanggal',
            'to=2020-01-01&from=2030-01-01',
            'q=' . str_repeat('A', 5000),
            'q=' . rawurlencode('%_%'),
            'q=' . rawurlencode("' OR 1=1 --"),
            'q[]=a',
        ];

        foreach ($queries as $query) {
            $response = $this->get('/dashboard/history?' . $query);

            $this->assertContains($response->getStatusCode(), [200, 302, 422], "?{$query} -> status {$response->getStatusCode()}");
            $this->assertStringNotContainsString('MILIK-B-RAHASIA', $response->getContent(), "?{$query} membocorkan data lain");
            $this->assertStringNotContainsString('ALGOTHER9999', $response->getContent(), "?{$query} membocorkan data lain");
        }

        // Rute laporan juga tahan terhadap tanggal tidak valid.
        foreach (['from=bukan-tanggal', 'to=2020-01-01&from=2030-01-01', 'from[]=1'] as $query) {
            $this->assertContains($this->get('/dashboard/report?' . $query)->getStatusCode(), [200, 302, 422], $query);
        }

        // Wildcard LIKE di-escape: "%_%" tidak berubah menjadi "cocokkan semua".
        $wild = $this->flat($this->get('/dashboard/history?q=' . rawurlencode('%_%'))->assertOk()->getContent());
        $this->assertStringContainsString('Tidak ada transaksi yang cocok dengan filter ini.', $wild);
    }

    // ----------------------------------------------------------------- 5. Tamu

    public function test_guest_is_always_redirected_to_login_for_every_dashboard_route(): void
    {
        $this->seedCatalog();

        $paths = [
            '/dashboard', '/dashboard/history', '/dashboard/report', '/dashboard/profile',
            '/dashboard/order', '/dashboard/order/game', '/dashboard/order/game/game-a',
            '/dashboard/order/tidak-ada',
        ];

        foreach ($paths as $path) {
            $response = $this->get($path);

            $this->assertTrue(
                $response->isRedirect(route('storefront.login')),
                "{$path} untuk tamu -> status {$response->getStatusCode()} " . ($response->headers->get('Location') ?? '')
            );
        }
    }

    public function test_guest_probing_a_nonexistent_product_slug_gets_no_dashboard_content(): void
    {
        // Catatan: pengikatan model {category:slug} berjalan sebelum middleware auth.customer, sehingga
        // slug yang TIDAK ADA memberi tamu 404 (bukan redirect login). Slug itu publik (/produk/{slug}),
        // jadi tidak ada kebocoran data; tes ini hanya memastikan tidak ada konten dashboard yang tampil.
        $this->seedCatalog();

        $response = $this->get('/dashboard/order/game/slug-ngawur');

        $this->assertContains($response->getStatusCode(), [302, 404]);
        $this->assertStringNotContainsString('ag-dash__side', $response->getContent());
        $this->assertStringNotContainsString('Game A', $response->getContent());
    }

    public function test_dashboard_order_routes_are_get_only(): void
    {
        $this->seedCatalog();

        $this->actingAs($this->dashCustomer(), 'customer');

        foreach (['/dashboard/order', '/dashboard/order/game', '/dashboard/order/game/game-a'] as $path) {
            foreach (['post', 'put', 'patch', 'delete'] as $method) {
                $this->call(strtoupper($method), $path)->assertStatus(405);
            }
        }
    }

    public function test_guest_cannot_post_to_dashboard_order_routes(): void
    {
        // Tamu tidak mendapat jalur order lewat /dashboard (tidak ada rute POST sama sekali).
        $this->post('/dashboard/order/game')->assertStatus(405);
    }

    // ------------------------------------------------- 6. Rute transaksi tak berubah

    public function test_checkout_and_payment_routes_are_unchanged(): void
    {
        $routes = app('router')->getRoutes();

        $checkout = $routes->getByName('storefront.checkout');
        $this->assertSame('checkout', $checkout->uri());
        $this->assertSame(['POST'], $checkout->methods());

        $show = $routes->getByName('storefront.payment.show');
        $this->assertSame('pembayaran/{transaction}', $show->uri());
        $this->assertSame(['GET', 'HEAD'], $show->methods());

        $confirm = $routes->getByName('storefront.payment.confirm');
        $this->assertSame('pembayaran/{transaction}/konfirmasi', $confirm->uri());
        $this->assertSame(['POST'], $confirm->methods());

        // Tidak ada rute POST baru di bawah /dashboard.
        $posts = collect($routes->getRoutes())
            ->filter(fn ($r) => str_starts_with($r->uri(), 'dashboard') && in_array('POST', $r->methods(), true))
            ->map->uri()->values()->all();
        // POST yang diizinkan di area dashboard: verifikasi email profil dan aksi Program Affiliate (bukan pesanan/pembayaran).
        $posts = array_values(array_diff($posts, [
            'dashboard/profile/email',
            'dashboard/profile/email/kirim-ulang',
            'dashboard/profile/email/batal',
            'dashboard/affiliate/join',
            'dashboard/affiliate/payout',
        ]));
        $this->assertSame([], $posts);
    }
}
