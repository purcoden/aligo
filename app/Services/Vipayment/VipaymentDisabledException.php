<?php

namespace App\Services\Vipayment;

use RuntimeException;

/** VIPayment dinonaktifkan (config vipayment.enabled=false). Pesan aman untuk ditampilkan. */
class VipaymentDisabledException extends RuntimeException
{
    public function __construct(string $message = 'Provider VIP Reseller sudah tidak digunakan. Fitur ini dinonaktifkan.')
    {
        parent::__construct($message);
    }
}
