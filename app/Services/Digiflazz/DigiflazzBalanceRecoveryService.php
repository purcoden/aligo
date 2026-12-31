<?php

namespace App\Services\Digiflazz;

use App\Models\DigiflazzBalanceCheck;
use App\Models\DigiflazzRecoveryLog;
use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Fulfillment\DynamicPriceProtectionService;
use App\Services\Payment\OrderAttention;
use App\Services\ProviderUnavailableException;
use App\Services\Vipayment\VipaymentDispatchBlockedException;
use App\Support\Heartbeat;
use App\Support\ProgressivePricing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Layanan Auto-Recovery untuk transaksi Digiflazz yang tertahan akibat saldo
 * supplier (deposit Digiflazz) tidak mencukupi.
 *
 * Jaminan keselamatan:
 *  1. Transaksi gagal saldo kurang disimpan dalam recovery_status = waiting_supplier_balance
 *     tanpa menghapus data pembayaran, harga, SKU, atau referensi transaksi.
 *  2. Locking dua lapis: global lock (antarkron) + lock per transaksi + DB lockForUpdate().
 *  3. Sebelum mengirim ulang, selalu mengecek apakah transaksi sudah berhasil atau sudah
 *     memiliki attempt sebelumnya (cek status pakai ref_id YANG SAMA, cegah duplicate order).
 *  4. Re-validasi harga modal & margin berdasarkan ProgressivePricing + DynamicPriceProtectionService
 *     (profit bersih >= Rp50). Bila tidak aman, eskalasi ke needs_admin_review / DISPATCH_PRICE_HOLD.
 *  5. Retry terbatas (recovery_max_attempts) & interval aman (recovery_retry_cooldown_seconds).
 */
class DigiflazzBalanceRecoveryService
{
    public const GLOBAL_LOCK_KEY = 'digiflazz:balance-recovery:run';
    public const GLOBAL_LOCK_SECONDS = 120;

    public function __construct(
        private readonly DigiflazzClient $client,
        private readonly DigiflazzFulfillmentService $fulfillment,
        private readonly DynamicPriceProtectionService $priceProtection,
    ) {}

    public function isAutoRecoveryEnabled(): bool
    {
        return (bool) config('digiflazz.fulfillment_enabled', false)
            && (bool) config('digiflazz.auto_recovery_enabled', true);
    }

    public function maxAttempts(): int
    {
        return max(1, (int) config('digiflazz.recovery_max_attempts', 5));
    }

    public function cooldownSeconds(): int
    {
        return max(10, (int) config('digiflazz.recovery_retry_cooldown_seconds', 120));
    }

    /**
     * Tandai transaksi ke antrean waiting_supplier_balance secara atomik tanpa
     * menghilangkan data pembayaran, harga, SKU, atau referensi.
     */
    public function recordWaitingForBalance(
        VipTransaction $transaction,
        ?int $supplierBalance,
        ?int $requiredCost,
        ?string $rc,
        string $reason,
        ?User $actor = null
    ): void {
        if (!VipTransaction::hasRecoveryColumns()) {
            return;
        }

        $now = Carbon::now();

        DB::transaction(function () use ($transaction, $supplierBalance, $requiredCost, $rc, $reason, $now) {
            /** @var VipTransaction|null $fresh */
            $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();
            if ($fresh === null || $fresh->is_final || $fresh->isEffectivelySuccess()) {
                return;
            }

            $fresh->recovery_status = VipTransaction::RECOVERY_WAITING_BALANCE;
            if ($fresh->recovery_failed_at === null) {
                $fresh->recovery_failed_at = $now;
            }
            $fresh->recovery_last_error = mb_substr($reason, 0, 500);

            if ($supplierBalance !== null && $supplierBalance >= 0) {
                $fresh->buyer_last_saldo = $supplierBalance;
            }

            $meta = (array) ($fresh->meta ?? []);
            $meta['balance_recovery'] = array_merge((array) ($meta['balance_recovery'] ?? []), [
                'status'           => VipTransaction::RECOVERY_WAITING_BALANCE,
                'queued_at'        => data_get($meta, 'balance_recovery.queued_at', $now->toIso8601String()),
                'last_balance'     => $supplierBalance,
                'required_cost'    => $requiredCost,
                'last_rc'          => $rc,
                'last_reason'      => $reason,
                'updated_at'       => $now->toIso8601String(),
            ]);
            $fresh->meta = $meta;
            $fresh->save();
            $transaction->setRawAttributes($fresh->getAttributes(), true);
        });

        $this->logEvent(
            $transaction,
            'queued',
            VipTransaction::RECOVERY_WAITING_BALANCE,
            (int) $transaction->recovery_attempts,
            $supplierBalance,
            $requiredCost,
            $rc,
            $reason,
            $actor
        );
    }

    /**
     * Sinkronisasi hasil akhir (dari webhook / checkStatus) untuk transaksi yang
     * sebelumnya masuk antrean balance recovery.
     */
    public function syncTerminalOutcome(
        VipTransaction $transaction,
        string $status,
        ?string $rc = null,
        ?string $message = null
    ): void {
        if (!VipTransaction::hasRecoveryColumns()) {
            return;
        }

        $current = $transaction->recovery_status;
        $allowedCurrent = $status === VipTransaction::STATUS_SUCCESS
            ? [VipTransaction::RECOVERY_WAITING_BALANCE, VipTransaction::RECOVERY_RECOVERING, VipTransaction::RECOVERY_NEEDS_REVIEW]
            : [VipTransaction::RECOVERY_WAITING_BALANCE, VipTransaction::RECOVERY_RECOVERING];
        if (!in_array($current, $allowedCurrent, true)) {
            return;
        }

        $now = Carbon::now();

        if ($status === VipTransaction::STATUS_SUCCESS) {
            DB::transaction(function () use ($transaction, $now) {
                $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();
                if ($fresh === null) {
                    return;
                }
                $fresh->recovery_status = VipTransaction::RECOVERY_RECOVERED;
                $fresh->recovered_at = $fresh->recovered_at ?? $now;
                $fresh->recovery_last_error = null;
                $fresh->save();
                $transaction->setRawAttributes($fresh->getAttributes(), true);
            });

            $this->logEvent(
                $transaction,
                'recovered',
                VipTransaction::RECOVERY_RECOVERED,
                (int) $transaction->recovery_attempts,
                $transaction->buyer_last_saldo,
                (int) $transaction->cost_price,
                $rc,
                'Transaksi berhasil dipulihkan dan terkonfirmasi Sukses di Digiflazz.'
            );

            return;
        }

        if ($status === VipTransaction::STATUS_ERROR) {
            $detail = trim('Transaksi gagal setelah recovery' . ($rc ? " (RC {$rc})" : '') . ($message ? ": {$message}" : '.'));
            DB::transaction(function () use ($transaction, $detail) {
                $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();
                if ($fresh === null) {
                    return;
                }
                $fresh->recovery_status = VipTransaction::RECOVERY_NEEDS_REVIEW;
                $fresh->recovery_last_error = mb_substr($detail, 0, 500);
                $fresh->save();
                $transaction->setRawAttributes($fresh->getAttributes(), true);
            });

            $this->logEvent(
                $transaction,
                'needs_admin_review',
                VipTransaction::RECOVERY_NEEDS_REVIEW,
                (int) $transaction->recovery_attempts,
                $transaction->buyer_last_saldo,
                (int) $transaction->cost_price,
                $rc,
                $detail
            );
        }
    }

