<?php

namespace App\Services\Payment;

use RuntimeException;

/**
 * Callback Tripay sah (signature valid) tetapi belum bisa diproses karena
 * gangguan sementara di sisi kita atau Tripay. Webhook membalas non-2xx
 * supaya Tripay mengirim ulang.
 */
class TripayCallbackRetryException extends RuntimeException
{
}