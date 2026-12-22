<?php

namespace Tests\Feature;

use App\Models\Customer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsDashboardFixtures;
use Tests\TestCase;

/**
 * Shell dashboard pelanggan (tahap 1): dashboard memakai layouts/dashboard
 * (sidebar + topbar + drawer + bottom bar), BUKAN layouts/app publik; halaman
 * publik tidak berubah; tamu tetap diarahkan ke login.
 */
class CustomerDashboardShellTest extends TestCase
{
    use BuildsDashboardFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildDashboardSchema();
    }

    private function customer(): Customer
    {
        return Customer::create([
            'name'     => 'Achmad Gozali',
            'username' => 'achmad.g',
            'email'    => 'a@example.test',
            'phone'    => '081234567890',
            'password' => 'secret-password',
            'is_active' => true,
        ]);
    }

    public function test_guest_is_redirected_to_storefront_login(): void
    {
        foreach (['/dashboard', '/dashboard/history', '/dashboard/report', '/dashboard/profile'] as $path) {
            $this->get($path)->assertRedirect(route('storefront.login'));
        }
    }

    public function test_every_dashboard_page_uses_the_dashboard_shell_not_the_public_layout(): void
    {
        $this->actingAs($this->customer(), 'customer');

        foreach (['/dashboard', '/dashboard/history', '/dashboard/report', '/dashboard/profile'] as $path) {
            $response = $this->get($path)->assertOk();

            $response->assertSee('ag-dash__side', false);
            $response->assertSee('ag-dash__top', false);
            $response->assertSee('id="dash-main"', false);
            $response->assertSee('name="robots" content="noindex,nofollow"', false);
            $response->assertSee('assets/css/dashboard.css', false);

            // Elemen layout publik tidak boleh ada di dashboard.
            $response->assertDontSee('ag-ticker', false);
            $response->assertDontSee('ag-footer', false);
            $response->assertDontSee('data-js="site-header"', false);
            $response->assertDontSee('Konfirmasi Bayar', false);
        }
    }

    public function test_sidebar_lists_only_real_features_and_marks_active_page(): void
    {
        $this->actingAs($this->customer(), 'customer');

        $html = $this->get('/dashboard/history')->assertOk()->getContent();

        foreach (['Dashboard', 'Riwayat Transaksi', 'Program Affiliate'] as $label) {
            $this->assertStringContainsString($label, $html);
        }

        $this->assertStringNotContainsString('Order / Top Up', $html);
        $this->assertStringNotContainsString('Konfirmasi Pembayaran', $html);
        $this->assertStringNotContainsString('Chat Admin', $html);
        $this->assertStringNotContainsString('fv-dash-brand__wordmark', $html);
        $this->assertStringNotContainsString('Mutasi', $html);
        $this->assertStringNotContainsString('Saldo', $html);

        // Tepat satu tautan aktif di sidebar (+ satu di drawer, + satu di bottom bar).
        $this->assertSame(3, substr_count($html, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('/href="[^"]*\/dashboard\/history"[^>]*aria-current="page"/s', $html);
    }

    public function test_mobile_drawer_and_bottom_bar_are_rendered_with_accessible_hooks(): void
    {
        $this->actingAs($this->customer(), 'customer');

        $html = $this->get('/dashboard')->assertOk()->getContent();

        $this->assertStringContainsString('data-role="mobile-menu-toggle"', $html);
        $this->assertStringContainsString('aria-controls="dash-drawer"', $html);
        $this->assertMatchesRegularExpression('/id="dash-drawer"[^>]*data-role="mobile-drawer"[^>]*inert/', $html);
        $this->assertStringContainsString('data-role="mobile-drawer-link"', $html);
        $this->assertStringContainsString('class="ag-bottombar ag-bottombar--3"', $html);
        $this->assertStringContainsString('href="#dash-main"', $html);
    }

    public function test_logout_remains_a_csrf_protected_post_form(): void
    {
        $this->actingAs($this->customer(), 'customer');

        $html = $this->get('/dashboard')->assertOk()->getContent();

        $this->assertGreaterThanOrEqual(2, substr_count($html, 'action="' . route('storefront.logout') . '"'));
        $this->assertStringContainsString('name="_token"', $html);
    }

    public function test_public_pages_keep_the_public_layout_and_a_valid_account_menu(): void
    {
        $this->actingAs($this->customer(), 'customer');

        $html = $this->get('/calculator/winrate')->assertOk()->getContent();

        $this->assertStringContainsString('tgz-navbar', $html);
        $this->assertStringNotContainsString('ag-dash__side', $html);
        $this->assertStringNotContainsString('dashboard.css', $html);

        // Tombol akun di navbar publik mengarah ke dashboard pelanggan.
        $this->assertStringContainsString(route('storefront.dashboard.index'), $html);
        $this->assertStringNotContainsString('/dashboard/mutation', $html);
    }

    public function test_guest_sees_the_unchanged_public_page(): void
    {
        $html = $this->get('/calculator/winrate')->assertOk()->getContent();

        $this->assertStringContainsString('tgz-navbar', $html);
        $this->assertStringNotContainsString('ag-dash', $html);
        $this->assertStringContainsString(route('storefront.login'), $html);
    }
}
