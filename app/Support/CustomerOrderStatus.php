<?php

namespace App\Support;

use App\Models\VipTransaction;

/**
 * Mapper terpusat terjemahan status transaksi & pembayaran ke Bahasa Indonesia
 * untuk seluruh halaman pelanggan (Cek Transaksi, Papan Peringkat, Detail Pesanan,
 * Halaman Pembayaran, dan Riwayat Dashboard).
 *
 * Nilai status asli di database (`pending`, `paid`, `processing`, `success`, `error`,
 * `canceled`, `expired`, `refund`, dst.) TIDAK pernah diubah — kelas ini hanya
 * menerjemahkannya secara konsisten ke label tampilan Bahasa Indonesia beserta tone warna.
 */
class CustomerOrderStatus
{
    public const TONE_INFO = 'info';

    public const TONE_WARNING = 'warning';

    public const TONE_SUCCESS = 'success';

    public const TONE_DANGER = 'danger';

    /**
     * Terjemahkan satu nilai status (dari kolom status atau payment_status) ke label
     * Bahasa Indonesia yang aman. Status tidak dikenal TIDAK pernah dikembalikan mentah.
     *
     * @return array{label: string, tone: string}
     */
    public static function translate(?string $status): array
    {
        $normalized = strtolower(trim((string) $status));

        return match ($normalized) {
            'unpaid', 'pending' => [
                'label' => 'Menunggu Pembayaran',
                'tone' => self::TONE_WARNING,
            ],
            'awaiting_verification' => [
                'label' => 'Menunggu Verifikasi',
                'tone' => self::TONE_INFO,
            ],
            'paid', 'manual' => [
                'label' => 'Berhasil Dibayar',
                'tone' => self::TONE_INFO,
            ],
            'waiting', 'processing' => [
                'label' => 'Sedang Diproses',
                'tone' => self::TONE_INFO,
            ],
            'success', 'completed' => [
                'label' => 'Berhasil',
                'tone' => self::TONE_SUCCESS,
            ],
            'failed', 'error' => [
                'label' => 'Gagal',
                'tone' => self::TONE_DANGER,
            ],
            'canceled', 'cancelled' => [
                'label' => 'Dibatalkan',
                'tone' => self::TONE_DANGER,
            ],
            'expired' => [
                'label' => 'Kedaluwarsa',
                'tone' => self::TONE_DANGER,
            ],
            'refund', 'refunded' => [
                'label' => 'Dana Dikembalikan',
                'tone' => self::TONE_INFO,
            ],
            'partial' => [
                'label' => 'Diproses Sebagian',
                'tone' => self::TONE_WARNING,
            ],
            default => [
                'label' => 'Status Tidak Dikenal',
                'tone' => self::TONE_INFO,
            ],
        };
    }

    /**
     * Resolusi status tampilan Bahasa Indonesia untuk satu transaksi pelanggan
     * dengan mempertimbangkan status pembayaran, kedaluwarsa, dan status pemrosesan.
     *
     * @return array{label: string, tone: string}
     */
    public static function resolve(VipTransaction $transaction): array
    {
        $payStatus = strtolower(trim((string) $transaction->payment_status));
        $trxStatus = strtolower(trim((string) $transaction->status));

        if ($payStatus === VipTransaction::PAY_AWAITING_VERIFICATION) {
            return self::translate('awaiting_verification');
        }

        if ($payStatus === VipTransaction::PAY_REFUND || $trxStatus === 'refund' || $trxStatus === 'refunded') {
            return self::translate('refunded');
        }

        if ($payStatus === VipTransaction::PAY_EXPIRED || $trxStatus === 'expired') {
            return self::translate('expired');
        }

        if ($payStatus === VipTransaction::PAY_UNPAID
            && $trxStatus === VipTransaction::STATUS_UNPAID
            && $transaction->payment_expired_at !== null
            && $transaction->payment_expired_at->isPast()) {
            return self::translate('expired');
        }

        if ($payStatus === VipTransaction::PAY_FAILED) {
            return self::translate('failed');
        }

        if ($transaction->needs_attention
            && ! in_array($trxStatus, [VipTransaction::STATUS_SUCCESS, 'completed', VipTransaction::STATUS_CANCELED, 'cancelled'], true)) {
            return [
                'label' => 'Memerlukan Penanganan',
                'tone' => self::TONE_WARNING,
            ];
        }

        if ($trxStatus === VipTransaction::STATUS_PENDING && in_array($payStatus, [VipTransaction::PAY_PAID, VipTransaction::PAY_MANUAL], true)) {
            return self::translate('paid');
        }

        return self::translate($trxStatus);
    }

    /** Nama ikon (config('storefront.icons')) untuk nada status — dipakai dashboard. */
    public static function iconFor(string $tone): string
    {
        return match ($tone) {
            self::TONE_SUCCESS => 'check',
            self::TONE_WARNING => 'clock',
            self::TONE_DANGER => 'ban',
            default => 'refresh',
        };
    }

    /**
     * Apakah pelanggan masih bisa/perlu membayar pesanan ini?
     */
    public static function needsPayment(VipTransaction $transaction): bool
    {
        if ($transaction->status !== VipTransaction::STATUS_UNPAID) {
            return false;
        }

        if ($transaction->payment_status !== null && $transaction->payment_status !== VipTransaction::PAY_UNPAID) {
            return false;
        }

        return $transaction->payment_expired_at === null || $transaction->payment_expired_at->isFuture();
    }

    /**
     * Grup filter untuk halaman riwayat dashboard pelanggan.
     *
     * @return array<string, array{label: string, statuses: array<int, string>}>
     */
    public static function filterGroups(): array
    {
        return [
            'unpaid' => [
                'label' => 'Menunggu Pembayaran',
                'statuses' => [VipTransaction::STATUS_UNPAID],
            ],
            'processing' => [
                'label' => 'Sedang Diproses',
                'statuses' => [VipTransaction::STATUS_PENDING, VipTransaction::STATUS_WAITING],
            ],
            'working' => [
                'label' => 'Sedang Diproses',
                'statuses' => [VipTransaction::STATUS_PROCESSING],
            ],
            'success' => [
                'label' => 'Berhasil',
                'statuses' => [VipTransaction::STATUS_SUCCESS],
            ],
            'failed' => [
                'label' => 'Gagal',
                'statuses' => [VipTransaction::STATUS_ERROR],
            ],
            'canceled' => [
                'label' => 'Dibatalkan',
                'statuses' => [VipTransaction::STATUS_CANCELED],
            ],
        ];
    }
}
