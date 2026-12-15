<?php

namespace Tests\Feature;

use App\Mail\ManualTransferRejectedMail;
use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;
use App\Models\Role;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * Alur transfer manual dari awal sampai fulfillment, terisolasi: Http palsu (Digiflazz mode
 * development), disk bukti palsu, email palsu, SQLite :memory:. Tidak ada pembayaran atau
 * order sungguhan.
 */
class ManualCheckoutEndToEndTest extends TestCase
{
    use RefreshDatabase;

    private VipService $service;
    private ManualTransferAccount $account;
    private User $admin;
    private int $manualModuleId = 0;

    private function grantManualOrders(): void
    {
        DB::table('role_permissions')->insert(['role_id' => $this->admin->role_id, 'module_id' => $this->manualModuleId, 'can_view' => 1, 'can_create' => 1, 'can_edit' => 0, 'can_delete' => 0]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Storage::fake('payment_proofs');
        Mail::fake();
        config([
            'digiflazz.mode'                    => 'development',
            'digiflazz.fulfillment_enabled'     => true,
            'digiflazz.allow_production_transactions' => false,
            'digiflazz.retry_sleep_ms'          => 0,
            'digiflazz.credentials.development' => ['username' => 'devuser', 'api_key' => 'devkey'],
            'vipayment.enabled'                 => false,
        ]);

        $cat = ServiceCategory::create(['kind' => 'game', 'name' => 'Mobile Legends', 'slug' => 'ml-e2e', 'label' => 'ML', 'input_type' => 'game_id_zone', 'is_active' => true]);
        $this->service = VipService::create([
            'service_category_id' => $cat->id, 'kind' => 'game', 'provider' => 'digiflazz', 'code' => 'ML86', 'name' => '86 Diamonds',
            'category' => 'Mobile Legends', 'status' => 'available', 'is_active' => true,
            'price_basic' => 18000, 'price_premium' => 17500, 'price_special' => 17000,
            'margin_type' => 'fixed', 'margin_value' => 2000, 'sell_price' => 20000,
        ]);
        $this->account = ManualTransferAccount::create(['bank_name' => 'BCA', 'account_number' => '1234567890', 'account_holder' => 'PT FAVOR', 'is_active' => true, 'sort_order' => 1]);
        PaymentSetting::current()->update(['va_cstore_active' => true, 'qris_active' => true]);

        $role  = Role::create(['name' => 'Operator']);
        $modId = DB::table('modules')->insertGetId(['name' => 'Transactions', 'slug' => 'transactions']);
        DB::table('role_permissions')->insert(['role_id' => $role->id, 'module_id' => $modId, 'can_view' => 1, 'can_create' => 1, 'can_edit' => 1, 'can_delete' => 0]);
        // Modul khusus order manual admin dibuat migration; tidak diberikan ke role mana pun secara otomatis.
        $this->manualModuleId = (int) DB::table('modules')->where('slug', 'admin-manual-orders')->value('id');
        $this->admin = User::create(['role_id' => $role->id, 'name' => 'Operator', 'email' => 'op@favordigital.id', 'password' => Hash::make('AdminPass123!')]);
    }

    private function digiflazzOk(): \Closure
    {
        return fn ($r) => Http::response(['data' => [
            'ref_id' => $r['ref_id'], 'customer_no' => $r['customer_no'], 'buyer_sku_code' => $r['buyer_sku_code'],
            'message' => 'Transaksi Sukses', 'status' => 'Sukses', 'rc' => '00', 'sn' => 'SN-E2E', 'price' => 18000, 'buyer_last_saldo' => 50000,
        ]]);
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

    private function order(array $extra = []): VipTransaction
    {
        return VipTransaction::where('reference', $this->checkout($extra)->assertStatus(201)->json('data.reference'))->firstOrFail();
    }

    private function upload(VipTransaction $t, array $extra = [])
    {
        return $this->post("/pembayaran/{$t->reference}/konfirmasi", $extra + [
            'sender_name' => 'Budi', 'sender_bank' => 'BCA', 'amount' => (int) $t->payment_amount, 'transferred_at' => now()->toDateString(),
            'proof' => UploadedFile::fake()->image('bukti.png', 200, 200),
        ]);
    }

    private function approve(VipTransaction $t)
    {
        return $this->actingAs($this->admin, 'web')->postJson("/admin/transactions/{$t->id}/verify-payment");
    }

    // ------------------------------------------------------------ jalur utama

    public function test_full_happy_path_from_checkout_to_fulfillment(): void
    {
        Http::fake(['*' => $this->digiflazzOk()]);

        // Checkout: harga & nominal dihitung server, rekening dari DB, batas bayar terpasang, invoice unik.
        $price = (int) $this->service->sellPriceFor(1);
        $res   = $this->checkout(['expected_price' => $price])->assertStatus(201);
        $t   = VipTransaction::where('reference', $res->json('data.reference'))->firstOrFail();
        $this->assertSame($price, (int) $t->sell_price);
        $this->assertGreaterThan($price, (int) $t->payment_amount);        // + kode unik
        $this->assertSame((int) $res->json('data.total'), (int) $t->payment_amount);
        $this->assertSame($this->account->id, (int) $t->manual_transfer_account_id);
        $this->assertNotNull($t->payment_expired_at);
        $this->assertTrue($t->payment_expired_at->isFuture());
        $this->assertSame('budi@gmail.com', $t->customer_email);
        $this->assertSame(VipTransaction::PAY_UNPAID, $t->payment_status);
        $this->assertNotSame($t->reference, $this->order(['phone' => '081374928155', 'target' => '87654321'])->reference);

        // Instruksi transfer memuat rekening dari database.
        $this->get("/pembayaran/{$t->reference}")->assertOk()->assertSee('1234567890')->assertSee('PT FAVOR');

        // Belum ada permintaan ke provider sebelum admin menyetujui.
        $this->upload($t)->assertRedirect();
        Storage::disk('payment_proofs')->assertExists($t->fresh()->payment_proof_path);
        $this->assertSame(VipTransaction::PAY_AWAITING_VERIFICATION, $t->fresh()->payment_status);
        Http::assertNothingSent();

        // Admin menyetujui -> PAID -> tepat satu order ke provider (ref_id sama untuk ulangan).
        $this->approve($t)->assertOk();
        $t->refresh();
        $this->assertSame(VipTransaction::PAY_PAID, $t->payment_status);
        $this->assertSame($this->admin->id, (int) $t->payment_verified_by);
        $this->assertNotNull($t->trx_id);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $t->status);
        Http::assertSentCount(1);

        // Klik "Setujui" kedua tidak mengirim ulang dan tidak error fatal.
        $this->approve($t)->assertStatus(422);
        Http::assertSentCount(1);

        // Invoice/status mencerminkan database terbaru.
        $this->getJson("/pembayaran/{$t->reference}/status")->assertOk()->assertJsonPath('data.payment_status', VipTransaction::PAY_PAID)->assertJsonPath('data.is_settled', true);
    }

    public function test_customer_can_never_reach_paid_or_fulfillment_without_admin_approval(): void
    {
        Http::fake(['*' => $this->digiflazzOk()]);
        $t = $this->order();
        $this->upload($t, ['amount' => (int) $t->payment_amount]);

        Artisan::call('digiflazz:reconcile');           // reconcile tidak menyentuh pesanan menunggu verifikasi
        Artisan::call('payments:expire-unpaid');

        $this->assertSame(VipTransaction::PAY_AWAITING_VERIFICATION, $t->fresh()->payment_status);
        $this->assertNull($t->fresh()->trx_id);
        Http::assertNothingSent();
    }

    // ------------------------------------------------------------ ditolak / bukti salah / nominal beda

    public function test_rejection_stores_reason_notifies_customer_and_blocks_fulfillment_and_reupload(): void
    {
        Http::fake();
        $t = $this->order();
        $this->upload($t)->assertRedirect();

        $this->actingAs($this->admin, 'web')->postJson("/admin/transactions/{$t->id}/reject-payment", ['reason' => 'Nominal tidak sesuai mutasi'])->assertOk();

        $t->refresh();
        $this->assertSame(VipTransaction::PAY_FAILED, $t->payment_status);
        $this->assertSame(VipTransaction::STATUS_CANCELED, $t->status);
        $this->assertSame('Nominal tidak sesuai mutasi', $t->payment_reject_reason);
        $this->assertNull($t->payment_unique_code);
        Mail::assertSent(ManualTransferRejectedMail::class);

        // Pesanan yang ditolak tidak bisa dihidupkan lagi oleh pelanggan maupun disetujui admin.
        $this->upload($t)->assertSessionHasErrors('proof');
        $this->approve($t)->assertStatus(422);
        Artisan::call('digiflazz:reconcile');
        Http::assertNothingSent();
        $this->assertSame(VipTransaction::PAY_FAILED, $t->fresh()->payment_status);
    }

    public function test_rejection_requires_a_reason(): void
    {
        $t = $this->order();
        $this->upload($t);

        $this->actingAs($this->admin, 'web')->postJson("/admin/transactions/{$t->id}/reject-payment", [])->assertStatus(422);

        $this->assertSame(VipTransaction::PAY_AWAITING_VERIFICATION, $t->fresh()->payment_status);
    }

    public function test_wrong_amount_proof_waits_for_admin_and_shows_the_difference(): void
    {
        Http::fake();
        $t = $this->order();

        $this->upload($t, ['amount' => 1000])->assertRedirect();

        $t->refresh();
        $this->assertSame(VipTransaction::PAY_AWAITING_VERIFICATION, $t->payment_status);   // tidak otomatis lunas / ditolak
        $this->assertNotSame(0, (int) $t->transfer_difference);
        Http::assertNothingSent();
    }

    public function test_admin_cannot_approve_an_order_without_a_submitted_proof(): void
    {
        Http::fake();
        $t = $this->order();

        $this->approve($t)->assertStatus(422);
        $this->assertSame(VipTransaction::PAY_UNPAID, $t->fresh()->payment_status);

        // Lapis kedua di service: pemanggil lain pun tidak bisa melewatinya.
        $this->expectException(RuntimeException::class);

        try {
            app(PaymentService::class)->approveManualTransfer($t->fresh(), $this->admin);
        } finally {
            $this->assertSame(VipTransaction::PAY_UNPAID, $t->fresh()->payment_status);
            Http::assertNothingSent();
        }
    }

    // ------------------------------------------------------------ expired

    public function test_unpaid_order_expires_and_cannot_be_approved_or_fulfilled(): void
    {
        Http::fake();
        $t = $this->order();
        DB::table('vip_transactions')->where('id', $t->id)->update(['payment_expired_at' => now()->subHours(3)]);

        Artisan::call('payments:expire-unpaid');

        $t->refresh();
        $this->assertSame(VipTransaction::PAY_EXPIRED, $t->payment_status);
        $this->assertSame(VipTransaction::STATUS_CANCELED, $t->status);
        $this->assertNull($t->payment_unique_code);

        $this->approve($t)->assertStatus(422);
        Artisan::call('digiflazz:reconcile');
        Http::assertNothingSent();
        $this->getJson("/pembayaran/{$t->reference}/status")->assertOk()->assertJsonPath('data.payment_status', VipTransaction::PAY_EXPIRED);
    }

    public function test_proof_after_the_late_window_is_refused(): void
    {
        $t = $this->order();
        DB::table('vip_transactions')->where('id', $t->id)->update(['payment_expired_at' => now()->subDays(3), 'payment_status' => VipTransaction::PAY_EXPIRED, 'status' => VipTransaction::STATUS_CANCELED]);

        $this->upload($t->fresh())->assertSessionHasErrors('proof');

        $this->assertSame(VipTransaction::PAY_EXPIRED, $t->fresh()->payment_status);
        $this->assertEmpty(Storage::disk('payment_proofs')->allFiles());
    }

    // ------------------------------------------------------------ klik ganda

    public function test_double_click_checkout_with_the_same_key_creates_one_order(): void
    {
        $key = str_repeat('k', 24);

        $a = $this->checkout(['idempotency_key' => $key])->assertStatus(201);
        $b = $this->checkout(['idempotency_key' => $key]);

        $this->assertContains($b->status(), [200, 201]);
        $this->assertSame($a->json('data.reference'), $b->json('data.reference'));
        $this->assertSame(1, VipTransaction::count());
    }

    public function test_double_click_approve_sends_a_single_provider_order(): void
    {
        Http::fake(['*' => $this->digiflazzOk()]);
        $t = $this->order();
        $this->upload($t);

        $this->approve($t);
        $this->approve($t);
        $this->actingAs($this->admin, 'web')->postJson("/admin/transactions/{$t->id}/retry");

        Http::assertSentCount(1);
    }

    // ------------------------------------------------------------ fulfillment gagal

    public function test_failed_fulfillment_keeps_payment_paid_and_recovers_with_the_same_ref_id(): void
    {
        $refs  = [];
        $calls = 0;
        Http::fake(function ($request) use (&$refs, &$calls) {
            $calls++;
            $refs[] = $request['ref_id'];

            if ($calls === 1) {
                throw new ConnectionException('timeout');
            }

            return $this->digiflazzOk()($request);
        });

        $t = $this->order();
        $this->upload($t);
        $this->approve($t)->assertOk();             // pembayaran tetap disetujui walau provider gagal

        $t->refresh();
        $this->assertSame(VipTransaction::PAY_PAID, $t->payment_status);
        $this->assertNull($t->trx_id);
        $this->assertNotSame(VipTransaction::STATUS_SUCCESS, $t->status);

        $this->travel(5)->minutes();
        Artisan::call('digiflazz:reconcile', ['--only' => 'paid']);
        Artisan::call('digiflazz:reconcile', ['--only' => 'paid']);

        $t->refresh();
        $this->assertSame(2, $calls);                // satu gagal + satu pemulihan, tidak lebih
        $this->assertSame($refs[0], $refs[1]);       // ref_id sama => tidak ada order ganda
        $this->assertNotNull($t->trx_id);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $t->status);
    }

