<?php

namespace App\Services\Payment;

use App\Models\TransactionRefund;
use App\Models\User;
use App\Models\VipTransaction;
use App\Services\Affiliate\AffiliateService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;

/**
 * Pencatatan & pengelolaan status refund MANUAL (melalui WhatsApp di luar sistem)
 * dengan audit trail penuh dan idempotensi ketat.
 *
 * State machine `refund_status`:
 *   none -> pending (Belum Diproses)
 *        -> processing (Sedang Diproses)
 *        -> refunded (Berhasil — hanya setelah dana benar-benar dikembalikan)
 *        -> failed (Gagal — dapat diperbarui kembali ke processing / refunded)
 *
 * Prinsip arsitektur:
 * - Memisahkan 3 status secara tegas (`payment_status`, `status` fulfillment, `refund_status`).
 * - Menggunakan `DB::transaction()` + `lockForUpdate()` agar refund tidak pernah ganda.
 * - `queuePendingRefund()` HANYA menerima transaksi `paid` dengan kegagalan fulfillment FINAL
 *   (`STATUS_ERROR`), dan menolak keras state ambigu/sending/balance/transient.
 * - TIDAK pernah mengirim WhatsApp otomatis, melakukan transfer, atau memanggil API payout eksternal.
 */
class TransactionRefundService
{
    /** State dispatch yang TIDAK BOLEH memicu antrean refund otomatis (masih ambigu / bisa dicoba ulang / menunggu keputusan harga admin). */
    private const BLOCKED_AUTO_DISPATCH_STATES = [
        VipTransaction::DISPATCH_AMBIGUOUS,
        VipTransaction::DISPATCH_SENDING,
        VipTransaction::DISPATCH_BALANCE,
        VipTransaction::DISPATCH_NOT_RECEIVED,
        VipTransaction::DISPATCH_PRICE_HOLD,
    ];

    public const ALLOWED_MANUAL_STATUSES = [
        VipTransaction::REFUND_PENDING,
        VipTransaction::REFUND_PROCESSING,
        VipTransaction::REFUND_REFUNDED,
        VipTransaction::REFUND_FAILED,
    ];

    /**
     * Deteksi & antrekan refund (`refund_status = pending` / Belum Diproses) saat
     * fulfillment gagal secara FINAL. Idempotent, tanpa mengirim dana / WhatsApp.
     */
    public function queuePendingRefund(VipTransaction $transaction, string $reason, string $trigger = 'fulfillment_final_error'): ?TransactionRefund
    {
        if (! VipTransaction::hasRefundAuditColumns()) {
            return null;
        }

        $reason = trim($reason) !== '' ? mb_substr(trim($reason), 0, 500) : 'Fulfillment gagal final di supplier.';

        return DB::transaction(function () use ($transaction, $reason, $trigger): ?TransactionRefund {
            /** @var VipTransaction|null $fresh */
            $fresh = VipTransaction::whereKey($transaction->id)->lockForUpdate()->first();
            if (! $fresh) {
                return null;
            }

            // Hanya transaksi LUNAS via gateway dengan status fulfillment ERROR final.
            if ($fresh->payment_status !== VipTransaction::PAY_PAID || $fresh->status !== VipTransaction::STATUS_ERROR) {
                return null;
            }

            // Pengecualian tegas: jangan pernah antrekan refund untuk state ambigu, sending, saldo kurang, atau transient.
            $dispatchState = $fresh->dispatch_state;
            if ($dispatchState !== null && in_array($dispatchState, self::BLOCKED_AUTO_DISPATCH_STATES, true)) {
                return null;
            }

            // Idempotent: jika sudah pending/processing/refunded, kembalikan record yang ada tanpa duplikasi.
            if (in_array((string) $fresh->refund_status, [
                VipTransaction::REFUND_PENDING,
                VipTransaction::REFUND_PROCESSING,
                VipTransaction::REFUND_REFUNDED,
            ], true)) {
                return Schema::hasTable('transaction_refunds')
                    ? TransactionRefund::where('vip_transaction_id', $fresh->id)->latest('id')->first()
                    : null;
            }

            $amount = max((int) $fresh->payment_amount, (int) $fresh->sell_price);
            if ($amount <= 0) {
                return null;
            }

            $meta = is_array($fresh->meta) ? $fresh->meta : [];
            $meta['refund_queue'] = [
                'trigger'   => $trigger,
                'queued_at' => Carbon::now()->toIso8601String(),
                'reason'    => $reason,
            ];

            $fresh->forceFill([
                'refund_status' => VipTransaction::REFUND_PENDING,
                'refund_mode'   => VipTransaction::REFUND_MODE_MANUAL,
                'refund_amount' => $amount,
                'refund_reason' => $reason,
                'meta'          => $meta,
            ])->save();

            if (! Schema::hasTable('transaction_refunds')) {
                return null;
            }

            return TransactionRefund::firstOrCreate(
                ['idempotency_key' => "refund:{$fresh->id}:v1"],
                [
                    'vip_transaction_id' => $fresh->id,
                    'mode'               => TransactionRefund::MODE_MANUAL,
                    'status'             => TransactionRefund::STATUS_PENDING,
                    'amount'             => $amount,
                    'reason'             => $reason,
                    'actor_name'         => 'Sistem Deteksi Otomatis',
                ]
            );
        });
    }

