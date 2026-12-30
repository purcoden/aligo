<?php

namespace App\Support;

use App\Models\VipTransaction;

/**
 * Mapper terpusat tepat 8 status tampilan transaksi ALIGO untuk seluruh
 * halaman pelanggan (Cek Transaksi, Detail Pesanan, Halaman Pembayaran,
 * API Pelanggan, dan Riwayat Dashboard).
 *
 * 8 status final:
 *   1. Menunggu Pembayaran (unpaid)
 *   2. Menunggu Konfirmasi (awaiting_verification)
 *   3. Antri (waiting)
 *   4. Diproses (processing)
 *   5. Berhasil (success)
 *   6. Gagal (error — termasuk selama refund belum berhasil)
 *   7. Batal (canceled)
 *   8. Refund (refund — HANYA setelah refund benar-benar berhasil)
 */
class CustomerOrderStatus
{
    public const TONE_INFO = 'info';

    public const TONE_WARNING = 'warning';

    public const TONE_SUCCESS = 'success';

    public const TONE_DANGER = 'danger';

    /**
     * Terjemahkan satu nilai status ke tepat 8 label final Bahasa Indonesia.
     *
     * @return array{label: string, tone: string}
     */
    public static function translate(?string $status): array
    {
        $normalized = strtolower(trim((string) $status));

        return match ($normalized) {
            'unpaid' => [
                'label' => 'Menunggu Pembayaran',
                'tone'  => self::TONE_WARNING,
            ],
            'awaiting_verification', 'pending' => [
                'label' => 'Menunggu Konfirmasi',
                'tone'  => self::TONE_WARNING,
            ],
            'waiting' => [
                'label' => 'Antri',
                'tone'  => self::TONE_INFO,
            ],
            'processing', 'paid', 'manual', 'partial' => [
                'label' => 'Diproses',
                'tone'  => self::TONE_INFO,
            ],
            'success', 'completed' => [
                'label' => 'Berhasil',
                'tone'  => self::TONE_SUCCESS,
            ],
            'failed', 'error' => [
                'label' => 'Gagal',
                'tone'  => self::TONE_DANGER,
            ],
            'canceled', 'cancelled', 'expired' => [
                'label' => 'Batal',
                'tone'  => self::TONE_DANGER,
            ],
            'refund', 'refunded' => [
                'label' => 'Refund',
                'tone'  => self::TONE_INFO,
            ],
            default => [
                'label' => 'Gagal',
                'tone'  => self::TONE_DANGER,
            ],
        };
    }

    /**
     * Resolusi status tampilan Bahasa Indonesia untuk satu transaksi pelanggan
     * menggunakan single source of truth `VipTransaction::display_status`.
     *
     * @return array{label: string, tone: string}
     */
    public static function resolve(VipTransaction $transaction): array
    {
        return self::translate($transaction->display_status);
    }

    /** Nama ikon (config('storefront.icons')) untuk nada status — dipakai dashboard. */
    public static function iconFor(string $tone): string
    {
        return match ($tone) {
            self::TONE_SUCCESS => 'check',
            self::TONE_WARNING => 'clock',
            self::TONE_DANGER  => 'ban',
            default            => 'refresh',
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
     * Tepat 8 grup filter untuk halaman riwayat dashboard pelanggan.
     *
     * @return array<string, array{label: string, filter_status: string}>
     */
    public static function filterGroups(): array
    {
        $groups = [];
        foreach (VipTransaction::DISPLAY_STATUSES as $key => $label) {
            $groups[$key] = [
                'label'         => $label,
                'filter_status' => $key,
            ];
        }

        return $groups;
    }
}
