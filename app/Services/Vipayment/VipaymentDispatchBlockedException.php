<?php

namespace App\Services\Vipayment;

use RuntimeException;

/**
 * Pengiriman ke provider sengaja ditolak untuk mencegah order ganda (hasil
 * percobaan sebelumnya belum pasti, ada pengiriman lain yang sedang berjalan,
 * atau pesanan belum lunas). Pesannya aman ditampilkan ke operator.
 */
class VipaymentDispatchBlockedException extends RuntimeException
{
    /** True bila operator perlu memutuskan hasil percobaan sebelumnya. */
    public function __construct(string $message, public readonly bool $needsResolution = false, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