    /**
     * Perbarui status refund manual dari Dashboard Admin:
     *   - `pending`    (Belum Diproses)
     *   - `processing` (Sedang Diproses melalui WhatsApp)
     *   - `refunded`   (Berhasil — HANYA setelah dana benar-benar dikembalikan)
     *   - `failed`     (Gagal)
     *
     * @param  array{
     *   status: string,
     *   amount?: int,
     *   method?: ?string,
     *   reference?: ?string,
     *   reason: string,
     *   actor_name: string,
     *   actor_user?: ?User,
     *   refunded_at?: CarbonInterface|string|null
     * }  $data
     * @return array{transaction: VipTransaction, recorded: bool, already_refunded: bool}
     */
    public function updateManualStatus(VipTransaction $transaction, array $data): array
    {
        if (! VipTransaction::hasRefundAuditColumns()) {
            throw new RuntimeException('Kolom audit refund belum tersedia. Jalankan php artisan migrate terlebih dahulu.');
        }

        $targetStatus = strtolower(trim((string) ($data['status'] ?? '')));
        if (! in_array($targetStatus, self::ALLOWED_MANUAL_STATUSES, true)) {
            throw new InvalidArgumentException('Status refund harus pending, processing, refunded, atau failed.');
        }

        // Bila status final `refunded` (Berhasil), delegasikan ke record() yang atomik & idempotent.
        if ($targetStatus === VipTransaction::REFUND_REFUNDED) {
            return $this->record($transaction, [
                'mode'                  => VipTransaction::REFUND_MODE_MANUAL,
                'amount'                => (int) ($data['amount'] ?? max((int) $transaction->payment_amount, (int) $transaction->sell_price)),
                'method'                => (string) ($data['method'] ?? ''),
                'reference'             => (string) ($data['reference'] ?? ''),
                'reason'                => (string) ($data['reason'] ?? ''),
                'actor_name'            => (string) ($data['actor_name'] ?? ''),
                'actor_user'            => $data['actor_user'] ?? null,
                'refunded_at'           => $data['refunded_at'] ?? null,
                'allow_empty_reference' => true,
                'idempotent'            => false,
            ]);
        }

        $reason = trim((string) ($data['reason'] ?? ''));
        $actorName = trim((string) ($data['actor_name'] ?? ''));
        $actorUser = $data['actor_user'] ?? null;
        $method = trim((string) ($data['method'] ?? ''));
        $reference = trim((string) ($data['reference'] ?? ''));
        $amount = (int) ($data['amount'] ?? 0);

        if ($reason === '') {
            throw new InvalidArgumentException('Alasan / catatan status refund wajib diisi.');
        }
        if ($actorName === '') {
            throw new InvalidArgumentException('Identitas admin pelaksana wajib diisi.');
        }

        $updated = null;

        DB::transaction(function () use (
            $transaction,
            $targetStatus,
            $amount,
            $method,
            $reference,
            $reason,
            $actorName,
            $actorUser,
            &$updated
        ): void {
            /** @var VipTransaction $fresh */
            $fresh = VipTransaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ($fresh->isRefunded()) {
                throw new RuntimeException("Transaksi {$fresh->reference} sudah berstatus refund Berhasil dan tidak dapat diubah lagi.");
            }

            $this->assertNoActiveOrAmbiguousFulfillment($fresh);

            if (! in_array($fresh->payment_status, [VipTransaction::PAY_PAID, VipTransaction::PAY_MANUAL], true)) {
                throw new InvalidArgumentException("Hanya transaksi yang sudah lunas yang dapat diproses refund (status pembayaran saat ini: {$fresh->payment_status}).");
            }

            $maxRefundable = max((int) $fresh->payment_amount, (int) $fresh->sell_price);
            $effectiveAmount = $amount > 0 ? $amount : $maxRefundable;
            if ($effectiveAmount <= 0 || ($maxRefundable > 0 && $effectiveAmount > $maxRefundable)) {
                throw new InvalidArgumentException("Nominal refund (Rp{$effectiveAmount}) tidak valid atau melebihi nominal pembayaran (Rp{$maxRefundable}).");
            }

            $now = Carbon::now();
            $meta = is_array($fresh->meta) ? $fresh->meta : [];
            $history = is_array($meta['refund_history'] ?? null) ? $meta['refund_history'] : [];
            $history[] = [
                'status'     => $targetStatus,
                'amount'     => $effectiveAmount,
                'method'     => $method !== '' ? $method : null,
                'reference'  => $reference !== '' ? $reference : null,
                'actor_name' => $actorName,
                'actor_id'   => $actorUser?->id,
                'reason'     => $reason,
                'at'         => $now->toIso8601String(),
            ];
            $meta['refund_history'] = $history;

            $fresh->forceFill([
                'refund_status'     => $targetStatus,
                'refund_mode'       => VipTransaction::REFUND_MODE_MANUAL,
                'refund_amount'     => $effectiveAmount,
                'refund_method'     => $method !== '' ? $method : $fresh->refund_method,
                'refund_reference'  => $reference !== '' ? $reference : $fresh->refund_reference,
                'refunded_by'       => $actorUser?->id,
                'refund_actor_name' => $actorName,
                'refund_reason'     => $reason,
                'meta'              => $meta,
            ])->save();

            if (Schema::hasTable('transaction_refunds')) {
                $ledgerData = [
                    'vip_transaction_id' => $fresh->id,
                    'mode'               => TransactionRefund::MODE_MANUAL,
                    'status'             => $targetStatus,
                    'amount'             => $effectiveAmount,
                    'method'             => $method !== '' ? $method : $fresh->refund_method,
                    'reference'          => $reference !== '' ? $reference : $fresh->refund_reference,
                    'actor_user_id'      => $actorUser?->id,
                    'actor_name'         => $actorName,
                    'reason'             => $reason,
                ];
                if ($targetStatus === VipTransaction::REFUND_PROCESSING) {
                    $ledgerData['processed_at'] = $now;
                } elseif ($targetStatus === VipTransaction::REFUND_FAILED) {
                    $ledgerData['failed_at'] = $now;
                }

                TransactionRefund::updateOrCreate(
                    ['idempotency_key' => "refund:{$fresh->id}:v1"],
                    $ledgerData
                );
            }

            $updated = $fresh;
        });

        Log::info('transaction.refund.status_updated', [
            'transaction_id' => $updated->id,
            'reference'      => $updated->reference,
            'refund_status'  => $updated->refund_status,
            'refund_amount'  => $updated->refund_amount,
            'refund_actor'   => $updated->refund_actor_name,
        ]);

        return [
            'transaction'      => $updated,
            'recorded'         => true,
            'already_refunded' => false,
        ];
    }

