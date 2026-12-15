<?php

namespace App\Services\Payment;

use App\Mail\OpsAlertMail;
use App\Models\VipTransaction;
use App\Support\SafeMailLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Penanda "butuh penanganan admin" untuk pesanan yang uangnya sudah masuk
 * tetapi pemenuhannya tidak berjalan mulus.
 *
 * Disimpan di meta['attention'] (tanpa kolom baru): {reason, detail, since,
 * alerted_at}. Penanda ini TIDAK mengubah status pembayaran maupun status
 * pesanan, dan tidak pernah memicu refund atau kirim ulang ke provider —
 * hanya membuat kondisinya terlihat: badge di panel admin, status yang
 * informatif untuk pelanggan, dan satu email peringatan yang dibatasi
 * frekuensinya per transaksi.
 */
class OrderAttention
{
    /** Layanan nonaktif/kosong/hilang setelah pembayaran; belum bisa dikirim. */
    public const SERVICE_UNAVAILABLE = 'service_unavailable';

    /** Provider menolak eksplisit (bukan saldo) setelah pembayaran. */
    public const PROVIDER_REJECTED = 'provider_rejected';

    /** Provider sempat menerima order (trx_id ada) lalu melaporkan error. */
    public const PROVIDER_ERROR_AFTER_PAID = 'provider_error_after_paid';

    /** Pembayaran di-refund SETELAH order diteruskan ke provider. */
    public const REFUND_AFTER_DISPATCH = 'refund_after_dispatch';

    /** Pembayaran di-refund sebelum order diteruskan (pesanan dibatalkan). */
    public const REFUND_BEFORE_DISPATCH = 'refund_before_dispatch';

    /** Lunas tetapi terlalu lama belum punya hasil pengiriman. */
    public const PAID_UNFULFILLED = 'paid_unfulfilled_timeout';

    /** Sukses di provider, tetapi hasil untuk pelanggan tidak dikenali parser. */
    public const RESULT_UNRECOGNIZED = 'result_unrecognized';

    /** Jeda minimal antar email peringatan untuk transaksi yang sama. */
    public const ALERT_INTERVAL_HOURS = 6;

    /** Penyebab yang hilang sendiri begitu order diterima provider. */
    private const SELF_RESOLVING = [
        self::SERVICE_UNAVAILABLE,
        self::PROVIDER_REJECTED,
        self::PAID_UNFULFILLED,
    ];

    private const LABELS = [
        self::SERVICE_UNAVAILABLE        => 'Layanan tidak tersedia (nonaktif/kosong/dihapus) setelah pembayaran diterima; pesanan belum bisa dikirim ke provider.',
        self::PROVIDER_REJECTED          => 'Provider menolak pesanan setelah pembayaran diterima.',
        self::PROVIDER_ERROR_AFTER_PAID  => 'Provider menerima order tetapi kemudian melaporkan ERROR, padahal pelanggan sudah membayar.',
        self::REFUND_AFTER_DISPATCH      => 'Pembayaran di-REFUND setelah order diteruskan ke provider. Barang mungkin sudah terkirim.',
        self::REFUND_BEFORE_DISPATCH     => 'Pembayaran di-REFUND sebelum order diteruskan; pesanan dibatalkan.',
        self::PAID_UNFULFILLED           => 'Pembayaran sudah diterima tetapi pesanan belum diteruskan ke provider dalam batas waktu wajar.',
        // Legacy: penanda yang sudah tersimpan di meta transaksi lama (fitur Flash Sale sudah dihapus);
        // dipertahankan hanya agar riwayat tetap terbaca di panel admin. Tidak pernah dipasang lagi.
        'flash_quota_exceeded'           => 'Pembayaran Flash Sale diterima TERLAMBAT (setelah EXPIRED/FAILED) saat kuotanya sudah terpakai pembeli lain. Pesanan tetap dilayani pada harga promo yang sudah dibekukan; kuota Flash Sale kini terlampaui. Tidak ada tindakan otomatis.',
        self::RESULT_UNRECOGNIZED        => 'Pesanan SUKSES di provider tetapi hasilnya tidak dikenali sistem, jadi belum tampil di halaman pelanggan. Ambil dari catatan provider di panel admin lalu kirim ke pelanggan.',
    ];

