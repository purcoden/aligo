<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckAccess;
use App\Models\Customer;
use App\Models\CustomerEmailVerification;
use App\Models\ManualTransferAccount;
use App\Models\Role;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TransactionAntiManipulationSecurityTest extends TestCase
{
    use RefreshDatabase;

    private VipService $service;

    private ManualTransferAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake();
        Storage::fake('payment_proofs');

        config([
            'digiflazz.mode' => 'development',
            'digiflazz.fulfillment_enabled' => true,
            'digiflazz.allow_production_transactions' => false,
            'digiflazz.webhook_secret' => 'whsec-anti-manipulation-test',
            'vipayment.enabled' => false,
        ]);

        $category = ServiceCategory::create([
            'kind' => 'game',
            'name' => 'Mobile Legends',
            'slug' => 'ml-sec-audit',
            'label' => 'Mobile Legends',
            'input_type' => 'game_id_zone',
            'is_active' => true,
        ]);

        $this->service = VipService::create([
            'service_category_id' => $category->id,
            'kind' => 'game',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => 'ML86-SEC',
            'name' => '86 Diamonds',
            'category' => 'Mobile Legends',
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
            'stock' => 0,
            'price_basic' => 18000,
            'price_premium' => 18000,
            'price_special' => 18000,
            'margin_type' => 'fixed',
            'margin_value' => 2000,
            'sell_price' => 20000,
        ]);

        $this->account = ManualTransferAccount::create([
            'bank_code' => 'bca',
            'bank_name' => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'PT FAVOR',
            'is_active' => true,
            'priority' => 1,
        ]);
    }

    public function test_checkout_ignores_tampered_price_and_status_fields_and_rejects_mismatched_expected_price(): void
    {
        $expectedPrice = (int) $this->service->fresh()->sell_price;

        // Manipulasi expected_price menjadi Rp 1 harus ditolak server.
        $this->postJson('/checkout', [
            'service_id' => $this->service->id,
            'target' => '12345678',
            'zone' => '1234',
            'name' => 'Attacker',
            'email' => 'attacker@gmail.com',
            'phone' => '081374928111',
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel' => 'manual',
            'manual_transfer_account_id' => $this->account->id,
            'expected_price' => 1,
        ])->assertStatus(422);

        $this->assertSame(0, VipTransaction::count());

        // Manipulasi field internal (sell_price, payment_amount, payment_status, status) diabaikan server.
        $res = $this->postJson('/checkout', [
            'service_id' => $this->service->id,
            'target' => '12345678',
            'zone' => '1234',
            'name' => 'Buyer',
            'email' => 'buyer@gmail.com',
            'phone' => '081374928112',
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel' => 'manual',
            'manual_transfer_account_id' => $this->account->id,
            'sell_price' => 1,
            'payment_amount' => 1,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
            'preferred_unique_code' => 123,
        ]);

        $res->assertCreated();
        $trx = VipTransaction::firstOrFail();

        $this->assertSame($expectedPrice, (int) $trx->sell_price);
        $this->assertSame($expectedPrice + 123, (int) $trx->payment_amount);
        $this->assertSame(VipTransaction::PAY_UNPAID, $trx->payment_status);
        $this->assertSame(VipTransaction::STATUS_UNPAID, $trx->status);
        Http::assertNothingSent();
    }

    public function test_uploading_transfer_proof_never_marks_order_paid_or_triggers_fulfillment(): void
    {
        $res = $this->postJson('/checkout', [
            'service_id' => $this->service->id,
            'target' => '12345678',
            'zone' => '1234',
            'name' => 'Buyer Proof',
            'email' => 'proof@gmail.com',
            'phone' => '081374928113',
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel' => 'manual',
            'manual_transfer_account_id' => $this->account->id,
            'preferred_unique_code' => 222,
        ])->assertCreated();

        $trx = VipTransaction::where('reference', $res->json('data.reference'))->firstOrFail();

        $this->post(route('storefront.payment.confirm', $trx->reference), [
            'sender_name' => 'Buyer Proof',
            'sender_bank' => 'BCA',
            'amount' => $trx->payment_amount,
            'transferred_at' => now()->format('Y-m-d'),
            'proof' => UploadedFile::fake()->image('bukti.jpg', 300, 300),
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
        ])->assertRedirect();

        $trx->refresh();
        $this->assertSame(VipTransaction::PAY_AWAITING_VERIFICATION, $trx->payment_status);
        $this->assertSame(VipTransaction::STATUS_UNPAID, $trx->status);
        $this->assertFalse($trx->is_settled);
        Http::assertNothingSent();
    }

    public function test_idempotency_prevents_duplicate_order_and_rejects_key_reuse_with_different_payload(): void
    {
        $key = 'idem_key_security_test_000001';
        $payload = [
            'service_id' => $this->service->id,
            'target' => '12345678',
            'zone' => '1234',
            'name' => 'Idem Buyer',
            'email' => 'idem@gmail.com',
            'phone' => '081374928114',
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel' => 'manual',
            'manual_transfer_account_id' => $this->account->id,
            'idempotency_key' => $key,
        ];

        $first = $this->postJson('/checkout', $payload)->assertCreated();
        $second = $this->postJson('/checkout', $payload)->assertOk();

        $this->assertSame($first->json('data.reference'), $second->json('data.reference'));
        $this->assertSame(1, VipTransaction::count());

        // Pakai ulang idempotency_key yang sama untuk target berbeda -> ditolak 422.
        $tampered = array_merge($payload, ['target' => '99999999']);
        $this->postJson('/checkout', $tampered)->assertStatus(422);
        $this->assertSame(1, VipTransaction::count());
    }

    public function test_customer_and_unauthorized_admin_cannot_approve_payments_via_json(): void
    {
        $trx = VipTransaction::create([
            'reference' => 'FVR-SEC-ADM-1',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'kind' => 'game',
            'vip_service_id' => $this->service->id,
            'service_code' => $this->service->code,
            'service_name' => $this->service->name,
            'target' => '12345678',
            'zone' => '1234',
            'quantity' => 1,
            'cost_price' => 18000,
            'sell_price' => 20000,
            'payment_amount' => 20111,
            'payment_status' => VipTransaction::PAY_AWAITING_VERIFICATION,
            'status' => VipTransaction::STATUS_UNPAID,
        ]);

        // Pelanggan login tidak bisa mengakses endpoint admin.
        $customer = Customer::create([
            'name' => 'Pelanggan Biasa',
            'username' => 'pelangganbiasa',
            'email' => 'pelanggan@gmail.com',
            'phone' => '081374928115',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($customer, 'customer')
            ->postJson(route('transactions.verify-payment', $trx))
            ->assertStatus(401);

        // User admin tanpa izin transactions:edit mendapat 403 Forbidden untuk request JSON.
        $limitedRole = Role::create(['name' => 'Viewer Only']);
        $modId = DB::table('modules')->where('slug', 'transactions')->value('id')
            ?? DB::table('modules')->insertGetId(['name' => 'Transactions', 'slug' => 'transactions']);
        DB::table('role_permissions')->insert([
            'role_id' => $limitedRole->id,
            'module_id' => $modId,
            'can_view' => 1,
            'can_create' => 0,
            'can_edit' => 0,
            'can_delete' => 0,
        ]);

        $limitedAdmin = User::create([
            'role_id' => $limitedRole->id,
            'name' => 'Admin Viewer',
            'email' => 'viewer@favordigital.id',
            'password' => Hash::make('AdminPass123!'),
        ]);

        $this->actingAs($limitedAdmin, 'web')
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->postJson(route('transactions.verify-payment', $trx))
            ->assertStatus(403);

        $this->assertSame(VipTransaction::PAY_AWAITING_VERIFICATION, $trx->fresh()->payment_status);
    }

    public function test_forged_digiflazz_webhook_signature_is_rejected_without_changing_transaction(): void
    {
        $trx = VipTransaction::create([
            'reference' => 'FVR-SEC-WH-1',
            'provider_ref_id' => 'FVR-SEC-WH-1',
            'trx_id' => 'FVR-SEC-WH-1',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'kind' => 'game',
            'vip_service_id' => $this->service->id,
            'service_code' => $this->service->code,
            'service_name' => $this->service->name,
            'target' => '12345678',
            'zone' => '1234',
            'quantity' => 1,
            'cost_price' => 18000,
            'sell_price' => 20000,
            'payment_amount' => 20000,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_PROCESSING,
        ]);

        $raw = json_encode(['data' => ['ref_id' => 'FVR-SEC-WH-1', 'status' => 'Sukses', 'rc' => '00', 'sn' => 'FAKE']]);

        $this->call('POST', '/webhooks/digiflazz', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE' => 'sha1=invalid-forged-signature',
        ], $raw)->assertStatus(401);

        $this->assertSame(VipTransaction::STATUS_PROCESSING, $trx->fresh()->status);
    }

    public function test_voucher_check_endpoint_is_rate_limited(): void
    {
        $payload = [
            'code' => 'NO_SUCH_VOUCHER',
            'service_id' => $this->service->id,
        ];

        for ($i = 0; $i < 20; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
                ->withHeader('X-Forwarded-For', '198.51.100.'.($i + 1))
                ->postJson(route('storefront.voucher-check'), $payload);
        }

        // Spoofing X-Forwarded-For dari IP non-trusted tidak boleh membypass throttle.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->withHeader('X-Forwarded-For', '198.51.100.99')
            ->postJson(route('storefront.voucher-check'), $payload)
            ->assertStatus(429);
    }

    public function test_check_access_middleware_fails_closed_for_null_user_null_role_and_unknown_permission(): void
    {
        $middleware = new CheckAccess;
        $reachedNext = false;
        $next = function () use (&$reachedNext) {
            $reachedNext = true;

            return response('ok');
        };

        // 1. Null user -> fail closed (403 untuk AJAX, tidak mencapai $next).
        $reqGuest = Request::create('/admin/transactions', 'POST');
        $reqGuest->headers->set('X-Requested-With', 'XMLHttpRequest');
        $resGuest = $middleware->handle($reqGuest, $next, 'transactions', 'edit');
        $this->assertSame(403, $resGuest->getStatusCode());
        $this->assertFalse($reachedNext);

        // 2. Permission slug tidak dikenal -> fail closed.
        $role = Role::create(['name' => 'Admin Test']);
        $admin = User::create([
            'role_id' => $role->id,
            'name' => 'Admin Test',
            'email' => 'adm-check@favordigital.id',
            'password' => Hash::make('AdminPass123!'),
        ]);
        $this->actingAs($admin, 'web');

        $reqUnknown = Request::create('/admin/transactions', 'POST');
        $reqUnknown->headers->set('X-Requested-With', 'XMLHttpRequest');
        $resUnknown = $middleware->handle($reqUnknown, $next, 'transactions', 'superadmin');
        $this->assertSame(403, $resUnknown->getStatusCode());
        $this->assertFalse($reachedNext);

        // 3. User tanpa role_id (null) -> fail closed.
        $admin->role_id = null;
        $resNullRole = $middleware->handle($reqUnknown, $next, 'transactions', 'view');
        $this->assertSame(403, $resNullRole->getStatusCode());
        $this->assertFalse($reachedNext);
    }

    public function test_customer_email_verification_blocks_mass_assignment_on_sensitive_fields(): void
    {
        $this->expectException(MassAssignmentException::class);

        $model = new CustomerEmailVerification;
        $model->fill([
            'customer_id' => 999,
            'purpose' => 'register',
            'email' => 'victim@gmail.com',
            'code_hash' => 'forged-hash',
            'attempts' => 0,
            'delivery_status' => 'sent',
            'consumed_at' => now(),
            'invalidated_at' => now(),
        ]);
    }
}
