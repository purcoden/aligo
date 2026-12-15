<?php

namespace App\Services\Digiflazz;

use RuntimeException;

/**
 * Error koneksi/protokol Digiflazz. Pesan sudah aman (tanpa API Key / sign).
 */
class DigiflazzException extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $rc = null, public readonly ?int $httpStatus = null, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
