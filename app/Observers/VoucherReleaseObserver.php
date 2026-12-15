<?php

namespace App\Observers;

use App\Models\VipTransaction;
use App\Services\Voucher\VoucherService;

/**
 * Melepas pemakaian voucher saat pesanan mati SEBELUM dibayar (dibatalkan, kedaluwarsa,
 * pembayaran gagal) atau dihapus (mis. tagihan gagal terbit). Pesanan yang sudah dibayar
 * tetap memegang pemakaian voucher-nya.
 */
class VoucherReleaseObserver
{
    public function updated(VipTransaction $transaction): void
    {
        if ($transaction->wasChanged('status') && $transaction->status === VipTransaction::STATUS_CANCELED) {
            app(VoucherService::class)->release($transaction, 'canceled');

            return;
        }

        if ($transaction->wasChanged('payment_status')
            && in_array($transaction->payment_status, [VipTransaction::PAY_FAILED, VipTransaction::PAY_EXPIRED], true)) {
            app(VoucherService::class)->release($transaction, (string) $transaction->payment_status);
        }
    }

    public function deleting(VipTransaction $transaction): void
    {
        app(VoucherService::class)->release($transaction, 'deleted');
    }
}
