<?php

namespace Tests\Feature;

use App\Models\Customer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Login/daftar pelanggan sekarang berakhir di dashboard (bukan beranda), tanpa
 * mengubah autentikasi: tujuan semula (intended) tetap diprioritaskan, dan
 * halaman publik tetap bisa dibuka oleh pelanggan yang sudah login.
 */
class CustomerLoginRedirectTest extends TestCase
{
    use BuildsPaymentFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();
        Cache::flush();
        RateLimiter::clear('x');

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->unique();
            $table->string('email')->unique();
            $table->string('phone', 24)->nullable();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 64)->nullable();
            $table->rememberToken();
            $table->softDeletes();
            $table->timestamps();
        });
    }

    private function customer(): Customer
    {
        return Customer::create([
            'name' => 'Achmad Gozali', 'username' => 'achmad.g', 'email' => 'achmad@example.test',
            'phone' => '081234567890', 'password' => Hash::make('secret-password'), 'is_active' => true,
        ]);
    }

    public function test_login_without_a_prior_destination_lands_on_the_dashboard(): void
    {
        $this->customer();

        $this->post('/masuk', ['login' => 'achmad.g', 'password' => 'secret-password'])
            ->assertRedirect(route('storefront.dashboard.index'));

        $this->assertAuthenticated('customer');
    }

    public function test_login_after_hitting_a_protected_page_returns_to_that_page(): void
    {
        $this->customer();

        $this->get('/dashboard/history')->assertRedirect(route('storefront.login'));

        $this->post('/masuk', ['login' => 'achmad.g', 'password' => 'secret-password'])
            ->assertRedirect(route('storefront.dashboard.history'));
    }

    public function test_wrong_password_still_fails_and_does_not_authenticate(): void
    {
        $this->customer();

        $this->from('/masuk')->post('/masuk', ['login' => 'achmad.g', 'password' => 'salah'])
            ->assertSessionHasErrors('login');

        $this->assertGuest('customer');
    }

    public function test_already_logged_in_customer_opening_login_page_keeps_the_existing_behaviour(): void
    {
        $this->actingAs($this->customer(), 'customer');

        // Ditangani middleware guest:customer (bukan diubah): tetap ke beranda, bukan ke halaman login.
        foreach (['/masuk', '/daftar'] as $path) {
            $location = $this->get($path)->assertRedirect()->headers->get('Location');

            $this->assertStringNotContainsString('/masuk', (string) $location);
            $this->assertStringNotContainsString('/daftar', (string) $location);
        }
    }

    public function test_logout_still_returns_to_the_public_home(): void
    {
        $this->actingAs($this->customer(), 'customer');

        $this->post('/keluar')->assertRedirect(route('storefront.home'));
        $this->assertGuest('customer');
    }

    public function test_public_pages_stay_open_for_logged_in_customers_with_a_dashboard_button(): void
    {
        $this->actingAs($this->customer(), 'customer');

        $html = $this->get('/calculator/winrate')->assertOk()->getContent();

        $this->assertStringContainsString('data-js="site-header"', $html);
        $this->assertMatchesRegularExpression('#<a href="[^"]*/dashboard" class="ag-btn ag-btn--ghost">Dashboard</a>#', $html);
    }

    public function test_guests_do_not_get_the_dashboard_button(): void
    {
        $html = $this->get('/calculator/winrate')->assertOk()->getContent();

        $this->assertStringNotContainsString('ag-btn--ghost">Dashboard</a>', $html);
        $this->assertStringContainsString(route('storefront.login'), $html);
    }
}