    /**
     * Catat refund final (`refunded` / Berhasil) secara atomik & idempotent.
     *
     * @param  array{
     *   mode?: string,
     *   amount: int,
     *   method: string,
     *   reference?: ?string,
     *   reason: string,
     *   actor_name: string,
     *   actor_user?: ?User,
     *   refunded_at?: CarbonInterface|string|null,
     *   allow_empty_reference?: bool,
     *   idempotent?: bool
     * }  $data
     * @return array{transaction: VipTransaction, recorded: bool, already_refunded: bool}
     */
    public function record(VipTransaction $transaction, array $data): array
    {
        if (! VipTransaction::hasRefundAuditColumns()) {
            throw new RuntimeException('Kolom audit refund belum tersedia. Jalankan php artisan migrate terlebih dahulu.');
        }

        $mode = strtolower(trim((string) ($data['mode'] ?? VipTransaction::REFUND_MODE_MANUAL)));
        if (! in_array($mode, [VipTransaction::REFUND_MODE_MANUAL, VipTransaction::REFUND_MODE_AUTOMATIC], true)) {
            throw new InvalidArgumentException('Mode refund harus manual atau automatic.');
        }

        $amount = (int) ($data['amount'] ?? 0);
        $method = trim((string) ($data['method'] ?? ''));
        $reference = trim((string) ($data['reference'] ?? ''));
        $reason = trim((string) ($data['reason'] ?? ''));
        $actorName = trim((string) ($data['actor_name'] ?? ''));
        $actorUser = $data['actor_user'] ?? null;
        $allowEmptyReference = (bool) ($data['allow_empty_reference'] ?? false);
        $idempotent = (bool) ($data['idempotent'] ?? false);

        if ($amount <= 0) {
            throw new InvalidArgumentException('Nominal refund harus lebih besar dari 0.');
        }
        if ($method === '') {
            throw new InvalidArgumentException('Metode refund wajib diisi.');
        }
        if (! $allowEmptyReference && $reference === '') {
            throw new InvalidArgumentException('Referensi bukti refund wajib diisi dan tidak boleh dikarang.');
        }
        if ($reason === '') {
            throw new InvalidArgumentException('Alasan refund wajib diisi.');
        }
        if ($actorName === '') {
            throw new InvalidArgumentException('Pelaksana refund wajib diisi.');
        }

        $storedReference = $reference !== '' ? $reference : null;

        $refundedAt = $data['refunded_at'] ?? null;
        $refundedAtCarbon = $refundedAt instanceof CarbonInterface
            ? Carbon::instance($refundedAt)
            : (filled($refundedAt) ? Carbon::parse((string) $refundedAt, config('app.timezone')) : Carbon::now());

        $alreadyRefunded = false;
        $updated = null;

        DB::transaction(function () use (
            $transaction,
            $mode,
            $amount,
            $method,
            $storedReference,
            $reason,
            $actorName,
            $actorUser,
            $refundedAtCarbon,
            $idempotent,
            &$alreadyRefunded,
            &$updated
        ): void {
            /** @var VipTransaction $fresh */
            $fresh = VipTransaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ($fresh->isRefunded()) {
                $alreadyRefunded = true;
                $updated = $fresh;

                if (! $idempotent) {
                    throw new RuntimeException("Transaksi {$fresh->reference} sudah berstatus refund dan tidak dapat di-refund ulang.");
                }

                return;
            }

            $this->assertNoActiveOrAmbiguousFulfillment($fresh);

            if (! in_array($fresh->payment_status, [VipTransaction::PAY_PAID, VipTransaction::PAY_MANUAL], true)) {
                throw new InvalidArgumentException("Hanya transaksi yang sudah lunas yang dapat dicatat refund (status pembayaran saat ini: {$fresh->payment_status}).");
            }

            $maxRefundable = max((int) $fresh->payment_amount, (int) $fresh->sell_price);
            if ($maxRefundable > 0 && $amount > $maxRefundable) {
                throw new InvalidArgumentException("Nominal refund (Rp{$amount}) melebihi nominal pembayaran transaksi (Rp{$maxRefundable}).");
            }

            $meta = is_array($fresh->meta) ? $fresh->meta : [];
            $meta['refund'] = [
                'status'      => VipTransaction::REFUND_REFUNDED,
                'mode'        => $mode,
                'amount'      => $amount,
                'refunded_at' => $refundedAtCarbon->toIso8601String(),
                'method'      => $method,
                'reference'   => $storedReference,
                'actor_name'  => $actorName,
                'actor_id'    => $actorUser?->id,
                'reason'      => $reason,
            ];

            $history = is_array($meta['refund_history'] ?? null) ? $meta['refund_history'] : [];
            $history[] = [
                'status'     => VipTransaction::REFUND_REFUNDED,
                'amount'     => $amount,
                'method'     => $method,
                'reference'  => $storedReference,
                'actor_name' => $actorName,
                'actor_id'   => $actorUser?->id,
                'reason'     => $reason,
                'at'         => $refundedAtCarbon->toIso8601String(),
            ];
            $meta['refund_history'] = $history;

            if (isset($meta['attention']) && is_array($meta['attention'])) {
                $meta['attention']['resolved_at'] = Carbon::now()->toIso8601String();
                $meta['attention']['resolved_by'] = $actorName;
                $meta['attention']['resolution'] = $storedReference
                    ? "Refund {$mode} tercatat ({$storedReference})."
                    : "Refund {$mode} tercatat oleh {$actorName}.";
            }

            // PENTING: payment_status dan status (fulfillment) TIDAK ditimpa!
            $fresh->forceFill([
                'refund_status'     => VipTransaction::REFUND_REFUNDED,
                'refund_mode'       => $mode,
                'refund_amount'     => $amount,
                'refunded_at'       => $refundedAtCarbon,
                'refund_method'     => $method,
                'refund_reference'  => $storedReference,
                'refunded_by'       => $actorUser?->id,
                'refund_actor_name' => $actorName,
                'refund_reason'     => $reason,
                'meta'              => $meta,
            ])->save();

            if (Schema::hasTable('transaction_refunds')) {
                TransactionRefund::updateOrCreate(
                    ['idempotency_key' => "refund:{$fresh->id}:v1"],
                    [
                        'vip_transaction_id' => $fresh->id,
                        'mode'               => TransactionRefund::MODE_MANUAL,
                        'status'             => TransactionRefund::STATUS_REFUNDED,
                        'amount'             => $amount,
                        'method'             => $method,
                        'reference'          => $storedReference,
                        'actor_user_id'      => $actorUser?->id,
                        'actor_name'         => $actorName,
                        'reason'             => $reason,
                        'refunded_at'        => $refundedAtCarbon,
                    ]
                );
            }

            $updated = $fresh;
        });

        if (! $alreadyRefunded && $updated !== null) {
            try {
                app(AffiliateService::class)->reverseCommissionForTransaction(
                    $updated,
                    "Refund {$mode}: {$reason}",
                    $actorUser instanceof User ? $actorUser : null
                );
            } catch (\Throwable $e) {
                Log::warning('Reversal komisi affiliate saat pencatatan refund gagal.', [
                    'transaction_id' => $updated->id,
                    'reference'      => $updated->reference,
                    'error'          => $e->getMessage(),
                ]);
            }

            Log::info('transaction.refund.recorded', [
                'transaction_id'     => $updated->id,
                'reference'          => $updated->reference,
                'payment_status'     => $updated->payment_status,
                'fulfillment_status' => $updated->status,
                'refund_status'      => $updated->refund_status,
                'refund_mode'        => $updated->refund_mode,
                'refund_amount'      => $updated->refund_amount,
                'refund_method'      => $updated->refund_method,
                'refund_reference'   => $updated->refund_reference,
                'refund_actor'       => $updated->refund_actor_name,
            ]);
        }

        return [
            'transaction'      => $updated ?? $transaction->fresh(),
            'recorded'         => ! $alreadyRefunded,
            'already_refunded' => $alreadyRefunded,
        ];
    }

