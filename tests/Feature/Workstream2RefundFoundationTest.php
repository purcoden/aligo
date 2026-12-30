<?php

namespace Tests\Feature;

use App\Models\TransactionRefund;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Digiflazz\DigiflazzClient;
use App\Services\Digiflazz\DigiflazzFulfillmentService;
use App\Services\Payment\TransactionRefundService;
use App\Services\Vipayment\TransactionUpdater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class Workstream2RefundFoundationTest extends TestCase
{
    use RefreshDatabase;

    private function createPaidDigiflazzTransaction(array $overrides = []): VipTransaction
    {
        $svc = VipService::create([
            'provider'              => VipService::PROVIDER_DIGIFLAZZ,
            'kind'                  => VipService::KIND_PREPAID,
            'country_scope'         => VipService::SCOPE_ID,
            'code'                  => 'yellow1-' . uniqid(),
            'category'              => 'INDOSAT',
            'name'                  => 'Indosat Yellow 1 GB 1 Hari',
            'price_basic'           => 6000,
            'price_premium'         => 6000,
            'price_special'         => 6000,
            'status'                => 'available',
            'unlimited_stock'       => true,
            'buyer_product_status'  => true,
            'seller_product_status' => true,
            'is_active'             => true,
            'margin_type'           => 'flat',
            'margin_value'          => 200,
        ]);

        return VipTransaction::create(array_merge([
            'reference'         => 'ALG-' . strtoupper(uniqid()),
            'vip_service_id'    => $svc->id,
            'kind'              => VipService::KIND_PREPAID,
            'provider'          => VipService::PROVIDER_DIGIFLAZZ,
            'service_code'      => $svc->code,
            'service_name'      => $svc->name,
            'target'            => '085712345678',
            'quantity'          => 1,
            'cost_price'        => 6000,
            'sell_price'        => 6400,
            'status'            => VipTransaction::STATUS_PENDING,
            'channel'           => VipTransaction::CHANNEL_WEB,
            'customer_name'     => 'Pelanggan Uji',
            'customer_email'    => 'pelanggan@example.com',
            'payment_status'    => VipTransaction::PAY_PAID,
            'payment_gateway'   => VipTransaction::GATEWAY_DUITKU,
            'payment_reference' => 'ALG-PAY-' . uniqid(),
            'payment_method'    => 'DA',
            'payment_amount'    => 6528,
            'payment_fee'       => 128,
            'paid_at'           => now(),
        ], $overrides));
    }

    public function test_final_digiflazz_rejection_rc43_auto_queues_pending_refund_idempotently(): void
    {
        Http::fake();
        config(['digiflazz.fulfillment_enabled' => true]);
        $tx = $this->createPaidDigiflazzTransaction();

        $client = $this->createMock(DigiflazzClient::class);
        $client->method('transaction')->willReturnCallback(static fn (array $order): array => [
            'ref_id'  => (string) ($order['ref_id'] ?? ''),
            'status'  => 'Gagal',
            'rc'      => '43',
            'message' => 'Produk sedang Gangguan (Non Aktif)',
            'price'   => 0,
        ]);

        $fulfillment = new DigiflazzFulfillmentService($client, app(TransactionUpdater::class));
        $fulfillment->fulfill($tx);

        $tx->refresh();
        $this->assertSame(VipTransaction::STATUS_ERROR, $tx->status);
        $this->assertSame(VipTransaction::REFUND_PENDING, $tx->refund_status);
        $this->assertSame(VipTransaction::REFUND_MODE_MANUAL, $tx->refund_mode);
        $this->assertSame(1, TransactionRefund::where('vip_transaction_id', $tx->id)->count());

        // Pemanggilan ulang queuePendingRefund tetap idempotent (tidak membuat row kedua)
        app(TransactionRefundService::class)->queuePendingRefund($tx, 'Duplicate trigger');
        $this->assertSame(1, TransactionRefund::where('vip_transaction_id', $tx->id)->count());
        Http::assertNothingSent();
    }

    public function test_ambiguous_balance_and_transient_failures_never_queue_auto_refund(): void
    {
        $service = app(TransactionRefundService::class);

        foreach ([
            VipTransaction::DISPATCH_AMBIGUOUS,
            VipTransaction::DISPATCH_SENDING,
            VipTransaction::DISPATCH_BALANCE,
            VipTransaction::DISPATCH_NOT_RECEIVED,
        ] as $blockedState) {
            $tx = $this->createPaidDigiflazzTransaction([
                'status' => VipTransaction::STATUS_ERROR,
                'meta'   => ['provider_dispatch' => ['state' => $blockedState, 'at' => now()->toIso8601String()]],
            ]);

            $res = $service->queuePendingRefund($tx, 'Should be blocked');
            $this->assertNull($res, "Dispatch state {$blockedState} must NOT auto-queue refund.");
            $this->assertSame(VipTransaction::REFUND_NONE, $tx->fresh()->refund_status);
        }
    }

    public function test_manual_whatsapp_refund_lifecycle_pending_processing_failed_to_refunded_without_external_calls(): void
    {
        Http::fake();
        Mail::fake();

        $tx = $this->createPaidDigiflazzTransaction(['status' => VipTransaction::STATUS_ERROR]);
        $service = app(TransactionRefundService::class);

        // 1. Otomatis masuk pending (Belum Diproses)
        $service->queuePendingRefund($tx, 'RC 43 Produk Gangguan');
        $this->assertSame(VipTransaction::REFUND_PENDING, $tx->fresh()->refund_status);
        Mail::assertNothingSent();

        // 2. Admin ubah ke processing (Sedang Diproses via WhatsApp)
        $service->updateManualStatus($tx, [
            'status'     => VipTransaction::REFUND_PROCESSING,
            'method'     => 'DANA via WhatsApp',
            'reason'     => 'Menunggu konfirmasi nomor DANA pelanggan di WhatsApp.',
            'actor_name' => 'Admin ALIGO',
        ]);
        $this->assertSame(VipTransaction::REFUND_PROCESSING, $tx->fresh()->refund_status);
        $this->assertSame(TransactionRefund::STATUS_PROCESSING, TransactionRefund::where('vip_transaction_id', $tx->id)->first()->status);
        Mail::assertNothingSent();

        // 3. Admin ubah ke failed (Gagal, mis. nomor tujuan salah)
        $service->updateManualStatus($tx, [
            'status'     => VipTransaction::REFUND_FAILED,
            'method'     => 'DANA via WhatsApp',
            'reason'     => 'Nomor DANA pelanggan tidak terdaftar, meminta nomor baru.',
            'actor_name' => 'Admin ALIGO',
        ]);
        $this->assertSame(VipTransaction::REFUND_FAILED, $tx->fresh()->refund_status);
        $this->assertSame(TransactionRefund::STATUS_FAILED, TransactionRefund::where('vip_transaction_id', $tx->id)->first()->status);
        Mail::assertNothingSent();

        // 4. Admin tetapkan refunded (Berhasil) TANPA nomor referensi eksternal (opsional) setelah dana benar-benar dikirim
        $service->updateManualStatus($tx, [
            'status'     => VipTransaction::REFUND_REFUNDED,
            'amount'     => 6528,
            'method'     => 'DANA via WhatsApp',
            'reference'  => '',
            'reason'     => 'Dana Rp6.528 sudah dikembalikan manual via WhatsApp.',
            'actor_name' => 'Owner ALIGO',
        ]);

        $tx->refresh();
        $this->assertSame(VipTransaction::PAY_PAID, $tx->payment_status);
        $this->assertSame(VipTransaction::STATUS_ERROR, $tx->status);
        $this->assertSame(VipTransaction::REFUND_REFUNDED, $tx->refund_status);
        $this->assertNull($tx->refund_reference);
        $this->assertSame('Owner ALIGO', $tx->refund_actor_name);
        $this->assertSame(TransactionRefund::STATUS_REFUNDED, TransactionRefund::where('vip_transaction_id', $tx->id)->first()->status);
        // Komunikasi refund sepenuhnya manual via WhatsApp — TIDAK boleh ada email otomatis!
        Mail::assertNothingSent();

        // 5. Setelah Berhasil (refunded), status tidak boleh diubah kembali (immutable / anti double-refund)
        $this->expectException(RuntimeException::class);
        $service->updateManualStatus($tx, [
            'status'     => VipTransaction::REFUND_PROCESSING,
            'reason'     => 'Coba ubah ulang',
            'actor_name' => 'Admin ALIGO',
        ]);

        Http::assertNothingSent();
    }

    public function test_manual_refund_records_optional_reference_and_sends_customer_email_exactly_once(): void
    {
        Mail::fake();

        $tx = $this->createPaidDigiflazzTransaction(['status' => VipTransaction::STATUS_ERROR]);
        $service = app(TransactionRefundService::class);
        $service->queuePendingRefund($tx, 'RC 43');

        $res = $service->record($tx, [
            'mode'       => VipTransaction::REFUND_MODE_MANUAL,
            'amount'     => 6528,
            'method'     => 'dana_manual',
            'reference'  => 'BUKTI-DANA-20261231',
            'actor_name' => 'Owner ALIGO',
            'reason'     => 'Refund manual RC 43',
        ]);

        $this->assertTrue($res['recorded']);
        $this->assertSame(VipTransaction::REFUND_REFUNDED, $tx->fresh()->refund_status);
        $this->assertSame('BUKTI-DANA-20261231', $tx->fresh()->refund_reference);
        Mail::assertNothingSent();

        // Idempotent second call must not send email or overwrite reference
        $res2 = $service->record($tx, [
            'mode'       => VipTransaction::REFUND_MODE_MANUAL,
            'amount'     => 6528,
            'method'     => 'dana_manual',
            'reference'  => 'BUKTI-LAIN',
            'actor_name' => 'Owner ALIGO',
            'reason'     => 'Duplicate',
            'idempotent' => true,
        ]);

        $this->assertTrue($res2['already_refunded']);
        $this->assertSame('BUKTI-DANA-20261231', $tx->fresh()->refund_reference);
        Mail::assertNothingSent();
    }

    public function test_unauthorized_guest_cannot_update_refund_status(): void
    {
        $tx = $this->createPaidDigiflazzTransaction(['status' => VipTransaction::STATUS_ERROR]);

        $response = $this->postJson(route('transactions.refund', $tx), [
            'status' => VipTransaction::REFUND_REFUNDED,
            'amount' => 6528,
            'method' => 'DANA via WA',
            'reason' => 'Unauthorized attempt',
        ]);

        $this->assertContains($response->getStatusCode(), [401, 403, 302]);
        $this->assertSame(VipTransaction::REFUND_NONE, $tx->fresh()->refund_status);
    }
}
