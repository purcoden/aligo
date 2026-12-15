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
use App\Support\DevSimulator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FinalDevelopmentAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['digiflazz.fulfillment_enabled' => true]);
    }

    private function seedSellableGameService(): array
    {
        $category = ServiceCategory::create([
            'kind'       => 'game',
            'name'       => 'Mobile Legends',
            'slug'       => 'mobile-legends-audit',
            'label'      => 'Mobile Legends Audit',
            'input_type' => 'game_id_zone',
            'is_active'  => true,
        ]);

        $service = VipService::create([
            'service_category_id' => $category->id,
            'kind'                => 'game',
            'provider'            => 'digiflazz',
            'code'                => 'ML-AUDIT-86',
            'name'                => '86 Diamonds',
            'category'            => 'Mobile Legends',
            'status'              => 'available',
            'is_active'           => true,
            'price_basic'         => 18000,
            'price_premium'       => 17500,
            'price_special'       => 17000,
            'margin_type'         => 'fixed',
            'margin_value'        => 2000,
            'sell_price'          => 20000,
        ]);

        $account = ManualTransferAccount::create([
            'bank_name'      => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'PT FAVOR DIGITAL',
            'is_active'      => true,
            'sort_order'     => 1,
        ]);

        PaymentSetting::current()->update([
            'va_cstore_active' => true,
            'qris_active'      => true,
        ]);

        return [$category, $service, $account];
    }

    public function test_checkout_rejects_invalid_inputs_with_422(): void
    {
        $this->postJson('/checkout', [
            'service_id'      => 999999,
            'target'          => '',
            'payment_group'   => 'invalid_group',
            'payment_channel' => '',
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['service_id', 'payment_group', 'payment_channel']);
    }

    public function test_manual_transfer_checkout_creates_order_and_invoice(): void
    {
        Http::fake();
        [, $service, $account] = $this->seedSellableGameService();

        $res = $this->postJson('/checkout', [
            'service_id'                 => $service->id,
            'target'                     => '12345678',
            'zone'                       => '1234',
            'name'                       => 'Budi Santoso',
            'email'                      => 'budi@gmail.com',
            'phone'                      => '081374928154',
            'payment_group'              => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel'            => 'manual_transfer',
            'manual_transfer_account_id' => $account->id,
        ]);

        $res->assertStatus(201);
        $reference = (string) $res->json('data.reference');
        $this->assertNotEmpty($reference);

        $trx = VipTransaction::where('reference', $reference)->first();
        $this->assertNotNull($trx);
        $this->assertSame(VipTransaction::PAY_UNPAID, $trx->payment_status);

        // Payment page & invoice search both resolve the real recorded order
        $this->get("/pembayaran/{$reference}")
            ->assertStatus(200)
            ->assertSee($reference);

        $this->get("/invoices/cari?invoice={$reference}")
            ->assertRedirect(route('storefront.payment.show', $reference));

        Http::assertNothingSent();
    }

    public function test_simulated_tripay_checkout_and_internal_webhook_transitions(): void
    {
        Http::fake();

        config()->set('dev_simulator.enabled', true);
        config()->set('dev_simulator.services.tripay', true);
        config()->set('dev_simulator.services.vipayment', true);
        config()->set('tripay.api_key', '');
        config()->set('tripay.private_key', '');
        config()->set('tripay.merchant_code', '');
        config()->set('vipayment.api_id', '');
        config()->set('vipayment.api_key', '');

        [, $service] = $this->seedSellableGameService();

        // 1. Checkout via simulated Tripay VA (no external HTTP)
        $res = $this->postJson('/checkout', [
            'service_id'      => $service->id,
            'target'          => '87654321',
            'zone'            => '4321',
            'name'            => 'Siti Aminah',
            'email'           => 'siti@gmail.com',
            'phone'           => '081374928155',
            'payment_group'   => 'virtual_account',
            'payment_channel' => 'bri',
        ]);

        $res->assertStatus(201);
        $ref = (string) $res->json('data.reference');
        $trx = VipTransaction::where('reference', $ref)->firstOrFail();
        $tripayRef = (string) ($trx->meta['tripay_reference'] ?? '');
        $this->assertStringStartsWith('DEV-T-', $tripayRef);

        // 2. Webhook rejects invalid signature with 403
        config()->set('tripay.private_key', 'test-webhook-secret');
        $badPayload = json_encode(['reference' => $tripayRef, 'merchant_ref' => $ref, 'status' => 'FAILED']);
        $this->call('POST', '/webhooks/tripay', [], [], [], [
            'CONTENT_TYPE'            => 'application/json',
            'HTTP_X_CALLBACK_EVENT'   => 'payment_status',
            'HTTP_X_CALLBACK_SIGNATURE' => 'invalid-hmac',
        ], $badPayload)->assertStatus(403);

        // 3. Valid HMAC webhook transitions order to EXPIRED
        $expiredPayload = json_encode([
            'reference'    => $tripayRef,
            'merchant_ref' => $trx->payment_reference,
            'status'       => 'EXPIRED',
            'total_amount' => $trx->payment_amount,
        ]);
        $sigExpired = hash_hmac('sha256', $expiredPayload, 'test-webhook-secret');
        $this->call('POST', '/webhooks/tripay', [], [], [], [
            'CONTENT_TYPE'              => 'application/json',
            'HTTP_X_CALLBACK_EVENT'     => 'payment_status',
            'HTTP_X_CALLBACK_SIGNATURE' => $sigExpired,
        ], $expiredPayload)->assertStatus(200)->assertJson(['success' => true]);

        $this->assertSame(VipTransaction::PAY_EXPIRED, $trx->fresh()->payment_status);

        // 4. Valid HMAC webhook transitions a fresh order to FAILED
        $trx2 = VipTransaction::create([
            'reference'            => 'FAV-FAIL-TEST-01',
            'vip_service_id'       => $service->id,
            'kind'                 => 'game',
            'service_code'         => $service->code,
            'service_name'         => $service->name,
            'target'               => '11223344',
            'zone'                 => '1234',
            'quantity'             => 1,
            'cost_price'           => 18000,
            'sell_price'           => 20000,
            'payment_amount'       => 20000,
            'payment_fee'          => 0,
            'payment_gateway'      => VipTransaction::GATEWAY_TRIPAY,
            'payment_reference'    => 'FAV-FAIL-TEST-01-1',
            'payment_group'        => 'virtual_account',
            'payment_channel_code' => 'BRIVA',
            'payment_status'       => VipTransaction::PAY_UNPAID,
            'status'               => VipTransaction::STATUS_UNPAID,
            'meta'                 => ['tripay_reference' => 'DEV-T-FAIL01'],
        ]);

        $failPayload = json_encode([
            'reference'    => 'DEV-T-FAIL01',
            'merchant_ref' => 'FAV-FAIL-TEST-01-1',
            'status'       => 'FAILED',
            'total_amount' => 20000,
        ]);
        $sigFail = hash_hmac('sha256', $failPayload, 'test-webhook-secret');
        $this->call('POST', '/webhooks/tripay', [], [], [], [
            'CONTENT_TYPE'              => 'application/json',
            'HTTP_X_CALLBACK_EVENT'     => 'payment_status',
            'HTTP_X_CALLBACK_SIGNATURE' => $sigFail,
        ], $failPayload)->assertStatus(200)->assertJson(['success' => true]);

        $this->assertSame(VipTransaction::PAY_FAILED, $trx2->fresh()->payment_status);

        // 5. Manual approval -> Digiflazz (development, testing:true) fulfillment. VIPayment tidak lagi dipakai.
        $role = Role::create(['name' => 'Verifier']);
        $admin = User::create([
            'role_id'  => $role->id,
            'name'     => 'Admin Verifier',
            'email'    => 'verifier@favordigital.id',
            'password' => Hash::make('AdminPass123!'),
        ]);

        $trxPaid = VipTransaction::create([
            'reference'            => 'FAV-PAID-TEST-01',
            'vip_service_id'       => $service->id,
            'provider'             => 'digiflazz',
            'kind'                 => 'game',
            'service_code'         => $service->code,
            'service_name'         => $service->name,
            'target'               => '55667788',
            'zone'                 => '1234',
            'quantity'             => 1,
            'cost_price'           => 18000,
            'sell_price'           => 20000,
            'payment_amount'       => 20123,
            'payment_fee'          => 0,
            'payment_gateway'      => 'manual_transfer',
            'payment_reference'    => 'FAV-PAID-TEST-01',
            'payment_group'        => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel_code' => 'manual',
            'payment_status'       => VipTransaction::PAY_AWAITING_VERIFICATION,
            'status'               => VipTransaction::STATUS_UNPAID,
        ]);

        config([
            'digiflazz.mode' => 'development',
            'digiflazz.ca_bundle' => null,
            'digiflazz.credentials.development' => ['username' => 'devuser', 'api_key' => 'devkey'],
        ]);
        Http::swap(new \Illuminate\Http\Client\Factory());   // buang fake lama (stub pertama selalu menang)
        Http::fake(fn ($request) => Http::response(['data' => [
            'ref_id' => $request['ref_id'], 'customer_no' => $request['customer_no'], 'buyer_sku_code' => $request['buyer_sku_code'],
            'message' => 'Transaksi Sukses', 'status' => 'Sukses', 'rc' => '00', 'sn' => 'SN-TEST-001', 'price' => 18000, 'buyer_last_saldo' => 100000,
        ]]));

        // Sebelum admin memverifikasi pembayaran: TIDAK boleh ada top-up ke provider.
        try {
            app(\App\Services\Vipayment\OrderService::class)->fulfill($trxPaid->refresh());
            $this->fail('Pesanan belum diverifikasi tidak boleh dikirim ke provider.');
        } catch (\App\Services\Vipayment\VipaymentDispatchBlockedException) {
            // diharapkan
        }
        Http::assertNothingSent();
        $this->assertNull($trxPaid->refresh()->trx_id);

        app(\App\Services\Payment\PaymentService::class)->approveManualTransfer($trxPaid, $admin);
        app(\App\Services\Vipayment\OrderService::class)->fulfill($trxPaid->refresh());
        $trxPaid->refresh();

        $this->assertSame(VipTransaction::PAY_PAID, $trxPaid->payment_status);
        $this->assertTrue($trxPaid->is_settled);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $trxPaid->status);
        $this->assertSame($trxPaid->provider_ref_id, $trxPaid->trx_id);
        $this->assertSame('SN-TEST-001', $trxPaid->provider_sn);

        // Tepat satu request transaksi, development + testing:true, tanpa request VIPayment.
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/transaction') && $r['testing'] === true);
    }

    public function test_customer_and_admin_authorization_boundaries(): void
    {
        $customer = Customer::create([
            'name'     => 'Pelanggan Uji',
            'username' => 'pelanggan_uji',
            'email'    => 'pelanggan@gmail.com',
            'phone'    => '6281374928156',
            'password' => Hash::make('SecretPass123!'),
            'is_active'=> true,
        ]);

        // Guest blocked from both portals
        $this->get('/dashboard')->assertRedirect('/masuk');
        $this->get('/admin/dashboard')->assertRedirect('/admin/login');

        // Customer accesses customer dashboard, blocked from admin
        $this->actingAs($customer, 'customer')->get('/dashboard')->assertStatus(200);
        $this->actingAs($customer, 'customer')->get('/dashboard/history')->assertStatus(200);
        $this->actingAs($customer, 'customer')->get('/dashboard/report')->assertStatus(200);
        $this->actingAs($customer, 'customer')->get('/dashboard/profile')->assertStatus(200);
        $this->actingAs($customer, 'customer')->get('/admin/dashboard')->assertRedirect('/admin/login');

        // Administrator accesses admin modules
        $role = Role::create(['name' => 'Administrator']);
        $admin = User::create([
            'role_id'  => $role->id,
            'name'     => 'Admin Audit',
            'email'    => 'audit@favordigital.id',
            'password' => Hash::make('AdminPass123!'),
        ]);

        $this->actingAs($admin, 'web')->get('/admin/dashboard')->assertStatus(200);

        // RBAC CheckAccess: role without explicit module permission is denied (redirect to dashboard)
        $this->actingAs($admin, 'web')->get('/admin/banners')->assertRedirect('/admin/dashboard');

        // RBAC CheckAccess: role WITH module permission can access module
        $moduleId = \Illuminate\Support\Facades\DB::table('modules')->insertGetId([
            'name' => 'Banners',
            'slug' => 'banners',
        ]);
        \Illuminate\Support\Facades\DB::table('role_permissions')->insert([
            'role_id'    => $role->id,
            'module_id'  => $moduleId,
            'can_view'   => 1,
            'can_create' => 1,
            'can_edit'   => 1,
            'can_delete' => 1,
        ]);

        $this->actingAs($admin, 'web')->get('/admin/banners')->assertStatus(200);
    }

    public function test_empty_states_and_404_handling(): void
    {
        $this->get('/produk/slug-tidak-ditemukan-xyz')->assertStatus(404);
        $this->get('/informasi')->assertStatus(200);
        $this->get('/leaderboard')->assertStatus(200);
        $this->get('/invoices')->assertStatus(200);
    }

    public function test_dev_simulator_is_strictly_blocked_in_production_environment(): void
    {
        config()->set('dev_simulator.enabled', true);
        config()->set('dev_simulator.services.vipayment', true);
        config()->set('dev_simulator.services.tripay', true);
        config()->set('dev_simulator.services.storage', true);

        $this->app->detectEnvironment(fn () => 'production');

        $this->assertFalse(DevSimulator::isActive('vipayment'));
        $this->assertFalse(DevSimulator::isActive('tripay'));
        $this->assertFalse(DevSimulator::isActive('storage'));
    }
}
