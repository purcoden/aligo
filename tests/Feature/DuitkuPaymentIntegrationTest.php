<?php

namespace Tests\Feature;

use App\Models\DuitkuCallback;
use App\Models\PaymentSetting;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Digiflazz\DigiflazzClient;
use App\Services\Digiflazz\DigiflazzException;
use App\Services\Duitku\DuitkuClient;
use App\Services\Duitku\DuitkuException;
use App\Services\Payment\PaymentPendingVerificationException;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DuitkuPaymentIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private const MERCHANT_CODE = 'DS99999';

    private const API_KEY = 'duitku-test-secret-key-do-not-leak';

    private const DF_USER = 'df-test-user';

    private const DF_KEY = 'df-test-dev-key';

    private const DF_WEBHOOK = 'df-webhook-secret';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        config([
            'duitku.merchant_code' => self::MERCHANT_CODE,
            'duitku.api_key' => self::API_KEY,
            'duitku.is_production' => false,
            'duitku.mode' => 'sandbox',
            'duitku.base_url' => 'https://sandbox.duitku.com/webapi/api/merchant',
            'duitku.callback_url' => '',
            'duitku.return_url' => '',
            'duitku.expiry_minutes' => 60,
            'duitku.signature_version' => '2',
            'duitku.callback_ips' => [],
            'tripay.api_key' => '',
            'tripay.private_key' => '',
            'tripay.merchant_code' => '',
            'tripay.simulate' => false,
            'digiflazz.mode' => 'development',
            'digiflazz.credentials.development.username' => self::DF_USER,
            'digiflazz.credentials.development.api_key' => self::DF_KEY,
            'digiflazz.webhook_secret' => self::DF_WEBHOOK,
            'digiflazz.fulfillment_enabled' => true,
            'digiflazz.allow_production' => false,
            'digiflazz.base_url' => 'https://api.digiflazz.com/v1',
        ]);

        PaymentSetting::query()->delete();
        PaymentSetting::create([
            'va_cstore_active' => true,
            'va_cstore_min_amount' => 10000,
            'va_cstore_fee' => 4000,
            'bca_fee' => 4000,
            'bca_enabled' => true,
            'qris_active' => true,
            'qris_min_amount' => 1000,
            'ewallet_active' => true,
            'ewallet_min_amount' => 10000,
        ]);
    }

    private function seedProduct(int $sellPrice = 20000, int $costPrice = 18000): VipService
    {
        $category = ServiceCategory::create([
            'name' => 'Mobile Legends',
            'label' => 'Mobile Legends',
            'slug' => 'mobile-legends-test-'.uniqid(),
            'kind' => VipService::KIND_GAME,
            'input_type' => 'game_id_server',
            'is_active' => true,
        ]);

        return VipService::create([
            'service_category_id' => $category->id,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'kind' => VipService::KIND_GAME,
            'code' => 'ML86',
            'provider_sku' => 'ML86',
            'name' => '86 Diamonds',
            'category' => 'Mobile Legends',
            'price_basic' => $costPrice,
            'price_premium' => $costPrice,
            'price_special' => $costPrice,
            'margin_type' => 'flat',
            'margin_value' => max(0, $sellPrice - $costPrice),
            'sell_price' => $sellPrice,
            'status' => 'available',
            'is_active' => true,
        ]);
    }

    private function createDuitkuOrder(VipService $service, int $totalAmount = 24000, string $merchantOrderId = 'ALG-TEST-001-1'): VipTransaction
    {
        return VipTransaction::create([
            'reference' => 'ALG-TEST-001',
            'kind' => VipService::KIND_GAME,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'vip_service_id' => $service->id,
            'service_code' => $service->code,
            'service_name' => $service->name,
            'target' => '12345678',
            'zone' => '1234',
            'cost_price' => $service->price_basic,
            'sell_price' => $service->sell_price,
            'status' => VipTransaction::STATUS_UNPAID,
            'payment_status' => VipTransaction::PAY_UNPAID,
            'payment_gateway' => VipTransaction::GATEWAY_DUITKU,
            'payment_group' => VipTransaction::GROUP_VIRTUAL_ACCOUNT,
            'payment_channel_code' => 'bca',
            'payment_method' => 'BC',
            'payment_reference' => $merchantOrderId,
            'payment_attempt' => 1,
            'payment_fee' => $totalAmount - (int) $service->sell_price,
            'payment_amount' => $totalAmount,
            'payment_expired_at' => Carbon::now()->addMinutes(60),
            'channel' => VipTransaction::CHANNEL_WEB,
            'customer_name' => 'Budi Test',
            'customer_email' => 'budi@example.com',
            'customer_phone' => '081234567890',
            'meta' => [
                'duitku_reference' => 'DSREF0001',
                'va_number' => '80081234567890',
                'checkout_url' => 'https://sandbox.duitku.com/topup/DSREF0001',
            ],
        ]);
    }

    private function callbackSignature(
        string $merchantOrderId,
        int|string $amount,
        string $reference = 'DSREF0001',
        string $paymentCode = 'BC',
        string $resultCode = '00',
        string $publisherOrderId = 'PUB0001',
        string $merchantCode = self::MERCHANT_CODE,
        string $apiKey = self::API_KEY,
        string $version = '2'
    ): string {
        $stringToSign = $version === '1'
            ? $merchantCode.$amount.$merchantOrderId
            : $merchantCode.$amount.$merchantOrderId.$reference.$paymentCode.$resultCode.$publisherOrderId;

        return hash_hmac('sha256', $stringToSign, $apiKey);
    }

    public function test_duitku_client_signatures_and_secret_redaction(): void
    {
        Http::fake([
            'https://sandbox.duitku.com/webapi/api/merchant/paymentmethod/getpaymentmethod' => function (HttpClientRequest $req) {
                $body = $req->data();
                $expected = hash_hmac('sha256', self::MERCHANT_CODE.$body['amount'].$body['datetime'], self::API_KEY);
                $this->assertSame($expected, $body['signature']);

                return Http::response([
                    'responseCode' => '00',
                    'responseMessage' => 'SUCCESS',
                    'paymentFee' => [
                        ['paymentMethod' => 'BC', 'paymentName' => 'BCA VA', 'paymentImage' => 'https://example.com/bc.png', 'totalFee' => '4000'],
                        ['paymentMethod' => 'SP', 'paymentName' => 'QRIS', 'paymentImage' => 'https://example.com/sp.png', 'totalFee' => '0'],
                    ],
                ], 200);
            },
            'https://sandbox.duitku.com/webapi/api/merchant/v2/inquiry' => function (HttpClientRequest $req) {
                $body = $req->data();
                $this->assertSame('2', $body['signatureVersion']);
                $expected = hash_hmac('sha256', self::MERCHANT_CODE.$body['merchantOrderId'].$body['paymentAmount'].$body['email'].$body['paymentMethod'], self::API_KEY);
                $this->assertSame($expected, $body['signature']);

                return Http::response([
                    'merchantCode' => self::MERCHANT_CODE,
                    'reference' => 'DS-REF-123',
                    'paymentUrl' => 'https://sandbox.duitku.com/topup/DS-REF-123',
                    'vaNumber' => '70011223344',
                    'amount' => (string) $body['paymentAmount'],
                    'statusCode' => '00',
                    'statusMessage' => 'SUCCESS',
                ], 200);
            },
            'https://sandbox.duitku.com/webapi/api/merchant/transactionStatus' => function (HttpClientRequest $req) {
                $body = $req->data();
                $expected = hash_hmac('sha256', self::MERCHANT_CODE.$body['merchantOrderId'], self::API_KEY);
                $this->assertSame($expected, $body['signature']);

                return Http::response([
                    'merchantOrderId' => $body['merchantOrderId'],
                    'reference' => 'DS-REF-123',
                    'amount' => '24000',
                    'fee' => '4000',
                    'statusCode' => '00',
                    'statusMessage' => 'SUCCESS',
                ], 200);
            },
        ]);

        $client = app(DuitkuClient::class);
        $methods = $client->getPaymentMethods(20000);
        $this->assertCount(2, $methods);
        $this->assertSame('BC', $methods[0]['paymentMethod']);

        $created = $client->createTransaction([
            'merchantOrderId' => 'ORD-100-1',
            'paymentAmount' => 24000,
            'paymentMethod' => 'BC',
            'email' => 'budi@example.com',
            'productDetails' => '86 Diamonds',
            'callbackUrl' => 'http://localhost:8000/webhooks/duitku',
            'returnUrl' => 'http://localhost:8000/pembayaran/ORD-100',
        ]);
        $this->assertSame('DS-REF-123', $created['reference']);

        $status = $client->transactionStatus('ORD-100-1');
        $this->assertSame('00', $status['statusCode']);

        // Signature callback verification (V2 HMAC-SHA256)
        $validSig = $this->callbackSignature('ORD-100-1', 24000, 'DS-REF-123', 'BC', '00', 'PUB-100');
        $this->assertTrue($client->verifyCallbackSignature(self::MERCHANT_CODE, 24000, 'ORD-100-1', strtoupper($validSig), 'DS-REF-123', 'BC', '00', 'PUB-100'));
        $this->assertFalse($client->verifyCallbackSignature(self::MERCHANT_CODE, 24000, 'ORD-100-1', 'bad-sig', 'DS-REF-123', 'BC', '00', 'PUB-100'));
        $this->assertFalse($client->verifyCallbackSignature('OTHER_MERCHANT', 24000, 'ORD-100-1', $validSig, 'DS-REF-123', 'BC', '00', 'PUB-100'));
        // Legacy MD5 must be rejected
        $legacyMd5 = md5(self::MERCHANT_CODE.'24000'.'ORD-100-1'.self::API_KEY);
        $this->assertFalse($client->verifyCallbackSignature(self::MERCHANT_CODE, 24000, 'ORD-100-1', $legacyMd5, 'DS-REF-123', 'BC', '00', 'PUB-100'));
        // V1 HMAC-SHA256 verification when explicitly requested
        $validV1 = $this->callbackSignature('ORD-100-1', 24000, version: '1');
        $this->assertTrue($client->verifyCallbackSignature(self::MERCHANT_CODE, 24000, 'ORD-100-1', $validV1, version: '1'));
        $this->assertFalse($client->verifyCallbackSignature(self::MERCHANT_CODE, 24000, 'ORD-100-1', $validV1, 'DS-REF-123', 'BC', '00', 'PUB-100', '2'));
    }

    public function test_duitku_client_redacts_api_key_in_error_messages(): void
    {
        Http::fake([
            'https://sandbox.duitku.com/webapi/api/merchant/v2/inquiry' => Http::response([
                'Message' => 'Invalid key '.self::API_KEY,
            ], 400),
        ]);

        $client = app(DuitkuClient::class);

        try {
            $client->createTransaction([
                'merchantOrderId' => 'ORD-ERR-1',
                'paymentAmount' => 24000,
                'paymentMethod' => 'BC',
            ]);
            $this->fail('Seharusnya melempar DuitkuException.');
        } catch (DuitkuException $e) {
            $this->assertStringNotContainsString(self::API_KEY, $e->getMessage());
            $this->assertStringContainsString('[REDACTED]', $e->getMessage());
        }
    }

    public function test_checkout_charges_via_duitku_using_server_calculated_amount(): void
    {
        $service = $this->seedProduct(sellPrice: 20000, costPrice: 18000);

        Http::fake([
            'https://sandbox.duitku.com/webapi/api/merchant/paymentmethod/getpaymentmethod' => Http::response([
                'responseCode' => '00',
                'paymentFee' => [
                    ['paymentMethod' => 'BC', 'paymentName' => 'BCA VA', 'totalFee' => '4000'],
                ],
            ], 200),
            'https://sandbox.duitku.com/webapi/api/merchant/v2/inquiry' => function (HttpClientRequest $req) {
                $body = $req->data();
                // Server must send 20000 + 4000 = 24000 regardless of any tampered client field.
                $this->assertSame(24000, $body['paymentAmount']);
                $this->assertSame('BC', $body['paymentMethod']);

                return Http::response([
                    'merchantCode' => self::MERCHANT_CODE,
                    'reference' => 'DS-CHECKOUT-01',
                    'paymentUrl' => 'https://sandbox.duitku.com/topup/DS-CHECKOUT-01',
                    'vaNumber' => '880012345678',
                    'amount' => '24000',
                    'statusCode' => '00',
                    'statusMessage' => 'SUCCESS',
                ], 200);
            },
        ]);

        $response = $this->postJson('/checkout', [
            'service_id' => $service->id,
            'target' => '12345678',
            'zone' => '1234',
            'payment_group' => VipTransaction::GROUP_VIRTUAL_ACCOUNT,
            'payment_channel' => 'bca',
            'name' => 'Siti',
            'email' => 'siti@example.com',
            'phone' => '081234567890',
            // Attempted tampering from frontend (must be ignored by server)
            'payment_amount' => 1,
            'sell_price' => 1,
        ]);

        $response->assertCreated();

        $trx = VipTransaction::latest('id')->firstOrFail();
        $this->assertSame(VipTransaction::GATEWAY_DUITKU, $trx->payment_gateway);
        $this->assertSame(24000, (int) $trx->payment_amount);
        $this->assertSame(4000, (int) $trx->payment_fee);
        $this->assertSame('DS-CHECKOUT-01', data_get($trx->meta, 'duitku_reference'));
        $this->assertSame('880012345678', data_get($trx->meta, 'va_number'));
        $this->assertSame('https://sandbox.duitku.com/topup/DS-CHECKOUT-01', data_get($trx->meta, 'checkout_url'));
    }

    public function test_callback_rejects_invalid_signature_wrong_merchant_mismatched_amount_and_unknown_order(): void
    {
        $service = $this->seedProduct();
        $trx = $this->createDuitkuOrder($service, 24000, 'ALG-TEST-001-1');

        // 1. Invalid signature -> 403 and no DB row written (anti-flood)
        $this->post('/webhooks/duitku', [
            'merchantCode' => self::MERCHANT_CODE,
            'amount' => '24000',
            'merchantOrderId' => 'ALG-TEST-001-1',
            'resultCode' => '00',
            'reference' => 'DSREF0001',
            'signature' => 'invalid-signature',
        ])->assertStatus(403);

        $this->assertSame(0, DuitkuCallback::count());
        $this->assertSame(VipTransaction::PAY_UNPAID, $trx->fresh()->payment_status);

        // 2. Wrong merchantCode -> 403
        $wrongMerchantSig = $this->callbackSignature('ALG-TEST-001-1', 24000, 'DSREF0001', 'BC', '00', 'PUB0001', 'WRONG_CODE');
        $this->post('/webhooks/duitku', [
            'merchantCode' => 'WRONG_CODE',
            'amount' => '24000',
            'merchantOrderId' => 'ALG-TEST-001-1',
            'paymentCode' => 'BC',
            'resultCode' => '00',
            'reference' => 'DSREF0001',
            'publisherOrderId' => 'PUB0001',
            'signature' => $wrongMerchantSig,
        ])->assertStatus(403);

        $this->assertSame(VipTransaction::PAY_UNPAID, $trx->fresh()->payment_status);

        // 2b. Deprecated MD5 signature -> 403
        $this->post('/webhooks/duitku', [
            'merchantCode' => self::MERCHANT_CODE,
            'amount' => '24000',
            'merchantOrderId' => 'ALG-TEST-001-1',
            'paymentCode' => 'BC',
            'resultCode' => '00',
            'reference' => 'DSREF0001',
            'publisherOrderId' => 'PUB0001',
            'signature' => md5(self::MERCHANT_CODE.'24000'.'ALG-TEST-001-1'.self::API_KEY),
        ])->assertStatus(403);

        $this->assertSame(VipTransaction::PAY_UNPAID, $trx->fresh()->payment_status);

        // 3. Mismatched amount (valid signature for wrong amount) -> 200 logged, NOT applied
        $wrongAmountSig = $this->callbackSignature('ALG-TEST-001-1', 1000, 'DSREF0001', 'BC', '00', 'PUB0001');
        $this->post('/webhooks/duitku', [
            'merchantCode' => self::MERCHANT_CODE,
            'amount' => '1000',
            'merchantOrderId' => 'ALG-TEST-001-1',
            'paymentCode' => 'BC',
            'resultCode' => '00',
            'reference' => 'DSREF0001',
            'publisherOrderId' => 'PUB0001',
            'signature' => $wrongAmountSig,
        ])->assertOk();

        $this->assertSame(VipTransaction::PAY_UNPAID, $trx->fresh()->payment_status);
        $this->assertFalse(DuitkuCallback::latest('id')->first()->applied);

        // 3b. Mismatched reference -> 200 logged, NOT applied
        $wrongRefSig = $this->callbackSignature('ALG-TEST-001-1', 24000, 'DSREF-OTHER', 'BC', '00', 'PUB0001');
        $this->post('/webhooks/duitku', [
            'merchantCode' => self::MERCHANT_CODE,
            'amount' => '24000',
            'merchantOrderId' => 'ALG-TEST-001-1',
            'paymentCode' => 'BC',
            'resultCode' => '00',
            'reference' => 'DSREF-OTHER',
            'publisherOrderId' => 'PUB0001',
            'signature' => $wrongRefSig,
        ])->assertOk();

        $this->assertSame(VipTransaction::PAY_UNPAID, $trx->fresh()->payment_status);
        $this->assertFalse(DuitkuCallback::latest('id')->first()->applied);

        // 4. Unknown merchantOrderId -> 200 logged, NOT applied
        $unknownSig = $this->callbackSignature('UNKNOWN-ORDER-99', 24000, 'DSREF9999', 'BC', '00', 'PUB9999');
        $this->post('/webhooks/duitku', [
            'merchantCode' => self::MERCHANT_CODE,
            'amount' => '24000',
            'merchantOrderId' => 'UNKNOWN-ORDER-99',
            'paymentCode' => 'BC',
            'resultCode' => '00',
            'reference' => 'DSREF9999',
            'publisherOrderId' => 'PUB9999',
            'signature' => $unknownSig,
        ])->assertOk();

        $this->assertFalse(DuitkuCallback::latest('id')->first()->applied);
    }

    public function test_callback_failed_and_late_failed_never_downgrades_paid(): void
    {
        $service = $this->seedProduct();
        $trxFail = $this->createDuitkuOrder($service, 24000, 'ALG-FAIL-1');

        // Failed callback (resultCode=01) cancels unpaid order
        $this->post('/webhooks/duitku', [
            'merchantCode' => self::MERCHANT_CODE,
            'amount' => '24000',
            'merchantOrderId' => 'ALG-FAIL-1',
            'paymentCode' => 'BC',
            'resultCode' => '01',
            'reference' => 'DSREF0001',
            'publisherOrderId' => 'PUB0001',
            'signature' => $this->callbackSignature('ALG-FAIL-1', 24000, 'DSREF0001', 'BC', '01', 'PUB0001'),
        ])->assertOk();

        $trxFail->refresh();
        $this->assertSame(VipTransaction::PAY_FAILED, $trxFail->payment_status);
        $this->assertSame(VipTransaction::STATUS_CANCELED, $trxFail->status);

        // Already-paid order must NEVER be downgraded by late failed callback
        $trxPaid = VipTransaction::create([
            'reference' => 'ALG-PAID-002',
            'kind' => VipService::KIND_GAME,
            'vip_service_id' => $service->id,
            'service_code' => $service->code,
            'service_name' => $service->name,
            'target' => '12345678',
            'zone' => '1234',
            'cost_price' => 18000,
            'sell_price' => 20000,
            'status' => VipTransaction::STATUS_SUCCESS,
            'trx_id' => 'DF-EXISTING-1',
            'payment_status' => VipTransaction::PAY_PAID,
            'paid_at' => Carbon::now(),
            'payment_gateway' => VipTransaction::GATEWAY_DUITKU,
            'payment_group' => VipTransaction::GROUP_VIRTUAL_ACCOUNT,
            'payment_channel_code' => 'bca',
            'payment_method' => 'BC',
            'payment_reference' => 'ALG-PAID-002-1',
            'payment_attempt' => 1,
            'payment_fee' => 4000,
            'payment_amount' => 24000,
            'channel' => VipTransaction::CHANNEL_WEB,
            'meta' => ['duitku_reference' => 'DSREF0002'],
        ]);

        $this->post('/webhooks/duitku', [
            'merchantCode' => self::MERCHANT_CODE,
            'amount' => '24000',
            'merchantOrderId' => 'ALG-PAID-002-1',
            'paymentCode' => 'BC',
            'resultCode' => '01',
            'reference' => 'DSREF0002',
            'publisherOrderId' => 'PUB0002',
            'signature' => $this->callbackSignature('ALG-PAID-002-1', 24000, 'DSREF0002', 'BC', '01', 'PUB0002'),
        ])->assertOk();

        $trxPaid->refresh();
        $this->assertSame(VipTransaction::PAY_PAID, $trxPaid->payment_status);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $trxPaid->status);
    }

    public function test_return_url_cannot_forge_paid_status(): void
    {
        $service = $this->seedProduct();
        $trx = $this->createDuitkuOrder($service, 24000, 'ALG-TEST-001-1');

        // Browser hits return URL with forged resultCode=00
        $this->get(route('storefront.payment.finish', [
            'merchantOrderId' => 'ALG-TEST-001-1',
            'resultCode' => '00',
            'reference' => 'DSREF0001',
        ]))->assertOk();

        $this->get(route('storefront.payment.show', [
            'transaction' => $trx->reference,
            'resultCode' => '00',
        ]))->assertOk();

        $this->assertSame(VipTransaction::PAY_UNPAID, $trx->fresh()->payment_status);
        $this->assertNull($trx->fresh()->trx_id);
    }

    public function test_end_to_end_paid_callback_triggers_single_digiflazz_fulfillment_and_duplicate_callback_is_idempotent(): void
    {
        $service = $this->seedProduct(sellPrice: 20000, costPrice: 18000);
        $trx = $this->createDuitkuOrder($service, 24000, 'ALG-TEST-001-1');

        $digiflazzCalls = 0;

        Http::fake([
            'https://sandbox.duitku.com/webapi/api/merchant/transactionStatus' => Http::response([
                'merchantOrderId' => 'ALG-TEST-001-1',
                'reference' => 'DSREF0001',
                'amount' => '24000',
                'fee' => '4000',
                'statusCode' => '00',
                'statusMessage' => 'SUCCESS',
            ], 200),
            'https://api.digiflazz.com/v1/transaction' => function (HttpClientRequest $req) use (&$digiflazzCalls) {
                $digiflazzCalls++;
                $body = $req->data();

                return Http::response([
                    'data' => [
                        'ref_id' => $body['ref_id'],
                        'customer_no' => $body['customer_no'],
                        'buyer_sku_code' => $body['buyer_sku_code'],
                        'message' => 'Transaksi Sukses',
                        'status' => 'Sukses',
                        'rc' => '00',
                        'sn' => 'SN-ML86-998877',
                        'price' => 18000,
                    ],
                ], 200);
            },
        ]);

        $payload = [
            'merchantCode' => self::MERCHANT_CODE,
            'amount' => '24000',
            'merchantOrderId' => 'ALG-TEST-001-1',
            'paymentCode' => 'BC',
            'resultCode' => '00',
            'reference' => 'DSREF0001',
            'publisherOrderId' => 'PUB0001',
            'signature' => $this->callbackSignature('ALG-TEST-001-1', 24000, 'DSREF0001', 'BC', '00', 'PUB0001'),
        ];

        // First callback (application/x-www-form-urlencoded as sent by Duitku) -> Paid + 1 Digiflazz fulfillment
        $this->post('/webhooks/duitku', $payload, ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'])->assertOk();
        // Duplicate callback -> idempotent, NO second Digiflazz fulfillment
        $this->post('/webhooks/duitku', $payload, ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'])->assertOk();

        $trx->refresh();
        $this->assertSame(1, $digiflazzCalls);
        $this->assertSame(VipTransaction::PAY_PAID, $trx->payment_status);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $trx->status);
        $this->assertSame('SN-ML86-998877', $trx->provider_sn);
        $this->assertNotNull($trx->trx_id);

        // Payment status API & invoice page reflect updated paid + success status
        $this->getJson(route('storefront.payment.status', $trx->reference))
            ->assertOk()
            ->assertJsonPath('data.payment_status', VipTransaction::PAY_PAID)
            ->assertJsonPath('data.is_settled', true);

        $this->get(route('storefront.invoices.search', ['invoice' => $trx->reference]))
            ->assertRedirect(route('storefront.payment.show', $trx->reference));
    }

    public function test_end_to_end_digiflazz_pending_then_webhook_completes_transaction(): void
    {
        $service = $this->seedProduct(sellPrice: 20000, costPrice: 18000);
        $trx = $this->createDuitkuOrder($service, 24000, 'ALG-TEST-001-1');

        Http::fake([
            'https://sandbox.duitku.com/webapi/api/merchant/transactionStatus' => Http::response([
                'merchantOrderId' => 'ALG-TEST-001-1',
                'reference' => 'DSREF0001',
                'amount' => '24000',
                'statusCode' => '00',
                'statusMessage' => 'SUCCESS',
            ], 200),
            'https://api.digiflazz.com/v1/transaction' => function (HttpClientRequest $req) {
                $body = $req->data();

                return Http::response([
                    'data' => [
                        'ref_id' => $body['ref_id'],
                        'customer_no' => $body['customer_no'],
                        'buyer_sku_code' => $body['buyer_sku_code'],
                        'message' => 'Transaksi Pending',
                        'status' => 'Pending',
                        'rc' => '03',
                        'sn' => '',
                        'price' => 18000,
                    ],
                ], 200);
            },
        ]);

        // Duitku paid callback -> Digiflazz returns Pending
        $this->post('/webhooks/duitku', [
            'merchantCode' => self::MERCHANT_CODE,
            'amount' => '24000',
            'merchantOrderId' => 'ALG-TEST-001-1',
            'paymentCode' => 'BC',
            'resultCode' => '00',
            'reference' => 'DSREF0001',
            'publisherOrderId' => 'PUB0001',
            'signature' => $this->callbackSignature('ALG-TEST-001-1', 24000, 'DSREF0001', 'BC', '00', 'PUB0001'),
        ])->assertOk();

        $trx->refresh();
        $this->assertSame(VipTransaction::PAY_PAID, $trx->payment_status);
        $this->assertSame(VipTransaction::STATUS_PROCESSING, $trx->status);
        $this->assertNotNull($trx->provider_ref_id);

        // Digiflazz webhook updates status to Sukses + SN
        $dfWebhookPayload = json_encode([
            'data' => [
                'ref_id' => $trx->provider_ref_id,
                'customer_no' => data_get($trx->meta, 'provider_request.customer_no'),
                'buyer_sku_code' => 'ML86',
                'message' => 'Transaksi Sukses',
                'status' => 'Sukses',
                'rc' => '00',
                'sn' => 'SN-WEBHOOK-777',
                'price' => 18000,
            ],
        ]);
        $dfSig = 'sha1='.hash_hmac('sha1', $dfWebhookPayload, self::DF_WEBHOOK);

        $this->call('POST', '/webhooks/digiflazz', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE' => $dfSig,
            'HTTP_X_DIGIFLAZZ_EVENT' => 'update',
        ], $dfWebhookPayload)->assertOk();

        $trx->refresh();
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $trx->status);
        $this->assertSame('SN-WEBHOOK-777', $trx->provider_sn);
    }

    public function test_end_to_end_digiflazz_timeout_recovers_with_same_ref_id_via_reconcile(): void
    {
        $service = $this->seedProduct(sellPrice: 20000, costPrice: 18000);
        $trx = $this->createDuitkuOrder($service, 24000, 'ALG-TEST-001-1');

        $seenRefIds = [];
        $attempt = 0;

        Http::fake([
            'https://sandbox.duitku.com/webapi/api/merchant/transactionStatus' => Http::response([
                'merchantOrderId' => 'ALG-TEST-001-1',
                'reference' => 'DSREF0001',
                'amount' => '24000',
                'statusCode' => '00',
                'statusMessage' => 'SUCCESS',
            ], 200),
            'https://api.digiflazz.com/v1/transaction' => function (HttpClientRequest $req) use (&$attempt, &$seenRefIds) {
                $attempt++;
                $body = $req->data();
                $seenRefIds[] = $body['ref_id'];

                if ($attempt === 1) {
                    throw new ConnectionException('cURL error 28: Operation timed out');
                }

                return Http::response([
                    'data' => [
                        'ref_id' => $body['ref_id'],
                        'customer_no' => $body['customer_no'],
                        'buyer_sku_code' => $body['buyer_sku_code'],
                        'message' => 'Transaksi Sukses',
                        'status' => 'Sukses',
                        'rc' => '00',
                        'sn' => 'SN-RECOVERED-01',
                        'price' => 18000,
                    ],
                ], 200);
            },
        ]);

        // Duitku paid callback -> Digiflazz times out -> marked DISPATCH_AMBIGUOUS, payment stays PAID
        $this->post('/webhooks/duitku', [
            'merchantCode' => self::MERCHANT_CODE,
            'amount' => '24000',
            'merchantOrderId' => 'ALG-TEST-001-1',
            'paymentCode' => 'BC',
            'resultCode' => '00',
            'reference' => 'DSREF0001',
            'publisherOrderId' => 'PUB0001',
            'signature' => $this->callbackSignature('ALG-TEST-001-1', 24000, 'DSREF0001', 'BC', '00', 'PUB0001'),
        ])->assertOk();

        $trx->refresh();
        $this->assertSame(VipTransaction::PAY_PAID, $trx->payment_status);
        $this->assertSame(VipTransaction::DISPATCH_AMBIGUOUS, $trx->dispatch_state);
        $this->assertNull($trx->trx_id);

        // Backdate created_at (> 2 min cutoff) and provider_dispatch.at (> 60s) so reconcile picks it up
        $meta = $trx->meta;
        $meta['provider_dispatch']['at'] = Carbon::now()->subSeconds(120)->toIso8601String();
        VipTransaction::whereKey($trx->getKey())->update([
            'created_at' => Carbon::now()->subMinutes(5),
            'meta' => json_encode($meta),
        ]);

        // Run digiflazz:reconcile -> retries with EXACT SAME ref_id and succeeds
        $this->artisan('digiflazz:reconcile')
            ->assertExitCode(0);

        $trx->refresh();
        $this->assertCount(2, $seenRefIds);
        $this->assertSame($seenRefIds[0], $seenRefIds[1]);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $trx->status);
        $this->assertSame('SN-RECOVERED-01', $trx->provider_sn);
    }

    public function test_duitku_reconcile_command_syncs_paid_and_expired_transactions(): void
    {
        $service = $this->seedProduct(sellPrice: 20000, costPrice: 18000);
        $trx = $this->createDuitkuOrder($service, 24000, 'ALG-RECON-1');

        Http::fake([
            'https://sandbox.duitku.com/webapi/api/merchant/transactionStatus' => Http::response([
                'merchantOrderId' => 'ALG-RECON-1',
                'reference' => 'DSREF0001',
                'amount' => '24000',
                'statusCode' => '02',
                'statusMessage' => 'EXPIRED',
            ], 200),
        ]);

        $this->artisan('duitku:reconcile', ['--reference' => $trx->reference])
            ->assertExitCode(0);

        $trx->refresh();
        $this->assertSame(VipTransaction::PAY_EXPIRED, $trx->payment_status);
        $this->assertSame(VipTransaction::STATUS_CANCELED, $trx->status);
    }

    public function test_duitku_ambiguous_create_holds_order_for_reconciliation_instead_of_duplicating(): void
    {
        $service = $this->seedProduct(sellPrice: 20000, costPrice: 18000);
        $trx = VipTransaction::create([
            'reference' => 'ALG-AMB-001',
            'kind' => VipService::KIND_GAME,
            'vip_service_id' => $service->id,
            'service_code' => $service->code,
            'service_name' => $service->name,
            'target' => '12345678',
            'zone' => '1234',
            'cost_price' => 18000,
            'sell_price' => 20000,
            'status' => VipTransaction::STATUS_UNPAID,
            'payment_status' => VipTransaction::PAY_UNPAID,
            'channel' => VipTransaction::CHANNEL_WEB,
            'customer_name' => 'Budi',
            'customer_email' => 'budi@example.com',
            'customer_phone' => '081234567890',
        ]);

        Http::fake([
            'https://sandbox.duitku.com/webapi/api/merchant/paymentmethod/getpaymentmethod' => Http::response([
                'responseCode' => '00',
                'paymentFee' => [
                    ['paymentMethod' => 'BC', 'paymentName' => 'BCA VA', 'totalFee' => '4000'],
                ],
            ], 200),
            'https://sandbox.duitku.com/webapi/api/merchant/v2/inquiry' => function () {
                throw new ConnectionException('cURL error 28: Operation timed out');
            },
            'https://sandbox.duitku.com/webapi/api/merchant/transactionStatus' => function () {
                throw new ConnectionException('cURL error 28: Still unreachable');
            },
        ]);

        $this->expectException(PaymentPendingVerificationException::class);

        try {
            app(PaymentService::class)->charge($trx, VipTransaction::GROUP_VIRTUAL_ACCOUNT, 'bca');
        } finally {
            $trx->refresh();
            $this->assertSame(VipTransaction::GATEWAY_DUITKU, $trx->payment_gateway);
            $this->assertSame('ALG-AMB-001-1', $trx->payment_reference);
            $this->assertNotEmpty(data_get($trx->meta, PaymentService::CREATE_PENDING_KEY));
        }
    }

    public function test_duitku_callback_returns_503_when_transaction_status_verification_temporarily_fails(): void
    {
        $service = $this->seedProduct(sellPrice: 20000, costPrice: 18000);
        $trx = $this->createDuitkuOrder($service, 24000, 'ALG-RETRY-1');

        Http::fake([
            'https://sandbox.duitku.com/webapi/api/merchant/transactionStatus' => Http::response([], 502),
        ]);

        $this->post('/webhooks/duitku', [
            'merchantCode' => self::MERCHANT_CODE,
            'amount' => '24000',
            'merchantOrderId' => 'ALG-RETRY-1',
            'paymentCode' => 'BC',
            'resultCode' => '00',
            'reference' => 'DSREF0001',
            'publisherOrderId' => 'PUB0001',
            'signature' => $this->callbackSignature('ALG-RETRY-1', 24000, 'DSREF0001', 'BC', '00', 'PUB0001'),
        ])->assertStatus(503);

        $this->assertSame(VipTransaction::PAY_UNPAID, $trx->fresh()->payment_status);
    }

    public function test_digiflazz_production_mode_keeps_duitku_sandbox_isolated_and_blocks_real_transactions(): void
    {
        config([
            'digiflazz.mode' => 'production',
            'digiflazz.allow_production' => true,
            'digiflazz.allow_production_transactions' => false,
            'digiflazz.fulfillment_enabled' => false,
            'digiflazz.credentials.production.username' => 'prod-user',
            'digiflazz.credentials.production.api_key' => 'prod-key',
            'duitku.mode' => 'sandbox',
            'duitku.is_production' => false,
            'duitku.base_url' => '',
        ]);

        // 1. Duitku stays strictly on sandbox endpoint regardless of Digiflazz production mode
        $duitku = app(DuitkuClient::class);
        $this->assertFalse($duitku->isProduction());
        $this->assertSame('https://sandbox.duitku.com/webapi/api/merchant', $duitku->baseUrl());

        // 2. DigiflazzClient blocks any production transaction when allow_production_transactions=false
        Http::fake();
        $digiflazz = app(DigiflazzClient::class);

        try {
            $digiflazz->transaction([
                'buyer_sku_code' => 'ML86',
                'customer_no' => '123456781234',
                'ref_id' => 'SHOULD-NEVER-SEND',
            ]);
            $this->fail('Transaksi Digiflazz production seharusnya diblokir saat allow_production_transactions=false.');
        } catch (DigiflazzException $e) {
            $this->assertStringContainsString('production terkunci', strtolower($e->getMessage()));
        }

        Http::assertNothingSent();
    }
}
