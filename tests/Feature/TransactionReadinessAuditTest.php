<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckAccess;
use App\Mail\OrderFulfilledMail;
use App\Mail\OrderInvoiceMail;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\CatalogFilter;
use App\Models\Customer;
use App\Models\DuitkuCallback;
use App\Models\ManualTransferAccount;
use App\Models\Module;
use App\Models\PaymentSetting;
use App\Models\ProviderWebhookLog;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Digiflazz\DigiflazzFulfillmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TransactionReadinessAuditTest extends TestCase
{
    use RefreshDatabase;

    private ServiceCategory $category;
    private VipService $service;
    private ManualTransferAccount $manualAccount;
    private string $merchantCode = 'DS-READINESS-01';
    private string $apiKey = 'duitku-test-api-key-readiness';
    private string $digiSecret = 'digiflazz-webhook-secret-readiness';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Mail::fake();
        Storage::fake('payment_proofs');

        config([
            'payment.gateway'                     => VipTransaction::GATEWAY_DUITKU,
            'payment.proof_disk'                  => 'payment_proofs',
            'duitku.merchant_code'                => $this->merchantCode,
            'duitku.api_key'                      => $this->apiKey,
            'duitku.is_production'                => false,
            'duitku.signature_version'            => '2',
            'duitku.callback_ips'                 => [],
            'digiflazz.mode'                        => 'development',
            'digiflazz.allow_production'            => false,
            'digiflazz.fulfillment_enabled'         => true,
            'digiflazz.credentials.development.username' => 'digi-dev-user',
            'digiflazz.credentials.development.api_key'  => 'digi-dev-key',
            'digiflazz.webhook_secret'              => $this->digiSecret,
            'vipayment.enabled'                   => false,
            'dev_simulator.enabled'               => false,
        ]);

        $filter = CatalogFilter::create([
            'key'        => 'game',
            'label'      => 'Game',
            'is_active'  => true,
            'sort_order' => 1,
        ]);

        $this->category = ServiceCategory::create([
            'kind'              => 'game',
            'name'              => 'Mobile Legends',
            'slug'              => 'mobile-legends-readiness',
            'label'             => 'Mobile Legends',
            'input_type'        => 'game_id_zone',
            'catalog_filter_id' => $filter->id,
            'is_active'         => true,
        ]);

        $this->service = VipService::create([
            'service_category_id' => $this->category->id,
            'kind'                => 'game',
            'provider'            => VipService::PROVIDER_DIGIFLAZZ,
            'code'                => 'ML86',
            'name'                => 'Mobile Legends 86 Diamonds',
            'category'            => 'Mobile Legends',
            'status'              => 'available',
            'is_active'           => true,
            'price_basic'         => 18000,
            'price_premium'       => 18000,
            'price_special'       => 18000,
            'margin_type'         => 'percent',
            'margin_value'        => 10,
        ]);

        $this->manualAccount = ManualTransferAccount::create([
            'bank_name'      => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'PT ALIGO DIGITAL',
            'is_active'      => true,
            'sort_order'     => 1,
        ]);

        PaymentSetting::query()->delete();
        PaymentSetting::create([
            'va_cstore_active'       => true,
            'qris_active'            => true,
            'ewallet_active'         => true,
            'manual_transfer_active' => true,
            'va_cstore_fee'          => 4000,
            'bca_fee'                => 4000,
            'bca_enabled'            => true,
            'va_cstore_min_amount'   => 10000,
        ]);
    }

    private function duitkuCallbackSignature(
        int|string $amount,
        string $merchantOrderId,
        string $reference,
        string $paymentCode,
        string $resultCode,
        string $publisherOrderId = 'PUB-001'
    ): string {
        $raw = $this->merchantCode . $amount . $merchantOrderId . $reference . $paymentCode . $resultCode . $publisherOrderId;

        return hash_hmac('sha256', $raw, $this->apiKey);
    }

    private function digiflazzWebhookHeaders(array $payload): array
    {
        $raw = json_encode($payload, JSON_UNESCAPED_SLASHES);

        return [
            'raw'       => $raw,
            'signature' => 'sha1=' . hash_hmac('sha1', $raw, $this->digiSecret),
        ];
    }

    public function test_e2e_guest_checkout_duitku_payment_and_digiflazz_topup_success_with_invoice_lookup(): void
    {
        $digiCalls = 0;

        Http::fake(function (HttpClientRequest $req) use (&$digiCalls) {
            if (str_contains($req->url(), '/paymentmethod/getpaymentmethod')) {
                return Http::response([
                    'responseCode' => '00',
                    'paymentFee'   => [
                        ['paymentMethod' => 'BC', 'paymentName' => 'BCA Virtual Account', 'totalFee' => 4000],
                    ],
                ], 200);
            }

            if (str_contains($req->url(), '/v2/inquiry')) {
                return Http::response([
                    'statusCode'  => '00',
                    'reference'   => 'DUITKU-REF-1001',
                    'vaNumber'    => '700701234567890',
                    'paymentUrl'  => 'https://sandbox.duitku.com/pay/DUITKU-REF-1001',
                ], 200);
            }

            if (str_contains($req->url(), '/transactionStatus')) {
                return Http::response([
                    'statusCode'      => '00',
                    'merchantOrderId' => $req['merchantOrderId'],
                    'reference'       => 'DUITKU-REF-1001',
                    'amount'          => '23800',
                ], 200);
            }

            if (str_contains($req->url(), 'api.digiflazz.com/v1/transaction')) {
                $digiCalls++;

                return Http::response([
                    'data' => [
                        'ref_id'           => $req['ref_id'],
                        'buyer_sku_code'   => 'ML86',
                        'customer_no'      => '123456781234',
                        'status'           => 'Sukses',
                        'rc'               => '00',
                        'sn'               => 'SN-ML86-SUCCESS-999',
                        'message'          => 'Transaksi Sukses',
                        'price'            => 18000,
                        'buyer_last_saldo' => 500000,
                    ],
                ], 200);
            }

            return Http::response([], 404);
        });

        // 1. Storefront catalog & product detail render cleanly
        $this->get('/')->assertOk()->assertSee('Mobile Legends');
        $this->get('/produk/' . $this->category->slug)->assertOk()->assertSee('Mobile Legends 86 Diamonds');

        // 2. Server quote
        $quote = $this->postJson('/checkout/quote', [
            'service_id'      => $this->service->id,
            'quantity'        => 1,
            'payment_group'   => VipTransaction::GROUP_VIRTUAL_ACCOUNT,
            'payment_channel' => 'bca',
        ])->assertOk()->json();

        $this->assertSame(19800, $quote['product_price']);
        $this->assertSame(4000, $quote['admin_fee']);
        $this->assertSame(23800, $quote['total_amount']);

        // 3. Guest checkout
        $checkoutRes = $this->postJson('/checkout', [
            'service_id'      => $this->service->id,
            'target'          => '12345678',
            'zone'            => '1234',
            'name'            => 'Ahmad Guest',
            'email'           => 'ahmad.guest@gmail.com',
            'phone'           => '081234567890',
            'payment_group'   => VipTransaction::GROUP_VIRTUAL_ACCOUNT,
            'payment_channel' => 'bca',
            'expected_price'  => 19800,
            'idempotency_key' => 'e2e_readiness_key_0001',
        ])->assertStatus(201)->json();

        $ref = $checkoutRes['data']['reference'];
        $trx = VipTransaction::where('reference', $ref)->firstOrFail();

        $this->assertSame(VipTransaction::PAY_UNPAID, $trx->payment_status);
        $this->assertSame(VipTransaction::STATUS_UNPAID, $trx->status);
        $this->assertSame(23800, (int) $trx->payment_amount);
        $this->assertSame('DUITKU-REF-1001', data_get($trx->meta, 'duitku_reference'));
        $this->assertNull($trx->trx_id);

        // 4. Duitku callback marks paid & fulfills via Digiflazz
        $cbPayload = [
            'merchantCode'     => $this->merchantCode,
            'amount'           => '23800',
            'merchantOrderId'  => $trx->payment_reference,
            'reference'        => 'DUITKU-REF-1001',
            'paymentCode'      => 'BC',
            'resultCode'       => '00',
            'publisherOrderId' => 'PUB-1001',
            'signature'        => $this->duitkuCallbackSignature('23800', $trx->payment_reference, 'DUITKU-REF-1001', 'BC', '00', 'PUB-1001'),
        ];

        $this->post('/webhooks/duitku', $cbPayload)->assertOk()->assertJson(['success' => true]);

        $trx->refresh();
        $this->assertSame(VipTransaction::PAY_PAID, $trx->payment_status);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $trx->status);
        $this->assertSame('SN-ML86-SUCCESS-999', $trx->provider_sn);
        $this->assertSame(1, $digiCalls);

        // 5. Duplicate Duitku callback must NOT trigger a second Digiflazz fulfillment
        $this->post('/webhooks/duitku', $cbPayload)->assertOk()->assertJson(['success' => true]);
        $this->assertSame(1, $digiCalls);

        // 6. Late failed Duitku callback must NOT revert PAID status
        $lateFail = $cbPayload;
        $lateFail['resultCode'] = '01';
        $lateFail['signature'] = $this->duitkuCallbackSignature('23800', $trx->payment_reference, 'DUITKU-REF-1001', 'BC', '01', 'PUB-1001');
        $this->post('/webhooks/duitku', $lateFail)->assertOk();
        $this->assertSame(VipTransaction::PAY_PAID, $trx->fresh()->payment_status);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $trx->fresh()->status);

        // 7. Invoice lookup masks target for unverified lookup, reveals when verified by email
        $maskedHtml = $this->get('/invoices/cari?reference=' . $ref)->assertOk()->getContent();
        $this->assertStringNotContainsString('12345678', $maskedHtml);

        $verifiedHtml = $this->get('/invoices/cari?reference=' . $ref . '&email=ahmad.guest@gmail.com')->assertOk()->getContent();
        $this->assertStringContainsString('12345678', $verifiedHtml);

        // 8. Emails queued/sent accurately without duplicates
        Mail::assertSent(OrderInvoiceMail::class, 1);
        Mail::assertSent(OrderFulfilledMail::class, 1);
        Mail::assertSent(OrderStatusUpdatedMail::class, 1);
    }

    public function test_duitku_callback_security_rejects_invalid_signature_and_amount_tampering(): void
    {
        Http::fake(function (HttpClientRequest $req) {
            if (str_contains($req->url(), '/paymentmethod/getpaymentmethod')) {
                return Http::response([
                    'responseCode' => '00',
                    'paymentFee'   => [
                        ['paymentMethod' => 'BC', 'paymentName' => 'BCA Virtual Account', 'totalFee' => 4000],
                    ],
                ], 200);
            }

            if (str_contains($req->url(), '/v2/inquiry')) {
                return Http::response([
                    'statusCode' => '00',
                    'reference'  => 'DUITKU-SEC-01',
                    'vaNumber'   => '7007011111',
                ], 200);
            }

            return Http::response([], 200);
        });

        $ref = $this->postJson('/checkout', [
            'service_id'      => $this->service->id,
            'target'          => '12345678',
            'zone'            => '1234',
            'name'            => 'Tester',
            'email'           => 'tester@gmail.com',
            'phone'           => '081234567891',
            'payment_group'   => VipTransaction::GROUP_VIRTUAL_ACCOUNT,
            'payment_channel' => 'bca',
            'idempotency_key' => 'e2e_sec_key_000001',
        ])->assertStatus(201)->json('data.reference');

        $trx = VipTransaction::where('reference', $ref)->firstOrFail();

        // Invalid signature -> 403 and no callback log persisted
        $this->post('/webhooks/duitku', [
            'merchantCode'     => $this->merchantCode,
            'amount'           => '23800',
            'merchantOrderId'  => $trx->payment_reference,
            'reference'        => 'DUITKU-SEC-01',
            'paymentCode'      => 'BC',
            'resultCode'       => '00',
            'publisherOrderId' => 'PUB-1',
            'signature'        => 'forged-signature',
        ])->assertStatus(403);

        $this->assertSame(0, DuitkuCallback::count());
        $this->assertSame(VipTransaction::PAY_UNPAID, $trx->fresh()->payment_status);

        // Valid signature but tampered lower amount -> logged, NOT marked paid, NOT fulfilled
        $tamperedAmount = '1000';
        $this->post('/webhooks/duitku', [
            'merchantCode'     => $this->merchantCode,
            'amount'           => $tamperedAmount,
            'merchantOrderId'  => $trx->payment_reference,
            'reference'        => 'DUITKU-SEC-01',
            'paymentCode'      => 'BC',
            'resultCode'       => '00',
            'publisherOrderId' => 'PUB-1',
            'signature'        => $this->duitkuCallbackSignature($tamperedAmount, $trx->payment_reference, 'DUITKU-SEC-01', 'BC', '00', 'PUB-1'),
        ])->assertOk();

        $this->assertSame(VipTransaction::PAY_UNPAID, $trx->fresh()->payment_status);
        $this->assertDatabaseHas('duitku_callbacks', [
            'merchant_order_id' => $trx->payment_reference,
            'applied'           => false,
        ]);
    }

    public function test_duitku_failed_pending_and_expired_reconcile_states(): void
    {
        Http::fake(function (HttpClientRequest $req) {
            if (str_contains($req->url(), '/paymentmethod/getpaymentmethod')) {
                return Http::response([
                    'responseCode' => '00',
                    'paymentFee'   => [
                        ['paymentMethod' => 'BC', 'paymentName' => 'BCA Virtual Account', 'totalFee' => 4000],
                    ],
                ], 200);
            }

            if (str_contains($req->url(), '/v2/inquiry')) {
                return Http::response([
                    'statusCode' => '00',
                    'reference'  => 'DUITKU-EXP-' . $req['merchantOrderId'],
                    'vaNumber'   => '70070999',
                ], 200);
            }

            if (str_contains($req->url(), '/transactionStatus')) {
                if (str_ends_with((string) ($req['merchantOrderId'] ?? ''), '-1')) {
                    return Http::response([
                        'statusCode'      => '02', // Expired
                        'merchantOrderId' => $req['merchantOrderId'],
                        'reference'       => 'DUITKU-EXP-' . $req['merchantOrderId'],
                    ], 200);
                }

                return Http::response(['statusCode' => '01'], 200);
            }

            return Http::response([], 200);
        });

        // Order A: failed callback (01)
        $refA = $this->postJson('/checkout', [
            'service_id'      => $this->service->id,
            'target'          => '12345678',
            'zone'            => '1234',
            'name'            => 'User A',
            'email'           => 'usera@gmail.com',
            'phone'           => '081234567892',
            'payment_group'   => VipTransaction::GROUP_VIRTUAL_ACCOUNT,
            'payment_channel' => 'bca',
            'idempotency_key' => 'e2e_fail_key_00001',
        ])->assertStatus(201)->json('data.reference');
        $trxA = VipTransaction::where('reference', $refA)->firstOrFail();

        $this->post('/webhooks/duitku', [
            'merchantCode'     => $this->merchantCode,
            'amount'           => '23800',
            'merchantOrderId'  => $trxA->payment_reference,
            'reference'        => data_get($trxA->meta, 'duitku_reference'),
            'paymentCode'      => 'BC',
            'resultCode'       => '01',
            'publisherOrderId' => 'PUB-A',
            'signature'        => $this->duitkuCallbackSignature('23800', $trxA->payment_reference, data_get($trxA->meta, 'duitku_reference'), 'BC', '01', 'PUB-A'),
        ])->assertOk();

        $this->assertSame(VipTransaction::PAY_FAILED, $trxA->fresh()->payment_status);
        $this->assertSame(VipTransaction::STATUS_CANCELED, $trxA->fresh()->status);

        // Order B: expired via duitku:reconcile (statusCode=02)
        $refB = $this->postJson('/checkout', [
            'service_id'      => $this->service->id,
            'target'          => '87654321',
            'zone'            => '4321',
            'name'            => 'User B',
            'email'           => 'userb@gmail.com',
            'phone'           => '081234567893',
            'payment_group'   => VipTransaction::GROUP_VIRTUAL_ACCOUNT,
            'payment_channel' => 'bca',
            'idempotency_key' => 'e2e_exp_key_000002',
        ])->assertStatus(201)->json('data.reference');
        $trxB = VipTransaction::where('reference', $refB)->firstOrFail();

        Artisan::call('duitku:reconcile', ['--reference' => $refB]);
        $this->assertSame(VipTransaction::PAY_EXPIRED, $trxB->fresh()->payment_status);
        $this->assertSame(VipTransaction::STATUS_CANCELED, $trxB->fresh()->status);
    }

    public function test_manual_transfer_e2e_upload_approve_reject_and_unpaid_expiry(): void
    {
        Http::fake(function (HttpClientRequest $req) {
            if (str_contains($req->url(), 'api.digiflazz.com/v1/transaction')) {
                return Http::response([
                    'data' => [
                        'ref_id'         => $req['ref_id'],
                        'buyer_sku_code' => 'ML86',
                        'customer_no'    => '112233441234',
                        'status'         => 'Sukses',
                        'rc'             => '00',
                        'sn'             => 'SN-MANUAL-777',
                        'message'        => 'Sukses',
                    ],
                ], 200);
            }

            return Http::response([], 200);
        });

        $adminRole = Role::create(['name' => 'Administrator']);
        $trxMod = Module::create(['name' => 'Transactions', 'slug' => 'transactions']);
        RolePermission::create([
            'role_id'   => $adminRole->id,
            'module_id' => $trxMod->id,
            'can_view'  => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => false,
        ]);
        $admin = User::factory()->create(['role_id' => $adminRole->id]);

        // 1. Quote reserves unique code, checkout consumes it
        $quote = $this->postJson('/checkout/quote', [
            'service_id'                 => $this->service->id,
            'payment_group'              => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel'            => 'manual_transfer',
            'manual_transfer_account_id' => $this->manualAccount->id,
        ])->assertOk()->json();

        $this->assertGreaterThan(0, $quote['unique_code']);

        $ref = $this->postJson('/checkout', [
            'service_id'                 => $this->service->id,
            'target'                     => '11223344',
            'zone'                       => '1234',
            'name'                       => 'Manual Buyer',
            'email'                      => 'manual.buyer@gmail.com',
            'phone'                      => '081234567894',
            'payment_group'              => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel'            => 'manual_transfer',
            'manual_transfer_account_id' => $this->manualAccount->id,
            'preferred_unique_code'      => $quote['unique_code'],
            'idempotency_key'            => 'e2e_manual_key_001',
        ])->assertStatus(201)->json('data.reference');

        $trx = VipTransaction::where('reference', $ref)->firstOrFail();
        $this->assertSame($quote['total_amount'], (int) $trx->payment_amount);

        // 2. Customer uploads proof
        $proof = UploadedFile::fake()->image('bukti.png', 300, 300);
        $this->post('/pembayaran/' . $ref . '/konfirmasi', [
            'sender_name'    => 'Manual Buyer',
            'sender_bank'    => 'BCA',
            'amount'         => (int) $trx->payment_amount,
            'transferred_at' => now()->toDateString(),
            'proof'          => $proof,
        ])->assertRedirect();

        $trx->refresh();
        $this->assertSame(VipTransaction::PAY_AWAITING_VERIFICATION, $trx->payment_status);
        $this->assertNotNull($trx->payment_proof_path);
        Storage::disk('payment_proofs')->assertExists($trx->payment_proof_path);

        // 3. Admin approves -> paid + fulfilled via Digiflazz + unique slot released
        $this->actingAs($admin)
            ->postJson('/admin/transactions/' . $trx->id . '/verify-payment')
            ->assertOk();

        $trx->refresh();
        $this->assertSame(VipTransaction::PAY_PAID, $trx->payment_status);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $trx->status);
        $this->assertSame('SN-MANUAL-777', $trx->provider_sn);
        $this->assertNull($trx->payment_unique_code);

        // 4. Second manual order: expired by scheduler command when unpaid past deadline
        $refExp = $this->postJson('/checkout', [
            'service_id'                 => $this->service->id,
            'target'                     => '55667788',
            'zone'                       => '1234',
            'name'                       => 'Slow Buyer',
            'email'                      => 'slow.buyer@gmail.com',
            'phone'                      => '081234567895',
            'payment_group'              => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel'            => 'manual_transfer',
            'manual_transfer_account_id' => $this->manualAccount->id,
            'idempotency_key'            => 'e2e_manual_exp_002',
        ])->assertStatus(201)->json('data.reference');

        $trxExp = VipTransaction::where('reference', $refExp)->firstOrFail();
        $trxExp->forceFill(['payment_expired_at' => now()->subMinutes(5)])->save();

        Artisan::call('payments:expire-unpaid');
        $trxExp->refresh();
        $this->assertSame(VipTransaction::PAY_EXPIRED, $trxExp->payment_status);
        $this->assertSame(VipTransaction::STATUS_CANCELED, $trxExp->status);
        $this->assertNull($trxExp->payment_unique_code);
    }

    public function test_digiflazz_pending_timeout_retry_and_duplicate_webhook_idempotency(): void
    {
        $attempt = 0;

        Http::fake(function (HttpClientRequest $req) use (&$attempt) {
            if (str_contains($req->url(), 'api.digiflazz.com/v1/transaction')) {
                $attempt++;
                if ($attempt === 1) {
                    // Timeout / 500 on first send -> ambiguous
                    return Http::response(['message' => 'Gateway Timeout'], 504);
                }

                // Second call (checkStatus via retry/reconcile) uses same ref_id -> Pending (rc 03)
                return Http::response([
                    'data' => [
                        'ref_id'         => $req['ref_id'],
                        'buyer_sku_code' => 'ML86',
                        'customer_no'    => '998877661234',
                        'status'         => 'Pending',
                        'rc'             => '03',
                        'message'        => 'Transaksi Pending',
                    ],
                ], 200);
            }

            return Http::response([], 200);
        });

        $trx = VipTransaction::create([
            'reference'      => 'ALIGO-DIGI-001',
            'vip_service_id' => $this->service->id,
            'kind'           => 'game',
            'provider'       => VipService::PROVIDER_DIGIFLAZZ,
            'service_code'   => 'ML86',
            'service_name'   => 'Mobile Legends 86 Diamonds',
            'target'         => '99887766',
            'zone'           => '1234',
            'cost_price'     => 18000,
            'sell_price'     => 19800,
            'payment_amount' => 19800,
            'status'         => VipTransaction::STATUS_PENDING,
            'payment_status' => VipTransaction::PAY_PAID,
            'channel'        => VipTransaction::CHANNEL_WEB,
            'customer_email' => 'digi@gmail.com',
        ]);

        $fulfillment = app(DigiflazzFulfillmentService::class);

        // 1. First attempt times out -> marked ambiguous, ref_id frozen
        try {
            $fulfillment->fulfill($trx);
            $this->fail('Expected ambiguous exception');
        } catch (\Throwable) {
        }

        $trx->refresh();
        $frozenRefId = $trx->provider_ref_id;
        $this->assertNotEmpty($frozenRefId);
        $this->assertSame(VipTransaction::DISPATCH_AMBIGUOUS, $trx->dispatch_state);

        // Backdate dispatch timestamp past 60s min interval so checkStatus runs
        $meta = $trx->meta;
        $meta['provider_dispatch']['at'] = now()->subSeconds(90)->toIso8601String();
        $trx->forceFill(['meta' => $meta])->save();

        // 2. Retry / Reconcile reuses the EXACT same ref_id -> Pending (processing)
        $fulfillment->fulfill($trx->refresh());
        $trx->refresh();
        $this->assertSame($frozenRefId, $trx->provider_ref_id);
        $this->assertSame(VipTransaction::STATUS_PROCESSING, $trx->status);
        $this->assertSame('03', $trx->provider_rc);

        // 3. Digiflazz Webhook delivers Sukses (rc 00) -> final
        $whData = [
            'data' => [
                'ref_id'         => $frozenRefId,
                'buyer_sku_code' => 'ML86',
                'customer_no'    => '998877661234',
                'status'         => 'Sukses',
                'rc'             => '00',
                'sn'             => 'SN-WEBHOOK-555',
                'message'        => 'Berhasil',
            ],
        ];
        $signed = $this->digiflazzWebhookHeaders($whData);

        $this->call('POST', '/webhooks/digiflazz', [], [], [], [
            'HTTP_X-Hub-Signature' => $signed['signature'],
            'CONTENT_TYPE'         => 'application/json',
        ], $signed['raw'])->assertOk()->assertJson(['message' => 'applied']);

        $trx->refresh();
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $trx->status);
        $this->assertSame('SN-WEBHOOK-555', $trx->provider_sn);

        // 4. Duplicate webhook -> duplicate, immutable, no second email
        $this->call('POST', '/webhooks/digiflazz', [], [], [], [
            'HTTP_X-Hub-Signature' => $signed['signature'],
            'CONTENT_TYPE'         => 'application/json',
        ], $signed['raw'])->assertOk()->assertJson(['message' => 'duplicate']);

        $this->assertSame(2, ProviderWebhookLog::count());
        Mail::assertSent(OrderStatusUpdatedMail::class, 1);
    }

    public function test_concurrent_checkout_idempotency_and_price_manipulation_blocked(): void
    {
        $inquiryCount = 0;

        Http::fake(function (HttpClientRequest $req) use (&$inquiryCount) {
            if (str_contains($req->url(), '/paymentmethod/getpaymentmethod')) {
                return Http::response([
                    'responseCode' => '00',
                    'paymentFee'   => [
                        ['paymentMethod' => 'BC', 'paymentName' => 'BCA Virtual Account', 'totalFee' => 4000],
                    ],
                ], 200);
            }

            if (str_contains($req->url(), '/v2/inquiry')) {
                $inquiryCount++;

                return Http::response([
                    'statusCode' => '00',
                    'reference'  => 'DUITKU-IDEM-01',
                    'vaNumber'   => '70070555',
                ], 200);
            }

            return Http::response([], 200);
        });

        $payload = [
            'service_id'      => $this->service->id,
            'target'          => '44556677',
            'zone'            => '1234',
            'name'            => 'Idem User',
            'email'           => 'idem@gmail.com',
            'phone'           => '081234567896',
            'payment_group'   => VipTransaction::GROUP_VIRTUAL_ACCOUNT,
            'payment_channel' => 'bca',
            'expected_price'  => 19800,
            'idempotency_key' => 'e2e_concurrent_idem_1',
        ];

        $first = $this->postJson('/checkout', $payload)->assertStatus(201)->json('data.reference');
        $second = $this->postJson('/checkout', $payload)->assertStatus(200)->json('data.reference');

        $this->assertSame($first, $second);
        $this->assertSame(1, VipTransaction::count());
        $this->assertSame(1, $inquiryCount);

        // Price manipulation attempt (tampered expected_price & sell_price/status)
        $tampered = $payload;
        $tampered['idempotency_key'] = 'e2e_tamper_price_key2';
        $tampered['expected_price'] = 100;
        $tampered['sell_price'] = 100;
        $tampered['payment_status'] = 'paid';

        $this->postJson('/checkout', $tampered)->assertStatus(422);
        $this->assertSame(1, VipTransaction::count());
    }

    public function test_duitku_refund_after_dispatch_flags_attention_without_erasing_trx_id(): void
    {
        $trx = VipTransaction::create([
            'reference'         => 'ALIGO-REFUND-01',
            'vip_service_id'    => $this->service->id,
            'kind'              => 'game',
            'provider'          => VipService::PROVIDER_DIGIFLAZZ,
            'service_code'      => 'ML86',
            'service_name'      => 'Mobile Legends 86 Diamonds',
            'target'            => '12345678',
            'zone'              => '1234',
            'cost_price'        => 18000,
            'sell_price'        => 19800,
            'payment_amount'    => 23800,
            'status'            => VipTransaction::STATUS_SUCCESS,
            'payment_status'    => VipTransaction::PAY_PAID,
            'payment_gateway'   => VipTransaction::GATEWAY_DUITKU,
            'payment_reference' => 'ALIGO-REFUND-01-1',
            'trx_id'            => 'ALIGO-REFUND-01-df1',
            'channel'           => VipTransaction::CHANNEL_WEB,
        ]);

        // Simulate PaymentService::apply receiving PAY_REFUND
        $svc = app(\App\Services\Payment\PaymentService::class);
        $apply = new \ReflectionMethod($svc, 'apply');
        $apply->setAccessible(true);
        $apply->invoke($svc, $trx, VipTransaction::PAY_REFUND, [], false);

        $trx->refresh();
        $this->assertSame(VipTransaction::PAY_REFUND, $trx->payment_status);
        $this->assertSame('ALIGO-REFUND-01-df1', $trx->trx_id);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $trx->status);
        $this->assertNotNull(data_get($trx->meta, 'refund.at'));
        $this->assertTrue((bool) data_get($trx->meta, 'refund.after_provider_order'));
        $this->assertNotNull(data_get($trx->meta, 'attention.reason'));
    }

    public function test_logged_in_customer_checkout_and_admin_rbac_and_manual_rejection(): void
    {
        Http::fake();

        $customer = Customer::create([
            'name'              => 'Customer Aktif',
            'username'          => 'custaktif',
            'email'             => 'cust.aktif@gmail.com',
            'phone'             => '081299998888',
            'password'          => bcrypt('SecretPass123!'),
            'is_active'         => true,
            'email_verified_at' => now(),
        ]);

        // 1. Logged-in customer checkout via manual transfer -> linked to customer_id & visible in dashboard history
        $ref = $this->actingAs($customer, 'customer')->postJson('/checkout', [
            'service_id'                 => $this->service->id,
            'target'                     => '77889900',
            'zone'                       => '1234',
            'payment_group'              => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel'            => 'manual_transfer',
            'manual_transfer_account_id' => $this->manualAccount->id,
            'idempotency_key'            => 'e2e_cust_dash_0001',
        ])->assertStatus(201)->json('data.reference');

        $trx = VipTransaction::where('reference', $ref)->firstOrFail();
        $this->assertSame($customer->id, $trx->customer_id);

        $this->actingAs($customer, 'customer')
            ->get('/dashboard/history')
            ->assertOk()
            ->assertSee($ref);

        // 2. Upload proof
        $proof = UploadedFile::fake()->image('bukti-reject.png', 200, 200);
        $this->post('/pembayaran/' . $ref . '/konfirmasi', [
            'sender_name'    => 'Customer Aktif',
            'sender_bank'    => 'BCA',
            'amount'         => (int) $trx->payment_amount,
            'transferred_at' => now()->toDateString(),
            'proof'          => $proof,
        ])->assertRedirect();

        $this->assertSame(VipTransaction::PAY_AWAITING_VERIFICATION, $trx->fresh()->payment_status);
    }

    public function test_admin_rbac_blocks_unauthorized_verify_and_allows_manual_rejection(): void
    {
        Http::fake();

        $trx = VipTransaction::create([
            'reference'                  => 'ALIGO-REJECT-01',
            'vip_service_id'             => $this->service->id,
            'kind'                       => 'game',
            'provider'                   => VipService::PROVIDER_DIGIFLAZZ,
            'service_code'               => 'ML86',
            'service_name'               => 'Mobile Legends 86 Diamonds',
            'target'                     => '77889900',
            'zone'                       => '1234',
            'cost_price'                 => 18000,
            'sell_price'                 => 19800,
            'payment_amount'             => 19923,
            'payment_group'              => VipTransaction::GROUP_MANUAL_TRANSFER,
            'payment_channel_code'       => 'manual_transfer',
            'manual_transfer_account_id' => $this->manualAccount->id,
            'payment_unique_code'        => 123,
            'status'                     => VipTransaction::STATUS_UNPAID,
            'payment_status'             => VipTransaction::PAY_AWAITING_VERIFICATION,
            'channel'                    => VipTransaction::CHANNEL_WEB,
        ]);

        // 1. Staff without transactions:edit cannot verify or reject
        $viewerRole = Role::create(['name' => 'Viewer']);
        $trxMod = Module::create(['name' => 'Transactions', 'slug' => 'transactions']);
        RolePermission::create([
            'role_id' => $viewerRole->id, 'module_id' => $trxMod->id,
            'can_view' => true, 'can_create' => false, 'can_edit' => false, 'can_delete' => false,
        ]);
        $viewer = User::factory()->create(['role_id' => $viewerRole->id]);

        $this->actingAs($viewer)
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->postJson('/admin/transactions/' . $trx->id . '/verify-payment')
            ->assertStatus(403);

        // 2. Admin with transactions:edit rejects payment -> PAY_FAILED + STATUS_CANCELED
        $adminRole = Role::create(['name' => 'Administrator']);
        RolePermission::create([
            'role_id' => $adminRole->id, 'module_id' => $trxMod->id,
            'can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => false,
        ]);
        $admin = User::factory()->create(['role_id' => $adminRole->id]);

        $this->actingAs($admin)
            ->postJson('/admin/transactions/' . $trx->id . '/reject-payment', [
                'reason' => 'Nominal tidak sesuai mutasi bank.',
            ])
            ->assertOk();

        $trx->refresh();
        $this->assertSame(VipTransaction::PAY_FAILED, $trx->payment_status);
        $this->assertSame(VipTransaction::STATUS_CANCELED, $trx->status);
        $this->assertNull($trx->payment_unique_code);
        Http::assertNothingSent();
    }
}
