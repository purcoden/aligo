<?php

namespace Tests\Unit;

use App\Services\Duitku\DuitkuClient;
use App\Services\Duitku\DuitkuException;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DuitkuSignatureCompatibilityTest extends TestCase
{
    private const MERCHANT_CODE = 'D25083TEST';

    private const API_KEY = 'duitku-unit-test-secret-key-do-not-leak';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'duitku.merchant_code' => self::MERCHANT_CODE,
            'duitku.api_key' => self::API_KEY,
            'duitku.is_production' => false,
            'duitku.mode' => 'sandbox',
            'duitku.base_url' => 'https://sandbox.duitku.com/webapi/api/merchant',
            'duitku.signature_version' => '2',
            'duitku.callback_ips' => [],
        ]);
    }

    public function test_get_payment_methods_uses_hmac_sha256_not_plain_sha256(): void
    {
        Http::fake([
            'https://sandbox.duitku.com/webapi/api/merchant/paymentmethod/getpaymentmethod' => function (HttpClientRequest $req) {
                $body = $req->data();
                $expectedHmac = hash_hmac('sha256', self::MERCHANT_CODE.$body['amount'].$body['datetime'], self::API_KEY);
                $deprecatedPlain = hash('sha256', self::MERCHANT_CODE.$body['amount'].$body['datetime'].self::API_KEY);

                $this->assertSame($expectedHmac, $body['signature']);
                $this->assertNotSame($deprecatedPlain, $body['signature']);

                return Http::response([
                    'responseCode' => '00',
                    'responseMessage' => 'SUCCESS',
                    'paymentFee' => [
                        ['paymentMethod' => 'BC', 'paymentName' => 'BCA VA', 'paymentImage' => 'https://example.com/bc.png', 'totalFee' => '4000'],
                    ],
                ], 200);
            },
        ]);

        $methods = app(DuitkuClient::class)->getPaymentMethods(10000);
        $this->assertCount(1, $methods);
        $this->assertSame('BC', $methods[0]['paymentMethod']);
    }

    public function test_v2_inquiry_sends_signature_version_2_and_hmac_sha256_formula(): void
    {
        Http::fake([
            'https://sandbox.duitku.com/webapi/api/merchant/v2/inquiry' => function (HttpClientRequest $req) {
                $body = $req->data();
                $this->assertSame('2', $body['signatureVersion']);

                $expectedV2 = hash_hmac(
                    'sha256',
                    self::MERCHANT_CODE.$body['merchantOrderId'].$body['paymentAmount'].$body['email'].$body['paymentMethod'],
                    self::API_KEY
                );
                $deprecatedMd5 = md5(self::MERCHANT_CODE.$body['merchantOrderId'].$body['paymentAmount'].self::API_KEY);

                $this->assertSame($expectedV2, $body['signature']);
                $this->assertNotSame($deprecatedMd5, $body['signature']);

                return Http::response([
                    'merchantCode' => self::MERCHANT_CODE,
                    'reference' => 'DS-REF-V2',
                    'paymentUrl' => 'https://sandbox.duitku.com/topup/DS-REF-V2',
                    'vaNumber' => '800812345678',
                    'amount' => '24000',
                    'statusCode' => '00',
                    'statusMessage' => 'SUCCESS',
                ], 200);
            },
        ]);

        $res = app(DuitkuClient::class)->createTransaction([
            'merchantOrderId' => 'ALG-V2-001',
            'paymentAmount' => 24000,
            'paymentMethod' => 'BC',
            'email' => 'buyer@aligo.id',
            'productDetails' => '86 Diamonds',
            'callbackUrl' => 'https://aligo.id/webhooks/duitku',
            'returnUrl' => 'https://aligo.id/pembayaran/ALG-V2-001',
        ]);

        $this->assertSame('DS-REF-V2', $res['reference']);
    }

    public function test_transaction_status_uses_hmac_sha256_not_md5(): void
    {
        Http::fake([
            'https://sandbox.duitku.com/webapi/api/merchant/transactionStatus' => function (HttpClientRequest $req) {
                $body = $req->data();
                $expected = hash_hmac('sha256', self::MERCHANT_CODE.$body['merchantOrderId'], self::API_KEY);
                $deprecatedMd5 = md5(self::MERCHANT_CODE.$body['merchantOrderId'].self::API_KEY);

                $this->assertSame($expected, $body['signature']);
                $this->assertNotSame($deprecatedMd5, $body['signature']);

                return Http::response([
                    'merchantOrderId' => $body['merchantOrderId'],
                    'reference' => 'DS-REF-V2',
                    'amount' => '24000',
                    'statusCode' => '00',
                    'statusMessage' => 'SUCCESS',
                ], 200);
            },
        ]);

        $status = app(DuitkuClient::class)->transactionStatus('ALG-V2-001');
        $this->assertSame('00', $status['statusCode']);
    }

    public function test_callback_signature_verification_v2_v1_and_md5_rejection(): void
    {
        $client = app(DuitkuClient::class);

        $v2Sig = hash_hmac(
            'sha256',
            self::MERCHANT_CODE.'24000'.'ALG-V2-001'.'DS-REF-V2'.'BC'.'00'.'PUB-001',
            self::API_KEY
        );

        // Valid V2 (case-insensitive hex, timing-safe)
        $this->assertTrue($client->verifyCallbackSignature(
            self::MERCHANT_CODE,
            '24000',
            'ALG-V2-001',
            strtoupper($v2Sig),
            'DS-REF-V2',
            'BC',
            '00',
            'PUB-001'
        ));

        // Tampered reference, amount, or resultCode fails
        $this->assertFalse($client->verifyCallbackSignature(self::MERCHANT_CODE, '24000', 'ALG-V2-001', $v2Sig, 'OTHER-REF', 'BC', '00', 'PUB-001'));
        $this->assertFalse($client->verifyCallbackSignature(self::MERCHANT_CODE, '1000', 'ALG-V2-001', $v2Sig, 'DS-REF-V2', 'BC', '00', 'PUB-001'));
        $this->assertFalse($client->verifyCallbackSignature(self::MERCHANT_CODE, '24000', 'ALG-V2-001', $v2Sig, 'DS-REF-V2', 'BC', '01', 'PUB-001'));
        $this->assertFalse($client->verifyCallbackSignature('OTHER', '24000', 'ALG-V2-001', $v2Sig, 'DS-REF-V2', 'BC', '00', 'PUB-001'));

        // Missing required V2 fields fail-closed
        $this->assertFalse($client->verifyCallbackSignature(self::MERCHANT_CODE, '24000', 'ALG-V2-001', $v2Sig, '', 'BC', '00', 'PUB-001'));

        // Deprecated legacy MD5 is strictly rejected
        $legacyMd5 = md5(self::MERCHANT_CODE.'24000'.'ALG-V2-001'.self::API_KEY);
        $this->assertFalse($client->verifyCallbackSignature(self::MERCHANT_CODE, '24000', 'ALG-V2-001', $legacyMd5, 'DS-REF-V2', 'BC', '00', 'PUB-001'));
        $this->assertFalse($client->verifyCallbackSignature(self::MERCHANT_CODE, '24000', 'ALG-V2-001', $legacyMd5, version: '1'));

        // V1 HMAC-SHA256 passes only when version='1'
        $v1Sig = hash_hmac('sha256', self::MERCHANT_CODE.'24000'.'ALG-V2-001', self::API_KEY);
        $this->assertTrue($client->verifyCallbackSignature(self::MERCHANT_CODE, '24000', 'ALG-V2-001', $v1Sig, version: '1'));
        $this->assertFalse($client->verifyCallbackSignature(self::MERCHANT_CODE, '24000', 'ALG-V2-001', $v1Sig, 'DS-REF-V2', 'BC', '00', 'PUB-001', '2'));
    }

    public function test_api_key_is_redacted_in_exceptions(): void
    {
        Http::fake([
            'https://sandbox.duitku.com/webapi/api/merchant/v2/inquiry' => Http::response([
                'Message' => 'Unauthorized key '.self::API_KEY,
            ], 400),
        ]);

        try {
            app(DuitkuClient::class)->createTransaction([
                'merchantOrderId' => 'ALG-ERR-1',
                'paymentAmount' => 10000,
                'paymentMethod' => 'BC',
                'email' => 'buyer@aligo.id',
            ]);
            $this->fail('Expected DuitkuException');
        } catch (DuitkuException $e) {
            $this->assertStringNotContainsString(self::API_KEY, $e->getMessage());
            $this->assertStringContainsString('[REDACTED]', $e->getMessage());
        }
    }

    public function test_webhooks_reject_invalid_signatures_and_handle_digiflazz_ping_without_db(): void
    {
        // Duitku webhook: invalid signature and legacy MD5 both rejected 403 (form-urlencoded)
        $this->post('/webhooks/duitku', [
            'merchantCode' => self::MERCHANT_CODE,
            'amount' => '24000',
            'merchantOrderId' => 'ALG-UNIT-1',
            'paymentCode' => 'BC',
            'resultCode' => '00',
            'reference' => 'DSREF001',
            'publisherOrderId' => 'PUB001',
            'signature' => md5(self::MERCHANT_CODE.'24000'.'ALG-UNIT-1'.self::API_KEY),
        ], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'])->assertStatus(403);

        // Digiflazz webhook: fail-closed when secret missing -> 503
        config(['digiflazz.webhook_secret' => '']);
        $this->call('POST', '/webhooks/digiflazz', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"hook_id":"1"}')
            ->assertStatus(503);

        // Digiflazz webhook: invalid signature -> 401
        config(['digiflazz.webhook_secret' => 'df-unit-secret']);
        $pingBody = json_encode(['hook_id' => 'ping-123']);
        $this->call('POST', '/webhooks/digiflazz', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE' => 'sha1=badsignature',
        ], $pingBody)->assertStatus(401);

        // Digiflazz webhook: valid HMAC-SHA1 ping -> 200 pong
        $validSig = 'sha1='.hash_hmac('sha1', $pingBody, 'df-unit-secret');
        $this->call('POST', '/webhooks/digiflazz', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE' => $validSig,
        ], $pingBody)->assertOk()->assertJson(['message' => 'pong']);

        // Digiflazz webhook: malformed JSON with valid HMAC-SHA1 -> 400
        $badJson = '{not-valid-json';
        $badSig = 'sha1='.hash_hmac('sha1', $badJson, 'df-unit-secret');
        $this->call('POST', '/webhooks/digiflazz', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE' => $badSig,
        ], $badJson)->assertStatus(400);
    }
}
