<?php

namespace Tests\Unit;

use App\Models\DuitkuCallback;
use App\Services\Digiflazz\DigiflazzCatalogSync;
use App\Services\Digiflazz\DigiflazzClient;
use App\Services\Digiflazz\DigiflazzException;
use App\Services\Duitku\DuitkuAmbiguousException;
use App\Services\Duitku\DuitkuCallbackRetryException;
use App\Services\Duitku\DuitkuClient;
use App\Services\Duitku\DuitkuException;
use App\Services\Payment\PaymentService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

/**
 * Automated provider integration verification (Digiflazz + Duitku) using
 * Http::fake and mocks only — zero real transactions, zero production DB writes.
 */
class ProviderIntegrationVerificationTest extends TestCase
{
    private const DF_USER = 'df-verify-user';

    private const DF_KEY = 'df-verify-secret-key';

    private const DF_WEBHOOK_SECRET = 'df-verify-webhook-secret';

    private const DUITKU_MERCHANT = 'D25083VERIFY';

    private const DUITKU_KEY = 'duitku-verify-secret-key-never-leak';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'digiflazz.mode' => 'development',
            'digiflazz.allow_production' => false,
            'digiflazz.allow_production_transactions' => false,
            'digiflazz.base_url' => 'https://api.digiflazz.com/v1',
            'digiflazz.credentials.development.username' => self::DF_USER,
            'digiflazz.credentials.development.api_key' => self::DF_KEY,
            'digiflazz.webhook_secret' => self::DF_WEBHOOK_SECRET,
            'digiflazz.retry_times' => 0,
            'digiflazz.retry_sleep_ms' => 0,
            'duitku.merchant_code' => self::DUITKU_MERCHANT,
            'duitku.api_key' => self::DUITKU_KEY,
            'duitku.is_production' => false,
            'duitku.mode' => 'sandbox',
            'duitku.base_url' => 'https://sandbox.duitku.com/webapi/api/merchant',
            'duitku.signature_version' => '2',
            'duitku.callback_ips' => [],
            'duitku.callback_max_bytes' => 65536,
        ]);
    }

    public function test_digiflazz_transaction_handles_success_pending_and_failure_rcs(): void
    {
        $seen = [];

        Http::fake([
            'https://api.digiflazz.com/v1/transaction' => function (HttpClientRequest $req) use (&$seen) {
                $body = $req->data();
                $seen[] = $body;

                $this->assertSame(self::DF_USER, $body['username']);
                $this->assertSame(md5(self::DF_USER.self::DF_KEY.$body['ref_id']), $body['sign']);
                $this->assertTrue($body['testing']);

                return match ($body['ref_id']) {
                    'REF-OK' => Http::response(['data' => ['ref_id' => 'REF-OK', 'status' => 'Sukses', 'rc' => '00', 'sn' => 'SN-OK-1', 'price' => 18000]], 200),
                    'REF-PENDING' => Http::response(['data' => ['ref_id' => 'REF-PENDING', 'status' => 'Pending', 'rc' => '03', 'message' => 'Transaksi Pending']], 200),
                    'REF-BAL' => Http::response(['data' => ['ref_id' => 'REF-BAL', 'status' => 'Gagal', 'rc' => '44', 'message' => 'Saldo tidak cukup']], 200),
                    default => Http::response(['data' => ['ref_id' => $body['ref_id'], 'status' => 'Gagal', 'rc' => '49', 'message' => 'Ref ID tidak unik']], 200),
                };
            },
        ]);

        $client = app(DigiflazzClient::class);

        $ok = $client->transaction(['ref_id' => 'REF-OK', 'buyer_sku_code' => 'ML86', 'customer_no' => '123456781234', 'max_price' => 18500]);
        $this->assertSame('00', $ok['rc']);
        $this->assertSame('SN-OK-1', $ok['sn']);

        $pending = $client->transaction(['ref_id' => 'REF-PENDING', 'buyer_sku_code' => 'ML86', 'customer_no' => '123456781234']);
        $this->assertSame('03', $pending['rc']);

        $bal = $client->transaction(['ref_id' => 'REF-BAL', 'buyer_sku_code' => 'ML86', 'customer_no' => '123456781234']);
        $this->assertSame('44', $bal['rc']);

        $this->assertCount(3, $seen);
        $this->assertSame(18500, $seen[0]['max_price']);
    }

    public function test_digiflazz_transaction_timeout_is_ambiguous_with_zero_http_retries(): void
    {
        $attempts = 0;

        Http::fake([
            'https://api.digiflazz.com/v1/transaction' => function () use (&$attempts) {
                $attempts++;
                throw new ConnectionException('cURL error 28: Operation timed out');
            },
        ]);

        try {
            app(DigiflazzClient::class)->transaction([
                'ref_id' => 'REF-TIMEOUT',
                'buyer_sku_code' => 'ML86',
                'customer_no' => '123456781234',
            ]);
            $this->fail('Expected DigiflazzException on timeout');
        } catch (DigiflazzException $e) {
            $this->assertNull($e->rc);
            $this->assertSame(1, $attempts, 'Transaction requests must never auto-retry at HTTP layer');
        }
    }

    public function test_digiflazz_webhook_enforces_size_signature_json_and_ref_id_guards(): void
    {
        // Oversized payload (> 64KB) -> 413
        $oversized = str_repeat('a', 70000);
        $this->call('POST', '/webhooks/digiflazz', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE' => 'sha1='.hash_hmac('sha1', $oversized, self::DF_WEBHOOK_SECRET),
        ], $oversized)->assertStatus(413);

        // Valid signature but missing data -> 422
        $noData = json_encode(['event' => 'update']);
        $this->call('POST', '/webhooks/digiflazz', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE' => 'sha1='.hash_hmac('sha1', $noData, self::DF_WEBHOOK_SECRET),
        ], $noData)->assertStatus(422);

        // Valid signature but invalid ref_id characters -> 422
        $badRef = json_encode(['data' => ['ref_id' => 'BAD REF; DROP TABLE', 'status' => 'Sukses']]);
        $this->call('POST', '/webhooks/digiflazz', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE' => 'sha1='.hash_hmac('sha1', $badRef, self::DF_WEBHOOK_SECRET),
        ], $badRef)->assertStatus(422);
    }

    public function test_duitku_timeout_and_5xx_raise_ambiguous_exception_while_4xx_redacts_secret(): void
    {
        Http::fake([
            'https://sandbox.duitku.com/webapi/api/merchant/v2/inquiry' => Http::sequence()
                ->whenEmpty(Http::response([], 500))
                ->pushStatus(503)
                ->push(['Message' => 'Bad key '.self::DUITKU_KEY], 400),
            'https://sandbox.duitku.com/webapi/api/merchant/transactionStatus' => function () {
                throw new ConnectionException('Connection timed out');
            },
        ]);

        $client = app(DuitkuClient::class);

        try {
            $client->createTransaction([
                'merchantOrderId' => 'ALG-503-1',
                'paymentAmount' => 15000,
                'paymentMethod' => 'SP',
                'email' => 'test@aligo.id',
            ]);
            $this->fail('Expected DuitkuAmbiguousException on 503');
        } catch (DuitkuAmbiguousException) {
            $this->assertTrue(true);
        }

        try {
            $client->createTransaction([
                'merchantOrderId' => 'ALG-400-1',
                'paymentAmount' => 15000,
                'paymentMethod' => 'SP',
                'email' => 'test@aligo.id',
            ]);
            $this->fail('Expected DuitkuException on 400');
        } catch (DuitkuException $e) {
            $this->assertStringNotContainsString(self::DUITKU_KEY, $e->getMessage());
            $this->assertStringContainsString('[REDACTED]', $e->getMessage());
        }

        $this->expectException(DuitkuAmbiguousException::class);
        $client->transactionStatus('ALG-TIMEOUT-1');
    }

    public function test_duitku_webhook_valid_v2_duplicate_retry_503_and_ip_allowlist(): void
    {
        $validPayload = [
            'merchantCode' => self::DUITKU_MERCHANT,
            'amount' => '24000',
            'merchantOrderId' => 'ALG-VERIFY-1',
            'paymentCode' => 'BC',
            'resultCode' => '00',
            'reference' => 'DSREF-VERIFY-1',
            'publisherOrderId' => 'PUB-VERIFY-1',
            'signature' => hash_hmac(
                'sha256',
                self::DUITKU_MERCHANT.'24000'.'ALG-VERIFY-1'.'DSREF-VERIFY-1'.'BC'.'00'.'PUB-VERIFY-1',
                self::DUITKU_KEY
            ),
        ];

        // 1. Oversized payload -> 413
        config(['duitku.callback_max_bytes' => 1024]);
        $this->call('POST', '/webhooks/duitku', [], [], [], [
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
        ], 'blob='.str_repeat('x', 1500))->assertStatus(413);
        config(['duitku.callback_max_bytes' => 65536]);

        // 2. IP allowlist blocks non-matching IP -> 403
        config(['duitku.callback_ips' => ['182.23.85.14']]);
        $this->post('/webhooks/duitku', $validPayload, [
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
            'REMOTE_ADDR' => '198.51.100.25',
        ])->assertStatus(403);
        config(['duitku.callback_ips' => []]);

        // 3. Valid V2 form-urlencoded callback + duplicate idempotency -> 200
        $mockPayments = Mockery::mock(PaymentService::class);
        $validLog = (new DuitkuCallback)->forceFill(['signature_valid' => true, 'applied' => true]);
        $mockPayments->shouldReceive('handleDuitkuCallback')
            ->twice()
            ->andReturn($validLog);
        $this->app->instance(PaymentService::class, $mockPayments);

        $this->post('/webhooks/duitku', $validPayload, ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->post('/webhooks/duitku', $validPayload, ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'])
            ->assertOk()
            ->assertJson(['success' => true]);

        // 4. Transient status verification failure -> 503 so Duitku retries
        $retryPayments = Mockery::mock(PaymentService::class);
        $retryPayments->shouldReceive('handleDuitkuCallback')
            ->once()
            ->andThrow(new DuitkuCallbackRetryException('Temporary Duitku 502'));
        $this->app->instance(PaymentService::class, $retryPayments);

        $this->post('/webhooks/duitku', $validPayload, ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'])
            ->assertStatus(503)
            ->assertJson(['success' => false]);
    }

    public function test_digiflazz_inquiry_sku_detection(): void
    {
        $this->assertTrue(DigiflazzCatalogSync::isInquirySku('Cek Nama Pelanggan PLN', 'plncek', 100));
        $this->assertTrue(DigiflazzCatalogSync::isInquirySku('PLN Inquiry', 'mlcek', 50));
        $this->assertFalse(DigiflazzCatalogSync::isInquirySku('86 Diamonds', 'ML86', 18000));
    }
}
