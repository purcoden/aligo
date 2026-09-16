<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\Api\TransactionController;
use App\Models\Customer;
use App\Models\User;
use App\Models\VipTransaction;
use Illuminate\Http\Request;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Regresi untuk bug guard confusion Sanctum: auth('sanctum')->user() dulu
 * bisa mengembalikan admin (App\Models\User, guard 'web') alih-alih null
 * atau Customer, karena config('sanctum.guard') default package adalah
 * ['web'] — dicek Laravel\Sanctum\Guard::__invoke() SEBELUM Bearer token.
 * Fix: config/sanctum.php meng-override 'guard' jadi ['customer'].
 *
 * Model di sini SENGAJA tidak disimpan ke DB (tanpa RefreshDatabase/migrate)
 * — 'customers', 'vip_transactions', dan 'vip_services' di project ini
 * hanya ada lewat import database/aligo.sql, bukan migration
 * (database/migrations/ cuma berisi migration ALTER untuk tabel-tabel itu).
 * Migration pertama yang ADA (2026_08_29_000100_...) sendiri query ke
 * `service_categories` sebelum tabel itu dibuat migration manapun, jadi
 * `php artisan migrate` di atas sqlite :memory: kosong SELALU gagal sejak
 * awal — ini gap infrastruktur test yang sudah ada sebelum perubahan ini
 * (lihat seluruh tests/Feature/Auth/*Test.php lain yang pakai
 * RefreshDatabase: semuanya sudah merah duluan, tidak terkait fix ini).
 * Karena itu test di sini memverifikasi mekanisme resolusi guard secara
 * langsung (model in-memory + actingAs()), bukan lewat HTTP end-to-end.
 */
class SanctumGuardResolutionTest extends TestCase
{
    private function admin(int $id = 18): User
    {
        $admin = new User(['name' => 'Admin', 'email' => 'admin@aligo.test']);
        $admin->id = $id;
        $admin->exists = true;

        return $admin;
    }

    private function customer(int $id = 7): Customer
    {
        $customer = new Customer(['name' => 'Pelanggan', 'email' => 'pelanggan@aligo.test']);
        $customer->id = $id;
        $customer->exists = true;

        return $customer;
    }

    /**
     * 1. Admin login di guard 'web' lalu checkout (CheckoutController.php:49
     *    memakai persis ekspresi ini: auth('sanctum')->user() ?? auth('customer')->user())
     *    tidak boleh menghasilkan users.id sebagai identitas customer.
     */
    public function test_admin_web_session_never_resolves_as_sanctum_or_customer_identity(): void
    {
        $admin = $this->admin(18);
        $this->actingAs($admin, 'web');

        $resolvedForCheckout = auth('sanctum')->user() ?? auth('customer')->user();

        $this->assertNull(
            $resolvedForCheckout,
            'Sesi admin (guard web) tidak boleh ter-resolve sebagai identitas customer di checkout.'
        );
    }

    /** 2. Customer yang login (guard session 'customer') tetap ter-resolve sebagai Customer lewat guard sanctum. */
    public function test_customer_session_resolves_as_customer_via_sanctum_guard(): void
    {
        $customer = $this->customer(7);
        $this->actingAs($customer, 'customer');

        $resolved = auth('sanctum')->user();

        $this->assertInstanceOf(Customer::class, $resolved);
        $this->assertSame(7, $resolved->id);
    }

    /** 3. Guest (tidak login di guard manapun, tanpa Bearer token) tidak punya identitas customer sama sekali. */
    public function test_guest_has_no_customer_identity(): void
    {
        $resolvedForCheckout = auth('sanctum')->user() ?? auth('customer')->user();

        $this->assertNull($resolvedForCheckout);
    }

    /**
     * 4. Customer yang terautentikasi lewat Bearer token (personal access token)
     *    tetap ter-resolve sebagai Customer. Dites lewat helper resmi
     *    Sanctum::actingAs() (bukan tabel personal_access_tokens sungguhan —
     *    tabel itu juga hanya ada lewat aligo.sql, bukan migration) karena
     *    jalur pencarian token di Laravel\Sanctum\Guard::__invoke() berjalan
     *    SETELAH loop guard stateful yang diubah fix ini, jadi tidak
     *    tersentuh oleh perubahan config('sanctum.guard') sama sekali.
     */
    public function test_bearer_token_customer_still_resolves_as_customer(): void
    {
        $customer = $this->customer(9);

        Sanctum::actingAs($customer, ['*']);

        $resolved = auth('sanctum')->user();

        $this->assertInstanceOf(Customer::class, $resolved);
        $this->assertSame(9, $resolved->id);
    }

    /**
     * 5. TransactionController::authorizedFor() tidak boleh menganggap admin
     *    yang login sebagai pemilik transaksi customer lain — bahkan pada
     *    skenario terburuk di mana ID transaksi.customer_id KEBETULAN sama
     *    dengan users.id admin (persis kasus di log: customer_id=18,
     *    userId=18).
     */
    public function test_transaction_authorization_does_not_treat_admin_as_customer(): void
    {
        $transaction = new VipTransaction();
        $transaction->customer_id = 18;

        $method = new \ReflectionMethod(TransactionController::class, 'authorizedFor');
        $method->setAccessible(true);

        // Admin (users.id = 18) login di guard 'web', tanpa query contact.
        $this->actingAs($this->admin(18), 'web');
        $request = Request::create('/api/v1/transactions/REF123');

        $authorized = $method->invoke(app(TransactionController::class), $request, $transaction);

        $this->assertFalse(
            $authorized,
            'Admin tidak boleh dianggap berhak melihat transaksi customer lain hanya karena users.id kebetulan sama dengan customer_id.'
        );
    }

    /**
     * Kontrol positif untuk test di atas: customer ASLI dengan id yang sama
     * tetap berhak melihat transaksinya sendiri — memastikan fix tidak
     * mematikan otorisasi customer yang sah.
     */
    public function test_transaction_authorization_still_allows_the_owning_customer(): void
    {
        $transaction = new VipTransaction();
        $transaction->customer_id = 18;

        $method = new \ReflectionMethod(TransactionController::class, 'authorizedFor');
        $method->setAccessible(true);

        $this->actingAs($this->customer(18), 'customer');
        $request = Request::create('/api/v1/transactions/REF123');

        $authorized = $method->invoke(app(TransactionController::class), $request, $transaction);

        $this->assertTrue($authorized);
    }
}
