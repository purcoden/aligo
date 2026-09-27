<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Perbaikan dari audit keamanan tahap 2: webhook Tripay, XSS sidebar, CSP
 * Report-Only, dan rate limit. Eskalasi role ada di RoleEscalationTest.
 */
class SecurityAuditFixesTest extends TestCase
{
    // ------------------------------------------------------------------
    // Webhook Tripay: signature sebelum simpan, batas ukuran body
    // ------------------------------------------------------------------

    private function tripayTable(): void
    {
        Schema::dropIfExists('tripay_callbacks');
        Schema::create('tripay_callbacks', function (Blueprint $t) {
            $t->id();
            $t->string('reference')->nullable();
            $t->string('merchant_ref')->nullable();
            $t->string('event')->nullable();
            $t->string('status')->nullable();
            $t->string('method_code')->nullable();
            $t->unsignedBigInteger('total_amount')->nullable();
            $t->text('payload')->nullable();
            $t->string('ip')->nullable();
            $t->boolean('signature_valid')->default(false);
            $t->boolean('applied')->default(false);
            $t->text('note')->nullable();
            $t->timestamps();
        });
    }

    private function tripayPost(string $body, ?string $signature, string $event = 'payment_status')
    {
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CALLBACK_EVENT' => $event];

        if ($signature !== null) {
            $headers['HTTP_X_CALLBACK_SIGNATURE'] = $signature;
        }

        return $this->call('POST', '/webhooks/tripay', [], [], [], $headers, $body);
    }

    public function test_tripay_callback_with_bad_signature_is_rejected_and_not_stored(): void
    {
        config(['tripay.private_key' => 'test-private-key', 'tripay.api_key' => 'k', 'tripay.merchant_code' => 'T1']);
        $this->tripayTable();

        $this->tripayPost('{"merchant_ref":"X","status":"PAID"}', 'salah')->assertStatus(403);
        $this->tripayPost('{"merchant_ref":"X","status":"PAID"}', null)->assertStatus(403);

        $this->assertSame(0, \DB::table('tripay_callbacks')->count());
    }

    public function test_tripay_callback_with_valid_signature_is_stored(): void
    {
        config(['tripay.private_key' => 'test-private-key', 'tripay.api_key' => 'k', 'tripay.merchant_code' => 'T1']);
        $this->tripayTable();

        $body = '{"merchant_ref":"X","status":"PAID"}';
        $sig  = hash_hmac('sha256', $body, 'test-private-key');

        // Event bukan payment_status: dicatat lalu diabaikan (tidak menyentuh transaksi).
        $this->tripayPost($body, $sig, 'ping')->assertOk()->assertJson(['success' => true]);

        $this->assertSame(1, \DB::table('tripay_callbacks')->count());
        $this->assertTrue((bool) \DB::table('tripay_callbacks')->value('signature_valid'));
    }

    public function test_tripay_callback_over_size_limit_is_rejected_before_anything_else(): void
    {
        config([
            'tripay.private_key' => 'test-private-key', 'tripay.api_key' => 'k', 'tripay.merchant_code' => 'T1',
            'tripay.callback_max_bytes' => 100,
        ]);
        $this->tripayTable();

        $body = json_encode(['pad' => str_repeat('a', 500)]);
        $sig  = hash_hmac('sha256', $body, 'test-private-key');

        // Bahkan dengan signature valid, body di atas batas ditolak.
        $this->tripayPost($body, $sig)->assertStatus(413);
        $this->assertSame(0, \DB::table('tripay_callbacks')->count());
    }

    // ------------------------------------------------------------------
    // XSS sidebar / JSON inline
    // ------------------------------------------------------------------