    /**
     * Ambil saldo Digiflazz live dan catat ke riwayat pengecekan saldo.
     * Aman terhadap timeout / error API (tidak melempar exception fatal ke scheduler).
     */
    public function refreshBalance(
        string $trigger = DigiflazzBalanceCheck::TRIGGER_MANUAL_REFRESH,
        ?User $actor = null
    ): DigiflazzBalanceCheck {
        $now = Carbon::now();
        $waitingCount = $this->countByRecoveryStatus(VipTransaction::RECOVERY_WAITING_BALANCE);
        $reviewCount = $this->countByRecoveryStatus(VipTransaction::RECOVERY_NEEDS_REVIEW);

        try {
            $res = $this->client->balance();
            $deposit = max(0, (int) ($res['deposit'] ?? 0));

            return $this->recordBalanceCheck([
                'checked_at'      => $now,
                'balance'         => $deposit,
                'status'          => DigiflazzBalanceCheck::STATUS_OK,
                'trigger'         => $trigger,
                'triggered_by'    => $actor?->id,
                'waiting_count'   => $waitingCount,
                'recovered_count' => 0,
                'review_count'    => $reviewCount,
                'error_message'   => null,
                'meta'            => ['mode' => $this->client->mode()],
            ]);
        } catch (Throwable $e) {
            Log::warning('digiflazz.balance_check.failed', [
                'trigger' => $trigger,
                'error'   => $e->getMessage(),
            ]);

            return $this->recordBalanceCheck([
                'checked_at'      => $now,
                'balance'         => null,
                'status'          => DigiflazzBalanceCheck::STATUS_ERROR,
                'trigger'         => $trigger,
                'triggered_by'    => $actor?->id,
                'waiting_count'   => $waitingCount,
                'recovered_count' => 0,
                'review_count'    => $reviewCount,
                'error_message'   => mb_substr($e->getMessage(), 0, 500),
                'meta'            => ['mode' => $this->client->mode(), 'exception' => class_basename($e)],
            ]);
        }
    }

    /**
     * Jalankan siklus auto-recovery saldo Digiflazz secara aman & idempotent.
     *
     * @return array{
     *   skipped_locked: bool,
     *   skipped_disabled: bool,
     *   balance_ok: bool,
     *   balance: ?int,
     *   balance_check_id: ?int,
     *   waiting_before: int,
     *   processed: int,
     *   recovered: int,
     *   recovering: int,
     *   still_waiting: int,
     *   needs_review: int,
     *   skipped_cooldown: int,
     *   error: ?string
     * }
     */
    public function runAutoRecovery(
        string $trigger = DigiflazzBalanceCheck::TRIGGER_SCHEDULER,
        ?User $actor = null,
        bool $forceCooldown = false,
        bool $refreshOnly = false
    ): array {
        $result = [
            'skipped_locked'   => false,
            'skipped_disabled' => false,
            'balance_ok'       => false,
            'balance'          => null,
            'balance_check_id' => null,
            'waiting_before'   => 0,
            'processed'        => 0,
            'recovered'        => 0,
            'recovering'       => 0,
            'still_waiting'    => 0,
            'needs_review'     => 0,
            'skipped_cooldown' => 0,
            'error'            => null,
        ];

        if (!VipTransaction::hasRecoveryColumns()) {
            return $result;
        }

        if ($trigger === DigiflazzBalanceCheck::TRIGGER_SCHEDULER && !$this->isAutoRecoveryEnabled()) {
            $result['skipped_disabled'] = true;

            return $result;
        }

        $lock = Cache::lock(self::GLOBAL_LOCK_KEY, self::GLOBAL_LOCK_SECONDS);
        if (!$lock->get()) {
            $result['skipped_locked'] = true;

            return $result;
        }

        try {
            // Pulihkan transaksi `recovering` yang menggantung akibat crash worker (> 5 menit, trx_id masih null)
            // sebelum membaca antrean `waiting_supplier_balance` agar tidak ada transaksi stuck permanen.
            $this->recoverStaleRecoveringTransactions($actor);

            $waitingQuery = $this->waitingQueueQuery();
            $waitingBefore = (clone $waitingQuery)->count();
            $result['waiting_before'] = $waitingBefore;

            // Saat scheduler berjalan tanpa transaksi tertunda, segarkan saldo hanya tiap N menit
            // agar dashboard tetap segar tanpa membanjiri API Digiflazz.
            if ($trigger === DigiflazzBalanceCheck::TRIGGER_SCHEDULER && $waitingBefore === 0 && !$refreshOnly) {
                $idleMinutes = max(2, (int) config('digiflazz.recovery_idle_balance_refresh_minutes', 10));
                $lastCheck = $this->latestBalanceCheck();
                if ($lastCheck !== null && $lastCheck->checked_at !== null
                    && $lastCheck->checked_at->gt(Carbon::now()->subMinutes($idleMinutes))) {
                    Heartbeat::beat(Heartbeat::DIGIFLAZZ_RECOVERY);
                    $result['balance_ok'] = $lastCheck->status === DigiflazzBalanceCheck::STATUS_OK;
                    $result['balance'] = $lastCheck->balance;
                    $result['balance_check_id'] = $lastCheck->id;

                    return $result;
                }
            }

            $check = $this->refreshBalance($trigger, $actor);
            $result['balance_check_id'] = $check->id;
            $result['balance_ok'] = $check->status === DigiflazzBalanceCheck::STATUS_OK;
            $result['balance'] = $check->balance;
            $result['error'] = $check->error_message;

            if ($refreshOnly || !$result['balance_ok'] || $waitingBefore === 0) {
                Heartbeat::beat(Heartbeat::DIGIFLAZZ_RECOVERY);

                return $result;
            }

            $remainingBalance = (int) ($check->balance ?? 0);
            $batchLimit = max(1, (int) config('digiflazz.recovery_batch_limit', 25));

            $queue = $waitingQuery->limit($batchLimit)->get();

            foreach ($queue as $tx) {
                $outcome = $this->processSingleTransaction(
                    $tx,
                    $remainingBalance,
                    $actor,
                    $forceCooldown,
                    isManual: false
                );

                $result['processed']++;
                $remainingBalance = $outcome['remaining_balance'];

                match ($outcome['result']) {
                    'recovered'        => $result['recovered']++,
                    'recovering'       => $result['recovering']++,
                    'needs_review'     => $result['needs_review']++,
                    'skipped_cooldown' => $result['skipped_cooldown']++,
                    default            => $result['still_waiting']++,
                };
            }

            if (Schema::hasTable('digiflazz_balance_checks') && $check->exists) {
                $check->forceFill([
                    'waiting_count'   => $this->countByRecoveryStatus(VipTransaction::RECOVERY_WAITING_BALANCE),
                    'recovered_count' => $result['recovered'] + $result['recovering'],
                    'review_count'    => $this->countByRecoveryStatus(VipTransaction::RECOVERY_NEEDS_REVIEW),
                    'meta'            => array_merge((array) ($check->meta ?? []), [
                        'processed'        => $result['processed'],
                        'recovered'        => $result['recovered'],
                        'recovering'       => $result['recovering'],
                        'still_waiting'    => $result['still_waiting'],
                        'needs_review'     => $result['needs_review'],
                        'skipped_cooldown' => $result['skipped_cooldown'],
                    ]),
                ])->save();
            }

            Heartbeat::beat(Heartbeat::DIGIFLAZZ_RECOVERY);

            return $result;
        } finally {
            $lock->release();
        }
    }

