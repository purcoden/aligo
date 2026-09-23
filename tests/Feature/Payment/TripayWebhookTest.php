<?php

namespace Tests\Feature\Payment;

use App\Models\TripayCallback;
use App\Models\VipTransaction;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Regresi webhook Tripay + jalur pembayaran -> fulfillment.
 */
class TripayWebhookTest extends TestCase
{
    use BuildsPaymentFixtures;

    private const PAY_REF = 'ALG-PAYREF-1';
    private const TRIPAY_REF = 'T-REF-1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();
    }

    private function unpaid(array $overrides = []): VipTransaction
    {
        return $this->paidTransaction(array_merge([
            'status'            => VipTransaction::STATUS_UNPAID,
            'payment_status'    => VipTransaction::PAY_UNPAID,
            'payment_reference' => self::PAY_REF,
            'payment_amount'    => 11000,
            'paid_at'           => null,
            'meta'              => ['tripay_reference' => self::TRIPAY_REF],
        ], $overrides));
    }

    /** @param array<string, mixed> $override */
    private function detail(array $override = []): array
    {
        return array_merge([
            'reference' => self::TRIPAY_REF, 'merchant_ref' => self::PAY_REF, 'amount' => 11000,
            'status' => 'PAID', 'payment_method_code' => 'BRIVA', 'paid_at' => time(),
        ], $override);
    }

    /** @param array<string, mixed> $body */
    private function send(array $body, ?string $signature = null, string $event = 'payment_status')
    {
        $raw = json_encode($body);
        $signature ??= hash_hmac('sha256', $raw, 'tp-private');

        return $this->call('POST', '/webhooks/tripay', [], [], [], [
            'CONTENT_TYPE'             => 'application/json',
            'HTTP_X_CALLBACK_SIGNATURE' => $signature,
            'HTTP_X_CALLBACK_EVENT'     => $event,
        ], $raw);
    }

    private function paidBody(array $override = []): array
    {
        return array_merge([
            'reference' => self::TRIPAY_REF, 'merchant_ref' => self::PAY_REF,
            'payment_method_code' => 'BRIVA', 'total_amount' => 11000, 'status' => 'PAID', 'paid_at' => time(),
        ], $override);
    }

    // 10. Regresi ------------------------------------------------------------------

    public function test_valid_paid_callback_settles_and_fulfills_exactly_once(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail());
        $t = $this->unpaid();

        $this->send($this->paidBody())->assertOk()->assertJson(['success' => true]);

        $t->refresh();
        $this->assertSame(VipTransaction::PAY_PAID, $t->payment_status);
        $this->assertNotNull($t->trx_id);
        $this->assertSame(1, $this->orderCalls);
        $this->assertSame(1, TripayCallback::count());

        // Callback ganda (Tripay mengirim ulang) tidak boleh memesan lagi.
        $this->send($this->paidBody())->assertOk();
        $this->send($this->paidBody())->assertOk();

        $this->assertSame(1, $this->orderCalls);
    }

    public function test_invalid_signature_is_rejected_before_anything_is_stored(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail());
        $t = $this->unpaid();

        $this->send($this->paidBody(), 'bukan-signature-yang-benar')->assertStatus(403);

        $this->assertSame(0, TripayCallback::count(), 'Payload dengan signature salah tidak boleh disimpan.');
        $this->assertSame(VipTransaction::PAY_UNPAID, $t->refresh()->payment_status);
        $this->assertSame(0, $this->orderCalls);
    }

    public function test_non_payment_events_are_ignored(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail());
        $t = $this->unpaid();

        $this->send($this->paidBody(), null, 'something_else')->assertOk();

        $this->assertSame(VipTransaction::PAY_UNPAID, $t->refresh()->payment_status);
        $this->assertSame(0, $this->orderCalls);
    }

    // 11. Manipulasi nominal -------------------------------------------------------

    public function test_amount_tampering_is_rejected_using_the_gateway_detail(): void
    {
        // Callback (bertanda tangan) mengaku lunas, tetapi jumlah resmi di Tripay lebih kecil.
        $this->fakeProvider('accept', 'success', $this->detail(['amount' => 1000]));
        $t = $this->unpaid();

        $this->send($this->paidBody(['total_amount' => 11000]))->assertOk();

        $this->assertSame(VipTransaction::PAY_UNPAID, $t->refresh()->payment_status);
        $this->assertSame(0, $this->orderCalls);
        $this->assertStringContainsString('tidak sama dengan tagihan', (string) TripayCallback::first()->note);
    }

    public function test_paid_callback_is_ignored_when_gateway_says_unpaid(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail(['status' => 'UNPAID']));
        $t = $this->unpaid();

        $this->send($this->paidBody())->assertOk();

        $this->assertSame(VipTransaction::PAY_UNPAID, $t->refresh()->payment_status);
        $this->assertSame(0, $this->orderCalls);
    }

    public function test_callback_for_another_bill_or_reference_cannot_touch_the_order(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail());
        $t = $this->unpaid();

        // reference Tripay tidak cocok dengan tagihan aktif
        $this->send($this->paidBody(['reference' => 'T-LAMA']))->assertOk();
        // merchant_ref tidak dikenal
        $this->send($this->paidBody(['merchant_ref' => 'TIDAK-ADA']))->assertOk();

        $this->assertSame(VipTransaction::PAY_UNPAID, $t->refresh()->payment_status);
        $this->assertSame(0, $this->orderCalls);
    }

    public function test_detail_belonging_to_a_different_merchant_ref_is_not_trusted(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail(['merchant_ref' => 'ORDER-LAIN']));
        $t = $this->unpaid();

        $this->send($this->paidBody())->assertOk();

        $this->assertSame(VipTransaction::PAY_UNPAID, $t->refresh()->payment_status);
        $this->assertSame(0, $this->orderCalls);
    }

    // Kegagalan fulfillment setelah lunas ------------------------------------------

    public function test_paid_callback_after_ambiguous_dispatch_does_not_send_again(): void
    {
        $this->fakeProvider('timeout_after_accept', 'success', $this->detail());
        $t = $this->unpaid();

        $this->send($this->paidBody())->assertOk()->assertJson(['success' => true]);

        $t->refresh();
        $this->assertSame(VipTransaction::PAY_PAID, $t->payment_status, 'Pembayaran tetap lunas.');
        $this->assertSame(VipTransaction::DISPATCH_AMBIGUOUS, $t->dispatch_state);
        $this->assertSame(1, $this->orderCalls);

        $this->send($this->paidBody())->assertOk();
        $this->send($this->paidBody())->assertOk();

        $this->assertSame(1, $this->orderCalls, 'Callback ulang tidak boleh memesan ulang saat hasil sebelumnya ambigu.');
    }

    public function test_repeat_paid_callback_recovers_an_order_that_was_never_dispatched(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail());
        // Sudah lunas di database tetapi proses mati sebelum dikirim ke provider.
        $t = $this->paidTransaction([
            'payment_reference' => self::PAY_REF,
            'meta'              => ['tripay_reference' => self::TRIPAY_REF],
        ]);

        $this->send($this->paidBody())->assertOk();

        $this->assertNotNull($t->refresh()->trx_id);
        $this->assertSame(1, $this->orderCalls);
    }

    // Refund / expired --------------------------------------------------------------

    public function test_refund_after_fulfillment_keeps_the_provider_history(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail());
        $t = $this->unpaid();
        $this->send($this->paidBody())->assertOk();
        $trxId = $t->refresh()->trx_id;
        $this->assertNotNull($trxId);

        $this->fakeProvider('accept', 'success', $this->detail(['status' => 'REFUND']));
        $this->send($this->paidBody(['status' => 'REFUND']))->assertOk();

        $t->refresh();
        $this->assertSame(VipTransaction::PAY_REFUND, $t->payment_status);
        $this->assertSame($trxId, $t->trx_id, 'Riwayat pemenuhan provider tidak boleh hilang.');
        $this->assertNotSame(VipTransaction::STATUS_CANCELED, $t->status);
        $this->assertTrue((bool) data_get($t->meta, 'refund.after_provider_order'));

        // PAID lama yang tiba belakangan tidak menghidupkan lagi.
        $this->fakeProvider('accept', 'success', $this->detail());
        $this->send($this->paidBody())->assertOk();
        $this->assertSame(VipTransaction::PAY_REFUND, $t->refresh()->payment_status);
        $this->assertSame(0, $this->orderCalls, 'Tidak ada order baru setelah fakeProvider() mereset penghitung.');
    }

    public function test_refund_before_fulfillment_cancels_and_blocks_delivery(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail(['status' => 'REFUND']));
        $t = $this->paidTransaction([
            'payment_reference' => self::PAY_REF,
            'meta'              => ['tripay_reference' => self::TRIPAY_REF],
            'paid_at'           => now(),
        ]);

        $this->send($this->paidBody(['status' => 'REFUND']))->assertOk();

        $t->refresh();
        $this->assertSame(VipTransaction::PAY_REFUND, $t->payment_status);
        $this->assertSame(VipTransaction::STATUS_CANCELED, $t->status);

        $this->expectException(\App\Services\Vipayment\VipaymentDispatchBlockedException::class);
        app(\App\Services\Vipayment\OrderService::class)->fulfill($t);
    }

    public function test_expired_callback_cancels_unpaid_but_never_downgrades_a_paid_order(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail(['status' => 'EXPIRED']));
        $unpaid = $this->unpaid();
        $this->send($this->paidBody(['status' => 'EXPIRED']))->assertOk();
        $this->assertSame(VipTransaction::PAY_EXPIRED, $unpaid->refresh()->payment_status);
        $this->assertSame(VipTransaction::STATUS_CANCELED, $unpaid->status);

        $paid = $this->paidTransaction([
            'payment_reference' => 'PAID-ONE', 'meta' => ['tripay_reference' => 'T-PAID-ONE'], 'trx_id' => 'TRX-OK',
        ]);
        $this->send($this->paidBody(['reference' => 'T-PAID-ONE', 'merchant_ref' => 'PAID-ONE', 'status' => 'EXPIRED']))->assertOk();
        $this->assertSame(VipTransaction::PAY_PAID, $paid->refresh()->payment_status);
    }
}
