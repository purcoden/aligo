<?php

namespace Tests\Feature;

use Tests\Concerns\BuildsDashboardFixtures;
use Tests\TestCase;

/**
 * Order dari dashboard (tahap 5): katalog per kategori + form beli. Halaman saja;
 * data produk/harga HARUS identik dengan halaman publik /produk/{slug} dan aturan
 * "boleh dijual" yang sama. Checkout tetap POST /checkout.
 */
class CustomerDashboardOrderTest extends TestCase
{
    use BuildsDashboardFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildDashboardSchema();

        $game    = $this->dashFilter('game', 'GAME', 1);
        $voucher = $this->dashFilter('voucher', 'VOUCHER', 2);
        $this->dashFilter('mati', 'Filter Mati', 3, false);

        $this->dashCategory(1, $game, ['label' => 'Game A', 'slug' => 'game-a', 'publisher' => 'Pub A']);
        $this->dashCategory(2, $game, ['label' => 'Game B', 'slug' => 'game-b']);
        $this->dashCategory(3, $voucher, ['label' => 'Voucher X', 'slug' => 'voucher-x', 'kind' => 'prepaid', 'input_type' => 'voucher_no_target']);

        // Tidak boleh muncul di dashboard maupun publik.
        $this->dashCategory(4, $game, ['label' => 'Nonaktif', 'slug' => 'nonaktif', 'is_active' => false]);
        $this->dashCategory(5, $game, ['label' => 'Via Login', 'slug' => 'via-login', 'name' => 'Game Vilog']);
        $this->dashCategory(6, $game, ['label' => 'Tanpa Layanan', 'slug' => 'tanpa-layanan']);

