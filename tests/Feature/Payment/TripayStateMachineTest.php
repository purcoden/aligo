<?php

namespace Tests\Feature\Payment;

use App\Models\VipTransaction;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Transisi status pembayaran Tripay -> fulfillment. Yang dijaga: return URL
 * bukan bukti bayar, expired/failed/refund tidak pernah memicu order ke
 * provider, dan bayar terlambat hanya diakui bila gateway mengonfirmasi.
 */
class TripayStateMachineTest extends TestCase
{
    use BuildsPaymentFixtures;

    private const PAY_REF = 'ALG-SM-1';
    private const TRIPAY_REF = 'T-SM-1';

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

    private function detail(string $status): array
    {
        return ['reference' => self::TRIPAY_REF, 'merchant_ref' => self::PAY_REF, 'amount' => 11000, 'status' => $status, 'paid_at' => time()];
    }

    private function sendCallback(string $status)
    {
        $raw = json_encode([
            'reference' => self::TRIPAY_REF, 'merchant_ref' => self::PAY_REF, 'payment_method_code' => 'BRIVA',
            'total_amount' => 11000, 'status' => $status, 'paid_at' => time(),
        ]);

        return $this->call('POST', '/webhooks/tripay', [], [], [], [
            'CONTENT_TYPE'              => 'application/json',
            'HTTP_X_CALLBACK_SIGNATURE' => hash_hmac('sha256', $raw, 'tp-private'),
            'HTTP_X_CALLBACK_EVENT'     => 'payment_status',
        ], $raw);
    }

    public function test_visiting_the_return_url_is_not_proof_of_payment(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail('UNPAID'));
        $t = $this->unpaid();

        $this->get(route('storefront.payment.show', $t->reference) . '?status=PAID&tripay_status=PAID&merchant_ref=' . self::PAY_REF)->assertOk();
        $this->getJson(route('storefront.payment.status', $t->reference) . '?status=PAID')->assertOk();

        $t->refresh();
        $this->assertSame(VipTransaction::PAY_UNPAID, $t->payment_status);
        $this->assertSame(VipTransaction::STATUS_UNPAID, $t->status);
        $this->assertSame(0, $this->orderCalls);
    }

    /** @return array<string, array{0: string}> */
    public static function nonPaidOutcomes(): array
    {
        return ['expired' => ['EXPIRED'], 'failed' => ['FAILED'], 'refund' => ['REFUND']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('nonPaidOutcomes')]
    public function test_expired_failed_and_refund_never_send_an_order_to_the_provider(string $status): void
    {
        $this->fakeProvider('accept', 'success', $this->detail($status));
        $t = $this->unpaid();

        $this->sendCallback($status)->assertOk();

        $this->assertSame(0, $this->orderCalls);
        $this->assertNull($t->refresh()->trx_id);
        $this->assertNotSame(VipTransaction::PAY_PAID, $t->payment_status);
        $this->assertNotSame(VipTransaction::STATUS_SUCCESS, $t->status);
    }

    public function test_late_paid_callback_after_expiry_is_accepted_only_when_the_gateway_confirms_it(): void
    {
        $t = $this->unpaid(['status' => VipTransaction::STATUS_CANCELED, 'payment_status' => VipTransaction::PAY_EXPIRED]);

        // Gateway TIDAK membenarkan: callback lunas (mis. dipalsukan) tidak diterima.
        $this->fakeProvider('accept', 'success', $this->detail('EXPIRED'));
        $this->sendCallback('PAID')->assertOk();
        $this->assertSame(VipTransaction::PAY_EXPIRED, $t->refresh()->payment_status);
        $this->assertSame(0, $this->orderCalls);

        // Gateway membenarkan: pembayaran terlambat diakui dan dipenuhi SEKALI.
        $this->fakeProvider('accept', 'success', $this->detail('PAID'));
        $this->sendCallback('PAID')->assertOk();
        $this->sendCallback('PAID')->assertOk();

        $this->assertSame(VipTransaction::PAY_PAID, $t->refresh()->payment_status);
        $this->assertSame(1, $this->orderCalls);
    }

    public function test_a_later_failed_or_expired_callback_cannot_undo_a_paid_order(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail('PAID'));
        $t = $this->unpaid();

        $this->sendCallback('PAID')->assertOk();
        $this->sendCallback('FAILED')->assertOk();
        $this->sendCallback('EXPIRED')->assertOk();

        $this->assertSame(VipTransaction::PAY_PAID, $t->refresh()->payment_status);
        $this->assertSame(1, $this->orderCalls);
    }

    public function test_a_late_paid_callback_cannot_revive_a_refunded_order(): void
    {
        $this->fakeProvider('accept', 'success', $this->detail('PAID'));
        $t = $this->unpaid(['status' => VipTransaction::STATUS_CANCELED, 'payment_status' => VipTransaction::PAY_REFUND]);

        $this->sendCallback('PAID')->assertOk();

        $this->assertSame(VipTransaction::PAY_REFUND, $t->refresh()->payment_status);
        $this->assertSame(0, $this->orderCalls);
    }
}