    /**
     * Retry manual cadangan yang aman oleh admin untuk satu transaksi tertentu.
     * Tetap menegakkan lock, cek status sebelumnya, cek saldo live, dan re-validasi
     * harga/margin ProgressivePricing + DynamicPriceProtectionService.
     *
     * @return array{ok: bool, result: string, message: string, balance: ?int, transaction: VipTransaction}
     */
    public function retryTransactionManually(VipTransaction $transaction, User $admin): array
    {
        $lock = Cache::lock(self::GLOBAL_LOCK_KEY, self::GLOBAL_LOCK_SECONDS);
        if (!$lock->get()) {
            return [
                'ok'          => false,
                'result'      => 'locked',
                'message'     => 'Proses recovery lain sedang berjalan. Tunggu beberapa detik lalu coba lagi.',
                'balance'     => null,
                'transaction' => $transaction->refresh(),
            ];
        }

        try {
            $fresh = $transaction->refresh();

            if ($fresh->provider !== VipService::PROVIDER_DIGIFLAZZ) {
                return [
                    'ok'          => false,
                    'result'      => 'invalid_provider',
                    'message'     => 'Transaksi bukan transaksi Digiflazz.',
                    'balance'     => null,
                    'transaction' => $fresh,
                ];
            }

            if ($fresh->isAwaitingPriceDecision() || $fresh->dispatch_state === VipTransaction::DISPATCH_PRICE_HOLD) {
                return [
                    'ok'          => false,
                    'result'      => 'price_hold',
                    'message'     => 'Transaksi ditahan oleh Proteksi Harga Seller (profit < Rp50). Putuskan melalui panel Keputusan Harga Seller.',
                    'balance'     => null,
                    'transaction' => $fresh,
                ];
            }

            if (!in_array($fresh->recovery_status, [VipTransaction::RECOVERY_WAITING_BALANCE, VipTransaction::RECOVERY_NEEDS_REVIEW], true)
                && $fresh->dispatch_state !== VipTransaction::DISPATCH_BALANCE) {
                return [
                    'ok'          => false,
                    'result'      => 'ineligible',
                    'message'     => 'Transaksi tidak sedang berada pada status Menunggu Saldo atau Perlu Pemeriksaan.',
                    'balance'     => null,
                    'transaction' => $fresh,
                ];
            }

            $check = $this->refreshBalance(DigiflazzBalanceCheck::TRIGGER_MANUAL_RECOVERY, $admin);
            if ($check->status !== DigiflazzBalanceCheck::STATUS_OK) {
                return [
                    'ok'          => false,
                    'result'      => 'balance_check_failed',
                    'message'     => 'Gagal memeriksa saldo Digiflazz live: ' . ($check->error_message ?: 'API tidak merespons.'),
                    'balance'     => null,
                    'transaction' => $fresh,
                ];
            }

            $remainingBalance = (int) ($check->balance ?? 0);
            $outcome = $this->processSingleTransaction(
                $fresh,
                $remainingBalance,
                $admin,
                forceCooldown: true,
                isManual: true
            );

            $ok = in_array($outcome['result'], ['recovered', 'recovering'], true);

            return [
                'ok'          => $ok,
                'result'      => $outcome['result'],
                'message'     => $outcome['message'],
                'balance'     => $check->balance,
                'transaction' => $fresh->refresh(),
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * Proses satu transaksi dengan per-transaction lock + DB lockForUpdate + seluruh
     * validasi keselamatan (anti-duplicate, status check, retry limit, price & margin, saldo).
     *
     * @return array{result: string, message: string, remaining_balance: int}
     */
    private function processSingleTransaction(
        VipTransaction $transaction,
        int $remainingBalance,
        ?User $actor,
        bool $forceCooldown,
        bool $isManual
    ): array {
        $txLock = Cache::lock('digiflazz:balance-recovery:tx:' . $transaction->getKey(), 120);
        if (!$txLock->get()) {
            return [
                'result'            => 'still_waiting',
                'message'           => 'Transaksi sedang dikunci proses lain.',
                'remaining_balance' => $remainingBalance,
            ];
        }

        try {
            $fresh = VipTransaction::with('service.serviceCategory')->find($transaction->getKey());
            if ($fresh === null) {
                return [
                    'result'            => 'still_waiting',
                    'message'           => 'Transaksi tidak ditemukan.',
                    'remaining_balance' => $remainingBalance,
                ];
            }

            // 1. Sudah sukses sebelumnya (cegah kirim ulang mutlak!)
            if ($fresh->status === VipTransaction::STATUS_SUCCESS || $fresh->isEffectivelySuccess()) {
                $this->markRecovered($fresh, $remainingBalance, (int) $fresh->cost_price, 'already_succeeded', 'Transaksi sudah berstatus Sukses sebelumnya; pengiriman ulang dibatalkan untuk mencegah transaksi ganda.', $actor);

                return [
                    'result'            => 'recovered',
                    'message'           => 'Transaksi sudah berhasil sebelumnya (tidak dikirim ulang).',
                    'remaining_balance' => $remainingBalance,
                ];
            }

            // 2. Sudah refund, batal, atau belum lunas: tidak boleh dilanjutkan otomatis.
            if ($fresh->isRefunded() || $fresh->status === VipTransaction::STATUS_CANCELED || !$fresh->is_settled) {
                $msg = 'Transaksi tidak lagi layak dipulihkan otomatis (status pembayaran/refund/batal berubah). Perlu pemeriksaan admin.';
                $this->markNeedsReview($fresh, $remainingBalance, (int) $fresh->cost_price, null, 'needs_admin_review', $msg, $actor);

                return [
                    'result'            => 'needs_review',
                    'message'           => $msg,
                    'remaining_balance' => $remainingBalance,
                ];
            }

            // 3. Sudah ditahan oleh Proteksi Harga Seller: jangan bypass!
            if ($fresh->isAwaitingPriceDecision() || $fresh->dispatch_state === VipTransaction::DISPATCH_PRICE_HOLD) {
                $msg = 'Transaksi berada di Antrean Keputusan Harga Seller (< Rp50). Menunggu keputusan admin.';
                $this->markNeedsReview($fresh, $remainingBalance, (int) $fresh->cost_price, '69', 'price_hold_escalated', $msg, $actor);

                return [
                    'result'            => 'needs_review',
                    'message'           => $msg,
                    'remaining_balance' => $remainingBalance,
                ];
            }

            // 4. Pengecekan status transaksi sebelumnya: bila sudah punya trx_id atau state
            // sending/ambiguous/accepted, WAJIB cek status dengan ref_id YANG SAMA (jangan kirim order baru!).
            if ($fresh->trx_id !== null
                || in_array($fresh->dispatch_state, [
                    VipTransaction::DISPATCH_ACCEPTED,
                    VipTransaction::DISPATCH_SENDING,
                    VipTransaction::DISPATCH_AMBIGUOUS,
                ], true)) {
                return $this->recheckExistingAttempt($fresh, $remainingBalance, $actor);
            }

            // 5. Batas retry & interval aman (cooldown) untuk auto-recovery.
            $maxAttempts = $this->maxAttempts();
            if (!$isManual && (int) $fresh->recovery_attempts >= $maxAttempts) {
                $msg = "Batas maksimum auto-recovery ({$maxAttempts}x) tercapai. Membutuhkan pemeriksaan admin.";
                $this->markNeedsReview($fresh, $remainingBalance, (int) $fresh->cost_price, $fresh->provider_rc, 'retry_limit_exceeded', $msg, $actor);

                return [
                    'result'            => 'needs_review',
                    'message'           => $msg,
                    'remaining_balance' => $remainingBalance,
                ];
            }

            if (!$isManual && !$forceCooldown && $fresh->recovery_last_attempt_at !== null) {
                $cooldown = $this->cooldownSeconds();
                if ($fresh->recovery_last_attempt_at->gt(Carbon::now()->subSeconds($cooldown))) {
                    return [
                        'result'            => 'skipped_cooldown',
                        'message'           => "Menunggu interval aman ({$cooldown} detik).",
                        'remaining_balance' => $remainingBalance,
                    ];
                }
            }

            // 6. Re-validasi harga modal terbaru & aturan ProgressivePricing + proteksi margin Rp50.
            $isPostpaid = is_array(data_get($fresh->meta, 'pln_postpaid'));
            $priceEval = null;
            $costMeta = null;
            $requiredCost = max(0, (int) $fresh->cost_price);

            if (!$isPostpaid) {
                $costMeta = $this->priceProtection->resolveActualCostPrice($fresh, allowLiveFetch: true);
                $actualCost = max(0, (int) ($costMeta['cost_price'] ?? 0));
                $priceEval = $this->priceProtection->evaluate($fresh, $actualCost);
                $requiredCost = $actualCost > 0 ? $actualCost : $requiredCost;

                $catSlug = $fresh->service?->serviceCategory?->slug ?? null;
                $expectedProgressiveSell = $actualCost > 0
                    ? ProgressivePricing::calculateSellPrice($actualCost, $catSlug)
                    : (int) $fresh->sell_price;

                // Simpan audit re-validasi harga pada meta transaksi.
                $this->recordPriceRevalidationMeta($fresh, $priceEval, $costMeta, $expectedProgressiveSell);

                // Jika perubahan harga modal membuat keuntungan bersih < Rp50, TAHAN ke admin review!
                if ($priceEval['decision'] === DynamicPriceProtectionService::DECISION_ADMIN_REQUIRED) {
                    $profit = (int) $priceEval['net_profit'];
                    $profitFmt = $profit < 0
                        ? '-Rp' . number_format(abs($profit), 0, ',', '.')
                        : 'Rp' . number_format($profit, 0, ',', '.');
                    $msg = 'Harga modal berubah selama antrean (Rp'
                        . number_format((int) $priceEval['original_cost_price'], 0, ',', '.')
                        . ' -> Rp' . number_format($actualCost, 0, ',', '.')
                        . ", profit bersih {$profitFmt} < Rp" . DynamicPriceProtectionService::MIN_AUTO_NET_PROFIT
                        . ', acuan ProgressivePricing Rp' . number_format($expectedProgressiveSell, 0, ',', '.')
                        . '). Ditahan untuk pemeriksaan & keputusan admin.';

                    $this->fulfillment->holdForPriceDecisionFromRecovery($fresh, $priceEval, $costMeta);
                    $this->markNeedsReview($fresh, $remainingBalance, $actualCost, '69', 'price_hold_escalated', $msg, $actor, [
                        'expected_progressive_sell' => $expectedProgressiveSell,
                        'net_profit'                => $profit,
                        'actual_cost_price'         => $actualCost,
                    ]);

                    return [
                        'result'            => 'needs_review',
                        'message'           => $msg,
                        'remaining_balance' => $remainingBalance,
                    ];
                }
            }

            // 7. Pastikan saldo Digiflazz aktual mencukupi modal aktual transaksi ini.
            if ($requiredCost > 0 && $remainingBalance < $requiredCost) {
                $deficit = $requiredCost - $remainingBalance;
                $msg = 'Saldo Digiflazz belum mencukupi (saldo Rp'
                    . number_format($remainingBalance, 0, ',', '.')
                    . ', butuh Rp' . number_format($requiredCost, 0, ',', '.')
                    . ', kurang Rp' . number_format($deficit, 0, ',', '.') . ').';

                DB::transaction(function () use ($fresh, $remainingBalance, $msg) {
                    $row = VipTransaction::whereKey($fresh->getKey())->lockForUpdate()->first();
                    if ($row && !$row->is_final) {
                        $row->recovery_status = VipTransaction::RECOVERY_WAITING_BALANCE;
                        $row->buyer_last_saldo = max(0, $remainingBalance);
                        $row->recovery_last_error = mb_substr($msg, 0, 500);
                        $row->save();
                    }
                });

                $this->logEvent(
                    $fresh,
                    'balance_insufficient',
                    VipTransaction::RECOVERY_WAITING_BALANCE,
                    (int) $fresh->recovery_attempts,
                    $remainingBalance,
                    $requiredCost,
                    null,
                    $msg,
                    $actor
                );

                return [
                    'result'            => 'still_waiting',
                    'message'           => $msg,
                    'remaining_balance' => $remainingBalance,
                ];
            }

            // 8. Saldo mencukupi & harga/margin valid: klaim recovery atomik dan kirim ke Digiflazz.
            $attemptNo = 0;
            $claimed = false;

            DB::transaction(function () use ($fresh, $remainingBalance, &$attemptNo, &$claimed) {
                /** @var VipTransaction|null $row */
                $row = VipTransaction::whereKey($fresh->getKey())->lockForUpdate()->first();
                if ($row === null || $row->trx_id !== null || $row->is_final || $row->isEffectivelySuccess()) {
                    return;
                }

                $attemptNo = (int) $row->recovery_attempts + 1;
                $row->recovery_status = VipTransaction::RECOVERY_RECOVERING;
                $row->recovery_attempts = $attemptNo;
                $row->recovery_last_attempt_at = Carbon::now();
                $row->buyer_last_saldo = max(0, $remainingBalance);
                $row->save();

                $fresh->setRawAttributes($row->getAttributes(), true);
                $claimed = true;
            });

            if (!$claimed) {
                return [
                    'result'            => 'still_waiting',
                    'message'           => 'Transaksi sudah diproses oleh worker lain.',
                    'remaining_balance' => $remainingBalance,
                ];
            }

            $this->logEvent(
                $fresh,
                $isManual ? 'manual_retry' : 'retry_dispatched',
                VipTransaction::RECOVERY_RECOVERING,
                $attemptNo,
                $remainingBalance,
                $requiredCost,
                null,
                ($isManual ? 'Admin memicu' : 'Auto-recovery menjalankan') . " pengiriman ulang aman (percobaan #{$attemptNo}, saldo Rp" . number_format($remainingBalance, 0, ',', '.') . ').',
                $actor
            );

            try {
                $lockBusy = false;
                $after = $this->fulfillment->dispatchFromBalanceRecovery($fresh, $priceEval, $costMeta, $lockBusy);

                if ($lockBusy) {
                    // Worker lain sedang memegang kunci digi-fulfill:{id}: JANGAN hanguskan kuota retry
                    // dan JANGAN catat error palsu; kembalikan ke waiting_supplier_balance dengan bersih.
                    DB::transaction(function () use ($fresh, $attemptNo) {
                        $row = VipTransaction::whereKey($fresh->getKey())->lockForUpdate()->first();
                        if ($row && $row->trx_id === null && $row->recovery_status === VipTransaction::RECOVERY_RECOVERING) {
                            $row->recovery_status = VipTransaction::RECOVERY_WAITING_BALANCE;
                            $row->recovery_attempts = max(0, $attemptNo - 1);
                            $row->save();
                        }
                    });

                    return [
                        'result'            => 'still_waiting',
                        'message'           => 'Transaksi sedang diproses oleh kunci fulfillment lain; percobaan tidak dihitung.',
                        'remaining_balance' => $remainingBalance,
                    ];
                }
            } catch (VipaymentDispatchBlockedException $e) {
                $fresh->refresh();
                $msg = 'Timeout/respons ambigu dari Digiflazz saat recovery: ' . $e->getMessage();
                $this->markNeedsReview($fresh, $remainingBalance, $requiredCost, $fresh->provider_rc, 'api_timeout', $msg, $actor);

                return [
                    'result'            => 'needs_review',
                    'message'           => $msg,
                    'remaining_balance' => $remainingBalance,
                ];
            } catch (ProviderUnavailableException $e) {
                $fresh->refresh();
                $msg = 'Provider sementara tidak tersedia saat recovery: ' . $e->getMessage();
                $this->revertOrEscalate($fresh, $remainingBalance, $requiredCost, $fresh->provider_rc, 'api_timeout', $msg, $actor, $isManual);

                return [
                    'result'            => $fresh->recovery_status === VipTransaction::RECOVERY_NEEDS_REVIEW ? 'needs_review' : 'still_waiting',
                    'message'           => $msg,
                    'remaining_balance' => $remainingBalance,
                ];
            } catch (Throwable $e) {
                $fresh->refresh();
                $msg = 'Kesalahan tak terduga saat recovery: ' . $e->getMessage();
                $this->markNeedsReview($fresh, $remainingBalance, $requiredCost, $fresh->provider_rc, 'needs_admin_review', $msg, $actor);

                return [
                    'result'            => 'needs_review',
                    'message'           => $msg,
                    'remaining_balance' => $remainingBalance,
                ];
            }

            // 9. Evaluasi hasil respons Digiflazz setelah pengiriman.
            $after->refresh();

            if ($after->status === VipTransaction::STATUS_SUCCESS) {
                $newBalance = $after->buyer_last_saldo !== null
                    ? max(0, (int) $after->buyer_last_saldo)
                    : max(0, $remainingBalance - $requiredCost);

                $this->markRecovered($after, $newBalance, $requiredCost, 'recovered', "Transaksi berhasil dipulihkan (Sukses) pada percobaan #{$attemptNo}.", $actor);

                return [
                    'result'            => 'recovered',
                    'message'           => "Transaksi {$after->reference} berhasil dipulihkan (Sukses).",
                    'remaining_balance' => $newBalance,
                ];
            }

            if ($after->trx_id !== null && in_array($after->status, VipTransaction::OPEN_STATUSES, true)) {
                $newBalance = $after->buyer_last_saldo !== null
                    ? max(0, (int) $after->buyer_last_saldo)
                    : max(0, $remainingBalance - $requiredCost);

                DB::transaction(function () use ($after) {
                    $row = VipTransaction::whereKey($after->getKey())->lockForUpdate()->first();
                    if ($row && $row->recovery_status !== VipTransaction::RECOVERY_RECOVERED) {
                        $row->recovery_status = VipTransaction::RECOVERY_RECOVERING;
                        $row->recovery_last_error = null;
                        $row->save();
                    }
                });

                return [
                    'result'            => 'recovering',
                    'message'           => "Transaksi {$after->reference} diterima Digiflazz dan sedang diproses (Pending).",
                    'remaining_balance' => $newBalance,
                ];
            }

            if ($after->dispatch_state === VipTransaction::DISPATCH_PRICE_HOLD || $after->isAwaitingPriceDecision()) {
                $msg = 'Digiflazz mengembalikan RC 69 (harga seller naik melampaui batas). Masuk Antrean Keputusan Admin.';
                $this->markNeedsReview($after, $remainingBalance, $requiredCost, '69', 'price_hold_escalated', $msg, $actor);

                return [
                    'result'            => 'needs_review',
                    'message'           => $msg,
                    'remaining_balance' => $remainingBalance,
                ];
            }

            if ($after->dispatch_state === VipTransaction::DISPATCH_BALANCE) {
                $latestBal = $after->buyer_last_saldo !== null ? (int) $after->buyer_last_saldo : $remainingBalance;
                $msg = 'Digiflazz masih melaporkan saldo kurang (' . ($after->provider_rc ? "RC {$after->provider_rc}" : 'saldo kurang') . ').';
                $this->revertOrEscalate($after, $latestBal, $requiredCost, $after->provider_rc, 'balance_insufficient', $msg, $actor, $isManual);

                return [
                    'result'            => $after->recovery_status === VipTransaction::RECOVERY_NEEDS_REVIEW ? 'needs_review' : 'still_waiting',
                    'message'           => $msg,
                    'remaining_balance' => $latestBal,
                ];
            }

            // Kegagalan lain / permanen (misal RC 43/14/02): jangan loop ulang, arahkan ke pemeriksaan admin.
            $msg = 'Recovery menerima status akhir ' . ($after->status ?? 'unknown')
                . ($after->provider_rc ? " (RC {$after->provider_rc})" : '')
                . ($after->provider_message ? ": {$after->provider_message}" : '.');
            $this->markNeedsReview($after, $remainingBalance, $requiredCost, $after->provider_rc, 'needs_admin_review', $msg, $actor);

            return [
                'result'            => 'needs_review',
                'message'           => $msg,
                'remaining_balance' => $remainingBalance,
            ];
        } finally {
            $txLock->release();
        }
    }

    /**
     * Transaksi sudah memiliki trx_id atau state ambigu/sending: WAJIB cek status
     * memakai ref_id YANG SAMA, dilarang keras membuat order baru.
     *
     * @return array{result: string, message: string, remaining_balance: int}
     */
    private function recheckExistingAttempt(VipTransaction $fresh, int $remainingBalance, ?User $actor): array
    {
        try {
            $checked = $this->fulfillment->checkStatus($fresh);
            $checked->refresh();

            if ($checked->status === VipTransaction::STATUS_SUCCESS || $checked->isEffectivelySuccess()) {
                $this->markRecovered($checked, $remainingBalance, (int) $checked->cost_price, 'already_succeeded', 'Pengecekan status ref_id sebelumnya mengonfirmasi transaksi SUKSES di Digiflazz (cegah kirim ganda).', $actor);

                return [
                    'result'            => 'recovered',
                    'message'           => 'Transaksi terkonfirmasi sudah Sukses di Digiflazz (tidak dikirim ulang).',
                    'remaining_balance' => $remainingBalance,
                ];
            }

            if ($checked->trx_id !== null && in_array($checked->status, VipTransaction::OPEN_STATUSES, true)) {
                DB::transaction(function () use ($checked) {
                    $row = VipTransaction::whereKey($checked->getKey())->lockForUpdate()->first();
                    if ($row) {
                        $row->recovery_status = VipTransaction::RECOVERY_RECOVERING;
                        $row->save();
                    }
                });

                $this->logEvent($checked, 'status_rechecked', VipTransaction::RECOVERY_RECOVERING, (int) $checked->recovery_attempts, $remainingBalance, (int) $checked->cost_price, $checked->provider_rc, 'Pengecekan status ref_id sebelumnya masih Pending/Diproses di Digiflazz.', $actor);

                return [
                    'result'            => 'recovering',
                    'message'           => 'Transaksi sebelumnya masih diproses di Digiflazz.',
                    'remaining_balance' => $remainingBalance,
                ];
            }

            $msg = 'Status attempt sebelumnya perlu diperiksa admin (status: ' . ($checked->status ?? '-') . ', RC: ' . ($checked->provider_rc ?? '-') . ').';
            $this->markNeedsReview($checked, $remainingBalance, (int) $checked->cost_price, $checked->provider_rc, 'needs_admin_review', $msg, $actor);

            return [
                'result'            => 'needs_review',
                'message'           => $msg,
                'remaining_balance' => $remainingBalance,
            ];
        } catch (Throwable $e) {
            $msg = 'Gagal memastikan status attempt sebelumnya (ambigu/timeout): ' . $e->getMessage();
            $this->markNeedsReview($fresh, $remainingBalance, (int) $fresh->cost_price, $fresh->provider_rc, 'api_timeout', $msg, $actor);

            return [
                'result'            => 'needs_review',
                'message'           => $msg,
                'remaining_balance' => $remainingBalance,
            ];
        }
    }

    private function revertOrEscalate(
        VipTransaction $tx,
        int $balance,
        int $requiredCost,
        ?string $rc,
        string $event,
        string $message,
        ?User $actor,
        bool $isManual
    ): void {
        if (!$isManual && (int) $tx->recovery_attempts >= $this->maxAttempts()) {
            $fullMsg = $message . " Batas maksimum retry ({$this->maxAttempts()}x) tercapai; perlu pemeriksaan admin.";
            $this->markNeedsReview($tx, $balance, $requiredCost, $rc, 'retry_limit_exceeded', $fullMsg, $actor);

            return;
        }

        DB::transaction(function () use ($tx, $balance, $message) {
            $row = VipTransaction::whereKey($tx->getKey())->lockForUpdate()->first();
            if ($row && !$row->is_final) {
                $row->recovery_status = VipTransaction::RECOVERY_WAITING_BALANCE;
                $row->buyer_last_saldo = max(0, $balance);
                $row->recovery_last_error = mb_substr($message, 0, 500);
                $row->save();
                $tx->setRawAttributes($row->getAttributes(), true);
            }
        });

        $this->logEvent($tx, $event, VipTransaction::RECOVERY_WAITING_BALANCE, (int) $tx->recovery_attempts, $balance, $requiredCost, $rc, $message, $actor);
    }

    private function markRecovered(
        VipTransaction $tx,
        ?int $balance,
        int $requiredCost,
        string $event,
        string $message,
        ?User $actor
    ): void {
        $now = Carbon::now();

        DB::transaction(function () use ($tx, $balance, $now) {
            $row = VipTransaction::whereKey($tx->getKey())->lockForUpdate()->first();
            if ($row === null) {
                return;
            }
            $row->recovery_status = VipTransaction::RECOVERY_RECOVERED;
            $row->recovered_at = $row->recovered_at ?? $now;
            $row->recovery_last_error = null;
            if ($balance !== null && $balance >= 0) {
                $row->buyer_last_saldo = $balance;
            }
            $row->save();
            $tx->setRawAttributes($row->getAttributes(), true);
        });

        $this->logEvent($tx, $event, VipTransaction::RECOVERY_RECOVERED, (int) $tx->recovery_attempts, $balance, $requiredCost, $tx->provider_rc, $message, $actor);
    }

    /** @param array<string, mixed> $meta */
    private function markNeedsReview(
        VipTransaction $tx,
        ?int $balance,
        int $requiredCost,
        ?string $rc,
        string $event,
        string $message,
        ?User $actor,
        array $meta = []
    ): void {
        DB::transaction(function () use ($tx, $balance, $message) {
            $row = VipTransaction::whereKey($tx->getKey())->lockForUpdate()->first();
            if ($row === null) {
                return;
            }
            $row->recovery_status = VipTransaction::RECOVERY_NEEDS_REVIEW;
            $row->recovery_last_error = mb_substr($message, 0, 500);
            if ($balance !== null && $balance >= 0) {
                $row->buyer_last_saldo = $balance;
            }
            $row->save();
            $tx->setRawAttributes($row->getAttributes(), true);
        });

        $this->logEvent($tx, $event, VipTransaction::RECOVERY_NEEDS_REVIEW, (int) $tx->recovery_attempts, $balance, $requiredCost, $rc, $message, $actor, $meta);
    }

    /**
     * @param  array<string, mixed>  $eval
     * @param  array<string, mixed>  $costMeta
     */
    private function recordPriceRevalidationMeta(VipTransaction $tx, array $eval, array $costMeta, int $expectedProgressiveSell): void
    {
        DB::transaction(function () use ($tx, $eval, $costMeta, $expectedProgressiveSell) {
            $row = VipTransaction::whereKey($tx->getKey())->lockForUpdate()->first();
            if ($row === null) {
                return;
            }
            $meta = (array) ($row->meta ?? []);
            $meta['balance_recovery'] = array_merge((array) ($meta['balance_recovery'] ?? []), [
                'price_revalidated_at'      => Carbon::now()->toIso8601String(),
                'original_cost_price'       => (int) ($eval['original_cost_price'] ?? 0),
                'actual_cost_price'         => (int) ($eval['actual_cost_price'] ?? 0),
                'expected_progressive_sell' => $expectedProgressiveSell,
                'net_profit'                => (int) ($eval['net_profit'] ?? 0),
                'decision'                  => (string) ($eval['decision'] ?? ''),
                'cost_source'               => $costMeta['source'] ?? null,
            ]);
            $row->meta = $meta;
            $row->save();
            $tx->setRawAttributes($row->getAttributes(), true);
        });
    }

    /**
     * Crash-recovery: tangani transaksi yang tertinggal di `recovery_status = recovering`
     * dengan `trx_id = null` melewati jendela aman (SENDING_WINDOW_SECONDS = 300 dtk).
     *  - Bila dispatch_state `sending`/`ambiguous` -> request mungkin sudah keluar: cek status
     *    pakai ref_id YANG SAMA (tidak pernah membuat order baru).
     *  - Bila dispatch_state `balance`/null -> request pasti belum keluar: kembalikan ke
     *    `waiting_supplier_balance` agar dilanjutkan otomatis oleh siklus ini.
     */
    private function recoverStaleRecoveringTransactions(?User $actor = null): void
    {
        $staleCutoff = Carbon::now()->subSeconds(DigiflazzFulfillmentService::SENDING_WINDOW_SECONDS);

        $staleRows = VipTransaction::query()
            ->where('provider', VipService::PROVIDER_DIGIFLAZZ)
            ->where('recovery_status', VipTransaction::RECOVERY_RECOVERING)
            ->whereNull('trx_id')
            ->whereNotIn('status', [VipTransaction::STATUS_SUCCESS, VipTransaction::STATUS_CANCELED, VipTransaction::STATUS_ERROR])
            ->where(function ($q) use ($staleCutoff) {
                $q->whereNull('recovery_last_attempt_at')
                    ->orWhere('recovery_last_attempt_at', '<=', $staleCutoff);
            })
            ->orderBy('id')
            ->limit(25)
            ->get();

        foreach ($staleRows as $stale) {
            $txLock = Cache::lock('digiflazz:balance-recovery:tx:' . $stale->getKey(), 60);
            if (!$txLock->get()) {
                continue;
            }

            try {
                $fresh = VipTransaction::find($stale->getKey());
                if ($fresh === null || $fresh->trx_id !== null || $fresh->recovery_status !== VipTransaction::RECOVERY_RECOVERING) {
                    continue;
                }

                if (in_array($fresh->dispatch_state, [VipTransaction::DISPATCH_SENDING, VipTransaction::DISPATCH_AMBIGUOUS], true)
                    && filled($fresh->provider_ref_id)) {
                    $this->recheckExistingAttempt($fresh, (int) ($fresh->buyer_last_saldo ?? 0), $actor);
                    continue;
                }

                DB::transaction(function () use ($fresh) {
                    $row = VipTransaction::whereKey($fresh->getKey())->lockForUpdate()->first();
                    if ($row && $row->trx_id === null && $row->recovery_status === VipTransaction::RECOVERY_RECOVERING) {
                        $row->recovery_status = VipTransaction::RECOVERY_WAITING_BALANCE;
                        $row->recovery_last_error = 'Dipulihkan ke antrean setelah proses sebelumnya terhenti sebelum pengiriman.';
                        $row->save();
                        $fresh->setRawAttributes($row->getAttributes(), true);
                    }
                });

                $this->logEvent(
                    $fresh,
                    'crash_recovered_to_queue',
                    VipTransaction::RECOVERY_WAITING_BALANCE,
                    (int) $fresh->recovery_attempts,
                    $fresh->buyer_last_saldo,
                    (int) $fresh->cost_price,
                    $fresh->provider_rc,
                    'Transaksi dikembalikan aman ke antrean waiting_supplier_balance setelah proses sebelumnya terhenti sebelum pengiriman.',
                    $actor
                );
            } finally {
                $txLock->release();
            }
        }
    }

    private function waitingQueueQuery()
    {
        return VipTransaction::query()
            ->where('provider', VipService::PROVIDER_DIGIFLAZZ)
            ->whereIn('payment_status', [VipTransaction::PAY_PAID, VipTransaction::PAY_MANUAL])
            ->whereNotIn('status', [VipTransaction::STATUS_CANCELED])
            ->where(function ($q) {
                $q->where('recovery_status', VipTransaction::RECOVERY_WAITING_BALANCE)
                    ->orWhere(function ($legacy) {
                        $legacy->whereNull('recovery_status')
                            ->where('meta->provider_dispatch->state', VipTransaction::DISPATCH_BALANCE);
                    });
            })
            ->orderByRaw('COALESCE(recovery_failed_at, created_at) ASC')
            ->orderBy('id');
    }

    public function countByRecoveryStatus(string $status): int
    {
        if (!VipTransaction::hasRecoveryColumns()) {
            return 0;
        }

        return VipTransaction::query()
            ->where('provider', VipService::PROVIDER_DIGIFLAZZ)
            ->where('recovery_status', $status)
            ->count();
    }

    public function latestBalanceCheck(): ?DigiflazzBalanceCheck
    {
        if (!Schema::hasTable('digiflazz_balance_checks')) {
            return null;
        }

        return DigiflazzBalanceCheck::query()->latest('checked_at')->latest('id')->first();
    }

    /** @param array<string, mixed> $attributes */
    private function recordBalanceCheck(array $attributes): DigiflazzBalanceCheck
    {
        if (!Schema::hasTable('digiflazz_balance_checks')) {
            return new DigiflazzBalanceCheck($attributes);
        }

        return DigiflazzBalanceCheck::create($attributes);
    }

    /** @param array<string, mixed> $meta */
    private function logEvent(
        VipTransaction $tx,
        string $event,
        string $recoveryStatus,
        int $attemptNo,
        ?int $supplierBalance,
        ?int $requiredCost,
        ?string $providerRc,
        string $message,
        ?User $actor = null,
        array $meta = []
    ): void {
        if (!Schema::hasTable('digiflazz_recovery_logs')) {
            return;
        }

        try {
            // Hindari spam log `balance_insufficient` berulang tiap 2 menit dengan saldo & modal identik dalam 30 menit.
            if ($event === 'balance_insufficient') {
                $lastLog = DigiflazzRecoveryLog::query()
                    ->where('vip_transaction_id', $tx->getKey())
                    ->latest('id')
                    ->first();
                if ($lastLog !== null
                    && $lastLog->event === 'balance_insufficient'
                    && $lastLog->supplier_balance === ($supplierBalance !== null ? max(0, $supplierBalance) : null)
                    && $lastLog->required_cost === ($requiredCost !== null ? max(0, $requiredCost) : null)
                    && $lastLog->created_at !== null
                    && $lastLog->created_at->gt(Carbon::now()->subMinutes(30))) {
                    return;
                }
            }

            DigiflazzRecoveryLog::create([
                'vip_transaction_id' => $tx->getKey(),
                'reference'          => (string) $tx->reference,
                'event'              => $event,
                'recovery_status'    => $recoveryStatus,
                'attempt_no'         => max(0, $attemptNo),
                'supplier_balance'   => $supplierBalance !== null ? max(0, $supplierBalance) : null,
                'required_cost'      => $requiredCost !== null ? max(0, $requiredCost) : null,
                'provider_rc'        => $providerRc,
                'message'            => mb_substr($message, 0, 500),
                'actor_id'           => $actor?->id,
                'meta'               => $meta !== [] ? $meta : null,
            ]);
        } catch (Throwable $e) {
            Log::warning('digiflazz.recovery_log.failed', [
                'reference' => $tx->reference,
                'event'     => $event,
                'error'     => $e->getMessage(),
            ]);
        }
    }
}