    /**
     * Tandai transaksi butuh penanganan, dan (bila $alert) kirim email admin
     * paling sering sekali per ALERT_INTERVAL_HOURS. Aman dipanggil berulang.
     *
     * Bila transaksi sudah punya penanda dengan penyebab BERBEDA, penanda lama
     * dipertahankan (penyebab pertama biasanya akar masalahnya) dan tidak ada
     * email baru — kecuali $override = true (kejadian yang lebih parah, mis.
     * refund).
     *
     * @return bool true bila penanda baru dipasang atau diperbarui.
     */
    public function flag(VipTransaction $transaction, string $reason, ?string $detail = null, bool $alert = true, bool $override = false): bool
    {
        $sendAlert = false;
        $changed   = false;

        try {
            DB::transaction(function () use ($transaction, $reason, $detail, $alert, $override, &$sendAlert, &$changed) {
                $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();

                if ($fresh === null) {
                    return;
                }

                $meta     = (array) ($fresh->meta ?? []);
                $existing = (array) ($meta['attention'] ?? []);

                $existingReason = $existing['reason'] ?? null;

                // Penyebab spesifik boleh menggantikan yang generik
                // (PAID_UNFULFILLED) tanpa email baru: soal yang sama, hanya
                // sekarang sudah diketahui sebabnya.
                $refines = $existingReason === self::PAID_UNFULFILLED && $reason !== self::PAID_UNFULFILLED;

                if ($existing !== [] && $existingReason !== $reason && !$refines && !$override) {
                    return;
                }

                $sameReason = $existingReason === $reason || $refines;
                $now        = Carbon::now();

                $alertedAt = $sameReason ? ($existing['alerted_at'] ?? null) : null;
                $due       = $alertedAt === null
                    || Carbon::parse($alertedAt)->lt($now->copy()->subHours(self::ALERT_INTERVAL_HOURS));

                $sendAlert = $alert && $due;

                $meta['attention'] = array_filter([
                    'reason'     => $reason,
                    'detail'     => $detail !== null ? mb_substr($detail, 0, 300) : ($existing['detail'] ?? null),
                    'since'      => $sameReason ? ($existing['since'] ?? $now->toIso8601String()) : $now->toIso8601String(),
                    'alerted_at' => $sendAlert ? $now->toIso8601String() : $alertedAt,
                ], fn($v) => $v !== null);

                $fresh->meta = $meta;
                $fresh->save();

                $changed = !$sameReason || $sendAlert;

                $transaction->setRawAttributes($fresh->getAttributes(), true);
            });
        } catch (Throwable $e) {
            // Penanda adalah pelengkap: kegagalannya tidak boleh menjatuhkan
            // callback pembayaran atau pengiriman order yang sedang berjalan.
            report($e);
            Log::error("Gagal memasang penanda penanganan untuk {$transaction->reference}: {$e->getMessage()}");

            return false;
        }

        if ($sendAlert) {
            $this->notifyAdmin($transaction, $reason, $detail);
        }

        return $changed;
    }

    /**
     * Lepas penanda bila penyebabnya termasuk yang selesai sendiri. Dipanggil
     * pada array meta yang sedang ditulis pemanggil (di dalam kunci barisnya).
     *
     * @param  array<string, mixed> $meta
     * @return array<string, mixed>
     */
    public static function resolveInMeta(array $meta): array
    {
        unset($meta['fulfillment_block']);

        if (in_array(data_get($meta, 'attention.reason'), self::SELF_RESOLVING, true)) {
            unset($meta['attention']);
        }

        return $meta;
    }

    private function notifyAdmin(VipTransaction $transaction, string $reason, ?string $detail): void
    {
        $to = config('mail-notifications.admin_email');

        if (! config('mail-notifications.ops_alerts_enabled') || blank($to)) {
            return;
        }

        try {
            Mail::to($to)->send(new OpsAlertMail(
                "[ALIGO] Pesanan butuh penanganan: {$transaction->reference}",
                "Pesanan {$transaction->reference} butuh penanganan.\n\n"
                . (self::LABELS[$reason] ?? $reason) . "\n"
                . ($detail ? "Rincian: {$detail}\n" : '')
                . "\nLayanan: {$transaction->service_name} — tujuan {$transaction->target}\n"
                . 'Jumlah dibayar: Rp' . number_format((int) ($transaction->payment_amount ?: $transaction->sell_price), 0, ',', '.') . "\n"
                . 'Status pembayaran: ' . $transaction->payment_status . ' | status pesanan: ' . $transaction->status . "\n"
                . 'ID provider: ' . ($transaction->trx_id ?? '-') . "\n\n"
                . "Buka detail transaksi di panel admin untuk menindaklanjuti. Sistem TIDAK melakukan refund atau kirim ulang otomatis untuk kondisi ini.\n"
                . 'Peringatan ini dikirim paling sering sekali per ' . self::ALERT_INTERVAL_HOURS . ' jam untuk transaksi yang sama.',
                $transaction->reference
            ));
        } catch (Throwable $e) {
            SafeMailLog::error('mail.ops.attention_alert_failed', $e, ['reference' => $transaction->reference, 'reason' => $reason]);
        }
    }
}
