<?php

namespace App\Support;

use App\Models\VipTransaction;

/**
 * Terjemahan status transaksi untuk pelanggan.
 *
 * Status internal (`pending`, `waiting`, dst) adalah bahasa operasional —
 * mengekspos itu apa adanya ke pelanggan menimbulkan masalah nyata:
 * "Menunggu Konfirmasi" pada transaksi yang sudah dibayar terbaca seolah
 * pembayarannya belum diterima, padahal `pending` di sini justru berarti
 * SUDAH dibayar dan sedang diteruskan ke provider. TRX ID kosong juga bukan
 * informasi yang berguna bagi pelanggan — itu id internal milik provider,
 * dan kosongnya bisa berarti "baru beberapa detik" atau "admin sedang isi
 * saldo", dua hal yang buat pelanggan seharusnya terlihat sama: "sedang
 * diproses, tidak perlu tindakan apa pun dari kamu".
 *
 * Baik `pending` (baru lunas, belum diteruskan) maupun `pending` yang
 * sebenarnya macet menunggu saldo admin, DIBERI LABEL SAMA di sisi
 * pelanggan: "Diproses". Bedanya cuma soal berapa lama — dan itu memang
 * bukan sesuatu yang perlu diketahui pelanggan; yang perlu mereka tahu
 * hanya bahwa pembayarannya diterima dan pesanan sedang dikerjakan.
 *
 * Kolom TRX ID juga tidak lagi ditampilkan ke pelanggan (lihat
 * dashboard/partials/transaction-table.blade.php) — itu detail operasional
 * provider, bukan sesuatu yang pelanggan perlu tindak lanjuti.
 */
class CustomerOrderStatus
{
    public const TONE_INFO    = 'info';
    public const TONE_WARNING = 'warning';
    public const TONE_SUCCESS = 'success';
    public const TONE_DANGER  = 'danger';

    /**
     * @return array{label: string, tone: string}
     */
    public static function resolve(VipTransaction $transaction): array
    {
        // Bukti transfer manual sudah diunggah dan menunggu admin — ini beda
        // dari "belum bayar sama sekali" meski $transaction->status masih
        // STATUS_UNPAID (order baru diteruskan ke provider setelah admin
        // approve). Dicek lebih dulu supaya pelanggan tidak melihat "Menunggu
        // Pembayaran" padahal mereka sudah transfer dan upload bukti.
        if ($transaction->payment_status === VipTransaction::PAY_AWAITING_VERIFICATION) {
            return [
                'label' => 'Menunggu Verifikasi',
                'tone'  => self::TONE_INFO,
            ];
        }

        // Pembayaran sudah masuk tetapi pemenuhannya butuh campur tangan tim
        // kami (lihat App\Services\Payment\OrderAttention). Pelanggan hanya
        // diberi tahu bahwa pesanannya sedang ditangani — tanpa penyebab,
        // nama provider, atau rincian refund. Pesanan yang sudah selesai atau
        // sudah dibatalkan tetap tampil apa adanya.
        if ($transaction->needs_attention
            && !in_array($transaction->status, [VipTransaction::STATUS_SUCCESS, VipTransaction::STATUS_CANCELED], true)) {
            return [
                'label' => 'Pesanan memerlukan penanganan',
                'tone'  => self::TONE_WARNING,
            ];
        }

        return match ($transaction->status) {
            // warning (kuning), bukan info (biru) — ini satu-satunya status
            // yang benar-benar butuh tindakan dari pelanggan (bayar), jadi
            // warnanya sengaja beda dari status "sedang berjalan" lain.
            VipTransaction::STATUS_UNPAID => [
                'label' => 'Menunggu Pembayaran',
                'tone'  => self::TONE_WARNING,
            ],

            // pending & waiting: pembayaran sudah diterima. Bedanya cuma
            // tahap internal (baru lunas vs sudah di tangan provider) — dari
            // sisi pelanggan keduanya sama: sedang diproses.
            VipTransaction::STATUS_PENDING => [
                'label' => $transaction->payment_status === VipTransaction::PAY_PAID
                    ? 'Pembayaran berhasil'
                    : 'Pesanan sedang diproses',
                'tone'  => self::TONE_INFO,
            ],

            VipTransaction::STATUS_WAITING => [
                'label' => 'Pesanan sedang diproses',
                'tone'  => self::TONE_INFO,
            ],

            // processing: provider sudah menerima dan mengerjakan pesanan.
            // Dipisah labelnya dari pending/waiting supaya pelanggan yang
            // memesan layanan berdurasi (follower, subscriber, joki) melihat
            // pesanannya benar-benar bergerak maju, bukan diam di kata yang
            // sama sejak awal.
            VipTransaction::STATUS_PROCESSING => [
                'label' => 'Pesanan sedang dikerjakan',
                'tone'  => self::TONE_INFO,
            ],

            VipTransaction::STATUS_SUCCESS => [
                'label' => 'Pesanan berhasil',
                'tone'  => self::TONE_SUCCESS,
            ],

            VipTransaction::STATUS_ERROR => [
                'label' => 'Pesanan belum berhasil diproses',
                'tone'  => self::TONE_DANGER,
            ],

            VipTransaction::STATUS_CANCELED => [
                'label' => 'Dibatalkan',
                'tone'  => self::TONE_DANGER,
            ],

            default => [
                'label' => 'Pesanan sedang diproses',
                'tone'  => self::TONE_INFO,
            ],
        };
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
     * Apakah pelanggan masih bisa/perlu membayar pesanan ini? Dipakai dashboard
     * untuk memilih tombol "Bayar" vs "Detail" di daftar transaksi.
     *
     * Hanya pesanan yang belum dibayar sama sekali, belum kedaluwarsa, dan belum
     * ada bukti transfer yang menunggu verifikasi. Aturan kedaluwarsa sama dengan
     * PaymentController::show() (`localExpired`); halaman tujuannya (/pembayaran/{ref})
     * tetap yang memutuskan apa yang ditampilkan.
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
     * Grup filter untuk halaman riwayat. Key adalah nilai yang dikirim form,
     * value adalah daftar status internal yang diwakilinya — 'diproses'
     * mewakili DUA status internal (pending & waiting) sekaligus, karena
     * dari sisi pelanggan keduanya memang satu hal yang sama.
     *
     * @return array<string, array{label: string, statuses: array<int, string>}>
     */
    public static function filterGroups(): array
    {
        return [
            'unpaid' => [
                'label'    => 'Menunggu Pembayaran',
                'statuses' => [VipTransaction::STATUS_UNPAID],
            ],
            'processing' => [
                'label'    => 'Diproses',
                'statuses' => [VipTransaction::STATUS_PENDING, VipTransaction::STATUS_WAITING],
            ],
            'working' => [
                'label'    => 'Sedang Dikerjakan',
                'statuses' => [VipTransaction::STATUS_PROCESSING],
            ],
            'success' => [
                'label'    => 'Selesai',
                'statuses' => [VipTransaction::STATUS_SUCCESS],
            ],
            'failed' => [
                'label'    => 'Gagal',
                'statuses' => [VipTransaction::STATUS_ERROR],
            ],
            'canceled' => [
                'label'    => 'Dibatalkan',
                'statuses' => [VipTransaction::STATUS_CANCELED],
            ],
        ];
    }
}
