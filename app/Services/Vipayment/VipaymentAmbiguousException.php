<?php

namespace App\Services\Vipayment;

use RuntimeException;

/**
 * Permintaan ke provider sudah/mungkin sudah sampai, tetapi hasilnya tidak
 * diketahui: timeout, koneksi putus di tengah jalan, HTTP non-2xx, atau balasan
 * yang bukan JSON. Order MUNGKIN sudah diterima dan memotong saldo, jadi
 * pemanggil TIDAK boleh mengirim ulang otomatis.
 */
class VipaymentAmbiguousException extends RuntimeException {}
