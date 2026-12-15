<?php

namespace App\Services;

use RuntimeException;

/**
 * Pesanan tidak bisa diproses karena provider SKU tidak dikenal / tidak aktif.
 * Pesan ditulis untuk pengguna (aman, tanpa detail internal). Tidak pernah ada
 * fallback ke provider lain.
 */
class ProviderUnavailableException extends RuntimeException {}
