<?php

namespace Tests\Unit;

use App\Services\Fulfillment\Parsers\AccessParser;
use App\Support\Registration\ClientKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Regresi untuk perbaikan hasil security audit (XSS DataTable, sesi/rate limit,
 * rate-limit key IPv4-mapped, allowlist URL fulfillment, .htaccess fail-closed).
 */
class SecurityRemediationTest extends TestCase
{
    private function src(string $path): string
    {
        return (string) file_get_contents(base_path($path));
    }

    public function test_client_key_unwraps_ipv4_mapped_addresses(): void
    {
        $mapped = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '::ffff:203.0.113.7']);
        $native = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '2001:db8::1']);

        $this->assertSame('203.0.113.7', ClientKey::ip($mapped));
        $this->assertStringEndsWith('::/64', ClientKey::ip($native));
    }

    public function test_admin_password_update_has_session_validation_and_throttle(): void
    {
        $route = Route::getRoutes()->getByName('password.update');
        $middleware = $route->gatherMiddleware();

        $this->assertContains('auth.session', $middleware);
        $this->assertNotEmpty(preg_grep('/^throttle:/', $middleware));
    }

    public function test_customer_credential_routes_are_throttled(): void
    {
        foreach (['storefront.dashboard.profile.update', 'storefront.dashboard.password.update'] as $name) {
            $route = Route::getRoutes()->getByName($name);

            if ($route === null) {
                continue;
            }

            $this->assertNotEmpty(preg_grep('/^throttle:/', $route->gatherMiddleware()), $name);
        }
    }

    public function test_admin_tables_do_not_use_inline_js_with_user_data(): void
    {
        foreach (['resources/views/roles/index.blade.php', 'resources/views/users/index.blade.php'] as $view) {
            $code = $this->src($view);

            $this->assertStringNotContainsString("onclick=\"confirmDeleteRole(\${r.id}, '", $code, $view);
            $this->assertStringNotContainsString("onclick=\"deleteUser(", $code, $view);
            $this->assertStringNotContainsString('editUser(${JSON.stringify', $code, $view);
            $this->assertStringContainsString("render: (d, type) => type === 'display' ? esc(d) : d", $code, $view);
        }
    }

    public function test_banner_link_only_accepts_http_schemes(): void
    {
        $this->assertStringContainsString("'nullable|url:http,https|max:2048'", $this->src('app/Http/Controllers/BannerController.php'));
        $this->assertStringContainsString('/^https?:\/\//i.test', $this->src('resources/views/banners/index.blade.php'));
    }

    public function test_root_htaccess_fails_closed_without_mod_rewrite(): void
    {
        $htaccess = $this->src('.htaccess');

        $this->assertStringContainsString('<IfModule !mod_rewrite.c>', $htaccess);
        $this->assertStringContainsString('Require all denied', $htaccess);
        $this->assertStringContainsString('Options -Indexes', $htaccess);
    }

    public function test_access_parser_enforces_host_allowlist_when_given(): void
    {
        $note = 'AKUN=user@mail.com | LINK LOGIN=https://evil.example.net/login';

        $this->assertNull((new AccessParser())->parse($note, ['trusted.example.com'])['login_url'] ?? null);
        $this->assertSame(
            'https://app.trusted.example.com/login',
            (new AccessParser())->parse('AKUN=user@mail.com | LINK LOGIN=https://app.trusted.example.com/login', ['trusted.example.com'])['login_url'] ?? null
        );
    }

    public function test_remote_qris_url_fails_closed_when_host_does_not_resolve(): void
    {
        config(['payment.qris_dns_fail_closed' => true]);

        $controller = app(\App\Http\Controllers\Store\PaymentController::class);
        $method = new \ReflectionMethod($controller, 'isSafeRemoteUrl');
        $method->setAccessible(true);

        $this->assertFalse($method->invoke($controller, 'https://no-such-host.invalid/qris.png'));
    }

    public function test_stock_sync_is_scoped_to_vipayment_provider(): void
    {
        $code = $this->src('app/Services/Vipayment/StockSync.php');

        $this->assertSame(2, substr_count($code, "->where('provider', VipService::PROVIDER_VIPAYMENT)"));
    }

    public function test_digiflazz_fulfill_does_not_resend_after_claim_sees_trx_id(): void
    {
        $code = $this->src('app/Services/Digiflazz/DigiflazzFulfillmentService.php');

        $this->assertMatchesRegularExpression('/\$this->claim\(\$transaction\);\s+\/\/[^\n]*\n[^\n]*\n\s+if \(\$transaction->trx_id !== null\)/', $code);
    }

    public function test_access_parser_denies_urls_without_allowlist(): void
    {
        $r = (new AccessParser())->parse('AKUN=a@b.co | LINK LOGIN=https://evil.example.net/login');

        $this->assertNull($r['login_url'] ?? null);
    }

    public function test_customer_reset_tokens_use_separate_table(): void
    {
        $this->assertSame('customer_password_reset_tokens', config('auth.passwords.customers.table'));
        $this->assertNotSame(config('auth.passwords.users.table'), config('auth.passwords.customers.table'));
    }

    public function test_otp_history_is_invalidated_not_deleted(): void
    {
        $this->assertStringNotContainsString('->delete()', $this->src('app/Services/Auth/StaleUnverifiedCustomers.php'));
        $this->assertStringNotContainsString('->delete();', $this->src('app/Http/Controllers/Store/EmailVerificationController.php'));
    }

    public function test_reconcilers_are_bounded(): void
    {
        $this->assertStringContainsString('->limit(300)', $this->src('app/Console/Commands/DuitkuReconcileCommand.php'));
        $this->assertStringContainsString('->limit(300)', $this->src('app/Console/Commands/TripayReconcileCommand.php'));
        $this->assertStringContainsString("->where('attempts', '<', 10)", $this->src('app/Services/Vipayment/Reconciler.php'));
    }
}