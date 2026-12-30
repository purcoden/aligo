<?php

namespace App\Services\Payment;

use App\Models\User;
use App\Models\VipTransaction;
use App\Services\Affiliate\AffiliateService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

/**
 * Pencatatan refund idempotent (manual maupun otomatis) dengan audit trail penuh.
 *
 * Prinsip arsitektur:
 * - Memisahkan 3 status secara tegas:
 *   1. `payment_status` (tetap `paid` — tidak ditimpa agar bukti pelunasan gateway utuh).
 *   2. `status` (tetap status fulfillment supplier, mis. `error` RC 43 — tidak ditimpa).
 *   3. `refund_status` (`none` -> `refunded`) beserta nominal, waktu, metode,
 *      referensi bukti, pelaksana, dan alasan.
 * - Menggunakan `DB::transaction()` + `lockForUpdate()` agar refund tidak pernah
 *   tercatat dua kali meski dipanggil paralel atau dari callback duplikat.
 * - TIDAK pernah mengirim uang atau memanggil API payout/refund eksternal.
 */
class TransactionRefundService
{
    /**
     * Catat refund manual atau otomatis secara atomik & idempotent.
     *
     * @param  array{
     *   mode: string,
     *   amount: int,
     *   method: string,
     *   reference: string,
     *   reason: string,
     *   actor_name: string,
     *   actor_user?: ?User,
     *   refunded_at?: CarbonInterface|string|null,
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
        $idempotent = (bool) ($data['idempotent'] ?? false);

        if ($amount <= 0) {
            throw new InvalidArgumentException('Nominal refund harus lebih besar dari 0.');
        }
        if ($method === '') {
            throw new InvalidArgumentException('Metode refund wajib diisi.');
        }
        if ($reference === '') {
            throw new InvalidArgumentException('Referensi bukti refund wajib diisi dan tidak boleh dikarang.');
        }
        if ($reason === '') {
            throw new InvalidArgumentException('Alasan refund wajib diisi.');
        }
        if ($actorName === '') {
            throw new InvalidArgumentException('Pelaksana refund wajib diisi.');
        }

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
            $reference,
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

            if (! in_array($fresh->payment_status, [VipTransaction::PAY_PAID, VipTransaction::PAY_MANUAL], true)) {
                throw new InvalidArgumentException("Hanya transaksi yang sudah lunas yang dapat dicatat refund (status pembayaran saat ini: {$fresh->payment_status}).");
            }

            $maxRefundable = max((int) $fresh->payment_amount, (int) $fresh->sell_price);
            if ($maxRefundable > 0 && $amount > $maxRefundable) {
                throw new InvalidArgumentException("Nominal refund (Rp{$amount}) melebihi nominal pembayaran transaksi (Rp{$maxRefundable}).");
            }

            $meta = is_array($fresh->meta) ? $fresh->meta : [];
            $meta['refund'] = [
                'status'     => VipTransaction::REFUND_REFUNDED,
                'mode'       => $mode,
                'amount'     => $amount,
                'refunded_at'=> $refundedAtCarbon->toIso8601String(),
                'method'     => $method,
                'reference'  => $reference,
                'actor_name' => $actorName,
                'actor_id'   => $actorUser?->id,
                'reason'     => $reason,
            ];

            // Tandai attention selesai bila sebelumnya menunggu penanganan provider_rejected / paid_unfulfilled
            if (isset($meta['attention']) && is_array($meta['attention'])) {
                $meta['attention']['resolved_at'] = Carbon::now()->toIso8601String();
                $meta['attention']['resolved_by'] = $actorName;
                $meta['attention']['resolution'] = "Refund {$mode} tercatat ({$reference}).";
            }

            // PENTING: payment_status dan status (fulfillment) TIDAK ditimpa!
            $fresh->forceFill([
                'refund_status'     => VipTransaction::REFUND_REFUNDED,
                'refund_mode'       => $mode,
                'refund_amount'     => $amount,
                'refunded_at'       => $refundedAtCarbon,
                'refund_method'     => $method,
                'refund_reference'  => $reference,
                'refunded_by'       => $actorUser?->id,
                'refund_actor_name' => $actorName,
                'refund_reason'     => $reason,
                'meta'              => $meta,
            ])->save();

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
                'transaction_id'   => $updated->id,
                'reference'        => $updated->reference,
                'payment_status'   => $updated->payment_status,
                'fulfillment_status' => $updated->status,
                'refund_status'    => $updated->refund_status,
                'refund_mode'      => $updated->refund_mode,
                'refund_amount'    => $updated->refund_amount,
                'refund_method'    => $updated->refund_method,
                'refund_reference' => $updated->refund_reference,
                'refund_actor'     => $updated->refund_actor_name,
            ]);
        }

        return [
            'transaction'      => $updated ?? $transaction->fresh(),
            'recorded'         => ! $alreadyRefunded,
            'already_refunded' => $alreadyRefunded,
        ];
    }
}
