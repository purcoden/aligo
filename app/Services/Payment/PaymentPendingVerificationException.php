<?php

namespace App\Services\Payment;

use RuntimeException;

/**
 * Tagihan Tripay untuk pesanan ini mungkin sudah terbentuk tetapi belum bisa
 * dipastikan. Pesanan TIDAK boleh dihapus: callback/tripay:reconcile masih
 * bisa menemukannya lewat merchant_ref. Pesannya aman ditampilkan ke pelanggan.
 */
class PaymentPendingVerificationException extends RuntimeException
{
    public const CUSTOMER_MESSAGE = 'Pembayaran belum dapat disiapkan. Silakan coba lagi.';

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct(self::CUSTOMER_MESSAGE, 0, $previous);
    }
}