    public function test_approval_while_fulfillment_is_locked_marks_paid_but_sends_nothing(): void
    {
        config(['digiflazz.fulfillment_enabled' => false]);
        Http::fake();
        // Checkout menolak produk saat fulfillment terkunci, jadi pesanan dibuat langsung.
        $t = VipTransaction::create([
            'reference' => 'FAV-LOCKED01', 'kind' => 'game', 'provider' => 'digiflazz', 'vip_service_id' => $this->service->id,
            'service_code' => 'ML86', 'service_name' => '86 Diamonds', 'target' => '12345678', 'zone' => '1234', 'quantity' => 1,
            'cost_price' => 18000, 'sell_price' => 20000, 'payment_amount' => 20001, 'channel' => VipTransaction::CHANNEL_WEB,
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER, 'payment_gateway' => 'manual_transfer',
            'payment_status' => VipTransaction::PAY_AWAITING_VERIFICATION, 'status' => VipTransaction::STATUS_UNPAID,
            'payment_expired_at' => now()->addDay(),
        ]);

        $this->approve($t)->assertOk();

        $this->assertSame(VipTransaction::PAY_PAID, $t->fresh()->payment_status);
        $this->assertNull($t->fresh()->trx_id);
        Http::assertNothingSent();
    }

    // ------------------------------------------------------------ jalur order admin (PAY_MANUAL)