    /**
     * Batalkan antrean refund yang belum dieksekusi (`pending`) apabila transaksi
     * akhirnya berhasil di provider (baik lewat retry langsung, webhook, maupun cron rekonsiliasi).
     * Tidak pernah menyentuh transaksi yang sudah berstatus `refunded`.
     */
    public function cancelPendingRefundOnFulfillmentSuccess(VipTransaction $transaction): bool
    {
        if (! VipTransaction::hasRefundAuditColumns()) {
            return false;
        }

        $canceled = false;

        DB::transaction(function () use ($transaction, &$canceled): void {
            /** @var VipTransaction|null $fresh */
            $fresh = VipTransaction::whereKey($transaction->id)->lockForUpdate()->first();
            if (! $fresh || $fresh->status !== VipTransaction::STATUS_SUCCESS) {
                return;
            }

            if ($fresh->isRefunded() || $fresh->refund_status !== VipTransaction::REFUND_PENDING) {
                return;
            }

            $meta = is_array($fresh->meta) ? $fresh->meta : [];
            $meta['refund_queue_canceled'] = [
                'reason'      => 'Fulfillment berhasil di provider setelah retry/rekonsiliasi.',
                'canceled_at' => Carbon::now()->toIso8601String(),
                'provider_ref_id' => $fresh->provider_ref_id,
            ];

            $fresh->forceFill([
                'refund_status' => VipTransaction::REFUND_NONE,
                'meta'          => $meta,
            ])->save();

            if (Schema::hasTable('transaction_refunds')) {
                TransactionRefund::where('vip_transaction_id', $fresh->id)
                    ->where('status', TransactionRefund::STATUS_PENDING)
                    ->update([
                        'status'     => TransactionRefund::STATUS_CANCELED,
                        'reason'     => 'Dibatalkan otomatis: fulfillment berhasil di provider (' . ($fresh->provider_ref_id ?: '-') . ').',
                        'updated_at' => Carbon::now(),
                    ]);
            }

            $canceled = true;
        });

        if ($canceled) {
            Log::info('transaction.refund.pending_canceled_on_success', [
                'transaction_id'  => $transaction->id,
                'reference'       => $transaction->reference,
                'provider_ref_id' => $transaction->provider_ref_id,
            ]);
        }

        return $canceled;
    }

