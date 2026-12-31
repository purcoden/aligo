<?php

namespace Tests\Feature;

use App\Models\ProviderWebhookLog;
use App\Models\ServiceCategory;
use App\Models\TransactionRefund;
use App\Models\VipService;
use App\Models\VipTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DigiflazzWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-digiflazz-webhook-secret-64chars-0123456789abcdef0123456789';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'digiflazz.webhook_secret' => self::SECRET,
            'digiflazz.fulfillment_enabled' => true,
        ]);

        Mail::fake();
    }

    private function createOrder(array $override = []): VipTransaction
    {
        $cat = ServiceCategory::firstOrCreate(
            ['kind' => 'game', 'name' => 'MOBILE LEGENDS'],
            ['label' => 'Mobile Legends', 'sort_order' => 1, 'is_active' => true]
        );

        $svc = VipService::firstOrCreate(
            ['code' => 'pre34881533'],
            [
                'kind'                => 'game',
                'provider'            => VipService::PROVIDER_DIGIFLAZZ,
                'service_category_id' => $cat->id,
                'category'            => 'MOBILE LEGENDS',
                'name'                => 'Mobile Legends Weekly Diamond Pass (Indonesia)',
                'price_basic'         => 28343,
                'price_premium'       => 28343,
                'price_special'       => 28343,
                'margin_type'         => 'flat',
                'margin_value'        => 857,
                'status'              => 'available',
                'is_active'           => true,
            ]
        );

        $ref = $override['reference'] ?? 'ALG261231WH0001';
        $providerRef = $override['provider_ref_id'] ?? ('FVR-' . $ref . '-R2');

        return VipTransaction::create(array_merge([
            'reference'        => $ref,
            'trx_id'           => $providerRef,
            'provider'         => VipService::PROVIDER_DIGIFLAZZ,
            'provider_ref_id'  => $providerRef,
            'provider_rc'      => '03',
            'provider_message' => 'Transaksi Pending',
            'kind'             => 'game',
            'vip_service_id'   => $svc->id,
            'service_code'     => $svc->code,
            'service_name'     => $svc->name,
            'target'           => '2320354267',
            'zone'             => '9527',
            'quantity'         => 1,
            'cost_price'       => 28343,
            'sell_price'       => 29200,
            'payment_amount'   => 29406,
            'status'           => VipTransaction::STATUS_PROCESSING,
            'payment_status'   => VipTransaction::PAY_PAID,
            'refund_status'    => VipTransaction::REFUND_NONE,
            'channel'          => VipTransaction::CHANNEL_WEB,
            'meta'             => [
                'provider_request' => [
                    'ref_id'         => $providerRef,
                    'buyer_sku_code' => $svc->code,
                    'customer_no'    => '23203542679527',
                    'max_price'      => 28343,
                ],
                'provider_dispatch' => [
                    'state' => VipTransaction::DISPATCH_ACCEPTED,
                    'at'    => now()->toIso8601String(),
                    'rc'    => '03',
                ],
            ],
        ], $override));
    }

    private function sendWebhook(array $payload, ?string $signature = null, string $event = 'update')
    {
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $sig = $signature ?? ('sha1=' . hash_hmac('sha1', $raw, self::SECRET));

        $headers = [
            'CONTENT_TYPE'        => 'application/json',
            'HTTP_USER_AGENT'     => 'Digiflazz-Hookshot',
            'HTTP_X_DIGIFLAZZ_EVENT' => $event,
        ];
        if ($sig !== '') {
            $headers['HTTP_X_HUB_SIGNATURE'] = $sig;
        }

        return $this->call('POST', route('webhooks.digiflazz'), [], [], [], $headers, $raw);
    }

    public function test_valid_signature_success_callback_finalizes_order_and_cancels_pending_refund(): void
    {
        $tx = $this->createOrder(['refund_status' => VipTransaction::REFUND_PENDING]);
        TransactionRefund::create([
            'vip_transaction_id' => $tx->id,
            'idempotency_key'    => "refund:{$tx->id}:v1",
            'mode'               => TransactionRefund::MODE_MANUAL,
            'status'             => TransactionRefund::STATUS_PENDING,
            'amount'             => 29406,
            'reason'             => 'Gagal attempt sebelumnya',
            'actor_name'         => 'Sistem',
        ]);

        $res = $this->sendWebhook([
            'data' => [
                'ref_id'           => $tx->provider_ref_id,
                'customer_no'      => '23203542679527',
                'buyer_sku_code'   => 'pre34881533',
                'status'           => 'Sukses',
                'rc'               => '00',
                'message'          => 'Transaksi Sukses',
                'sn'               => 'SN-WDP-123456',
                'price'            => 28343,
                'buyer_last_saldo' => 144591,
            ],
        ]);

        $res->assertOk()->assertJsonPath('message', 'applied');

        $tx->refresh();
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $tx->status);
        $this->assertSame('00', $tx->provider_rc);
        $this->assertSame('SN-WDP-123456', $tx->provider_sn);
        $this->assertSame(VipTransaction::REFUND_NONE, $tx->refund_status);
        $this->assertDatabaseMissing('transaction_refunds', [
            'vip_transaction_id' => $tx->id,
            'status'             => TransactionRefund::STATUS_PENDING,
        ]);
        $this->assertSame(1, ProviderWebhookLog::where('vip_transaction_id', $tx->id)->where('applied', true)->count());
    }

    public function test_valid_signature_failed_callback_marks_error_and_queues_pending_refund(): void
    {
        $tx = $this->createOrder(['reference' => 'ALG261231WH0002']);

        $res = $this->sendWebhook([
            'data' => [
                'ref_id'         => $tx->provider_ref_id,
                'customer_no'    => '23203542679527',
                'buyer_sku_code' => 'pre34881533',
                'status'         => 'Gagal',
                'rc'             => '02',
                'message'        => 'Transaksi Gagal',
                'sn'             => '',
                'price'          => 28343,
            ],
        ]);

        $res->assertOk()->assertJsonPath('message', 'applied');

        $tx->refresh();
        $this->assertSame(VipTransaction::STATUS_ERROR, $tx->status);
        $this->assertSame('02', $tx->provider_rc);
        $this->assertSame(VipTransaction::REFUND_PENDING, $tx->refund_status);
    }

    public function test_valid_signature_pending_callback_keeps_processing(): void
    {
        $tx = $this->createOrder(['reference' => 'ALG261231WH0003']);

        $res = $this->sendWebhook([
            'data' => [
                'ref_id'         => $tx->provider_ref_id,
                'customer_no'    => '23203542679527',
                'buyer_sku_code' => 'pre34881533',
                'status'         => 'Pending',
                'rc'             => '03',
                'message'        => 'Transaksi Pending',
                'sn'             => '',
            ],
        ]);

        $res->assertOk();
        $tx->refresh();
        $this->assertSame(VipTransaction::STATUS_PROCESSING, $tx->status);
        $this->assertFalse($tx->is_final);
    }

    public function test_invalid_missing_or_wrong_prefix_signature_is_rejected_with_401_and_never_mutates_order(): void
    {
        $tx = $this->createOrder(['reference' => 'ALG261231WH0004']);
        $payload = [
            'data' => [
                'ref_id'         => $tx->provider_ref_id,
                'customer_no'    => '23203542679527',
                'buyer_sku_code' => 'pre34881533',
                'status'         => 'Sukses',
                'rc'             => '00',
                'message'        => 'Transaksi Sukses',
                'sn'             => 'FAKE-SN',
            ],
        ];
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);

        // 1. Missing X-Hub-Signature
        $this->sendWebhook($payload, '')->assertStatus(401);

        // 2. Wrong secret
        $wrongSig = 'sha1=' . hash_hmac('sha1', $raw, 'wrong-secret');
        $this->sendWebhook($payload, $wrongSig)->assertStatus(401);

        // 3. Missing sha1= prefix
        $rawHexOnly = hash_hmac('sha1', $raw, self::SECRET);
        $this->sendWebhook($payload, $rawHexOnly)->assertStatus(401);

        $tx->refresh();
        $this->assertSame(VipTransaction::STATUS_PROCESSING, $tx->status);
        $this->assertNull($tx->provider_sn);
        $this->assertSame(0, ProviderWebhookLog::count());
    }

    public function test_duplicate_and_post_final_callbacks_are_idempotent_and_do_not_overwrite_final_status(): void
    {
        $tx = $this->createOrder(['reference' => 'ALG261231WH0005']);

        $successPayload = [
            'data' => [
                'ref_id'         => $tx->provider_ref_id,
                'customer_no'    => '23203542679527',
                'buyer_sku_code' => 'pre34881533',
                'status'         => 'Sukses',
                'rc'             => '00',
                'message'        => 'Transaksi Sukses',
                'sn'             => 'SN-FINAL-OK',
            ],
        ];

        $this->sendWebhook($successPayload)->assertOk()->assertJsonPath('message', 'applied');

        // Callback duplikat Sukses -> duplicate
        $this->sendWebhook($successPayload)->assertOk()->assertJsonPath('message', 'duplicate');

        // Callback Gagal setelah final Sukses -> duplicate (tidak menimpa status final!)
        $failedPayload = [
            'data' => [
                'ref_id'         => $tx->provider_ref_id,
                'customer_no'    => '23203542679527',
                'buyer_sku_code' => 'pre34881533',
                'status'         => 'Gagal',
                'rc'             => '02',
                'message'        => 'Transaksi Gagal',
                'sn'             => '',
            ],
        ];
        $this->sendWebhook($failedPayload)->assertOk()->assertJsonPath('message', 'duplicate');

        $tx->refresh();
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $tx->status);
        $this->assertSame('SN-FINAL-OK', $tx->provider_sn);
    }

    public function test_stale_provider_ref_callback_is_ignored_and_never_touches_active_ref(): void
    {
        $tx = $this->createOrder([
            'reference'       => 'ALG261231WH0006',
            'provider_ref_id' => 'FVR-ALG261231WH0006-R2',
        ]);

        $res = $this->sendWebhook([
            'data' => [
                'ref_id'         => 'FVR-ALG261231WH0006-R1',
                'customer_no'    => '23203542679527',
                'buyer_sku_code' => 'pre34881533',
                'status'         => 'Gagal',
                'rc'             => '02',
                'message'        => 'Transaksi Gagal',
                'sn'             => '',
            ],
        ]);

        $res->assertOk()->assertJsonPath('message', 'Accepted, no matching order.');

        $tx->refresh();
        $this->assertSame(VipTransaction::STATUS_PROCESSING, $tx->status);
        $this->assertSame('FVR-ALG261231WH0006-R2', $tx->provider_ref_id);
    }
}
