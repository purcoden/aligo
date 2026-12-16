<?php

namespace App\Services\Duitku;

use RuntimeException;

/**
 * Hasil panggilan Duitku TIDAK PASTI: timeout, koneksi putus, HTTP 5xx, atau
 * balasan yang tidak terbaca. Untuk v2/inquiry ini berarti tagihan MUNGKIN
 * sudah terbentuk di Duitku — pemanggil tidak boleh menganggapnya gagal begitu
 * saja dan tidak boleh membuat tagihan kedua sebelum memeriksa transactionStatus.
 */
class DuitkuAmbiguousException extends RuntimeException
{
}