    /**
     * Batalkan antrean refund yang belum dieksekusi (`pending`) secara audit-safe
     * (mengubah status menjadi `canceled`, TIDAK menghapus record) ketika layanan
     * pelanggan telah diselesaikan melalui pesanan pengganti (owner replacement) yang sukses.
     */
    public function cancelPendingRefundForReplacement(VipTransaction $transaction, VipTransaction $replacement, ?User $actor = null): bool
    {
        if (! VipTransaction::hasRefundAuditColumns()) {
            return false;
        }

        if ($replacement->status !== VipTransaction::STATUS_SUCCESS || blank($replacement->provider_sn)) {
            throw new RuntimeException("Pesanan pengganti #{$replacement->id} belum berstatus sukses dengan SN valid.");
        }

        $canceled = false;
        $actorName = $actor?->name ?: 'Sistem Rekonsiliasi Replacement';
        $reason = "Dibatalkan: layanan selesai melalui pesanan pengganti #{$replacement->id} ({$replacement->reference}, SN: {$replacement->provider_sn}). Tidak ada refund aktual.";

        DB::transaction(function () use ($transaction, $replacement, $actor, $actorName, $reason, &$canceled): void {
            /** @var VipTransaction|null $fresh */
            $fresh = VipTransaction::whereKey($transaction->id)->lockForUpdate()->first();
            if (! $fresh || $fresh->isRefunded()) {
                return;
            }

            $now = Carbon::now();
            $meta = is_array($fresh->meta) ? $fresh->meta : [];
            $meta['refund_queue_canceled'] = [
                'reason'                => $reason,
                'canceled_at'           => $now->toIso8601String(),
                'replacement_order_id'  => $replacement->id,
                'replacement_reference' => $replacement->reference,
                'provider_ref_id'       => $replacement->provider_ref_id,
                'provider_sn'           => $replacement->provider_sn,
                'actor_id'              => $actor?->id,
                'actor_name'            => $actorName,
            ];

            $changed = false;
            if ($fresh->refund_status === VipTransaction::REFUND_PENDING) {
                $fresh->refund_status = VipTransaction::REFUND_NONE;
                $changed = true;
            }
            $fresh->meta = $meta;
            $fresh->save();

            if (Schema::hasTable('transaction_refunds')) {
                $updatedRows = TransactionRefund::where('vip_transaction_id', $fresh->id)
                    ->where('status', TransactionRefund::STATUS_PENDING)
                    ->update([
                        'status'        => TransactionRefund::STATUS_CANCELED,
                        'actor_user_id' => $actor?->id,
                        'actor_name'    => $actorName,
                        'reason'        => mb_substr($reason, 0, 500),
                        'updated_at'    => $now,
                    ]);
                if ($updatedRows > 0) {
                    $changed = true;
                }
            }

            $canceled = $changed;
        });

        if ($canceled) {
            Log::info('transaction.refund.pending_canceled_by_replacement', [
                'transaction_id'        => $transaction->id,
                'reference'             => $transaction->reference,
                'replacement_order_id'  => $replacement->id,
                'replacement_reference' => $replacement->reference,
            ]);
        }

        return $canceled;
    }

