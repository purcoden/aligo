<?php

namespace App\Support;

use App\Services\Vipayment\VipaymentRejectedException;
use DomainException;
use RuntimeException;
use Throwable;

/**
 * Menyaring pesan exception sebelum ditampilkan ke pengguna.
 *
 * Yang boleh tampil apa adanya:
 *  - Penolakan eksplisit dari provider (VipaymentRejectedException) — mis.
 *    "ID tidak ditemukan", "Nomor tujuan tidak valid".
 *  - Aturan bisnis milik aplikasi ini (RuntimeException / DomainException)
 *    yang pesannya memang ditulis dalam Bahasa Indonesia untuk pengguna —
 *    mis. "Jumlah pesanan minimal 100.", "Transaksi ini sudah lunas.".
 *
 * Yang DISEMBUNYIKAN di balik $fallback (dan hanya masuk log):
 *  - Kegagalan jaringan / HTTP 5xx / respons non-JSON dari gateway/provider.
 *  - Pesan error mentah dari Tripay/VIPayment (biasanya Bahasa Inggris).
 *  - SQLSTATE, exception PHP, stack trace, atau detail developer lainnya.
 *
 * Caller WAJIB tetap memanggil report($e) / Log agar detail teknis tercatat.
 */
class SafeMessage
{
    public static function forUser(Throwable $e, string $fallback): string
    {
        if ($e instanceof VipaymentRejectedException) {
            return self::pick($e->getMessage(), $fallback);
        }

        if ($e instanceof RuntimeException || $e instanceof DomainException) {
            $message = trim($e->getMessage());

            if ($message === '' || self::looksTechnical($message)) {
                return $fallback;
            }

            return $message;
        }

        // ValidationException, HttpException, dsb. ditangani framework;
        // sisanya (TypeError, PDOException, error PHP) tidak pernah aman.
        return $fallback;
    }

    private static function pick(string $message, string $fallback): string
    {
        $message = trim($message);

        return $message === '' ? $fallback : $message;
    }

    /**
     * Deteksi pesan yang jelas bukan untuk pengguna akhir: jejak teknis,
     * kode/istilah developer, atau kalimat berbahasa Inggris dari pihak
     * ketiga.
     */
    private static function looksTechnical(string $message): bool
    {
        if (preg_match(
            '~cURL error|SQLSTATE|Stack trace|\bHTTP\s?\d{3}\b|Connection (refused|reset|timed out)|'
            . 'timed out|bukan JSON|non-JSON|Undefined |Call to (a member|undefined)|::class|'
            . 'Fatal error|Uncaught|Endpoint /|membalas HTTP~i',
            $message
        )) {
            return true;
        }

        // Pesan yang didominasi kata Bahasa Inggris (mis. balasan mentah
        // gateway: "Invalid signature", "Payment channel is not activated").
        $english = preg_match_all(
            '~\b(the|is|not|are|was|were|invalid|failed|error|request|response|payment|'
            . 'transaction|amount|channel|activated|denied|required|must|cannot|unable|'
            . 'expired|token|account|server|internal|gateway|unknown|does|exist|equal|sum)\b~i',
            $message
        );

        return $english >= 3;
    }
}
