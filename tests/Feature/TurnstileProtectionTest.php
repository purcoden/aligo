<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\VipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TurnstileProtectionTest extends TestCase
{
    use RefreshDatabase;

    private function enableTurnstile(): void
    {
        config([
            'turnstile.enabled' => true,
            'turnstile.site_key' => '0x4AAAAAAATESTSITEKEY',
            'turnstile.secret_key' => '0x4AAAAAAATESTSECRETKEY',
            'turnstile.expected_hostnames' => ['aligo.id', 'www.aligo.id'],
            'turnstile.verify_url' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
        ]);
    }

    public function test_login_form_renders_turnstile_and_csp_allows_challenges_only_on_auth_routes(): void
    {
        $this->enableTurnstile();

        $loginResp = $this->get('/masuk');
        $loginResp->assertOk();
        $loginResp->assertSee('https://challenges.cloudflare.com/turnstile/v0/api.js', false);
        $loginResp->assertSee('data-sitekey="0x4AAAAAAATESTSITEKEY"', false);
        $loginResp->assertSee('data-action="customer_login"', false);

        $loginCsp = (string) $loginResp->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('https://challenges.cloudflare.com', $loginCsp);
        $this->assertStringContainsString("frame-src 'self' https://challenges.cloudflare.com", $loginCsp);

        // Storefront non-auth pages (home, h2h) MUST NOT load Turnstile or relax CSP.
        $homeResp = $this->get('/');
        $homeResp->assertOk();
        $homeResp->assertDontSee('challenges.cloudflare.com', false);
        $homeCsp = (string) $homeResp->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString('challenges.cloudflare.com', $homeCsp);
    }

    public function test_customer_login_rejects_missing_turnstile_token_when_enabled(): void
    {
        $this->enableTurnstile();
        Http::fake();

        Customer::create([
            'name' => 'Turnstile User',
            'username' => 'turnstileuser1',
            'email' => 'turnstile-user@example.com',
            'phone' => '081234567891',
            'password' => Hash::make('SecretPass123!'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $response = $this->from('/masuk')->post('/masuk', [
            'login' => 'turnstile-user@example.com',
            'password' => 'SecretPass123!',
        ]);

        $response->assertRedirect('/masuk');
        $response->assertSessionHasErrors('login');
        $this->assertGuest('customer');
        Http::assertNothingSent();
    }

    public function test_customer_login_succeeds_with_valid_turnstile_token_and_expected_action_hostname(): void
    {
        $this->enableTurnstile();

        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
                'action' => 'customer_login',
                'hostname' => 'aligo.id',
            ], 200),
        ]);

        $customer = Customer::create([
            'name' => 'Turnstile OK',
            'username' => 'turnstileok1',
            'email' => 'turnstile-ok@example.com',
            'phone' => '081234567892',
            'password' => Hash::make('SecretPass123!'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $response = $this->post('/masuk', [
            'login' => 'turnstile-ok@example.com',
            'password' => 'SecretPass123!',
            'cf-turnstile-response' => 'valid-test-token-123',
        ]);

        $response->assertRedirect(route('storefront.dashboard.index'));
        $this->assertAuthenticatedAs($customer, 'customer');
    }

    public function test_customer_login_rejects_wrong_action_or_hostname_or_network_failure(): void
    {
        $this->enableTurnstile();

        Customer::create([
            'name' => 'Turnstile Mismatch',
            'username' => 'turnstilemis1',
            'email' => 'turnstile-mismatch@example.com',
            'phone' => '081234567893',
            'password' => Hash::make('SecretPass123!'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        // 1. Action mismatch
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
                'action' => 'customer_register',
                'hostname' => 'aligo.id',
            ], 200),
        ]);

        $this->from('/masuk')->post('/masuk', [
            'login' => 'turnstile-mismatch@example.com',
            'password' => 'SecretPass123!',
            'cf-turnstile-response' => 'token-wrong-action',
        ])->assertSessionHasErrors('login');
        $this->assertGuest('customer');

        // 2. Hostname mismatch
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
                'action' => 'customer_login',
                'hostname' => 'evil.example.com',
            ], 200),
        ]);

        $this->from('/masuk')->post('/masuk', [
            'login' => 'turnstile-mismatch@example.com',
            'password' => 'SecretPass123!',
            'cf-turnstile-response' => 'token-wrong-host',
        ])->assertSessionHasErrors('login');
        $this->assertGuest('customer');

        // 3. Upstream HTTP 500 -> fail-closed
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response('error', 500),
        ]);

        $this->from('/masuk')->post('/masuk', [
            'login' => 'turnstile-mismatch@example.com',
            'password' => 'SecretPass123!',
            'cf-turnstile-response' => 'token-upstream-fail',
        ])->assertSessionHasErrors('login');
        $this->assertGuest('customer');
    }

    public function test_forgot_password_and_admin_login_require_turnstile_when_enabled(): void
    {
        $this->enableTurnstile();
        Http::fake();

        $this->from('/lupa-password')->post('/lupa-password', [
            'email' => 'someone@example.com',
        ])->assertRedirect('/lupa-password')
            ->assertSessionHasErrors('email');

        User::factory()->create([
            'email' => 'admin-turnstile@example.com',
            'password' => Hash::make('AdminSecret123!'),
        ]);

        $this->from('/admin/login')->post('/admin/login', [
            'email' => 'admin-turnstile@example.com',
            'password' => 'AdminSecret123!',
        ])->assertRedirect('/admin/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest('web');
        Http::assertNothingSent();
    }

    public function test_checkout_and_product_pages_are_never_gated_by_turnstile(): void
    {
        $this->enableTurnstile();
        Http::fake();

        $category = ServiceCategory::create([
            'kind' => VipService::KIND_GAME,
            'name' => 'Mobile Legends',
            'label' => 'Mobile Legends',
            'slug' => 'mobile-legends',
            'is_active' => true,
            'country_code' => 'ID',
        ]);

        VipService::create([
            'service_category_id' => $category->id,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'kind' => VipService::KIND_GAME,
            'code' => 'ML5',
            'category' => 'Mobile Legends',
            'name' => '5 Diamonds',
            'price_basic' => 1500,
            'sell_price' => 1600,
            'margin_type' => 'flat',
            'margin_value' => 100,
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
        ]);

        $productResp = $this->get('/produk/mobile-legends');
        $productResp->assertOk();
        $productResp->assertDontSee('challenges.cloudflare.com', false);
        $productResp->assertDontSee('cf-turnstile', false);

        // Checkout quote & store must NOT invoke Turnstile siteverify.
        $this->postJson('/checkout/quote', [
            'service_code' => 'ML5',
            'payment_method' => 'NQ',
        ]);

        Http::assertNotSent(static fn ($req) => str_contains($req->url(), 'challenges.cloudflare.com'));
    }
}