    /**
     * Tolak pemrosesan refund apabila masih ada attempt provider yang aktif (`pending`/`waiting`/`processing`),
     * status pengiriman belum pasti (`sending`/`ambiguous`), atau layanan sudah diselesaikan lewat replacement sukses.
     */
    private function assertNoActiveOrAmbiguousFulfillment(VipTransaction $fresh): void
    {
        if ($fresh->hasCompletedReplacement()) {
            $repId = data_get($fresh->meta, 'replacement_order.id');
            $repRef = data_get($fresh->meta, 'replacement_order.reference');
            throw new RuntimeException(
                "Transaksi {$fresh->reference} sudah diselesaikan melalui pesanan pengganti #{$repId} ({$repRef}). Refund ditolak."
            );
        }

        if ($fresh->isAwaitingPriceDecision() || $fresh->dispatch_state === VipTransaction::DISPATCH_PRICE_HOLD) {
            throw new RuntimeException(
                "Transaksi {$fresh->reference} sedang menunggu keputusan admin atas kenaikan harga seller. Pilih JANGAN LANJUTKAN terlebih dahulu sebelum memproses refund."
            );
        }

        if (in_array($fresh->status, VipTransaction::OPEN_STATUSES, true)) {
            throw new RuntimeException(
                "Transaksi {$fresh->reference} masih memiliki pengiriman aktif di provider (status: {$fresh->status}). Refund hanya dapat diproses jika seluruh attempt sudah gagal final."
            );
        }

        $dispatchState = $fresh->dispatch_state;
        if ($dispatchState !== null && in_array($dispatchState, [VipTransaction::DISPATCH_SENDING, VipTransaction::DISPATCH_AMBIGUOUS], true)) {
            throw new RuntimeException(
                "Transaksi {$fresh->reference} memiliki status pengiriman yang belum pasti ({$dispatchState}). Pastikan status provider gagal final sebelum memproses refund."
            );
        }
    }
}