    public function test_js_from_keeps_hostile_names_inside_the_onclick_attribute(): void
    {
        $html = Blade::render(
            '<a onclick="editUser({{ \Illuminate\Support\Js::from($u) }})">x</a>',
            ['u' => ['name' => "x');alert(1);('", 'role' => '"><img src=x onerror=alert(1)>']]
        );

        $this->assertStringNotContainsString("');alert(1)", $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertSame(1, substr_count($html, '<a '));
        // Tepat dua tanda kutip ganda: pembuka dan penutup atribut onclick.
        $this->assertSame(2, substr_count(explode('>', $html)[0], '"'));
    }

    public function test_admin_views_no_longer_inject_raw_json_into_single_quoted_handlers(): void
    {
        $sidebar = file_get_contents(resource_path('views/layouts/sidebar.blade.php'));

        $this->assertStringNotContainsString("editUser({!!", $sidebar);
        $this->assertStringContainsString('Js::from($userData)', $sidebar);

        foreach (['users/index', 'roles/index'] as $view) {
            $this->assertStringContainsString(
                'JSON_HEX_APOS',
                file_get_contents(resource_path("views/{$view}.blade.php")),
                "{$view} harus memakai JSON_HEX_* untuk data inline"
            );
        }

        $this->assertStringNotContainsString(
            "implode('<br>', \$errors->all())",
            file_get_contents(resource_path('views/users/index.blade.php'))
        );
    }

    // ------------------------------------------------------------------
    // CSP
    // ------------------------------------------------------------------

    private function headers(string $url, bool $secure = true): Response
    {
        $url = ($secure ? 'https://' : 'http://') . 'aligo.test' . $url;

        return (new SecurityHeaders())->handle(Request::create($url), fn() => new Response('ok'));
    }

    public function test_enforced_csp_is_unchanged_and_report_only_policy_is_added(): void
    {
        config(['security.csp_report_only' => true, 'security.csp_enforce' => false]);

        $response = $this->headers('/');

        $this->assertSame(
            "frame-ancestors 'self'; base-uri 'self'; object-src 'none'; form-action 'self'",
            $response->headers->get('Content-Security-Policy')
        );
        $this->assertNotNull($response->headers->get('Content-Security-Policy-Report-Only'));
        $this->assertSame('same-origin-allow-popups', $response->headers->get('Cross-Origin-Opener-Policy'));
    }

    public function test_storefront_report_only_policy_is_strict_with_nonce(): void
    {
        config(['security.csp_report_only' => true, 'security.csp_enforce' => false]);

        $request = Request::create('https://aligo.test/produk/x');
        $response = (new SecurityHeaders())->handle($request, fn() => new Response('ok'));
        $policy = $response->headers->get('Content-Security-Policy-Report-Only');
        $nonce  = $request->attributes->get('csp_nonce');

        $this->assertNotEmpty($nonce);
        $this->assertStringContainsString("script-src 'self' 'nonce-{$nonce}'", $policy);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
        // Report-Only mengabaikan upgrade-insecure-requests (tidak valid di mode ini).
        $this->assertStringNotContainsString('upgrade-insecure-requests', $policy);
    }

    public function test_admin_report_only_policy_still_allows_inline_scripts(): void
    {
        config(['security.csp_report_only' => true, 'security.csp_enforce' => false]);

        $policy = $this->headers('/admin/users')->headers->get('Content-Security-Policy-Report-Only');

        $this->assertStringContainsString("script-src 'self' 'unsafe-inline'", $policy);
        $this->assertStringContainsString('https://code.jquery.com', $policy);
    }

    public function test_nonce_is_unique_per_request(): void
    {
        $a = Request::create('https://aligo.test/');
        $b = Request::create('https://aligo.test/');
        $middleware = new SecurityHeaders();
        $middleware->handle($a, fn() => new Response('ok'));
        $middleware->handle($b, fn() => new Response('ok'));

        $this->assertNotSame($a->attributes->get('csp_nonce'), $b->attributes->get('csp_nonce'));
    }

    public function test_enforce_flag_promotes_the_tight_policy(): void
    {
        config(['security.csp_report_only' => true, 'security.csp_enforce' => true]);

        $response = $this->headers('/');

        $this->assertStringContainsString("script-src 'self'", $response->headers->get('Content-Security-Policy'));
        $this->assertNull($response->headers->get('Content-Security-Policy-Report-Only'));
    }

    public function test_payment_confirm_inline_script_carries_the_nonce(): void
    {
        $partial = file_get_contents(resource_path('views/store/payment/partials/confirm-form.blade.php'));

        $this->assertStringContainsString("<script nonce=\"{{ request()->attributes->get('csp_nonce') }}\">", $partial);
    }

    // ------------------------------------------------------------------
    // Rate limiting
    // ------------------------------------------------------------------

    public function test_admin_password_store_route_is_throttled(): void
    {
        $middleware = Route::getRoutes()->getByName('password.store')->gatherMiddleware();

        // Parameter ketiga adalah prefix bucket; limitnya tetap 10/menit.
        $this->assertContains('throttle:10,1,admin-password-store:', $middleware);
    }

    public function test_customer_password_reset_is_limited_per_email_without_changing_the_response(): void
    {
        Cache::flush();

        $broker = \Mockery::mock();
        $broker->shouldReceive('sendResetLink')->times(3)->andReturn(Password::RESET_LINK_SENT);
        Password::shouldReceive('broker')->with('customers')->andReturn($broker);

        // 5 permintaan dari IP yang sama (batas per-IP = 5) untuk email yang sama.
        for ($i = 0; $i < 5; $i++) {
            $this->post('/lupa-password', ['email' => 'korban@aligo.test'])
                ->assertRedirect(route('storefront.password.sent', ['email' => 'korban@aligo.test']));
        }
    }
}