    private function adminOrderPayload(array $extra = []): array
    {
        return $extra + ['service_id' => $this->service->id, 'target' => '12345678', 'zone' => '1234', 'customer_name' => 'Walk-in',
            'reason' => 'Kompensasi pesanan gagal FAV-TEST, disetujui pemilik'];
    }

    public function test_admin_manual_order_needs_the_dedicated_permission(): void
    {
        Http::fake();
        $this->assertGreaterThan(0, $this->manualModuleId, 'migration harus membuat modul admin-manual-orders');

        // Punya transactions:create tetapi belum diberi izin khusus -> ditolak.
        $this->actingAs($this->admin, 'web')->postJson('/admin/transactions', $this->adminOrderPayload(), ['X-Requested-With' => 'XMLHttpRequest'])->assertStatus(403);

        $this->assertSame(0, VipTransaction::count());
        Http::assertNothingSent();
    }

    public function test_admin_manual_order_requires_a_reason(): void
    {
        Http::fake();
        $this->grantManualOrders();

        foreach ([null, '', 'singkat'] as $reason) {
            $this->actingAs($this->admin, 'web')->postJson('/admin/transactions', $this->adminOrderPayload(['reason' => $reason]))->assertStatus(422)->assertJsonValidationErrors('reason');
        }

        $this->assertSame(0, VipTransaction::count());
        Http::assertNothingSent();
    }

