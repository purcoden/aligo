<?php

namespace App\Services\Duitku;

use RuntimeException;

/**
 * Gangguan sementara saat memproses callback Duitku yang sudah sah signature-nya
 * (mis. verifikasi ulang ke transactionStatus gagal sementara). Controller
 * membalas 503 agar Duitku mengirim ulang callback.
 */
class DuitkuCallbackRetryException extends RuntimeException
{
}
