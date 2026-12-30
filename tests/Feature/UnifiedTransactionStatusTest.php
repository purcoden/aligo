<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\VipTransaction;
use App\Services\Payment\TransactionRefundService;
use App\Support\CustomerOrderStatus;
use App\Support\CustomerOrderSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnifiedTransactionStatusTest extends TestCase
{
    use RefreshDatabase;

    private function makeTx(array $attrs = []): VipTransaction
    {
        return VipTransaction::create(array_merge([
            'reference'      => 'ALG-TEST-' . strtoupper(uniqid()),
            'kind'           => 'game',
            'provider'       => 'digiflazz',
            'service_code'   => 'ml86',
            'service_name'   => 'Mobile Legends 86 Diamonds',
            'target'         => '123456789',
            'quantity'       => 1,
            'cost_price'     => 19000,
            'sell_price'     => 20000,
            'status'         => VipTransaction::STATUS_UNPAID,
            'channel'        => VipTransaction::CHANNEL_WEB,
            'payment_status' => VipTransaction::PAY_UNPAID,
            'payment_amount' => 20000,
        ], $attrs));
    }

    public function test_exactly_eight_final_statuses_and_labels_are_defined(): void
    {
        $expected = [
            'unpaid'                => 'Menunggu Pembayaran',
            'awaiting_verification' => 'Menunggu Konfirmasi',
            'waiting'               => 'Antri',
            'processing'            => 'Diproses',
            'success'               => 'Berhasil',
            'error'                 => 'Gagal',
            'canceled'              => 'Batal',
            'refund'                => 'Refund',
        ];

        $this->assertSame($expected, VipTransaction::DISPLAY_STATUSES);
        $this->assertCount(8, CustomerOrderStatus::filterGroups());
        $this->assertSame(array_keys($expected), array_keys(CustomerOrderStatus::filterGroups()));
    }

    public function test_all_eight_statuses_resolve_and_filter_accurately(): void
    {
        $tUnpaid     = $this->makeTx(['status' => VipTransaction::STATUS_UNPAID, 'payment_status' => VipTransaction::PAY_UNPAID]);
        $tConfirm    = $this->makeTx(['status' => VipTransaction::STATUS_UNPAID, 'payment_status' => VipTransaction::PAY_AWAITING_VERIFICATION]);
        $tWaiting    = $this->makeTx(['status' => VipTransaction::STATUS_WAITING, 'payment_status' => VipTransaction::PAY_PAID]);
        $tProcessing = $this->makeTx(['status' => VipTransaction::STATUS_PROCESSING, 'payment_status' => VipTransaction::PAY_PAID]);
        $tSuccess    = $this->makeTx(['status' => VipTransaction::STATUS_SUCCESS, 'payment_status' => VipTransaction::PAY_PAID]);
        $tError      = $this->makeTx(['status' => VipTransaction::STATUS_ERROR, 'payment_status' => VipTransaction::PAY_PAID]);
        $tCanceled   = $this->makeTx(['status' => VipTransaction::STATUS_CANCELED, 'payment_status' => VipTransaction::PAY_EXPIRED]);
        $tRefund     = $this->makeTx(['status' => VipTransaction::STATUS_ERROR, 'payment_status' => VipTransaction::PAY_PAID, 'refund_status' => VipTransaction::REFUND_REFUNDED]);
        $tLegacyRef  = $this->makeTx(['status' => VipTransaction::STATUS_ERROR, 'payment_status' => VipTransaction::PAY_REFUND]);

        $this->assertSame('Menunggu Pembayaran', CustomerOrderStatus::resolve($tUnpaid)['label']);
        $this->assertSame('Menunggu Konfirmasi', CustomerOrderStatus::resolve($tConfirm)['label']);
        $this->assertSame('Antri', CustomerOrderStatus::resolve($tWaiting)['label']);
        $this->assertSame('Diproses', CustomerOrderStatus::resolve($tProcessing)['label']);
        $this->assertSame('Berhasil', CustomerOrderStatus::resolve($tSuccess)['label']);
        $this->assertSame('Gagal', CustomerOrderStatus::resolve($tError)['label']);
        $this->assertSame('Batal', CustomerOrderStatus::resolve($tCanceled)['label']);
        $this->assertSame('Refund', CustomerOrderStatus::resolve($tRefund)['label']);
        $this->assertSame('Refund', CustomerOrderStatus::resolve($tLegacyRef)['label']);

        // Filter `error` (Gagal) TIDAK boleh menyertakan transaksi yang sudah Refund!
        $gagalIds = VipTransaction::filter(['status' => VipTransaction::STATUS_ERROR])->pluck('id')->all();
        $this->assertSame([$tError->id], $gagalIds);

        // Filter `refund` (Refund) menyertakan refund baru maupun legacy, bukan yang Gagal biasa
        $refundIds = VipTransaction::filter(['status' => VipTransaction::PAY_REFUND])->pluck('id')->sort()->values()->all();
        $this->assertSame([$tRefund->id, $tLegacyRef->id], $refundIds);
    }

    public function test_pending_processing_and_failed_refund_states_still_display_as_gagal_until_confirmed_refunded(): void
    {
        $tx = $this->makeTx([
            'status'         => VipTransaction::STATUS_ERROR,
            'payment_status' => VipTransaction::PAY_PAID,
            'paid_at'        => now(),
        ]);

        $service = app(TransactionRefundService::class);

        // 1. Pending refund -> status utama TETAP Gagal
        $service->queuePendingRefund($tx, 'RC 43');
        $tx->refresh();
        $this->assertSame(VipTransaction::STATUS_ERROR, $tx->display_status);
        $this->assertSame('Gagal', CustomerOrderStatus::resolve($tx)['label']);

        // 2. Processing refund -> status utama TETAP Gagal
        $service->updateManualStatus($tx, [
            'status'     => VipTransaction::REFUND_PROCESSING,
            'reason'     => 'Sedang komunikasi via WhatsApp',
            'actor_name' => 'Admin',
        ]);
        $tx->refresh();
        $this->assertSame(VipTransaction::STATUS_ERROR, $tx->display_status);
        $this->assertSame('Gagal', CustomerOrderStatus::resolve($tx)['label']);

        // 3. Failed refund -> status utama TETAP Gagal
        $service->updateManualStatus($tx, [
            'status'     => VipTransaction::REFUND_FAILED,
            'reason'     => 'Nomor rekening belum valid',
            'actor_name' => 'Admin',
        ]);
        $tx->refresh();
        $this->assertSame(VipTransaction::STATUS_ERROR, $tx->display_status);
        $this->assertSame('Gagal', CustomerOrderStatus::resolve($tx)['label']);

        // 4. Konfirmasi dana benar-benar dikembalikan -> status utama menjadi Refund, fulfillment tetap error!
        $service->updateManualStatus($tx, [
            'status'     => VipTransaction::REFUND_REFUNDED,
            'amount'     => 20000,
            'method'     => 'DANA via WhatsApp',
            'reason'     => 'Dana sudah dikembalikan manual',
            'actor_name' => 'Owner ALIGO',
        ]);
        $tx->refresh();
        $this->assertSame(VipTransaction::STATUS_ERROR, $tx->status); // histori fulfillment utuh
        $this->assertSame(VipTransaction::PAY_REFUND, $tx->display_status);
        $this->assertSame('Refund', CustomerOrderStatus::resolve($tx)['label']);
    }

    public function test_statistics_and_customer_spent_exclude_refunded_from_failed_and_revenue(): void
    {
        $customer = Customer::create([
            'name'     => 'Budi',
            'username' => 'budi_test',
            'email'    => 'budi@example.com',
            'phone'    => '081234567890',
            'password' => bcrypt('secret123'),
        ]);

        // 1 Berhasil (Rp30.000)
        $this->makeTx([
            'customer_id'    => $customer->id,
            'sell_price'     => 30000,
            'payment_amount' => 30000,
            'status'         => VipTransaction::STATUS_SUCCESS,
            'payment_status' => VipTransaction::PAY_PAID,
            'paid_at'        => now(),
        ]);

        // 1 Gagal belum refund (Rp15.000)
        $this->makeTx([
            'customer_id'    => $customer->id,
            'sell_price'     => 15000,
            'payment_amount' => 15000,
            'status'         => VipTransaction::STATUS_ERROR,
            'payment_status' => VipTransaction::PAY_PAID,
            'paid_at'        => now(),
        ]);

        // 1 Gagal SUDAH Refund (Rp25.000) -> TIDAK boleh masuk Gagal dan TIDAK boleh masuk Pendapatan/Total Belanja!
        $this->makeTx([
            'customer_id'    => $customer->id,
            'sell_price'     => 25000,
            'payment_amount' => 25000,
            'status'         => VipTransaction::STATUS_ERROR,
            'payment_status' => VipTransaction::PAY_PAID,
            'refund_status'  => VipTransaction::REFUND_REFUNDED,
            'paid_at'        => now(),
        ]);

        // Customer spent excludes refunded Rp25.000 (30.000 + 15.000 = 45.000)
        $summary = CustomerOrderSummary::for($customer);
        $this->assertSame(45000, $summary['spent']);

        // Admin revenue excludes refunded Rp25.000
        $adminRevenue = (int) VipTransaction::where('payment_status', VipTransaction::PAY_PAID)->whereNotRefunded()->sum('sell_price');
        $this->assertSame(45000, $adminRevenue);

        // Refund count = 1, Gagal count = 1, Berhasil count = 1
        $this->assertSame(1, VipTransaction::whereRefunded()->count());
        $this->assertSame(1, VipTransaction::filterStatus(VipTransaction::STATUS_ERROR)->count());
        $this->assertSame(1, VipTransaction::filterStatus(VipTransaction::STATUS_SUCCESS)->count());
    }
}