    public function test_admin_manual_order_is_audited_authorized_and_excluded_from_revenue(): void
    {
        Http::fake(['*' => $this->digiflazzOk()]);
        $this->grantManualOrders();

        $this->actingAs($this->admin, 'web')->postJson('/admin/transactions', $this->adminOrderPayload())->assertOk();

        $t = VipTransaction::firstOrFail();
        $this->assertSame(VipTransaction::PAY_MANUAL, $t->payment_status);
        $this->assertSame(VipTransaction::CHANNEL_ADMIN, $t->channel);
        $this->assertSame($this->admin->id, (int) $t->created_by);
        $this->assertSame('Kompensasi pesanan gagal FAV-TEST, disetujui pemilik', data_get($t->meta, 'admin_manual.reason'));
        $this->assertSame($this->admin->id, (int) data_get($t->meta, 'admin_manual.by'));
        $this->assertNull($t->payment_proof_path);
        Http::assertSentCount(1);                      // alurnya tetap diteruskan setelah diotorisasi

        $log = \App\Models\ActivityLog::where('activity', 'Order Layanan')->latest('id')->firstOrFail();
        $this->assertSame($this->admin->id, (int) $log->user_id);
        $this->assertStringContainsString('MANUAL ADMIN', $log->description);
        $this->assertStringContainsString('Kompensasi pesanan gagal', $log->description);

        // Omzet admin tidak memuat order manual; hitungannya terpisah.
        $html = $this->actingAs($this->admin, 'web')->get('/admin/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString('1 order manual admin', $html);
        $this->assertSame(0, (int) VipTransaction::where('payment_status', VipTransaction::PAY_PAID)->sum('sell_price'));
    }

    public function test_admin_manual_order_does_not_count_as_customer_spending_but_checkout_orders_do(): void
    {
        Http::fake(['*' => $this->digiflazzOk()]);
        $customer = \App\Models\Customer::create(['name' => 'Pel', 'username' => 'pel_e2e', 'email' => 'pel@gmail.com', 'phone' => '6281374928156', 'password' => Hash::make('SecretPass123!'), 'is_active' => true]);
        $base = ['reference' => 'FAV-X', 'kind' => 'game', 'provider' => 'digiflazz', 'service_code' => 'ML86', 'service_name' => '86', 'target' => '1', 'quantity' => 1,
            'cost_price' => 18000, 'sell_price' => 20000, 'customer_id' => $customer->id, 'status' => VipTransaction::STATUS_SUCCESS];
        VipTransaction::create(['reference' => 'FAV-ADM01', 'payment_status' => VipTransaction::PAY_MANUAL, 'channel' => VipTransaction::CHANNEL_ADMIN] + $base);
        VipTransaction::create(['reference' => 'FAV-WEB01', 'payment_status' => VipTransaction::PAY_PAID, 'channel' => VipTransaction::CHANNEL_WEB] + $base);

        $this->assertSame(20000, (int) \App\Support\CustomerOrderSummary::for($customer)['spent']);

        $profile = app(\App\Services\CustomerDirectory::class)->profile($customer->id, null, null);
        $this->assertSame(20000, (int) $profile['paid_total']);
        $this->assertSame(1, (int) $profile['paid_count']);
        $this->actingAs($customer, 'customer')->get('/dashboard/report')->assertOk();
    }

    public function test_admin_manual_order_can_still_be_retried_by_reconcile_after_a_failure(): void
    {
        $this->grantManualOrders();
        $calls = 0;
        Http::fake(function ($r) use (&$calls) {
            $calls++;

            return $calls === 1 ? throw new ConnectionException('timeout') : $this->digiflazzOk()($r);
        });

        $this->actingAs($this->admin, 'web')->postJson('/admin/transactions', $this->adminOrderPayload());
        $t = VipTransaction::firstOrFail();
        $this->assertNull($t->trx_id);

        $this->travel(5)->minutes();
        Artisan::call('digiflazz:reconcile', ['--only' => 'paid']);

        $this->assertNotNull($t->fresh()->trx_id);
        $this->assertSame(2, $calls);
    }

    public function test_guest_and_unprivileged_users_cannot_create_admin_orders(): void
    {
        Http::fake();

        $this->postJson('/admin/transactions', $this->adminOrderPayload())->assertStatus(401);
        $role   = Role::create(['name' => 'Viewer']);
        $viewer = User::create(['role_id' => $role->id, 'name' => 'V', 'email' => 'v@favordigital.id', 'password' => Hash::make('AdminPass123!')]);
        $this->actingAs($viewer, 'web')->postJson('/admin/transactions', $this->adminOrderPayload(), ['X-Requested-With' => 'XMLHttpRequest'])->assertStatus(403);

        $this->assertSame(0, VipTransaction::count());
        Http::assertNothingSent();
    }

    public function test_gateway_channels_are_hidden_and_refused_when_tripay_is_not_configured(): void
    {
        config(['tripay.api_key' => null, 'tripay.private_key' => null, 'tripay.merchant_code' => null, 'dev_simulator.enabled' => false]);
        Cache::flush();
        Http::fake();

        $this->assertTrue(\App\Support\PaymentChannelCatalog::isMethodAvailable(VipTransaction::GROUP_MANUAL_TRANSFER, 'manual_transfer'));

        foreach (config('payment_channels.groups') as $group => $cfg) {
            foreach ((array) ($cfg['methods'] ?? []) as $code => $method) {
                if (!empty($method['tripay'])) {
                    $this->assertFalse(\App\Support\PaymentChannelCatalog::isMethodAvailable($group, $code), "$group/$code harus tersembunyi tanpa Tripay");
                }
            }
        }

        Http::assertNothingSent();
    }

    public function test_product_page_does_not_require_id_check_while_the_check_provider_is_disabled(): void
    {
        // Cek ID hanya ada lewat VIP Reseller (nonaktif). Halaman tidak boleh mewajibkan verifikasi
        // yang endpoint-nya selalu menolak, karena itu memblokir seluruh pemesanan game.
        config(['vipayment.enabled' => false]);

        $this->postJson('/produk/ml-e2e/cek-id', ['target' => '12345678', 'zone' => '1234'])->assertStatus(422);

        $html = $this->get('/produk/ml-e2e')->assertOk()->getContent();

        $this->assertStringNotContainsString('"requireCheck":true', str_replace(' ', '', $html));
        $this->assertStringNotContainsString('cek-id', $html);
    }
}
