<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\VipTransaction;
use Carbon\CarbonInterface;

/**
 * Angka ringkasan akun untuk beranda dashboard. Semuanya dihitung dari tabel
 * vip_transactions milik pelanggan itu sendiri (customer_id); tidak ada angka
 * yang dikarang dan tidak ada tabel baru.
 *
 * DEFINISI (dipakai juga di tes dan laporan audit):
 *
 *  "Pesanan aktif" = pesanan yang BELUM final dan masih berjalan, yaitu gabungan
 *    - menunggu pembayaran : status `unpaid`, payment_status kosong/`unpaid`, dan
 *                            belum kedaluwarsa (payment_expired_at kosong atau
 *                            masih di depan) — sama dengan
 *                            CustomerOrderStatus::needsPayment();
 *    - menunggu verifikasi : status `unpaid` + payment_status `awaiting_verification`
 *                            (bukti transfer sudah diunggah, menunggu admin);
 *    - sedang diproses     : status `pending`, `waiting`, atau `processing`
 *                            (pembayaran diterima, pesanan dikerjakan).
 *    Tidak dihitung: `success`, `error`, `canceled`, dan pesanan `unpaid` yang
 *    sudah kedaluwarsa/gagal bayar.
 *
 *  "Total belanja" = jumlah `sell_price` pesanan yang SUDAH dibayar
 *    (payment_status `paid` atau `manual`, definisi yang sama dengan halaman
 *    Laporan dan statistik lama) pada 30 HARI TERAKHIR (termasuk hari ini),
 *    sama dengan rentang bawaan Laporan. Pesanan `refund`/belum dibayar tidak
 *    dihitung.
 */
class CustomerOrderSummary
{
    public const SPENT_DAYS = 30;

    /**
     * @return array{active:int, awaiting_payment:int, awaiting_verification:int, in_progress:int, spent:int, spent_from:\Carbon\CarbonInterface}
     */
    public static function for(Customer $customer, ?CarbonInterface $now = null): array
    {
        $now ??= now();

        $row = VipTransaction::query()
            ->where('customer_id', $customer->id)
            ->excludeOwnerReplacements()
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN status = ? AND (payment_status IS NULL OR payment_status = ?) '
                . 'AND (payment_expired_at IS NULL OR payment_expired_at > ?) THEN 1 ELSE 0 END), 0) AS awaiting_payment',
                [VipTransaction::STATUS_UNPAID, VipTransaction::PAY_UNPAID, $now]
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN status = ? AND payment_status = ? THEN 1 ELSE 0 END), 0) AS awaiting_verification',
                [VipTransaction::STATUS_UNPAID, VipTransaction::PAY_AWAITING_VERIFICATION]
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN status IN (?, ?, ?) THEN 1 ELSE 0 END), 0) AS in_progress',
                [VipTransaction::STATUS_PENDING, VipTransaction::STATUS_WAITING, VipTransaction::STATUS_PROCESSING]
            )
            ->first();

        $spentFrom = $now->copy()->startOfDay()->subDays(self::SPENT_DAYS - 1);

        $spentQuery = VipTransaction::query()
            ->where('customer_id', $customer->id)
            ->excludeOwnerReplacements()
            ->where('payment_status', VipTransaction::PAY_PAID)   // order manual admin bukan belanja pelanggan
            ->where('created_at', '>=', $spentFrom);

        if (VipTransaction::hasRefundAuditColumns()) {
            $spentQuery->where(function ($q): void {
                $q->whereNull('refund_status')
                    ->orWhere('refund_status', '!=', VipTransaction::REFUND_REFUNDED);
            });
        }

        $spent = (int) $spentQuery->sum('sell_price');

        $awaitingPayment      = (int) $row->awaiting_payment;
        $awaitingVerification = (int) $row->awaiting_verification;
        $inProgress           = (int) $row->in_progress;

        return [
            'active'                => $awaitingPayment + $awaitingVerification + $inProgress,
            'awaiting_payment'      => $awaitingPayment,
            'awaiting_verification' => $awaitingVerification,
            'in_progress'           => $inProgress,
            'spent'                 => $spent,
            'spent_from'            => $spentFrom,
        ];
    }
}
