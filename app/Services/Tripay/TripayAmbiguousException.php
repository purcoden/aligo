<?php

namespace App\Services\Tripay;

use RuntimeException;

/**
 * Hasil panggilan Tripay TIDAK PASTI: timeout, koneksi putus, HTTP 5xx, atau
 * balasan yang tidak terbaca. Untuk transaction/create ini berarti tagihan
 * MUNGKIN sudah terbentuk di Tripay — pemanggil tidak boleh menganggapnya
 * gagal begitu saja dan tidak boleh membuat tagihan kedua.
 *
 * Penolakan eksplisit (success=false pada 2xx/4xx) BUKAN ambigu.
 */
class TripayAmbiguousException extends RuntimeException
{
}
