<?php

namespace Tests\Feature\Payment;

use App\Models\TripayCallback;
use App\Models\VipTransaction;
use App\Services\Payment\PaymentService;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Webhook Tripay membalas dulu; order ke VIP Reseller dijalankan SESUDAH respons
 * (Illuminate\Support\defer). Kode fulfill-nya sama, jadi idempotensi dan
 * proteksi order ganda harus tetap utuh.
 */
class TripayWebhookDeferredFulfillmentTest extends TestCase
{
    use BuildsPaymentFixtures;

    private const PAY_REF = 'ALG-PAYREF-D';
    private const TRIPAY_REF = 'T-REF-D';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();
    }

    private function unpaid(): VipTransaction
    {
        return $this->paidTransaction([
            'status'            => VipTransaction::STATUS_UNPAID,
            'payment_status'    => VipTransaction::PAY_UNPAID,
            'payment_reference' => self::PAY_REF,
            'payment_amount'    => 11000,
            'paid_at'           => null,
            'meta'              => ['tripay_reference' => self::TRIPAY_REF],
        ]);
    }

    /** @return array<string, mixed> */
    private function detail(): array
    {
        return [
            'reference' => self::TRIPAY_REF, 'merchant_ref' => self::PAY_REF, 'amount' => 11000,
            'status' => 'PAID', 'payment_method_code' => 'BRIVA', 'paid_at' => time(),
        ];
    }

    private function paidBody(): string
    {
        return json_encode([
            'reference' => self::TRIPAY_REF, 'merchant_ref' => self::PAY_REF,
            'payment_method_code' => 'BRIVA', 'total_amount' => 11000, 'status' => 'PAID', 'paid_at' => time(),
        ]);
    }

    private function callbackDirect(): TripayCallback
    {
        $raw = $this->paidBody();

        return app(PaymentService::class)->handleCallback($raw, hash_hmac('sha256', $raw, 'tp-private'), 'payment_status', '127.0.0.1');
    }

    private function deferred(): DeferredCallbackCollection
    {
        return app(DeferredCallbackCollection::class);
    }

    public function test_service_marks_paid_but_does_not_call_the_provider_before_the_response_is_sent(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail());
        $t = $this->unpaid();

        $log = $this->callbackDirect();

        $this->assertTrue($log->applied);
        $this->assertSame(VipTransaction::PAY_PAID, $t->refresh()->payment_status, 'Status lunas tercatat sebelum balasan.');
        $this->assertSame(0, $this->orderCalls, 'Order ke provider BELUM dikirim saat balasan dibuat.');
        $this->assertNull($t->trx_id);
        $this->assertCount(1, $this->deferred(), 'Fulfillment ditunda sampai sesudah respons.');

        $this->deferred()->invoke();

        $this->assertSame(1, $this->orderCalls);
        $this->assertNotNull($t->refresh()->trx_id);
    }

    public function test_duplicate_callbacks_before_the_deferred_work_runs_still_send_exactly_one_order(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail());
        $t = $this->unpaid();

        $this->callbackDirect();
        $this->callbackDirect(); // provider mengirim ulang sebelum yang pertama sempat jalan
        $this->callbackDirect();

        $this->assertSame(0, $this->orderCalls);

        $this->deferred()->invoke();

        $this->assertSame(1, $this->orderCalls, 'Satu transaksi = satu order, walau tiga pekerjaan tertunda.');
        $this->assertNotNull($t->refresh()->trx_id);
    }

    public function test_http_callback_replies_success_and_fulfills_after_the_response(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail());
        $t = $this->unpaid();

        $raw = $this->paidBody();
        $this->call('POST', '/webhooks/tripay', [], [], [], [
            'CONTENT_TYPE'              => 'application/json',
            'HTTP_X_CALLBACK_SIGNATURE' => hash_hmac('sha256', $raw, 'tp-private'),
            'HTTP_X_CALLBACK_EVENT'     => 'payment_status',
        ], $raw)->assertOk()->assertExactJson(['success' => true]);

        $this->assertSame(1, $this->orderCalls, 'Setelah respons (terminate) order tetap terkirim.');
        $this->assertNotNull($t->refresh()->trx_id);
    }

    public function test_http_duplicate_callbacks_stay_idempotent(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail());
        $t = $this->unpaid();
        $raw = $this->paidBody();

        for ($i = 0; $i < 3; $i++) {
            $this->call('POST', '/webhooks/tripay', [], [], [], [
                'CONTENT_TYPE'              => 'application/json',
                'HTTP_X_CALLBACK_SIGNATURE' => hash_hmac('sha256', $raw, 'tp-private'),
                'HTTP_X_CALLBACK_EVENT'     => 'payment_status',
            ], $raw)->assertOk()->assertJson(['success' => true]);
        }

        $this->assertSame(1, $this->orderCalls);
        $this->assertSame(VipTransaction::PAY_PAID, $t->refresh()->payment_status);
    }

    public function test_provider_timeout_after_the_response_does_not_change_the_reply_and_stays_ambiguous(): void
    {
        $this->fakeProvider('timeout_after_accept', 'success', $this->detail());
        $t = $this->unpaid();
        $raw = $this->paidBody();

        $this->call('POST', '/webhooks/tripay', [], [], [], [
            'CONTENT_TYPE'              => 'application/json',
            'HTTP_X_CALLBACK_SIGNATURE' => hash_hmac('sha256', $raw, 'tp-private'),
            'HTTP_X_CALLBACK_EVENT'     => 'payment_status',
        ], $raw)->assertOk()->assertExactJson(['success' => true]);

        $t->refresh();
        $this->assertSame(VipTransaction::PAY_PAID, $t->payment_status);
        $this->assertSame(VipTransaction::DISPATCH_AMBIGUOUS, $t->dispatch_state);
        $this->assertSame(1, $this->orderCalls);
    }

    public function test_invalid_signature_registers_no_deferred_fulfillment(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail());
        $this->unpaid();

        app(PaymentService::class)->handleCallback($this->paidBody(), 'salah', 'payment_status', '127.0.0.1');

        $this->assertCount(0, $this->deferred());
        $this->assertSame(0, $this->orderCalls);
    }

    public function test_reconcile_path_stays_synchronous_and_registers_nothing_deferred(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail());
        $t = $this->unpaid();

        app(PaymentService::class)->syncFromGateway($t);

        $this->assertCount(0, $this->deferred());
        $this->assertSame(1, $this->orderCalls);
        $this->assertNotNull($t->refresh()->trx_id);
    }
}
