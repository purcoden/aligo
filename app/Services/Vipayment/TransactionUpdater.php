<?php

namespace App\Services\Vipayment;

use App\Mail\OrderStatusUpdatedMail;
use App\Models\VipTransaction;
use App\Services\Fulfillment\FulfillmentOutcome;
use App\Services\Payment\OrderAttention;
use App\Support\PlnTokenExtractor;
use App\Support\SafeMailLog;
use App\Support\TransactionalMailIdempotency;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Satu-satunya tempat status transaksi berubah.
 *
 * Callback dan polling bisa tiba bersamaan untuk transaksi yang sama, dan
 * callback yang sama bisa dikirim ulang berkali-kali. Semua penerapan status
 * karena itu dikunci baris dan menolak mundur dari status final.
 */
class TransactionUpdater
{
    /**
     * @param  array<string, mixed> $payload Baris status dari provider.
     * @param  ?\Closure(VipTransaction): void $beforeSave Callback opsional yang dijalankan di dalam kunci baris hanya jika transaksi belum final.
     */
    public function apply(VipTransaction $transaction, array $payload, ?\Closure $beforeSave = null): VipTransaction
    {
        $status = VipTransaction::normalizeStatus(data_get($payload, 'status'));

        // Disetel di dalam transaksi, dipakai di luar: email tidak boleh
        // dikirim sementara kunci baris masih dipegang, dan tidak boleh
        // dikirim sama sekali bila commit-nya gagal.
        $justFinalized = false;
        $errorAfterPaid = false;

        DB::transaction(function () use ($transaction, $payload, $status, $beforeSave, &$justFinalized, &$errorAfterPaid) {
            /** @var VipTransaction $fresh */
            $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();

            if ($fresh === null) {
                return;
            }

            // Transaksi yang sudah success/error/canceled bersifat immutable;
            // callback atau polling lama tidak boleh mengubah status, metadata,
            // maupun timestamp (last_status_at / updated_at).
            if ($fresh->is_final) {
                $transaction->setRawAttributes($fresh->getAttributes(), true);

                return;
            }

            if ($beforeSave !== null) {
                $beforeSave($fresh);
            }

            $meta = array_merge($fresh->meta ?? [], array_filter([
                'remain' => data_get($payload, 'remain'),
                'count'  => data_get($payload, 'count'),
                'zone'   => data_get($payload, 'zone'),
            ], fn($v) => $v !== null));

            $fresh->fill([
                'status'         => $status ?? $fresh->status,
                'note'           => $this->blankToNull(data_get($payload, 'note')) ?? $fresh->note,
                'meta'           => $meta,
                'last_status_at' => Carbon::now(),
            ]);

            if ($fresh->trx_id === null) {
                $fresh->trx_id = $this->blankToNull(data_get($payload, 'trxid'));
            }

            if ((int) data_get($payload, 'price', 0) > 0) {
                $fresh->cost_price = (int) data_get($payload, 'price');
                $fresh->margin_snapshot = (int) $fresh->sell_price - (int) $fresh->cost_price;
            }

            // Titik transisi ke status final hanya terjadi SEKALI: penjaga
            // $fresh->is_final di atas memulangkan lebih awal setiap callback
            // atau polling berikutnya, dan lockForUpdate menahan dua proses
            // yang tiba bersamaan. Jadi cukup di sini, tanpa penanda "sudah
            // pernah dikirim" di meta.
            $justFinalized = in_array($fresh->status, VipTransaction::FINAL_STATUSES, true);

            // Provider menerima order (trx_id ada) lalu melaporkan error padahal
            // pelanggan sudah membayar lewat gateway. Tidak ada retry (trx_id
            // sudah ada) dan tidak ada refund otomatis — admin harus tahu.
            $errorAfterPaid = $fresh->status === VipTransaction::STATUS_ERROR
                && $fresh->trx_id !== null
                && $fresh->payment_status === VipTransaction::PAY_PAID;

            $fresh->save();

            // Hasil untuk pelanggan ditulis di transaksi terkunci yang sama dengan
            // status final, dari note PAYLOAD ini (bukan $fresh->note yang bisa
            // membawa sisa pesan internal). Lihat FulfillmentOutcome.
            if ($justFinalized && $fresh->status === VipTransaction::STATUS_SUCCESS) {
                app(FulfillmentOutcome::class)->recordSuccess($fresh, $this->blankToNull(data_get($payload, 'note')));
            }

            $transaction->setRawAttributes($fresh->getAttributes(), true);
        });

        if ($errorAfterPaid) {
            app(OrderAttention::class)->flag(
                $transaction,
                OrderAttention::PROVIDER_ERROR_AFTER_PAID,
                'Provider melaporkan error' . (filled($transaction->note) ? ': ' . $transaction->note : '.')
            );
            app(\App\Services\Payment\TransactionRefundService::class)->queuePendingRefund(
                $transaction,
                'Fulfillment gagal final setelah pembayaran lunas' . (filled($transaction->note) ? ': ' . $transaction->note : '.'),
                'provider_error_after_paid'
            );
        }

        if ($justFinalized && $transaction->status === VipTransaction::STATUS_SUCCESS) {
            app(\App\Services\Payment\TransactionRefundService::class)->cancelPendingRefundOnFulfillmentSuccess($transaction);
        }

        if ($justFinalized) {
            $this->notifyFinalStatus($transaction);
        }
        return $transaction;
    }

