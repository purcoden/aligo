<?php

namespace App\Services\Vipayment;

use RuntimeException;

/**
 * Provider membalas dengan result=false — permintaan sampai dan ditolak secara
 * eksplisit. Berbeda dari kegagalan jaringan, kasus ini pasti tidak memotong
 * saldo, sehingga transaksi lokal aman ditandai error tanpa perlu rekonsiliasi.
 */
class VipaymentRejectedException extends RuntimeException {}
