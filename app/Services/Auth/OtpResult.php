<?php

namespace App\Services\Auth;

/**
 * Hasil operasi OTP. Pesan untuk pengguna sengaja generik (tidak membedakan
 * "kode salah" dari "kedaluwarsa" atau "tidak ada kode") supaya tidak membantu penyerang.
 */
final class OtpResult
{
    public const SENT        = 'sent';
    public const COOLDOWN    = 'cooldown';
    public const LIMITED     = 'limited';
    public const LOCKED      = 'locked';
    public const BUSY        = 'busy';
    public const SEND_FAILED = 'send_failed';

    public const VERIFIED    = 'verified';
    public const INVALID     = 'invalid';
    public const EXPIRED     = 'expired';
    public const TAKEN       = 'taken';

    private function __construct(
        public readonly string $status,
        public readonly int $retryAfter = 0,
        public readonly int $attemptsLeft = 0,
        public readonly int $expiresIn = 0,
    ) {}

    public static function make(string $status, int $retryAfter = 0, int $attemptsLeft = 0, int $expiresIn = 0): self
    {
        return new self($status, max(0, $retryAfter), max(0, $attemptsLeft), max(0, $expiresIn));
    }

    public function ok(): bool
    {
        return in_array($this->status, [self::SENT, self::VERIFIED], true);
    }

    public function message(): string
    {
        return match ($this->status) {
            self::SENT        => 'Kode verifikasi sudah dikirim. Periksa Inbox, folder Spam/Junk, dan tab Promotions.',
            self::COOLDOWN    => 'Kode sudah dikirim. Kamu bisa meminta kode baru dalam ' . self::human($this->retryAfter) . '.',
            self::LIMITED     => 'Terlalu banyak permintaan. Coba lagi dalam ' . self::human($this->retryAfter) . '.',
            self::LOCKED      => 'Verifikasi dikunci sementara karena terlalu banyak percobaan. Coba lagi dalam ' . self::human($this->retryAfter) . '.',
            self::BUSY        => 'Layanan pengiriman kode sedang padat. Coba lagi dalam beberapa menit.',
            self::SEND_FAILED => 'Kode belum bisa dikirim saat ini. Coba lagi sebentar lagi atau hubungi admin.',
            self::VERIFIED    => 'Email berhasil diverifikasi.',
            self::TAKEN       => 'Email ini sudah dipakai akun lain.',
            default           => 'Kode salah atau sudah kedaluwarsa.'
                . ($this->attemptsLeft > 0 ? ' Sisa percobaan: ' . $this->attemptsLeft . '.' : ' Minta kode baru.'),
        };
    }

    public static function human(int $seconds): string
    {
        if ($seconds < 90) {
            return max(1, $seconds) . ' detik';
        }

        $minutes = (int) ceil($seconds / 60);

        return $minutes < 120 ? $minutes . ' menit' : (int) ceil($minutes / 60) . ' jam';
    }
}