    /**
     * Kabari pelanggan hasil akhir dari provider, berikut catatan resminya.
     *
     * Berlaku untuk pelanggan terdaftar maupun tamu — pembedanya cuma ada
     * tidaknya alamat email pada baris transaksi, bukan punya akun atau
     * tidak. Pesanan input admin yang tidak menyimpan email pelanggan
     * otomatis terlewat di sini, dan memang tidak ada yang bisa dikirimi.
     *
     * Kegagalan kirim tidak boleh menggagalkan pembaruan status: statusnya
     * sudah tersimpan dan benar, email cuma pemberitahuan.
     */
    public function notifyFinalStatus(VipTransaction $transaction): void
    {
        // STATUS_CANCELED ikut FINAL_STATUSES, tapi itu pembatalan di sisi
        // kita (bayar gagal/kedaluwarsa) yang sudah punya emailnya sendiri —
        // bukan jawaban provider, jadi tidak dikabari dari sini.
        if (!in_array($transaction->status, [VipTransaction::STATUS_SUCCESS, VipTransaction::STATUS_ERROR], true)) {
            return;
        }

        $targetTransaction = $transaction;
        $replacementSource = null;

        // Transaksi replacement internal TIDAK PERNAH boleh mengirim email
        // atas namanya sendiri (nominal Rp0 / referensi baru). Jika sukses,
        // alihkan notifikasi ke order asli dengan kunci idempotensi order asli.
        if ($transaction->isOwnerReplacement()) {
            if ($transaction->status !== VipTransaction::STATUS_SUCCESS) {
                return;
            }

            $original = $transaction->replacesOriginalTransaction();
            if ($original === null || blank($original->customer_email)) {
                \Illuminate\Support\Facades\Log::warning('mail.transaction.replacement_original_missing', [
                    'replacement_id'        => $transaction->id,
                    'replacement_reference' => $transaction->reference,
                    'replaces_order_id'     => data_get($transaction->meta, 'owner_replacement.replaces_order_id'),
                ]);

                return;
            }

            $targetTransaction = $original;
            $replacementSource = $transaction;
        }

        // Jangan pernah kirim email gagal/internal untuk transaksi yang tertahan secara internal
        // (menunggu keputusan harga admin atau saldo supplier kurang).
        if (in_array($targetTransaction->dispatch_state, [VipTransaction::DISPATCH_PRICE_HOLD, VipTransaction::DISPATCH_BALANCE], true)
            || $targetTransaction->isAwaitingPriceDecision()) {
            return;
        }

        if (blank($targetTransaction->customer_email)) {
            return;
        }

        $isSuccess = $replacementSource !== null
            || $targetTransaction->isEffectivelySuccess();
        $event = $isSuccess
            ? TransactionalMailIdempotency::EVENT_TOPUP_SUCCESS
            : TransactionalMailIdempotency::EVENT_TOPUP_FAILED;

        $claimedOutcome = false;
        if ($isSuccess) {
            if (!app(FulfillmentOutcome::class)->claimNotification($targetTransaction)) {
                return;
            }
            $claimedOutcome = true;
        }

        // Khusus Token Listrik PLN Prabayar yang sukses: wajib ekstrak 20 digit token dari SN.
        // Jangan pernah kirim email token kosong; catat sebagai anomali untuk diperiksa admin.
        if ($isSuccess && PlnTokenExtractor::isPlnPrepaid($targetTransaction)) {
            $tokenSource = $targetTransaction->effectiveProviderSn()
                ?: ($replacementSource?->effectiveProviderSn() ?: ($replacementSource?->note ?: $targetTransaction->note));
            $extractedToken = PlnTokenExtractor::extract($tokenSource);
            if ($extractedToken === null) {
                if ($claimedOutcome) {
                    app(FulfillmentOutcome::class)->releaseNotification($targetTransaction);
                }
                app(OrderAttention::class)->flag(
                    $targetTransaction,
                    OrderAttention::PROVIDER_ERROR_AFTER_PAID,
                    'Transaksi Token PLN sukses tetapi nomor token 20 digit tidak ditemukan pada SN Digiflazz.'
                );

                return;
            }
        }

        try {
            $sent = TransactionalMailIdempotency::sendOnce(
                $event,
                $targetTransaction,
                fn () => Mail::to($targetTransaction->customer_email, $targetTransaction->buyer_name)
                    ->send(new OrderStatusUpdatedMail($targetTransaction, $replacementSource)),
            );

            if (! $sent && $claimedOutcome) {
                app(FulfillmentOutcome::class)->releaseNotification($targetTransaction);
            }
        } catch (Throwable $e) {
            if ($claimedOutcome) {
                app(FulfillmentOutcome::class)->releaseNotification($targetTransaction);
            }
            SafeMailLog::error('mail.transaction.final_status_failed', $e, ['reference' => $targetTransaction->reference]);
        }
    }

    public function markError(VipTransaction $transaction, string $note): VipTransaction
    {
        return $this->apply($transaction, [
            'status' => VipTransaction::STATUS_ERROR,
            'note'   => $note,
        ]);
    }

    private function blankToNull(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? null : $value;
    }
}
