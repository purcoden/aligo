<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\VipTransaction;
use App\Services\Payment\PaymentService;
use App\Services\Payment\TransactionRefundService;
use App\Support\CustomerOrderStatus;
use App\Support\CustomerOrderSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class TransactionRefundReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private function createPaidFailedTransaction(?Customer $customer = null): VipTransaction
    {
        return VipTransaction::create([
            'reference'        => 'ALG2612191738279R2I73VG21',
            'trx_id'           => null,
            'provider'         => 'digiflazz',
            'kind'             => 'prepaid',
            'service_code'     => 'yellow1',
            'service_name'     => 'Indosat Yellow 1 GB 1 Hari',
            'target'           => '085856368653',
            'quantity'         => 1,
            'cost_price'       => 6005,
            'sell_price'       => 6400,
            'status'           => VipTransaction::STATUS_ERROR,
            'note'             => 'RC 43: Produk sedang Gangguan (Non Aktif)',
            'provider_message' => 'Produk sedang Gangguan (Non Aktif)',
            'customer_id'      => $customer?->id,
            'customer_name'    => 'Test Buyer',
            'customer_email'   => 'buyer@example.com',
            'customer_phone'   => '085856368653',
            'channel'          => VipTransaction::CHANNEL_WEB,
            'payment_status'   => VipTransaction::PAY_PAID,
            'payment_gateway'  => VipTransaction::GATEWAY_DUITKU,
            'payment_reference'=> 'ALG2612191738279R2I73VG21-1',
            'payment_method'   => 'DA',
            'payment_amount'   => 6528,
            'payment_fee'      => 128,
            'payment_group'    => VipTransaction::GROUP_EWALLET,
            'paid_at'          => Carbon::parse('2026-12-19 17:38:44', 'Asia/Jakarta'),
            'meta'             => [
                'duitku_reference' => 'D25083264KK1U0LM0MD3AWZ',
                'attention'        => [
                    'reason' => 'provider_rejected',
                    'detail' => 'Digiflazz menolak pesanan (RC 43).',
                ],
            ],
        ]);
    }

    public function test_manual_refund_preserves_payment_and_fulfillment_statuses_and_updates_customer_views(): void
    {
        $customer = Customer::create([
            'name'     => 'Pembeli Uji',
            'username' => 'pembeliuji',
            'email'    => 'pembeli@example.com',
            'phone'    => '085856368653',
            'password' => bcrypt('Secret123!'),
        ]);

        $tx = $this->createPaidFailedTransaction($customer);

        // Before refund: CustomerOrderSummary counts it in spent
        $beforeSummary = CustomerOrderSummary::for($customer);
        $this->assertSame(6400, $beforeSummary['spent']);

        $service = app(TransactionRefundService::class);
        $result = $service->record($tx, [
            'mode'        => VipTransaction::REFUND_MODE_MANUAL,
            'amount'      => 6528,
            'method'      => 'dana_manual',
            'reference'   => 'REF-OWNER-20261227-001',
            'actor_name'  => 'Owner ALIGO',
            'reason'      => 'Fulfillment Digiflazz ditolak RC 43 (produk gangguan); refund manual ke pelanggan.',
            'refunded_at' => '2026-12-27 10:00:00',
        ]);

        $this->assertTrue($result['recorded']);
        $this->assertFalse($result['already_refunded']);

        $tx->refresh();

        // 3 statuses strictly separated — payment_status & fulfillment status NOT overwritten!
        $this->assertSame(VipTransaction::PAY_PAID, $tx->payment_status);
        $this->assertSame(VipTransaction::STATUS_ERROR, $tx->status);
        $this->assertSame(VipTransaction::REFUND_REFUNDED, $tx->refund_status);
        $this->assertTrue($tx->isRefunded());
        $this->assertSame('manual', $tx->refund_mode);
        $this->assertSame(6528, (int) $tx->refund_amount);
        $this->assertSame('dana_manual', $tx->refund_method);
        $this->assertSame('REF-OWNER-20261227-001', $tx->refund_reference);
        $this->assertSame('Owner ALIGO', $tx->refund_actor_name);
        $this->assertNotNull(data_get($tx->meta, 'attention.resolved_at'));

        // Customer status displays "Dana Dikembalikan"
        $uiStatus = CustomerOrderStatus::resolve($tx);
        $this->assertSame('Dana Dikembalikan', $uiStatus['label']);
        $this->assertSame(CustomerOrderStatus::TONE_INFO, $uiStatus['tone']);

        // CustomerOrderSummary excludes refunded transaction from spent
        $afterSummary = CustomerOrderSummary::for($customer);
        $this->assertSame(0, $afterSummary['spent']);

        // Refund audit summary for admin modal
        $summary = $tx->refundAuditSummary();
        $this->assertNotNull($summary);
        $this->assertSame(6528, $summary['amount']);
        $this->assertSame('REF-OWNER-20261227-001', $summary['reference']);
    }

    public function test_double_refund_is_blocked_and_idempotent_mode_returns_no_op(): void
    {
        $tx = $this->createPaidFailedTransaction();
        $service = app(TransactionRefundService::class);

        $service->record($tx, [
            'mode'       => VipTransaction::REFUND_MODE_AUTOMATIC,
            'amount'     => 6528,
            'method'     => 'duitku_gateway',
            'reference'  => 'AUTO-REF-001',
            'actor_name' => 'Sistem Gateway',
            'reason'     => 'Refund otomatis gateway.',
        ]);

        // Non-idempotent second attempt MUST throw
        try {
            $service->record($tx, [
                'mode'       => VipTransaction::REFUND_MODE_MANUAL,
                'amount'     => 6528,
                'method'     => 'dana_manual',
                'reference'  => 'DUP-REF-002',
                'actor_name' => 'Admin',
                'reason'     => 'Percobaan ganda.',
            ]);
            $this->fail('Seharusnya menolak refund kedua.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('sudah berstatus refund', $e->getMessage());
        }

        // Idempotent second attempt returns already_refunded=true without modifying original reference
        $idem = $service->record($tx, [
            'mode'       => VipTransaction::REFUND_MODE_AUTOMATIC,
            'amount'     => 6528,
            'method'     => 'duitku_gateway',
            'reference'  => 'AUTO-REF-002',
            'actor_name' => 'Sistem Gateway',
            'reason'     => 'Callback duplikat.',
            'idempotent' => true,
        ]);

        $this->assertFalse($idem['recorded']);
        $this->assertTrue($idem['already_refunded']);
        $this->assertSame('AUTO-REF-001', $tx->fresh()->refund_reference);
    }

    public function test_duplicate_duitku_paid_callback_after_refund_never_retriggers_fulfillment(): void
    {
        Queue::fake();

        config([
            'duitku.merchant_code'          => 'D25083',
            'duitku.api_key'                => 'test-duitku-key',
            'duitku.is_production'          => false,
            'duitku.mode'                   => 'sandbox',
            'duitku.signature_version'      => '2',
            'duitku.callback_ips'           => [],
            'digiflazz.fulfillment_enabled' => true,
        ]);

        $tx = $this->createPaidFailedTransaction();
        app(TransactionRefundService::class)->record($tx, [
            'mode'       => VipTransaction::REFUND_MODE_MANUAL,
            'amount'     => 6528,
            'method'     => 'dana_manual',
            'reference'  => 'REF-OWNER-001',
            'actor_name' => 'Owner',
            'reason'     => 'Refund manual RC 43.',
        ]);

        Http::fake([
            '*transactionStatus*' => Http::response([
                'merchantOrderId' => 'ALG2612191738279R2I73VG21-1',
                'reference'       => 'D25083264KK1U0LM0MD3AWZ',
                'amount'          => '6528',
                'statusCode'      => '00',
                'statusMessage'   => 'SUCCESS',
            ], 200),
        ]);

        $pubId = 'DA267Z8POLYNOUW4WM5';
        $sig = hash_hmac('sha256', 'D250836528ALG2612191738279R2I73VG21-1D25083264KK1U0LM0MD3AWZDA00' . $pubId, 'test-duitku-key');

        $this->post(route('webhooks.duitku'), [
            'merchantCode'     => 'D25083',
            'amount'           => '6528',
            'merchantOrderId'  => 'ALG2612191738279R2I73VG21-1',
            'productDetail'    => 'Indosat Yellow 1 GB 1 Hari',
            'paymentCode'      => 'DA',
            'resultCode'       => '00',
            'reference'        => 'D25083264KK1U0LM0MD3AWZ',
            'publisherOrderId' => $pubId,
            'signature'        => $sig,
        ])->assertStatus(200);

        $tx->refresh();
        $this->assertSame(VipTransaction::REFUND_REFUNDED, $tx->refund_status);
        $this->assertSame(VipTransaction::STATUS_ERROR, $tx->status);
        Queue::assertNothingPushed();
    }

    public function test_cli_manual_refund_command_supports_dry_run_apply_and_idempotency(): void
    {
        $tx = $this->createPaidFailedTransaction();

        // Dry run makes no DB change
        $this->artisan('transactions:record-manual-refund', [
            'transaction' => (string) $tx->id,
            '--amount'    => 6528,
            '--method'    => 'dana_manual',
            '--reference' => 'BUKTI-DANA-999',
            '--actor'     => 'Owner ALIGO',
            '--reason'    => 'Refund manual RC 43',
        ])->assertExitCode(0);
        $this->assertFalse($tx->fresh()->isRefunded());

        // Apply records once, second apply is idempotent no-op
        $this->artisan('transactions:record-manual-refund', [
            'transaction' => (string) $tx->id,
            '--amount'    => 6528,
            '--method'    => 'dana_manual',
            '--reference' => 'BUKTI-DANA-999',
            '--actor'     => 'Owner ALIGO',
            '--reason'    => 'Refund manual RC 43',
            '--apply'     => true,
        ])->assertExitCode(0);

        $this->assertTrue($tx->fresh()->isRefunded());
        $this->assertSame('BUKTI-DANA-999', $tx->fresh()->refund_reference);

        $this->artisan('transactions:record-manual-refund', [
            'transaction' => (string) $tx->id,
            '--amount'    => 6528,
            '--method'    => 'dana_manual',
            '--reference' => 'BUKTI-LAIN-000',
            '--actor'     => 'Owner ALIGO',
            '--reason'    => 'Duplicate',
            '--apply'     => true,
        ])->assertExitCode(0);

        $this->assertSame('BUKTI-DANA-999', $tx->fresh()->refund_reference);
    }

    public function test_archive_expired_cli_soft_deletes_without_hard_delete_and_excludes_from_operations(): void
    {
        $expired = VipTransaction::create([
            'reference'         => 'ALG261218232548J5MYBCWT8M',
            'kind'              => 'prepaid',
            'provider'          => 'digiflazz',
            'service_code'      => 'flash2',
            'service_name'      => 'Telkomsel Data Flash 2 GB 30 Hari',
            'target'            => '081234567890',
            'quantity'          => 1,
            'cost_price'        => 27000,
            'sell_price'        => 28600,
            'status'            => VipTransaction::STATUS_CANCELED,
            'note'              => 'Pembayaran expired.',
            'channel'           => VipTransaction::CHANNEL_WEB,
            'payment_status'    => VipTransaction::PAY_EXPIRED,
            'payment_gateway'   => VipTransaction::GATEWAY_DUITKU,
            'payment_reference' => 'ALG261218232548J5MYBCWT8M-1',
            'payment_method'    => 'SP',
            'payment_amount'    => 29551,
            'payment_fee'       => 951,
            'paid_at'           => null,
            'meta'              => ['duitku_reference' => 'D2508326JJORP6A05T36N2N'],
        ]);

        // Dry-run does not archive
        $this->artisan('transactions:archive-expired', [
            'transactions' => [$expired->reference],
            '--actor'      => 'Owner ALIGO',
            '--reason'     => 'Keluarkan transaksi expired dari operasional',
        ])->assertExitCode(0);

        $this->assertNotNull(VipTransaction::find($expired->id));

        // Apply soft-deletes without hard-delete
        $this->artisan('transactions:archive-expired', [
            'transactions' => [$expired->reference],
            '--actor'      => 'Owner ALIGO',
            '--reason'     => 'Keluarkan transaksi expired dari operasional',
            '--apply'      => true,
        ])->assertExitCode(0);

        // Excluded from operational queries
        $this->assertNull(VipTransaction::find($expired->id));
        $this->assertSame(0, VipTransaction::where('reference', $expired->reference)->count());

        // Preserved in database with full audit trail
        $archived = VipTransaction::withTrashed()->find($expired->id);
        $this->assertNotNull($archived);
        $this->assertTrue($archived->trashed());
        $this->assertSame('Owner ALIGO', data_get($archived->meta, 'archived.by'));
        $this->assertSame('Keluarkan transaksi expired dari operasional', data_get($archived->meta, 'archived.reason'));

        // Idempotent when run a second time
        $this->artisan('transactions:archive-expired', [
            'transactions' => [$expired->reference],
            '--actor'      => 'Owner ALIGO',
            '--reason'     => 'Repeat run',
            '--apply'      => true,
        ])->assertExitCode(0);

        $this->assertSame(1, VipTransaction::withTrashed()->where('reference', $expired->reference)->count());
    }

    public function test_archive_expired_cli_refuses_paid_transactions(): void
    {
        $paid = $this->createPaidFailedTransaction();

        $this->artisan('transactions:archive-expired', [
            'transactions' => [$paid->reference],
            '--actor'      => 'Owner ALIGO',
            '--reason'     => 'Attempt archive paid',
            '--apply'      => true,
        ])->assertExitCode(1);

        $this->assertNotNull(VipTransaction::find($paid->id));
    }

    public function test_archived_transaction_cannot_be_reprocessed_by_duitku_callback(): void
    {
        Queue::fake();

        $expired = VipTransaction::create([
            'reference'         => 'ALG2612310137389FGOKMLXVO',
            'kind'              => 'game',
            'provider'          => 'digiflazz',
            'service_code'      => 'pre37637031',
            'service_name'      => 'Mobile Legends 730 Diamonds (Malaysia)',
            'target'            => '123456789',
            'quantity'          => 1,
            'cost_price'        => 200000,
            'sell_price'        => 215000,
            'status'            => VipTransaction::STATUS_CANCELED,
            'note'              => 'Pembayaran expired.',
            'channel'           => VipTransaction::CHANNEL_WEB,
            'payment_status'    => VipTransaction::PAY_EXPIRED,
            'payment_gateway'   => VipTransaction::GATEWAY_DUITKU,
            'payment_reference' => 'ALG2612310137389FGOKMLXVO-1',
            'payment_method'    => 'SP',
            'payment_amount'    => 216516,
            'payment_fee'       => 1516,
            'paid_at'           => null,
            'meta'              => ['duitku_reference' => 'D2508326GPJC78ZZRA5WV0D'],
        ]);

        $this->artisan('transactions:archive-expired', [
            'transactions' => [$expired->reference],
            '--actor'      => 'Owner ALIGO',
            '--reason'     => 'Archive expired order',
            '--apply'      => true,
        ])->assertExitCode(0);

        config([
            'duitku.merchant_code'          => 'D25083',
            'duitku.api_key'                => 'test-api-key',
            'duitku.is_production'          => false,
            'duitku.mode'                   => 'sandbox',
            'duitku.signature_version'      => '2',
            'duitku.callback_ips'           => [],
            'digiflazz.fulfillment_enabled' => true,
        ]);

        $merchantOrderId = 'ALG2612310137389FGOKMLXVO-1';
        $amount = '216516';
        $resultCode = '00';
        $pubId = 'PUB-ARCHIVED-1';
        $sig = hash_hmac('sha256', "D25083{$amount}{$merchantOrderId}D2508326GPJC78ZZRA5WV0DSP{$resultCode}{$pubId}", 'test-api-key');

        $this->post(route('webhooks.duitku'), [
            'merchantCode'     => 'D25083',
            'amount'           => $amount,
            'merchantOrderId'  => $merchantOrderId,
            'productDetail'    => 'Mobile Legends 730 Diamonds (Malaysia)',
            'paymentCode'      => 'SP',
            'resultCode'       => $resultCode,
            'reference'        => 'D2508326GPJC78ZZRA5WV0D',
            'publisherOrderId' => $pubId,
            'signature'        => $sig,
        ])->assertStatus(200);

        $archived = VipTransaction::withTrashed()->find($expired->id);
        $this->assertSame(VipTransaction::PAY_EXPIRED, $archived->payment_status);
        $this->assertSame(VipTransaction::STATUS_CANCELED, $archived->status);
        Queue::assertNothingPushed();
    }
}
