<?php

namespace Tests\Feature\Payment;

use App\Models\Customer;
use App\Models\TripayCallback;
use App\Models\VipTransaction;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Pelanggan login yang memesan dari dashboard harus melewati ALUR TRANSAKSI YANG
 * SAMA dengan tamu: POST /checkout -> tagihan Tripay -> halaman pembayaran ->
 * callback lunas -> order ke provider tepat satu kali. Yang boleh berbeda hanya
 * penautan ke akun (customer_id) dan sumber data kontak.
 *
 * Dashboard sendiri tidak punya endpoint order: form beli memakai purchase-panel.js
 * yang mengirim ke storefront.checkout (diverifikasi di CustomerDashboardOrderTest).
 */
class DashboardOrderParityTest extends TestCase
{
    use BuildsPaymentFixtures;

    private int $createCalls = 0;
    private ?string $lastMerchantRef = null;
    private int $lastAmount = 0;
    private string $detailStatus = 'UNPAID';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->unique();
            $table->string('email')->unique();
            $table->string('phone', 24)->nullable();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('service_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('slug')->nullable();
            $table->string('input_type')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_blocked_from_sale')->default(false);
            $table->timestamps();
        });

        Schema::create('payment_settings', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });

        Cache::flush();
        RateLimiter::clear('checkout-any-x');

        DB::table('service_categories')->insert(['id' => 1, 'name' => 'Mobile Legends', 'slug' => 'ml', 'input_type' => 'game_id', 'is_active' => 1, 'is_blocked_from_sale' => 0]);
        DB::table('vip_services')->updateOrInsert(['id' => 1], [
            'kind' => 'game', 'service_category_id' => 1, 'code' => 'ML5-S1', 'name' => '5 Diamonds',
            'sell_price' => 11000, 'price_basic' => 10000, 'status' => 'available', 'is_active' => 1,
        ]);

        Http::fake(function (Request $request) {
            $url = $request->url();

            if (str_contains($url, 'merchant/transactions')) {
                return Http::response(['success' => true, 'data' => []], 200);
            }

            if (str_contains($url, 'transaction/detail')) {
                return Http::response(['success' => true, 'data' => [
                    'reference' => 'T-CHECKOUT-1', 'merchant_ref' => $this->lastMerchantRef, 'amount' => $this->lastAmount,
                    'status' => $this->detailStatus, 'payment_method_code' => 'QRIS', 'paid_at' => time(),
                    'qr_url' => 'https://tripay.test/qr.png', 'checkout_url' => 'https://tripay.test/pay/T-CHECKOUT-1', 'expired_time' => time() + 3600,
                ]], 200);
            }

            if (str_contains($url, 'merchant/payment-channel')) {
                return Http::response(['success' => true, 'data' => [['code' => 'QRIS', 'active' => true]]], 200);
            }

            if (str_contains($url, 'transaction/create')) {
                $this->createCalls++;
                $this->lastMerchantRef = $request['merchant_ref'];
                $this->lastAmount      = (int) $request['amount'];

                return Http::response(['success' => true, 'data' => [
                    'reference' => 'T-CHECKOUT-1', 'qr_url' => 'https://tripay.test/qr.png', 'expired_time' => time() + 3600,
                    'checkout_url' => 'https://tripay.test/pay/T-CHECKOUT-1',
                ]], 200);
            }

            if (($request['type'] ?? null) === 'order') {
                $this->orderCalls++;

                return Http::response(['result' => true, 'data' => ['trxid' => 'TRX00001', 'status' => 'waiting', 'price' => 10000]], 200);
            }

            if (($request['type'] ?? null) === 'status') {
                return Http::response(['result' => true, 'data' => [['trxid' => $request['trxid'], 'status' => 'success', 'note' => 'ok']]], 200);
            }

            return Http::response(['result' => true, 'data' => []], 200);
        });
    }

    private function customer(): Customer
    {
        return Customer::create([
            'name' => 'Achmad Gozali', 'username' => 'achmad.g', 'email' => 'achmad@example.test',
            'phone' => '081299998888', 'password' => 'secret-password', 'is_active' => true,
        ]);
    }

    private function body(array $override = []): array
    {
        return array_merge([
            'service_id' => 1, 'target' => '12345678', 'payment_group' => 'qris', 'payment_channel' => 'qris',
        ], $override);
    }

    private function guestContact(): array
    {
        return ['name' => 'Budi Contoh', 'email' => 'budi@example.test', 'phone' => '081234567890'];
    }

    /**
     * Jalankan alur lengkap lalu kembalikan ringkasan yang HARUS sama untuk tamu
     * dan pelanggan login.
     *
     * @return array<string, mixed>
     */
    private function runFlow(array $body): array
    {
        $this->orderCalls = 0;
        $this->createCalls = 0;

        // 1) checkout
        $response = $this->postJson('/checkout', $body);
        $response->assertStatus(201);
        $response->assertJsonStructure(['data' => ['reference', 'amount', 'fee', 'total', 'redirect_url']]);

        $reference = $response->json('data.reference');
        $t = VipTransaction::where('reference', $reference)->firstOrFail();

        $afterCheckout = [
            'status' => $t->status, 'payment_status' => $t->payment_status, 'group' => $t->payment_group,
            'amount' => (int) $response->json('data.amount'), 'fee' => (int) $response->json('data.fee'),
            'total' => (int) $response->json('data.total'), 'provider_calls' => $this->orderCalls,
            'gateway_creates' => $this->createCalls, 'trx_id' => $t->trx_id,
            'service' => $t->service_code, 'target' => $t->target,
        ];

        // 2) halaman pembayaran yang sama (publik berdasarkan reference)
        $path = parse_url($response->json('data.redirect_url'), PHP_URL_PATH);
        $this->get($path)->assertOk()->assertSee($reference);

        // 3) pelunasan lewat callback Tripay bertanda tangan
        $this->detailStatus = 'PAID';
        $raw = json_encode([
            'reference' => 'T-CHECKOUT-1', 'merchant_ref' => $this->lastMerchantRef, 'payment_method_code' => 'QRIS',
            'total_amount' => $this->lastAmount, 'status' => 'PAID', 'paid_at' => time(),
        ]);
        $this->call('POST', '/webhooks/tripay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CALLBACK_SIGNATURE' => hash_hmac('sha256', $raw, 'tp-private'),
            'HTTP_X_CALLBACK_EVENT' => 'payment_status',
        ], $raw)->assertOk();

        // callback ganda tidak boleh memesan ke provider lagi
        $this->call('POST', '/webhooks/tripay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CALLBACK_SIGNATURE' => hash_hmac('sha256', $raw, 'tp-private'),
            'HTTP_X_CALLBACK_EVENT' => 'payment_status',
        ], $raw)->assertOk();

        $t->refresh();
        $this->detailStatus = 'UNPAID';

        return [
            'after_checkout' => $afterCheckout,
            'after_payment' => [
                'payment_status' => $t->payment_status, 'has_trx_id' => $t->trx_id !== null,
                'provider_calls' => $this->orderCalls, 'paid' => $t->paid_at !== null,
                'callbacks' => TripayCallback::count(),
            ],
            'customer_id' => $t->customer_id,
            'contact' => [$t->customer_name, $t->customer_email, $t->customer_phone],
        ];
    }

    public function test_logged_in_order_follows_exactly_the_same_flow_as_a_guest_order(): void
    {
        // Tamu
        $guest = $this->runFlow($this->body($this->guestContact()));

        VipTransaction::query()->delete();
        TripayCallback::query()->delete();
        Cache::flush();

        // Pelanggan login: kontak diambil dari akun, tidak dikirim form.
        $me = $this->customer();
        $this->actingAs($me, 'customer');
        $member = $this->runFlow($this->body(['target' => '87654321']));

        // Hasil di tiap tahap sama (kecuali target yang memang sengaja dibedakan).
        $guestCheckout  = $guest['after_checkout'];
        $memberCheckout = $member['after_checkout'];
        unset($guestCheckout['target'], $memberCheckout['target']);
        $this->assertSame($guestCheckout, $memberCheckout);
        $this->assertSame($guest['after_payment'], $member['after_payment']);

        $this->assertSame(0, $memberCheckout['provider_calls'], 'tidak ada order ke provider sebelum lunas');
        $this->assertSame(1, $member['after_payment']['provider_calls'], 'tepat satu order ke provider setelah lunas');
        $this->assertSame('paid', $member['after_payment']['payment_status']);

        // Perbedaan yang diizinkan: penautan akun + kontak dari akun.
        $this->assertNull($guest['customer_id']);
        $this->assertSame($me->id, $member['customer_id']);
        $this->assertSame(['Achmad Gozali', 'achmad@example.test'], [$member['contact'][0], $member['contact'][1]]);
        $this->assertSame(['Budi Contoh', 'budi@example.test'], [$guest['contact'][0], $guest['contact'][1]]);
    }

    public function test_guest_must_still_provide_contact_but_a_logged_in_customer_must_not(): void
    {
        $this->postJson('/checkout', $this->body())->assertStatus(422);
        $this->assertSame(0, VipTransaction::count());

        $this->actingAs($this->customer(), 'customer');
        $this->postJson('/checkout', $this->body())->assertStatus(201);
        $this->assertSame(1, VipTransaction::count());
    }

    public function test_logged_in_account_contact_wins_over_form_contact_so_orders_always_belong_to_the_account(): void
    {
        $me = $this->customer();
        $this->actingAs($me, 'customer');

        $this->postJson('/checkout', $this->body($this->guestContact()))->assertStatus(201);

        $t = VipTransaction::first();
        $this->assertSame($me->id, $t->customer_id);
        $this->assertSame('achmad@example.test', $t->customer_email);
    }

    public function test_validation_and_unknown_payment_method_fail_identically_for_both(): void
    {
        $bad = $this->body(['payment_channel' => 'tidak-ada']);

        $guest = $this->postJson('/checkout', $bad + $this->guestContact());
        $this->actingAs($this->customer(), 'customer');
        $member = $this->postJson('/checkout', $bad);

        $this->assertSame($guest->status(), $member->status());
        $this->assertSame(422, $member->status());
        $this->assertSame(0, VipTransaction::count());
    }

    public function test_dashboard_does_not_add_any_new_order_or_payment_route(): void
    {
        $orderish = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($r) => str_starts_with($r->uri(), 'dashboard/') && in_array('POST', $r->methods(), true))
            ->map(fn ($r) => $r->uri())->values()->all();

        // Satu-satunya POST di bawah /dashboard hanyalah (tidak ada); form profil/sandi memakai PUT.
        // Pengecualian: verifikasi email OTP untuk ganti email profil (bukan pesanan/pembayaran).
        $orderish = array_values(array_diff($orderish, ['dashboard/profile/email', 'dashboard/profile/email/kirim-ulang', 'dashboard/profile/email/batal']));
        $this->assertSame([], $orderish);
        $this->assertSame('checkout', app('router')->getRoutes()->getByName('storefront.checkout')->uri());
    }
}
