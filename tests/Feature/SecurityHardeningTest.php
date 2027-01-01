<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;
use App\Models\Role;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Support\ClientIp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Keamanan: IP klien di belakang Cloudflare Tunnel, manipulasi status/harga oleh
 * pelanggan, otorisasi admin, dan unggahan bukti transfer. Lokal saja (Http::fake,
 * disk palsu, SQLite :memory:); fulfillment dimatikan.
 */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private VipService $service;
    private ManualTransferAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::fake();
        Storage::fake('payment_proofs');
        config([
            // Checkout menolak produk bila fulfillment terkunci; true hanya membuka checkout di test ini.
            // Semua HTTP palsu dan tidak ada persetujuan admin, jadi tidak ada order terkirim (diuji lewat assertNothingSent).
            'digiflazz.fulfillment_enabled' => true,
            'vipayment.enabled'             => false,
            'digiflazz.mode'                => 'development',
        ]);

        $cat = ServiceCategory::create(['kind' => 'game', 'name' => 'Mobile Legends', 'slug' => 'ml-sec', 'label' => 'ML', 'input_type' => 'game_id_zone', 'is_active' => true]);
        $this->service = VipService::create([
            'service_category_id' => $cat->id, 'kind' => 'game', 'provider' => 'digiflazz', 'code' => 'ML-SEC-86', 'name' => '86 Diamonds',
            'category' => 'Mobile Legends', 'status' => 'available', 'is_active' => true,
            'price_basic' => 18000, 'price_premium' => 17500, 'price_special' => 17000,
            'margin_type' => 'fixed', 'margin_value' => 2000, 'sell_price' => 20000,
        ]);
        $this->account = ManualTransferAccount::create(['bank_name' => 'BCA', 'account_number' => '1234567890', 'account_holder' => 'PT FAVOR', 'is_active' => true, 'sort_order' => 1]);
        PaymentSetting::current()->update(['va_cstore_active' => true, 'qris_active' => true]);
    }

    private function checkout(array $extra = [])
    {
        return $this->postJson('/checkout', $extra + [
            'service_id' => $this->service->id, 'target' => '12345678', 'zone' => '1234',
            'name' => 'Budi Santoso', 'email' => 'budi@gmail.com', 'phone' => '081374928154',
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER, 'payment_channel' => 'manual_transfer',
            'manual_transfer_account_id' => $this->account->id,
        ]);
    }

    private function order(): VipTransaction
    {
        $res = $this->checkout()->assertStatus(201);

        return VipTransaction::where('reference', $res->json('data.reference'))->firstOrFail();
    }

    private function confirmPayload(array $extra = []): array
    {
        return $extra + [
            'sender_name' => 'Budi', 'sender_bank' => 'BCA', 'amount' => 20000, 'transferred_at' => now()->toDateString(),
            'proof' => UploadedFile::fake()->image('bukti.png', 200, 200)->size(100),
        ];
    }

    // ------------------------------------------------------------ IP klien / proxy

    public function test_forwarded_for_from_an_untrusted_peer_is_ignored(): void
    {
        Route::get('/__ip', fn (Request $r) => $r->ip());

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->get('/__ip', ['X-Forwarded-For' => '1.2.3.4'])
            ->assertSee('203.0.113.9');
    }

    public function test_tunnel_peer_on_loopback_yields_the_real_client_not_a_spoofed_entry(): void
    {
        Route::get('/__ip', fn (Request $r) => $r->ip());

        // cloudflared -> nginx: REMOTE_ADDR loopback. Klien menyisipkan 6.6.6.6; Cloudflare menambahkan IP aslinya di kanan.
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get('/__ip', ['X-Forwarded-For' => '6.6.6.6, 198.51.100.7'])
            ->assertSee('198.51.100.7')
            ->assertDontSee('6.6.6.6');
    }

    public function test_per_ip_identity_is_not_enforced_for_proxy_addresses_and_wildcard_is_never_trusted(): void
    {
        $this->assertNull(ClientIp::hashFor('127.0.0.1'));
        $this->assertNull(ClientIp::hashFor('172.64.1.1'));          // edge Cloudflare
        $this->assertNotNull(ClientIp::hashFor('198.51.100.7'));
        $this->assertNotContains('*', (array) config('trustedproxies.resolved'));
    }

    // ------------------------------------------------------------ manipulasi status & harga

    public function test_customer_cannot_inject_paid_status_or_price_through_checkout(): void
    {
        $res = $this->checkout([
            'payment_status' => 'paid', 'status' => 'success', 'sell_price' => 1, 'payment_amount' => 1,
            'cost_price' => 1, 'paid_at' => now()->toDateTimeString(), 'trx_id' => 'HACK',
        ])->assertStatus(201);

        $t = VipTransaction::where('reference', $res->json('data.reference'))->firstOrFail();

        $this->assertSame(VipTransaction::PAY_UNPAID, $t->payment_status);
        $this->assertNotSame('success', $t->status);
        $this->assertSame((int) $this->service->fresh()->sell_price, (int) $t->sell_price);
        $this->assertGreaterThan((int) $this->service->price_basic, (int) $t->sell_price);
        $this->assertNull($t->trx_id);
        $this->assertNull($t->paid_at);
    }

    public function test_tampered_expected_price_creates_no_order(): void
    {
        $this->checkout(['expected_price' => 100])->assertStatus(422);

        $this->assertSame(0, VipTransaction::count());
    }

    public function test_confirm_upload_moves_to_awaiting_verification_never_paid_even_with_forged_fields(): void
    {
        $t = $this->order();

        $this->post("/pembayaran/{$t->reference}/konfirmasi", $this->confirmPayload([
            'payment_status' => 'paid', 'status' => 'success', 'paid_at' => now()->toDateTimeString(),
        ]))->assertRedirect();

        $t->refresh();
        $this->assertSame(VipTransaction::PAY_AWAITING_VERIFICATION, $t->payment_status);
        $this->assertNull($t->paid_at);
        $this->assertNull($t->trx_id);
        Http::assertNothingSent();
    }

    public function test_guest_and_customer_cannot_approve_reject_or_retry_payments(): void
    {
        $t = $this->order();
        $this->post("/pembayaran/{$t->reference}/konfirmasi", $this->confirmPayload());

        $customer = Customer::create(['name' => 'C', 'username' => 'cust_sec', 'email' => 'c@gmail.com', 'phone' => '6281374928156', 'password' => Hash::make('SecretPass123!'), 'is_active' => true]);

        foreach (['verify-payment', 'reject-payment', 'retry'] as $action) {
            $url = "/admin/transactions/{$t->id}/{$action}";

            $this->postJson($url)->assertStatus(401);
            $this->actingAs($customer, 'customer')->postJson($url)->assertStatus(401);
        }

        $this->assertSame(VipTransaction::PAY_AWAITING_VERIFICATION, $t->fresh()->payment_status);
    }

    public function test_admin_without_transaction_permission_cannot_approve_payment(): void
    {
        $t = $this->order();
        $this->post("/pembayaran/{$t->reference}/konfirmasi", $this->confirmPayload());
        $role  = Role::create(['name' => 'Staf Tanpa Izin']);
        $admin = User::create(['role_id' => $role->id, 'name' => 'Staf', 'email' => 'staf@favordigital.id', 'password' => Hash::make('AdminPass123!')]);

        $this->actingAs($admin, 'web')->postJson("/admin/transactions/{$t->id}/verify-payment")->assertStatus(302)->assertStatus(302);

        $this->assertSame(VipTransaction::PAY_AWAITING_VERIFICATION, $t->fresh()->payment_status);
    }

    // ------------------------------------------------------------ bukti transfer

    public function test_proof_upload_rejects_non_images_scripts_and_svg(): void
    {
        $t = $this->order();
        $bad = [
            UploadedFile::fake()->createWithContent('shell.png', '<?php system($_GET["c"]); ?>'),
            UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf'),
            UploadedFile::fake()->create('bukti.php', 10, 'image/png'),
            UploadedFile::fake()->image('besar.png')->size(5000),
        ];

        foreach ($bad as $file) {
            $this->post("/pembayaran/{$t->reference}/konfirmasi", $this->confirmPayload(['proof' => $file]))->assertSessionHasErrors('proof');
        }

        $this->assertEmpty(Storage::disk('payment_proofs')->allFiles());
        $this->assertSame(VipTransaction::PAY_UNPAID, $t->fresh()->payment_status);
    }

    public function test_valid_proof_is_stored_privately_with_a_random_name_and_not_shown_publicly(): void
    {
        $t = $this->order();

        $this->post("/pembayaran/{$t->reference}/konfirmasi", $this->confirmPayload([
            'proof' => UploadedFile::fake()->image('../../etc/passwd rekening-saya.png', 200, 200),
        ]))->assertRedirect();

        $path = (string) $t->fresh()->payment_proof_path;
        $this->assertStringStartsWith('payment-proofs/', $path);
        $this->assertStringNotContainsString('passwd', $path);
        $this->assertStringNotContainsString('..', $path);
        Storage::disk('payment_proofs')->assertExists($path);
        Storage::disk('public')->assertMissing($path);

        $this->get("/pembayaran/{$t->reference}")->assertOk()->assertDontSee($path, false)->assertDontSee('payment-proofs', false);
        $this->getJson("/pembayaran/{$t->reference}/status")->assertOk()->assertDontSee('payment-proofs', false);
    }

    public function test_proof_cannot_be_submitted_for_a_settled_order(): void
    {
        $t = $this->order();
        $t->forceFill(['payment_status' => VipTransaction::PAY_PAID, 'paid_at' => now()])->save();

        $this->post("/pembayaran/{$t->reference}/konfirmasi", $this->confirmPayload())->assertSessionHasErrors('proof');

        $this->assertEmpty(Storage::disk('payment_proofs')->allFiles());
    }

    // ------------------------------------------------------------ IDOR / rate limit / info leak

    public function test_other_customers_orders_do_not_appear_in_a_customers_dashboard_and_unknown_reference_is_404(): void
    {
        $t = $this->order();
        $other = Customer::create(['name' => 'Lain', 'username' => 'lain_sec', 'email' => 'lain@gmail.com', 'phone' => '6281374928157', 'password' => Hash::make('SecretPass123!'), 'is_active' => true]);

        $this->actingAs($other, 'customer')->get('/dashboard/history')->assertOk()->assertDontSee($t->reference);
        $this->get('/pembayaran/ALG-TIDAK-ADA-123')->assertNotFound();
        $this->getJson('/pembayaran/ALG-TIDAK-ADA-123/status')->assertNotFound();
    }

    public function test_order_access_link_requires_a_valid_signature(): void
    {
        $t = $this->order();

        $this->get("/pesanan/{$t->reference}/akses")->assertStatus(403);
        $this->get("/pesanan/{$t->reference}/akses?signature=palsu")->assertStatus(403);
    }

    public function test_voucher_check_and_proof_upload_are_rate_limited(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->postJson('/voucher/check', [])->assertStatus(422);
        }
        $this->postJson('/voucher/check', [])->assertStatus(429);

        $t = $this->order();
        for ($i = 0; $i < 10; $i++) {
            $this->post("/pembayaran/{$t->reference}/konfirmasi", [])->assertSessionHasErrors();
        }
        $this->post("/pembayaran/{$t->reference}/konfirmasi", [])->assertStatus(429);
    }

    public function test_admin_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/admin/login', ['email' => 'x@favordigital.id', 'password' => 'salah'])->assertStatus(302);
        }
        $this->post('/admin/login', ['email' => 'x@favordigital.id', 'password' => 'salah'])->assertStatus(429);
    }

    public function test_error_pages_do_not_leak_internals_when_debug_is_off(): void
    {
        config(['app.debug' => false]);

        $this->getJson('/pembayaran/ALG-TIDAK-ADA-123')->assertNotFound()->assertDontSee('App\\Models', false)->assertDontSee('vendor', false);
    }
}