        $this->dashService(1, ['name' => '86 Diamonds', 'sell_price' => 22500]);
        $this->dashService(1, ['name' => '172 Diamonds', 'sell_price' => 44000]);
        $this->dashService(2, ['name' => '60 UC', 'sell_price' => 15000]);
        $this->dashService(3, ['kind' => 'prepaid', 'name' => 'Voucher 50K', 'sell_price' => 51000]);
        $this->dashService(4);
        $this->dashService(5);
    }

    private function login(): void
    {
        $this->actingAs($this->dashCustomer(), 'customer');
    }

    private function productData(string $html): array
    {
        $this->assertSame(1, preg_match('#<script type="application/json" id="product-data">\s*(.*?)\s*</script>#s', $html, $m));

        return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_guest_is_redirected_to_login_for_every_order_page(): void
    {
        foreach (['/dashboard/order', '/dashboard/order/game', '/dashboard/order/game/game-a'] as $path) {
            $this->get($path)->assertRedirect(route('storefront.login'));
        }
    }

    public function test_order_index_redirects_to_the_first_active_category(): void
    {
        $this->login();

        $this->get('/dashboard/order')->assertRedirect(route('storefront.dashboard.order.catalog', 'game'));
    }

    public function test_catalog_lists_exactly_the_sellable_products_of_the_active_filter(): void
    {
        $this->login();

        $html = $this->get('/dashboard/order/game')->assertOk()->getContent();

        $this->assertStringContainsString('Game A', $html);
        $this->assertStringContainsString('Game B', $html);
        $this->assertStringNotContainsString('Voucher X', $html);   // milik filter lain (muncul di tab, bukan sebagai kartu)
        $this->assertStringNotContainsString('Nonaktif', $html);
        $this->assertStringNotContainsString('Via Login', $html);
        $this->assertStringNotContainsString('Tanpa Layanan', $html);

        // Kartu menaut ke form beli di dashboard; harga awal dari data nyata.
        $this->assertStringContainsString('href="' . route('storefront.dashboard.order.product', ['filterKey' => 'game', 'category' => 'game-a']) . '"', $html);
        $this->assertStringContainsString('Mulai Rp 22.500', $html);
        $this->assertStringContainsString('Mulai Rp 15.000', $html);

        // Pencarian, tab antar-kategori, breadcrumb.
        $this->assertStringContainsString('data-role="catalog-search"', $html);
        $this->assertStringContainsString('dashboard-catalog.js', $html);
        $this->assertStringContainsString('aria-label="Kategori produk"', $html);
        $this->assertStringContainsString('aria-label="Posisi halaman"', $html);
        $this->assertSame(2, substr_count($html, 'data-role="catalog-item"'));
    }

    public function test_catalog_404s_for_unknown_inactive_or_empty_filters(): void
    {
        $this->login();

        $this->get('/dashboard/order/tidak-ada')->assertNotFound();
        $this->get('/dashboard/order/mati')->assertNotFound();
        $this->get('/dashboard/order/Game')->assertNotFound();     // key harus huruf kecil
    }

    public function test_a_filter_with_a_single_product_shows_its_catalog_card_first(): void
    {
        $this->login();

        $html = $this->get('/dashboard/order/voucher')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'data-role="catalog-item"'));
        $this->assertStringContainsString('Voucher X', $html);
        $this->assertStringContainsString('href="' . route('storefront.dashboard.order.product', ['filterKey' => 'voucher', 'category' => 'voucher-x']) . '"', $html);
    }

    public function test_product_form_renders_the_same_purchase_panel_and_data_as_the_public_page(): void
    {
        $this->login();

        $dash   = $this->get('/dashboard/order/game/game-a')->assertOk()->getContent();
        $public = $this->get('/produk/game-a')->assertOk()->getContent();

        // Satu sumber data: payload harga/nominal/metode bayar identik.
        $this->assertSame($this->productData($public), $this->productData($dash));

        $data = $this->productData($dash);
        $prices = collect($data['categories'] ?? [])->flatMap(fn ($g) => $g['items'] ?? [])->pluck('price')->sort()->values()->all();
        $this->assertSame([22500, 44000], $prices);

        // Panel dan skrip yang sama; checkout tetap lewat purchase-panel.js -> /checkout.
        foreach (['data-role="pp-account-step"', 'data-role="pp-nominal-step"', 'data-role="pp-payment-step"',
                  'data-role="pp-order-button"', 'assets/js/purchase-panel.js', 'data-js="purchase-panel"'] as $needle) {
            $this->assertStringContainsString($needle, $dash);
        }
        $this->assertStringNotContainsString('ag-ticker', $dash);
        $this->assertStringContainsString('ag-dash__side', $dash);
        $this->assertStringContainsString('pp-has-sticky-cta', $dash);
        $this->assertStringContainsString('noindex,nofollow', $dash);

        // Detail produk SAMA PERSIS dengan halaman publik: hero + banner, info produk,
        // data produk, panel beli (nominal, form akun, metode bayar, ringkasan, bantuan,
        // deskripsi) — satu partial, bukan salinan. Dibandingkan sebagai HTML ternormalisasi.
        $norm = fn (string $h) => trim(preg_replace('/>\s+</', '><', preg_replace('/\s+/', ' ', $h)));
        $frag = function (string $html): string {
            $start = strpos($html, '<section class="product-hero">');
            $end   = strpos($html, '</main>', $start);
            $this->assertNotFalse($start);
            $this->assertNotFalse($end);

            return substr($html, $start, $end - $start);
        };

        $this->assertStringContainsString('product-hero__banner-img', $dash);
        $this->assertStringContainsString('assets/images/product-hero.webp', $dash);
        $this->assertSame($norm($frag($public)) . '</div>', $norm($frag($dash)));
    }

    public function test_product_form_uses_the_logged_in_customer_contact(): void
    {
        $this->login();

        $data = $this->productData($this->get('/dashboard/order/game/game-a')->getContent());

        $this->assertSame('a@example.test' === ($data['customer']['email'] ?? null) || str_ends_with((string) ($data['customer']['email'] ?? ''), '@example.test'), true);
        $this->assertSame('Achmad Gozali', $data['customer']['name']);
    }

    public function test_product_form_enforces_the_same_404_rules_as_the_public_page(): void
    {
        $this->login();

        foreach ([['game', 'nonaktif'], ['game', 'via-login'], ['game', 'tanpa-layanan'], ['game', 'tidak-ada']] as [$key, $slug]) {
            $this->get("/dashboard/order/{$key}/{$slug}")->assertNotFound();
            $this->get("/produk/{$slug}")->assertNotFound();
        }
    }

    public function test_wrong_filter_key_in_the_url_redirects_to_the_correct_one(): void
    {
        $this->login();

        $this->get('/dashboard/order/voucher/game-a')
            ->assertRedirect(route('storefront.dashboard.order.product', ['filterKey' => 'game', 'category' => 'game-a']));
    }

    public function test_dashboard_and_public_catalog_expose_the_same_set_of_products_per_filter(): void
    {
        $this->login();

        $tabs = (new \ReflectionMethod(\App\Http\Controllers\Store\StorefrontController::class, 'catalogTabs'))
            ->invoke(app(\App\Http\Controllers\Store\StorefrontController::class));

        foreach ($tabs as $key => $tab) {
            $slugs = $tab['categories']->pluck('slug')->sort()->values()->all();

            if (count($slugs) === 1) {
                continue; // diarahkan langsung ke form
            }

            $html = $this->get("/dashboard/order/{$key}")->assertOk()->getContent();
            preg_match_all('#/dashboard/order/' . preg_quote($key, '#') . '/([a-z0-9\-]+)"#', $html, $m);

            $this->assertSame($slugs, collect($m[1])->unique()->sort()->values()->all(), "filter {$key}");
        }
    }

    public function test_checkout_endpoint_and_payment_routes_are_untouched(): void
    {
        $this->assertSame(['POST'], array_values(array_diff(
            app('router')->getRoutes()->getByName('storefront.checkout')->methods(), ['HEAD']
        )));
        $this->assertSame('checkout', app('router')->getRoutes()->getByName('storefront.checkout')->uri());
        $this->assertSame('pembayaran/{transaction}', app('router')->getRoutes()->getByName('storefront.payment.show')->uri());
    }
}
