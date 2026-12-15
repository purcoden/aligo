<?php

namespace App\Services\Voucher;

use RuntimeException;

/** Voucher tidak bisa dipakai. Pesan ditulis untuk pelanggan (aman ditampilkan). */
class VoucherException extends RuntimeException {}
