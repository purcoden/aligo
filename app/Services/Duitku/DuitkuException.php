<?php

namespace App\Services\Duitku;

use RuntimeException;

/** Penolakan eksplisit dari API Duitku atau konfigurasi tidak valid. */
class DuitkuException extends RuntimeException
{
}
