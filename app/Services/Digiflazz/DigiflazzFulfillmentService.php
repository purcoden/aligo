<?php

namespace App\Services\Digiflazz;

use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Fulfillment\DynamicPriceProtectionService;
use App\Services\Payment\OrderAttention;
use App\Services\Payment\TransactionRefundService;
use App\Services\ProviderUnavailableException;
use App\Services\Vipayment\TransactionUpdater;
use App\Services\Vipayment\VipaymentDispatchBlockedException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Adapter fulfillment Digiflazz (prepaid) untuk pesanan FAVOR.
 *
 * Jaminan utama (tidak ada transaksi ganda):
 *  1. Pengiriman hanya untuk pesanan LUNAS (is_settled: dibayar / input admin).
 *     Pembayaran manual yang belum diverifikasi admin tidak pernah lewat sini.
 *  2. `ref_id` deterministik per transaksi (provider_ref_id), disimpan SEBELUM
 *     request keluar. Digiflazz mengidempotenkan transaksi berdasarkan ref_id.
 *  3. Parameter order (sku, customer_no, max_price) dibekukan di meta saat klaim
 *     dan dipakai ulang persis sama untuk semua pengiriman ulang / cek status.
 *  4. Kunci cache + kunci baris DB (lockForUpdate) pada klaim pengiriman.
 *  5. Timeout/respons tak terbaca = AMBIGU. Tidak dibuat ref_id baru; pemulihan
 *     hanya dengan mengirim ulang ref_id yang SAMA (cek status resmi Digiflazz),
 *     minimal 60 detik antar panggilan dan tidak pernah untuk transaksi > 80 hari
 *     (di atas 90 hari Digiflazz membuat transaksi BARU).
 *  6. Status pembayaran dan status fulfillment dipisah; modul ini tidak
 *     mengubah payment_status.
 */
class DigiflazzFulfillmentService
{
    public const SENDING_WINDOW_SECONDS = 300;
    public const STATUS_CHECK_MIN_INTERVAL = 60;
    public const STATUS_CHECK_MAX_AGE_DAYS = 80;

    /** RC masih diproses di Digiflazz/operator (03 = Pending, 39 = Process, 99 = DF Router Issue). */
    private const PENDING_RC = ['03', '39', '99'];

    /** RC "Gagal" yang BELUM membentuk transaksi dan pasti tanpa pemotongan saldo.
     *  Catatan: RC 69 (Harga seller > Harga max Buyer) ditangani terpisah oleh
     *  Dynamic Seller Price Protection (masuk Antrean Keputusan Admin, bukan error/refund langsung). */
    private const REJECTED_NOT_FORMED = ['40', '41', '42', '43', '45', '47', '63', '64', '65', '67', '68', '80', '81', '82', '87', '88'];

    /** Saldo/deposit kurang: pesanan tetap pending, boleh dicoba lagi setelah deposit. */
    private const BALANCE_RC = ['44', '61'];

    /** Gangguan sementara di sisi Digiflazz/seller, transaksi belum terbentuk: boleh dicoba lagi. */
    private const TRANSIENT_NOT_FORMED = ['56', '62', '66'];

    /**
     * RC kegagalan final yang benar-benar retryable melalui tombol Kirim Ulang (ref_id baru):
     * timeout/gangguan biller atau seller sementara, bukan kesalahan data pelanggan/SKU/harga/saldo.
     */
    public const RETRYABLE_FAILURE_RCS = [
        '01', // Timeout
        '02', // Transaksi Gagal (generic seller/biller failure)
        '55', // Produk sedang gangguan sementara
        '56', // Limit saldo seller sementara
        '58', // Sedang cut off (bisa dicoba ulang setelah cut off)
        '62', // Seller sedang mengalami gangguan
        '66', // Gangguan / cut off sementara seller
        '70', // Timeout dari biller
        '83', // Limitasi sementara
        '85', // Limitasi sementara transaksi
    ];

    private readonly DynamicPriceProtectionService $priceProtection;

    public function __construct(
        private readonly DigiflazzClient $client,
        private readonly TransactionUpdater $updater,
        ?DynamicPriceProtectionService $priceProtection = null,
    ) {
        $this->priceProtection = $priceProtection ?? new DynamicPriceProtectionService($this->client);
    }

    // ------------------------------------------------------------------
    // Pengiriman pertama
    // ------------------------------------------------------------------

    public function fulfill(VipTransaction $transaction): VipTransaction
    {
        if ($transaction->trx_id !== null) {
            return $transaction;   // sudah diterima Digiflazz
        }

        $lock = Cache::lock('digi-fulfill:' . $transaction->getKey(), 120);

        if (!$lock->get()) {
            return $transaction;   // proses lain yang bertanggung jawab
        }

        try {
            $transaction->refresh();

            if ($transaction->trx_id !== null) {
                return $transaction;
            }

            $this->assertAvailable($transaction);

            // Transaksi yang sedang ditahan oleh Dynamic Seller Price Protection TIDAK BOLEH
            // dikirim otomatis sebelum admin memutuskan (LANJUTKAN / JANGAN LANJUTKAN).
            if ($transaction->isAwaitingPriceDecision() || $transaction->dispatch_state === VipTransaction::DISPATCH_PRICE_HOLD) {
                return $transaction;
            }

            // Sudah pernah dikirim (ambigu / sending basi): cek status dengan ref_id YANG SAMA.
            if (filled($transaction->provider_ref_id) && $transaction->dispatch_state !== null
                && !in_array($transaction->dispatch_state, VipTransaction::DISPATCH_ALLOWED_TO_SEND, true)) {
                return $this->checkStatusLocked($transaction);
            }

            // Universal Dynamic Seller Price Protection (seluruh SKU prepaid ID & INTL).
            $isPostpaid = is_array(data_get($transaction->meta, 'pln_postpaid'));
            $priceEval = null;
            $costMeta = null;
            $maxPriceOverride = null;

            if (!$isPostpaid) {
                $costMeta = $this->priceProtection->resolveActualCostPrice($transaction, allowLiveFetch: false);
                $priceEval = $this->priceProtection->evaluate($transaction, (int) $costMeta['cost_price']);

                if ($priceEval['decision'] === DynamicPriceProtectionService::DECISION_ADMIN_REQUIRED) {
                    return $this->holdForPriceDecision($transaction, $priceEval, $costMeta, 'pre_dispatch_price_check');
                }

                // Pastikan saldo supplier cukup sebelum mengirim transaksi bila pengecekan saldo aktif.
                if ($this->shouldCheckBalanceBeforeDispatch()) {
                    $balanceOk = $this->checkSupplierBalanceBeforeAutoDispatch($transaction, (int) $costMeta['cost_price']);
                    if (!$balanceOk) {
                        return $transaction->refresh();
                    }
                }

                $maxPriceOverride = (int) $priceEval['safe_auto_max_price'];
            }

            $this->claim($transaction, $maxPriceOverride, $priceEval, $costMeta);

            // claim() menyalin baris terbaru bila proses lain sudah mengisi trx_id:
            // jangan kirim ulang ke provider.
            if ($transaction->trx_id !== null) {
                return $transaction;
            }

            return $this->send($transaction);
        } finally {
            $lock->release();
        }
    }

    /**
     * Kirim ulang transaksi dari antrean `waiting_supplier_balance` setelah saldo
     * Digiflazz terverifikasi cukup dan harga/margin sudah divalidasi ulang.
     *
     * Memakai kunci `digi-fulfill:{id}` yang sama dengan fulfill()/checkStatus() agar
     * tidak pernah terjadi pengiriman ganda meski berjalan bersamaan dengan cron/webhook.
     *
     * @param  array<string, mixed>|null  $priceEval
     * @param  array<string, mixed>|null  $costMeta
     */
    public function dispatchFromBalanceRecovery(
        VipTransaction $transaction,
        ?array $priceEval = null,
        ?array $costMeta = null,
        bool &$lockBusy = false
    ): VipTransaction {
        $lockBusy = false;

        if ($transaction->trx_id !== null) {
            return $transaction;
        }

        $lock = Cache::lock('digi-fulfill:' . $transaction->getKey(), 120);
        if (!$lock->get()) {
            $lockBusy = true;

            return $transaction;
        }

        try {
            $transaction->refresh();

            if ($transaction->trx_id !== null) {
                return $transaction;
            }

            $this->assertAvailable($transaction);

            if ($transaction->isAwaitingPriceDecision() || $transaction->dispatch_state === VipTransaction::DISPATCH_PRICE_HOLD) {
                return $transaction;
            }

            if (filled($transaction->provider_ref_id) && $transaction->dispatch_state !== null
                && !in_array($transaction->dispatch_state, VipTransaction::DISPATCH_ALLOWED_TO_SEND, true)) {
                return $this->checkStatusLocked($transaction);
            }

            $maxPriceOverride = ($priceEval !== null && isset($priceEval['safe_auto_max_price']))
                ? (int) $priceEval['safe_auto_max_price']
                : null;

            // Karena kegagalan saldo kurang (RC 44/61 atau pre-check) TIDAK membentuk transaksi di Digiflazz,
            // perbarui max_price pada provider_request (tetap memakai ref_id & customer_no yang sama)
            // agar proteksi harga Rp50 mencerminkan evaluasi modal terbaru saat recovery.
            if ($maxPriceOverride !== null && $maxPriceOverride > 0) {
                DB::transaction(function () use ($transaction, $maxPriceOverride) {
                    $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();
                    if ($fresh !== null && $fresh->trx_id === null) {
                        $meta = (array) ($fresh->meta ?? []);
                        if (is_array($meta['provider_request'] ?? null) && ($meta['provider_request']['commands'] ?? null) !== 'pay-pasca') {
                            $meta['provider_request']['max_price'] = $maxPriceOverride;
                            $fresh->meta = $meta;
                            $fresh->save();
                            $transaction->setRawAttributes($fresh->getAttributes(), true);
                        }
                    }
                });
            }

            $this->claim($transaction, $maxPriceOverride, $priceEval, $costMeta);

            if ($transaction->trx_id !== null) {
                return $transaction;
            }

            return $this->send($transaction);
        } finally {
            $lock->release();
        }
    }

    /**
     * Eskalasi transaksi dari antrean saldo ke Antrean Keputusan Harga Admin bila
     * perubahan harga modal selama antrean membuat profit bersih < Rp50.
     *
     * @param  array<string, mixed>  $eval
     * @param  array<string, mixed>  $costMeta
     */
    public function holdForPriceDecisionFromRecovery(
        VipTransaction $transaction,
        array $eval,
        array $costMeta
    ): VipTransaction {
        return $this->holdForPriceDecision($transaction, $eval, $costMeta, 'balance_recovery_price_check');
    }

    /**
     * Cek apakah transaksi Digiflazz yang gagal memenuhi syarat untuk dikirim ulang
     * dengan ref_id baru oleh admin.
     */
    public function canRetryFailed(VipTransaction $transaction): bool
    {
        return $this->retryEligibility($transaction)['eligible'];
    }

    /**
     * Ringkasan kelayakan retry + riwayat seluruh attempt provider untuk UI admin.
     *
     * @return array{
     *   eligible: bool,
     *   reason: ?string,
     *   next_ref_id: ?string,
     *   attempts: array<int, array<string, mixed>>
     * }
     */
    public function retryEligibility(VipTransaction $transaction): array
    {
        $attempts = $this->formatAttemptHistory($transaction);

        if ($transaction->provider !== VipService::PROVIDER_DIGIFLAZZ) {
            return [
                'eligible'    => false,
                'reason'      => 'Retry otomatis dengan ref_id baru hanya tersedia untuk transaksi Digiflazz.',
                'next_ref_id' => null,
                'attempts'    => $attempts,
            ];
        }

        if ($transaction->isRefunded()) {
            return [
                'eligible'    => false,
                'reason'      => 'Transaksi sudah di-refund dan tidak boleh dikirim ulang.',
                'next_ref_id' => null,
                'attempts'    => $attempts,
            ];
        }

        if ($transaction->hasCompletedReplacement()) {
            $repId = data_get($transaction->meta, 'replacement_order.id');
            $repRef = data_get($transaction->meta, 'replacement_order.reference');

            return [
                'eligible'    => false,
                'reason'      => "Layanan sudah diselesaikan melalui pesanan pengganti #{$repId} ({$repRef}). Tombol Kirim Ulang dinonaktifkan.",
                'next_ref_id' => null,
                'attempts'    => $attempts,
            ];
        }

        if ($transaction->isAwaitingPriceDecision() || $transaction->dispatch_state === VipTransaction::DISPATCH_PRICE_HOLD) {
            return [
                'eligible'    => false,
                'reason'      => 'Transaksi sedang menunggu keputusan harga seller (LANJUTKAN / JANGAN LANJUTKAN). Gunakan panel Keputusan Harga Seller.',
                'next_ref_id' => null,
                'attempts'    => $attempts,
            ];
        }

        if ($transaction->dispatch_state === VipTransaction::DISPATCH_BALANCE
            || in_array(trim((string) ($transaction->provider_rc ?? '')), self::BALANCE_RC, true)) {
            return [
                'eligible'    => false,
                'reason'      => 'Transaksi tertahan karena saldo supplier (Digiflazz) belum mencukupi. Isi saldo terlebih dahulu; tombol Kirim Ulang diblokir.',
                'next_ref_id' => null,
                'attempts'    => $attempts,
            ];
        }

        if ($transaction->payment_status !== VipTransaction::PAY_PAID) {
            return [
                'eligible'    => false,
                'reason'      => 'Tombol Kirim Ulang hanya aktif jika pembayaran sudah lunas (paid).',
                'next_ref_id' => null,
                'attempts'    => $attempts,
            ];
        }

        if (in_array($transaction->status, VipTransaction::OPEN_STATUSES, true)) {
            return [
                'eligible'    => false,
                'reason'      => 'Status provider masih pending/diproses. Tunggu hingga status final untuk mencegah transaksi ganda.',
                'next_ref_id' => null,
                'attempts'    => $attempts,
            ];
        }

        if ($transaction->status === VipTransaction::STATUS_SUCCESS || $transaction->isEffectivelySuccess()) {
            return [
                'eligible'    => false,
                'reason'      => 'Transaksi sudah berhasil di provider.',
                'next_ref_id' => null,
                'attempts'    => $attempts,
            ];
        }

        if ($transaction->status !== VipTransaction::STATUS_ERROR) {
            return [
                'eligible'    => false,
                'reason'      => 'Hanya transaksi berstatus Gagal (failed) yang dapat dikirim ulang.',
                'next_ref_id' => null,
                'attempts'    => $attempts,
            ];
        }

        if (in_array($transaction->dispatch_state, [VipTransaction::DISPATCH_SENDING, VipTransaction::DISPATCH_AMBIGUOUS], true)) {
            return [
                'eligible'    => false,
                'reason'      => 'Status pengiriman ke provider belum pasti (pending/ambigu). Cek status terlebih dahulu untuk mencegah transaksi ganda.',
                'next_ref_id' => null,
                'attempts'    => $attempts,
            ];
        }

        $rc = trim((string) ($transaction->provider_rc ?? ''));
        if ($rc === '' || !in_array($rc, self::RETRYABLE_FAILURE_RCS, true)) {
            return [
                'eligible'    => false,
                'reason'      => $this->nonRetryableReason($rc),
                'next_ref_id' => null,
                'attempts'    => $attempts,
            ];
        }

        return [
            'eligible'    => true,
            'reason'      => null,
            'next_ref_id' => $this->nextRetryRefId($transaction),
            'attempts'    => $attempts,
        ];
    }

    private function nonRetryableReason(string $rc): string
    {
        return match ($rc) {
            '14', '54', '57' => "Nomor tujuan tidak valid (RC {$rc}). Transaksi tidak dapat dikirim ulang.",
            '43'             => 'SKU tidak ditemukan atau nonaktif di Digiflazz (RC 43). Transaksi tidak dapat dikirim ulang.',
            '40', '41', '42', '45', '47', '80', '81', '82', '87', '88' => "Kesalahan konfigurasi/otorisasi API (RC {$rc}). Perbaiki konfigurasi terlebih dahulu; tidak retryable.",
            '51', '52', '59' => "Nomor tujuan diblokir/di luar wilayah atau prefix salah (RC {$rc}). Tidak retryable.",
            '53', '68'       => "Produk/stok seller tidak tersedia (RC {$rc}). Tidak retryable via Kirim Ulang.",
            '63', '65'       => "Batas transaksi multi tercapai (RC {$rc}). Tidak retryable.",
            '69'             => 'Harga seller melampaui batas (RC 69). Gunakan panel Keputusan Harga Seller, bukan Kirim Ulang.',
            ''               => 'Penyebab kegagalan provider tidak tercatat (RC kosong) sehingga tidak memenuhi syarat retry aman.',
            default          => "Penyebab kegagalan (RC {$rc}) tidak termasuk kategori retryable.",
        };
    }

    /**
     * Hasilkan provider_ref_id baru yang unik (-R1, -R2, -R3, ...) berdasarkan
     * ref_id saat ini dan seluruh riwayat attempt sebelumnya.
     */
    public function nextRetryRefId(VipTransaction $transaction): string
    {
        $currentRef = trim((string) ($transaction->provider_ref_id ?? ''));
        $baseRef = $currentRef !== ''
            ? (preg_replace('/-R\d+$/', '', $currentRef) ?: $currentRef)
            : ('FVR-' . $transaction->reference);

        $maxSuffix = 0;
        $refsToScan = [$currentRef];
        foreach ((array) data_get($transaction->meta, 'previous_provider_attempts', []) as $attempt) {
            if (is_array($attempt) && !empty($attempt['provider_ref_id'])) {
                $refsToScan[] = (string) $attempt['provider_ref_id'];
            }
        }

        foreach ($refsToScan as $ref) {
            if (preg_match('/-R(\d+)$/', $ref, $m)) {
                $maxSuffix = max($maxSuffix, (int) $m[1]);
            }
        }

        return $baseRef . '-R' . ($maxSuffix + 1);
    }

    /**
     * Kirim ulang transaksi Digiflazz yang terkonfirmasi GAGAL pada order ALIGO yang sama:
     *  1. Kunci idempotency (digi-retry:{id}) agar double-click/race condition tidak mengirim ganda.
     *  2. Jika attempt sebelumnya sempat diterima Digiflazz (dispatch_state = accepted),
     *     verifikasi status live ke Digiflazz terlebih dahulu — batalkan retry jika ternyata
     *     masih Pending, sudah Sukses, atau respons tidak pasti.
     *  3. Arsipkan attempt lama ke meta.previous_provider_attempts, buat provider_ref_id baru
     *     yang unik (-R1, -R2, ...), lalu kirim lewat jalur resmi fulfill().
     */
    public function retryFailed(VipTransaction $transaction, ?User $actor = null): VipTransaction
    {
        $lock = Cache::lock('digi-retry:' . $transaction->getKey(), 120);

        if (!$lock->get()) {
            throw new VipaymentDispatchBlockedException(
                "Pengiriman ulang untuk pesanan {$transaction->reference} sedang diproses. Tunggu sebentar."
            );
        }

        try {
            $transaction->refresh();

            $eligibility = $this->retryEligibility($transaction);
            if (!$eligibility['eligible']) {
                throw new VipaymentDispatchBlockedException((string) $eligibility['reason']);
            }

            $this->assertAvailable($transaction);

            // Jika attempt sebelumnya sudah diterima Digiflazz, wajib verifikasi status live
            // dengan ref_id LAMA sebelum membuat ref_id baru (mencegah transaksi ganda).
            if (filled($transaction->provider_ref_id) && $transaction->dispatch_state === VipTransaction::DISPATCH_ACCEPTED) {
                $this->assertPreviousAttemptConfirmedFailed($transaction);
            }

            // Wajib cek harga modal terbaru & proteksi profit minimal Rp50 SEBELUM membuat ref baru / mengirim.
            // Retry TIDAK PERNAH boleh melewati proteksi harga Rp50.
            $isPostpaid = is_array(data_get($transaction->meta, 'pln_postpaid'));
            if (!$isPostpaid) {
                $costMeta = $this->priceProtection->resolveActualCostPrice($transaction, allowLiveFetch: false);
                $priceEval = $this->priceProtection->evaluate($transaction, (int) $costMeta['cost_price']);

                if ($priceEval['decision'] === DynamicPriceProtectionService::DECISION_ADMIN_REQUIRED) {
                    // Arsipkan attempt gagal lama & tahan ke Antrean Keputusan Admin (ZERO dispatch ke Digiflazz).
                    return $this->holdForPriceDecision(
                        $transaction,
                        $priceEval,
                        $costMeta,
                        'retry_price_protection_hold',
                        ['retried_by' => $actor?->id, 'retried_by_name' => $actor?->name],
                        allowFromError: true
                    );
                }

                // Wajib cek saldo supplier sebelum retry bila pengecekan saldo aktif (selalu aktif di production).
                if ($this->shouldCheckBalanceOnRetry()) {
                    try {
                        $bal = $this->client->balance();
                        $deposit = (int) ($bal['deposit'] ?? 0);
                    } catch (DigiflazzException $e) {
                        throw new VipaymentDispatchBlockedException(
                            'Gagal memeriksa saldo Digiflazz sebelum kirim ulang: ' . $e->getMessage() . '. Kirim ulang dibatalkan demi keamanan.',
                            false,
                            $e
                        );
                    }

                    if ($deposit < (int) $costMeta['cost_price']) {
                        throw new VipaymentDispatchBlockedException(
                            'Saldo Digiflazz tidak mencukupi untuk kirim ulang (saldo Rp'
                            . number_format($deposit, 0, ',', '.')
                            . ', modal aktual Rp' . number_format((int) $costMeta['cost_price'], 0, ',', '.')
                            . '). Isi saldo terlebih dahulu.'
                        );
                    }
                }
            }

            $previousRef = (string) $transaction->provider_ref_id;

            DB::transaction(function () use ($transaction, $actor, $previousRef) {
                /** @var VipTransaction|null $fresh */
                $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();

                if ($fresh === null) {
                    throw new VipaymentDispatchBlockedException('Transaksi tidak ditemukan.');
                }

                $recheck = $this->retryEligibility($fresh);
                if (!$recheck['eligible']) {
                    throw new VipaymentDispatchBlockedException((string) $recheck['reason']);
                }

                $meta = (array) ($fresh->meta ?? []);
                $attempts = (array) ($meta['previous_provider_attempts'] ?? []);

                if (filled($fresh->provider_ref_id) || filled($fresh->trx_id) || filled($fresh->provider_rc)) {
                    $attempts[] = [
                        'attempt'           => count($attempts) + 1,
                        'provider_ref_id'   => $fresh->provider_ref_id,
                        'trx_id'            => $fresh->trx_id,
                        'status'            => $fresh->status,
                        'provider_rc'       => $fresh->provider_rc,
                        'provider_message'  => $fresh->provider_message,
                        'provider_sn'       => $fresh->provider_sn,
                        'note'              => $fresh->note,
                        'provider_request'  => $meta['provider_request'] ?? null,
                        'provider_dispatch' => $meta['provider_dispatch'] ?? null,
                        'archived_at'       => Carbon::now()->toIso8601String(),
                        'retried_by'        => $actor?->id,
                        'retried_by_name'   => $actor?->name,
                    ];
                }

                $nextRefId = $this->nextRetryRefId($fresh);
                $meta['previous_provider_attempts'] = $attempts;
                $meta['last_retry'] = [
                    'from_ref' => $previousRef !== '' ? $previousRef : null,
                    'to_ref'   => $nextRefId,
                    'by'       => $actor?->id,
                    'by_name'  => $actor?->name,
                    'at'       => Carbon::now()->toIso8601String(),
                ];
                unset($meta['provider_request'], $meta['provider_dispatch']);

                $fresh->meta = $meta;
                $fresh->provider_ref_id = $nextRefId;
                $fresh->trx_id = null;
                $fresh->provider_rc = null;
                $fresh->provider_message = null;
                $fresh->provider_sn = null;
                $fresh->note = null;
                $fresh->save();

                $transaction->setRawAttributes($fresh->getAttributes(), true);
            });

            $result = $this->fulfill($transaction);
            $result->refresh();

            // Jika retry berhasil (success) dan sebelumnya sempat masuk antrean pending refund
            // otomatis akibat kegagalan lama, batalkan antrean refund melalui TransactionRefundService.
            if ($result->status === VipTransaction::STATUS_SUCCESS) {
                app(\App\Services\Payment\TransactionRefundService::class)
                    ->cancelPendingRefundOnFulfillmentSuccess($result);
            }

            return $result->refresh();
        } finally {
            $lock->release();
        }
    }

    /**
     * Verifikasi langsung ke Digiflazz bahwa ref_id lama benar-benar GAGAL FINAL
     * sebelum mengizinkan pembuatan ref_id baru.
     */
    private function assertPreviousAttemptConfirmedFailed(VipTransaction $transaction): void
    {
        $age = $transaction->created_at ? $transaction->created_at->diffInDays(Carbon::now()) : 0;
        if ($age >= self::STATUS_CHECK_MAX_AGE_DAYS) {
            throw new VipaymentDispatchBlockedException(
                "Pesanan {$transaction->reference} berumur {$age} hari; verifikasi status ke Digiflazz ditolak (batas 80 hari) demi mencegah transaksi ganda."
            );
        }

        $savedRequest = (array) data_get($transaction->meta, 'provider_request', []);
        $order = [
            'ref_id'         => (string) $transaction->provider_ref_id,
            'buyer_sku_code' => (string) ($savedRequest['buyer_sku_code'] ?? $transaction->service_code),
            'customer_no'    => (string) ($savedRequest['customer_no'] ?? $this->customerNo($transaction)),
        ];

        if (!empty($savedRequest['max_price'])) {
            $order['max_price'] = (int) $savedRequest['max_price'];
        }

        $isPostpaid = ($savedRequest['commands'] ?? null) === 'pay-pasca';

        try {
            $data = $isPostpaid
                ? $this->client->checkPostpaidStatus($order)
                : $this->client->transaction($order);
        } catch (DigiflazzException $e) {
            throw new VipaymentDispatchBlockedException(
                "Status percobaan sebelumnya ({$transaction->provider_ref_id}) di Digiflazz belum dapat dipastikan (timeout/jaringan). Retry dibatalkan untuk mencegah transaksi ganda.",
                true,
                $e
            );
        }

        $rc = (string) ($data['rc'] ?? '');
        $status = strtolower(trim((string) ($data['status'] ?? '')));
        $sn = trim((string) ($data['sn'] ?? ''));

        if ($status === 'sukses' || $rc === '00') {
            throw new VipaymentDispatchBlockedException(
                "Percobaan sebelumnya ({$transaction->provider_ref_id}) ternyata SUKSES di Digiflazz" . ($sn !== '' ? " (SN: {$sn})" : '') . '. Retry dibatalkan untuk mencegah transaksi ganda.',
                true
            );
        }

        if ($status === 'pending' || in_array($rc, self::PENDING_RC, true)) {
            throw new VipaymentDispatchBlockedException(
                "Percobaan sebelumnya ({$transaction->provider_ref_id}) masih PENDING di Digiflazz (RC {$rc}). Retry dibatalkan untuk mencegah transaksi ganda.",
                true
            );
        }

        if ($status !== 'gagal') {
            throw new VipaymentDispatchBlockedException(
                "Status percobaan sebelumnya ({$transaction->provider_ref_id}) di Digiflazz tidak dapat dipastikan (RC {$rc}). Retry dibatalkan untuk mencegah transaksi ganda.",
                true
            );
        }
    }

    /**
     * Format daftar seluruh attempt (riwayat lama + attempt aktif saat ini) untuk UI detail transaksi.
     *
     * @return array<int, array<string, mixed>>
     */
    private function formatAttemptHistory(VipTransaction $transaction): array
    {
        $list = [];
        $previous = (array) data_get($transaction->meta, 'previous_provider_attempts', []);

        foreach ($previous as $idx => $item) {
            if (!is_array($item)) {
                continue;
            }
            $archivedAt = $item['archived_at'] ?? data_get($item, 'provider_dispatch.at');
            $list[] = [
                'attempt'          => (int) ($item['attempt'] ?? ($idx + 1)),
                'provider_ref_id'  => $item['provider_ref_id'] ?? ($item['trx_id'] ?? '-'),
                'status'           => (string) ($item['status'] ?? VipTransaction::STATUS_ERROR),
                'provider_rc'      => $item['provider_rc'] ?? null,
                'provider_message' => $item['provider_message'] ?? ($item['note'] ?? null),
                'provider_sn'      => $item['provider_sn'] ?? null,
                'at'               => $archivedAt ? Carbon::parse($archivedAt)->format('d/m/Y H:i:s') : '-',
                'retried_by_name'  => $item['retried_by_name'] ?? null,
                'is_current'       => false,
            ];
        }

        if (filled($transaction->provider_ref_id) || filled($transaction->trx_id) || filled($transaction->provider_rc)) {
            $dispatchAt = data_get($transaction->meta, 'provider_dispatch.at');
            $currentAt = $transaction->last_status_at
                ? $transaction->last_status_at->format('d/m/Y H:i:s')
                : ($dispatchAt ? Carbon::parse($dispatchAt)->format('d/m/Y H:i:s') : '-');

            $list[] = [
                'attempt'          => count($list) + 1,
                'provider_ref_id'  => $transaction->provider_ref_id ?: ($transaction->trx_id ?: '-'),
                'status'           => (string) $transaction->status,
                'provider_rc'      => $transaction->provider_rc,
                'provider_message' => $transaction->provider_message ?: $transaction->note,
                'provider_sn'      => $transaction->provider_sn,
                'at'               => $currentAt,
                'retried_by_name'  => data_get($transaction->meta, 'last_retry.by_name'),
                'is_current'       => true,
            ];
        }

        return $list;
    }

    /**
     * Keputusan admin: LANJUTKAN fulfillment untuk transaksi yang ditahan karena kenaikan harga seller.
     *
     * Jaminan keamanan:
     *  - Menggunakan seller & SKU yang SAMA (tidak pernah mengganti seller otomatis).
     *  - Tidak mengubah harga jual / tagihan pelanggan.
     *  - Wajib konfirmasi eksplisit ($confirmLoss = true) apabila keuntungan bersih < Rp0 (rugi).
     *  - Verifikasi ulang harga modal aktual dan saldo supplier sebelum mengirim.
     *  - Anti-double-send lewat kunci ganda (digi-price-decision + digi-fulfill) dan lockForUpdate().
     *  - Mengirim dengan max_price = verified_actual_cost (bukan tanpa batas) agar jika harga naik lagi
     *    di tengah jalan, Digiflazz menolak atomik (RC 69) dan kembali masuk antrean admin.
     */
    public function approvePriceDecision(
        VipTransaction $transaction,
        User $admin,
        bool $confirmLoss = false,
        ?string $note = null,
        ?int $verifiedActualCostOverride = null
    ): VipTransaction {
        $decisionLock = Cache::lock('digi-price-decision:' . $transaction->getKey(), 120);
        if (!$decisionLock->get()) {
            throw new VipaymentDispatchBlockedException(
                "Keputusan harga untuk pesanan {$transaction->reference} sedang diproses oleh proses lain. Tunggu sebentar."
            );
        }

        $fulfillLock = Cache::lock('digi-fulfill:' . $transaction->getKey(), 120);
        if (!$fulfillLock->get()) {
            $decisionLock->release();
            throw new VipaymentDispatchBlockedException(
                "Pengiriman pesanan {$transaction->reference} sedang berlangsung. Tunggu sebentar."
            );
        }

        try {
            $transaction->refresh();

            if (!$transaction->isAwaitingPriceDecision()) {
                throw new VipaymentDispatchBlockedException(
                    "Pesanan {$transaction->reference} tidak sedang menunggu keputusan harga seller atau sudah diproses sebelumnya."
                );
            }

            if (!$transaction->is_settled) {
                throw new VipaymentDispatchBlockedException(
                    "Pesanan {$transaction->reference} belum berstatus lunas."
                );
            }

            $this->assertAvailable($transaction);

            // Re-verifikasi harga modal aktual terbaru sebelum mengirim.
            $costMeta = $this->priceProtection->resolveActualCostPrice($transaction, allowLiveFetch: true);
            $storedActualCost = (int) data_get($transaction->meta, 'price_decision.actual_cost_price', 0);

            if ($verifiedActualCostOverride !== null && $verifiedActualCostOverride > 0) {
                $verifiedActualCost = $verifiedActualCostOverride;
                $costSource = 'admin_verified_override';
            } else {
                // Jangan pernah memakai harga cache lebih rendah jika RC 69 sebelumnya sudah membuktikan harga lebih tinggi.
                $wasRc69 = data_get($transaction->meta, 'price_decision.trigger') === 'digiflazz_rc69_race';
                $verifiedActualCost = $wasRc69
                    ? max((int) $costMeta['cost_price'], $storedActualCost)
                    : ((int) $costMeta['cost_price'] > 0 ? (int) $costMeta['cost_price'] : $storedActualCost);
                $costSource = (string) ($costMeta['source'] ?? 'catalog_db');
            }

            if ($verifiedActualCost <= 0) {
                throw new VipaymentDispatchBlockedException(
                    'Harga modal aktual seller tidak valid (<= Rp0). Periksa katalog Digiflazz terlebih dahulu.'
                );
            }

            $eval = $this->priceProtection->evaluate($transaction, $verifiedActualCost);

            if ($eval['is_loss'] && !$confirmLoss) {
                $loss = abs((int) $eval['net_profit']);
                throw new VipaymentDispatchBlockedException(
                    "Transaksi ini berpotensi RUGI sebesar Rp" . number_format($loss, 0, ',', '.')
                    . '. Wajib centang konfirmasi kerugian eksplisit sebelum menekan LANJUTKAN.'
                );
            }

            // Verifikasi saldo supplier Digiflazz cukup sebelum mengirim (tanpa auto top-up).
            $supplierBalance = null;
            if (config('digiflazz.check_balance_on_price_decision', true)) {
                try {
                    $bal = $this->client->balance();
                    $supplierBalance = (int) ($bal['deposit'] ?? 0);
                } catch (DigiflazzException $e) {
                    throw new VipaymentDispatchBlockedException(
                        'Gagal memeriksa saldo Digiflazz sebelum pengiriman: ' . $e->getMessage() . '. Pengiriman dibatalkan demi keamanan.',
                        false,
                        $e
                    );
                }

                if ($supplierBalance < $verifiedActualCost) {
                    throw new VipaymentDispatchBlockedException(
                        'Saldo Digiflazz tidak mencukupi untuk melanjutkan pesanan (saldo saat ini Rp'
                        . number_format($supplierBalance, 0, ',', '.')
                        . ', modal aktual seller Rp'
                        . number_format($verifiedActualCost, 0, ',', '.')
                        . '). Isi saldo Digiflazz terlebih dahulu lalu coba lagi.'
                    );
                }
            }

            $cleanNote = trim((string) ($note ?? ''));
            $now = Carbon::now();

            DB::transaction(function () use (
                $transaction,
                $admin,
                $confirmLoss,
                $cleanNote,
                $verifiedActualCost,
                $costSource,
                $costMeta,
                $eval,
                $supplierBalance,
                $now
            ) {
                /** @var VipTransaction|null $fresh */
                $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();

                if ($fresh === null || !$fresh->isAwaitingPriceDecision() || $fresh->trx_id !== null) {
                    throw new VipaymentDispatchBlockedException(
                        "Keputusan harga untuk pesanan {$transaction->reference} sudah diproses oleh permintaan lain."
                    );
                }

                $meta = (array) ($fresh->meta ?? []);
                $attempts = (array) ($meta['previous_provider_attempts'] ?? []);

                // Jika sebelumnya sudah ada provider_ref_id (mis. ditolak RC 69), arsipkan & buat ref_id unik baru
                // agar Digiflazz tidak menolak RC 49 (ref_id lama dengan max_price berbeda).
                if (filled($fresh->provider_ref_id)) {
                    $attempts[] = [
                        'attempt'           => count($attempts) + 1,
                        'provider_ref_id'   => $fresh->provider_ref_id,
                        'trx_id'            => $fresh->trx_id,
                        'status'            => $fresh->status,
                        'provider_rc'       => $fresh->provider_rc,
                        'provider_message'  => $fresh->provider_message,
                        'provider_sn'       => $fresh->provider_sn,
                        'note'              => $fresh->note,
                        'provider_request'  => $meta['provider_request'] ?? null,
                        'provider_dispatch' => $meta['provider_dispatch'] ?? null,
                        'archived_at'       => $now->toIso8601String(),
                        'retried_by'        => $admin->id,
                        'retried_by_name'   => $admin->name,
                    ];
                    $meta['previous_provider_attempts'] = $attempts;
                    $nextRefId = $this->nextRetryRefId($fresh);
                    $fresh->provider_ref_id = $nextRefId;
                } else {
                    $nextRefId = $fresh->ensureProviderRefId();
                }

                $decisionRecord = array_merge((array) ($meta['price_decision'] ?? []), $eval, [
                    'state'                    => 'approved',
                    'decision'                 => 'continue',
                    'decided_by'               => $admin->id,
                    'decided_by_name'          => $admin->name,
                    'decided_at'               => $now->toIso8601String(),
                    'confirm_loss'             => $confirmLoss,
                    'admin_note'               => $cleanNote !== '' ? mb_substr($cleanNote, 0, 500) : null,
                    'approved_actual_cost'     => $verifiedActualCost,
                    'estimated_net_profit'     => $eval['net_profit'],
                    'cost_source'              => $costSource,
                    'seller_name'              => $costMeta['seller_name'] ?? data_get($meta, 'price_decision.seller_name'),
                    'supplier_balance_checked' => $supplierBalance,
                    'dispatch_ref_id'          => $nextRefId,
                ]);

                $history = (array) ($meta['price_decision_history'] ?? []);
                $history[] = $decisionRecord;
                $meta['price_decision'] = $decisionRecord;
                $meta['price_decision_history'] = $history;

                $meta['provider_request'] = [
                    'ref_id'         => $nextRefId,
                    'buyer_sku_code' => (string) $fresh->service_code,
                    'customer_no'    => $this->customerNo($fresh),
                    'max_price'      => $verifiedActualCost,
                ];

                $fresh->meta = $meta;
                $fresh->status = VipTransaction::STATUS_PENDING;
                $fresh->provider_rc = null;
                $fresh->provider_message = null;
                $fresh->note = null;

                $dispatch = (array) ($meta['provider_dispatch'] ?? []);
                $this->writeDispatchRow($fresh, VipTransaction::DISPATCH_SENDING, [
                    'attempts' => (int) ($dispatch['attempts'] ?? 0) + 1,
                    'reason'   => 'admin_price_decision_approved',
                ]);

                $fresh->save();
                $transaction->setRawAttributes($fresh->getAttributes(), true);
            });

            Log::info('digiflazz.price_decision.approved', [
                'transaction_id'       => $transaction->id,
                'reference'            => $transaction->reference,
                'service_code'         => $transaction->service_code,
                'admin_id'             => $admin->id,
                'admin_name'           => $admin->name,
                'approved_actual_cost' => $verifiedActualCost,
                'estimated_net_profit' => $eval['net_profit'],
                'confirm_loss'         => $confirmLoss,
                'supplier_balance'     => $supplierBalance,
                'provider_ref_id'      => $transaction->provider_ref_id,
            ]);

            $result = $this->send($transaction);

            if ($result->status === VipTransaction::STATUS_SUCCESS) {
                app(TransactionRefundService::class)->cancelPendingRefundOnFulfillmentSuccess($result);
            }

            return $result->refresh();
        } finally {
            $fulfillLock->release();
            $decisionLock->release();
        }
    }

    /**
     * Tombol JANGAN LANJUTKAN adalah tindakan murni tanpa efek sistem (pure no-op):
     *  - Tidak mengirim transaksi ke Digiflazz.
     *  - Tidak membatalkan pesanan, tidak refund, tidak mengubah saldo.
     *  - Tidak mengubah status, antrean, atau data transaksi.
     *  - Tidak mengirim email/notifikasi dan tidak memicu cron/retry/proses otomatis.
     * Transaksi tetap berada di antrean menunggu keputusan admin dan dapat diputuskan kemudian.
     */
    public function rejectPriceDecision(VipTransaction $transaction, User $admin, ?string $reason = null): VipTransaction
    {
        $transaction->refresh();

        if (!$transaction->isAwaitingPriceDecision()) {
            throw new VipaymentDispatchBlockedException(
                "Pesanan {$transaction->reference} tidak sedang menunggu keputusan harga seller atau sudah diproses sebelumnya."
            );
        }

        return $transaction;
    }

    /**
     * Cek status = kirim ulang order yang SAMA (ref_id + parameter beku). Aman terhadap
     * transaksi ganda karena Digiflazz mengidempotenkan ref_id.
     */
    public function checkStatus(VipTransaction $transaction): VipTransaction
    {
        $lock = Cache::lock('digi-fulfill:' . $transaction->getKey(), 120);

        if (!$lock->get()) {
            return $transaction;
        }

        try {
            return $this->checkStatusLocked($transaction->refresh());
        } finally {
            $lock->release();
        }
    }

    private function checkStatusLocked(VipTransaction $transaction): VipTransaction
    {
        if ($transaction->is_final) {
            return $transaction;
        }

        $request = (array) data_get($transaction->meta, 'provider_request', []);

        if (blank($transaction->provider_ref_id) || empty($request['buyer_sku_code'])) {
            throw new VipaymentDispatchBlockedException("Pesanan {$transaction->reference} belum pernah dikirim ke Digiflazz.");
        }

        $this->assertAvailable($transaction);

        $age = $transaction->created_at ? $transaction->created_at->diffInDays(Carbon::now()) : 0;
        if ($age >= self::STATUS_CHECK_MAX_AGE_DAYS) {
            throw new VipaymentDispatchBlockedException(
                "Pesanan {$transaction->reference} berumur {$age} hari; cek status ditolak karena Digiflazz akan membuat transaksi BARU di atas 90 hari. Periksa manual di dashboard Digiflazz."
            );
        }

        $last = data_get($transaction->meta, 'provider_dispatch.at');
        if ($last && Carbon::parse($last)->gt(Carbon::now()->subSeconds(self::STATUS_CHECK_MIN_INTERVAL))) {
            return $transaction;   // < 1 menit sejak panggilan terakhir: jangan ulangi (race condition)
        }

        $this->setDispatch($transaction, VipTransaction::DISPATCH_SENDING, ['attempts' => (int) data_get($transaction->meta, 'provider_dispatch.attempts', 0) + 1, 'checking' => true]);

        return $this->send($transaction);
    }

    // ------------------------------------------------------------------
    // Hasil dari webhook (dipanggil controller setelah signature valid)
    // ------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $data  isi `data` callback Digiflazz
     * @return string applied|duplicate|ignored
     */
    public function applyCallback(VipTransaction $transaction, array $data): string
    {
        // Pembacaan terbaru sebelum validasi; proteksi final dan penguncian baris
        // atomik (lockForUpdate) ditegakkan di dalam TransactionUpdater::apply().
        $fresh = VipTransaction::find($transaction->getKey());

        if ($fresh === null) {
            return 'ignored';
        }

        $transaction->setRawAttributes($fresh->getAttributes(), true);

        if ($transaction->is_final) {
            return 'duplicate';
        }

        // Callback hanya sah untuk SKU & nomor yang sama dengan order kita.
        $request = (array) data_get($transaction->meta, 'provider_request', []);
        $expectedSku = isset($request['buyer_sku_code']) ? trim((string) $request['buyer_sku_code']) : '';
        if ($expectedSku !== '' && trim((string) ($data['buyer_sku_code'] ?? '')) !== $expectedSku) {
            return 'ignored';
        }

        $expectedCustomerNo = isset($request['customer_no']) ? trim((string) $request['customer_no']) : '';
        if ($expectedCustomerNo !== '' && trim((string) ($data['customer_no'] ?? '')) !== $expectedCustomerNo) {
            return 'ignored';
        }

        $snapshot = fn (VipTransaction $t) => implode('|', [$t->status, $t->provider_rc, $t->provider_sn, $t->trx_id]);
        $before = $snapshot($transaction);
        $applied = false;

        try {
            $this->applyResult($transaction, $data, 'webhook', $applied);
        } catch (VipaymentDispatchBlockedException) {
            return 'ignored';   // bentuk callback tidak dikenal / ref tidak cocok: dicatat, tidak mengubah status
        }

        if (!$applied) {
            return 'duplicate';
        }

        return $snapshot($transaction->refresh()) === $before ? 'duplicate' : 'applied';
    }

    // ------------------------------------------------------------------
    // Internal
    // ------------------------------------------------------------------

    private function assertAvailable(VipTransaction $transaction): void
    {
        $service = $transaction->service;

        if (!config('digiflazz.fulfillment_enabled')) {
            throw new ProviderUnavailableException('Pengiriman ke Digiflazz belum dibuka (fulfillment dinonaktifkan).');
        }

        if (strtolower((string) config('digiflazz.mode', 'development')) !== 'development'
            && !config('digiflazz.allow_production_transactions')) {
            throw new ProviderUnavailableException('Transaksi Digiflazz hanya diizinkan pada mode development (production terkunci).');
        }

        if ($service === null || $service->provider !== VipService::PROVIDER_DIGIFLAZZ) {
            throw new ProviderUnavailableException('Produk untuk pesanan ini sudah tidak tersedia di Digiflazz.');
        }
    }

    /**
     * Klaim pengiriman di bawah kunci baris: lunas, ref_id & parameter beku, state `sending`.
     *
     * @param  array<string, mixed>|null  $priceEval
     * @param  array<string, mixed>|null  $costMeta
     */
    private function claim(
        VipTransaction $transaction,
        ?int $maxPriceOverride = null,
        ?array $priceEval = null,
        ?array $costMeta = null
    ): void {
        $blocked = null;

        DB::transaction(function () use ($transaction, $maxPriceOverride, $priceEval, $costMeta, &$blocked) {
            /** @var VipTransaction|null $fresh */
            $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();

            if ($fresh === null) {
                $blocked = new VipaymentDispatchBlockedException('Transaksi tidak ditemukan.');

                return;
            }

            if ($fresh->trx_id !== null) {
                $transaction->setRawAttributes($fresh->getAttributes(), true);

                return;
            }

            // Pembayaran WAJIB sudah terverifikasi. awaiting_verification / unpaid / failed tidak lolos.
            if (!$fresh->is_settled) {
                $blocked = new VipaymentDispatchBlockedException("Pesanan {$fresh->reference} belum lunas/terverifikasi, tidak boleh diteruskan ke provider.");

                return;
            }

            $state = $fresh->dispatch_state;
            $dispatch = (array) data_get($fresh->meta, 'provider_dispatch', []);

            if ($state === VipTransaction::DISPATCH_PRICE_HOLD || $fresh->isAwaitingPriceDecision()) {
                $blocked = new VipaymentDispatchBlockedException("Pesanan {$fresh->reference} sedang menunggu keputusan harga seller oleh admin.");

                return;
            }

            if ($state === VipTransaction::DISPATCH_SENDING) {
                $at = isset($dispatch['at']) ? Carbon::parse($dispatch['at']) : null;
                if ($at !== null && $at->gt(Carbon::now()->subSeconds(self::SENDING_WINDOW_SECONDS))) {
                    $blocked = new VipaymentDispatchBlockedException("Pesanan {$fresh->reference} sedang dikirim oleh proses lain.");

                    return;
                }
            }

            if ($state !== null && !in_array($state, VipTransaction::DISPATCH_ALLOWED_TO_SEND, true)) {
                $blocked = new VipaymentDispatchBlockedException("Pesanan {$fresh->reference} sudah pernah dikirim; gunakan cek status.", true);

                return;
            }

            $plnPostpaid = is_array(data_get($fresh->meta, 'pln_postpaid')) ? (array) data_get($fresh->meta, 'pln_postpaid') : null;
            if ($plnPostpaid !== null && !empty($plnPostpaid['ref_id'])) {
                $refId = (string) $plnPostpaid['ref_id'];
                if ($fresh->provider_ref_id !== $refId) {
                    $fresh->provider_ref_id = $refId;
                }
            } else {
                $refId = $fresh->ensureProviderRefId();
            }

            // Parameter order dibekukan SEKALI. max_price memakai safe_auto_max_price dari
            // DynamicPriceProtectionService (keuntungan bersih >= Rp50 secara atomik di Digiflazz).
            $costCap = (int) $fresh->cost_price;
            $sellCap = (int) $fresh->sell_price;
            $fallbackMaxPrice = ($costCap > 0 && $sellCap > 0)
                ? min($costCap, $sellCap)
                : ($costCap > 0 ? $costCap : null);
            $maxPrice = ($maxPriceOverride !== null && $maxPriceOverride > 0)
                ? $maxPriceOverride
                : $fallbackMaxPrice;

            $meta = (array) ($fresh->meta ?? []);
            if ($plnPostpaid !== null) {
                $meta['provider_request'] = $meta['provider_request'] ?? [
                    'commands' => 'pay-pasca',
                    'ref_id' => $refId,
                    'buyer_sku_code' => (string) ($plnPostpaid['buyer_sku_code'] ?? $fresh->service_code),
                    'customer_no' => $this->customerNo($fresh),
                ];
            } else {
                $meta['provider_request'] = $meta['provider_request'] ?? [
                    'ref_id' => $refId,
                    'buyer_sku_code' => (string) $fresh->service_code,
                    'customer_no' => $this->customerNo($fresh),
                    'max_price' => $maxPrice,
                ];
            }

            if ($priceEval !== null) {
                $meta['price_protection'] = array_merge($priceEval, [
                    'evaluated_at' => Carbon::now()->toIso8601String(),
                    'cost_source'  => $costMeta['source'] ?? null,
                    'seller_name'  => $costMeta['seller_name'] ?? null,
                ]);
            }
            $fresh->meta = $meta;

            if (in_array($fresh->status, [VipTransaction::STATUS_UNPAID, VipTransaction::STATUS_ERROR, VipTransaction::STATUS_CANCELED], true)) {
                $fresh->status = VipTransaction::STATUS_PENDING;
            }

            $this->writeDispatchRow($fresh, VipTransaction::DISPATCH_SENDING, ['attempts' => (int) ($dispatch['attempts'] ?? 0) + 1, 'reason' => null]);
            $fresh->save();
            $transaction->setRawAttributes($fresh->getAttributes(), true);
        });

        if ($blocked !== null) {
            throw $blocked;
        }
    }

    /**
     * customer_no untuk Digiflazz, dinormalisasi per input_type produk
     * (Pulsa/E-Money 08..., PLN digit, MLBB UserID+ZoneID, dll).
     */
    private function customerNo(VipTransaction $t): string
    {
        return CustomerNoFormatter::format($t);
    }

    private function send(VipTransaction $transaction): VipTransaction
    {
        $order = (array) data_get($transaction->meta, 'provider_request');
        $isPostpaid = ($order['commands'] ?? null) === 'pay-pasca';
        $isChecking = (bool) data_get($transaction->meta, 'provider_dispatch.checking', false);

        try {
            if ($isPostpaid) {
                $data = $isChecking
                    ? $this->client->checkPostpaidStatus($order)
                    : $this->client->payPostpaid($order);
            } else {
                $data = $this->client->transaction($order);
            }
        } catch (DigiflazzException $e) {
            if ($e->rc === null) {
                // Timeout / jaringan / respons tak terbaca: AMBIGU. Tidak ada ref_id baru,
                // tidak ada status error palsu; pemulihan = cek status dengan ref_id yang sama.
                $this->setDispatch($transaction, VipTransaction::DISPATCH_AMBIGUOUS, ['reason' => mb_substr(class_basename($e) . ': ' . $e->getMessage(), 0, 200)]);
                Log::warning("Pengiriman Digiflazz {$transaction->reference} ambigu; akan dicek ulang dengan ref_id yang sama.");

                throw new VipaymentDispatchBlockedException(
                    "Hasil pengiriman pesanan {$transaction->reference} ke Digiflazz belum pasti (timeout/jaringan). Sistem tidak membuat transaksi baru; cek status akan memakai ref_id yang sama.",
                    true,
                    $e
                );
            }

            // Guard internal (kredensial kosong, mode terkunci): request tidak keluar.
            $this->setDispatch($transaction, VipTransaction::DISPATCH_NOT_RECEIVED, ['reason' => mb_substr($e->getMessage(), 0, 200)]);

            throw new ProviderUnavailableException('Pengiriman ke Digiflazz belum bisa dilakukan saat ini.');
        }

        return $this->applyResult($transaction, $data, 'transaction');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function applyResult(VipTransaction $transaction, array $data, string $source, ?bool &$applied = null): VipTransaction
    {
        $rc = (string) ($data['rc'] ?? '');
        $status = strtolower((string) ($data['status'] ?? ''));
        $sn = trim((string) ($data['sn'] ?? ''));
        $message = trim((string) ($data['message'] ?? ''));
        $refId = (string) ($data['ref_id'] ?? '');

        // Respons harus milik ref_id kita; selain itu jangan dipercaya.
        if ($refId !== '' && $refId !== (string) $transaction->provider_ref_id) {
            $this->setDispatch($transaction, VipTransaction::DISPATCH_AMBIGUOUS, ['reason' => 'ref_id respons tidak cocok']);
            throw new VipaymentDispatchBlockedException('Respons Digiflazz tidak cocok dengan ref_id pesanan; ditahan untuk diperiksa admin.', true);
        }

        $price = isset($data['price']) ? (int) $data['price'] : 0;

        if ($status === 'sukses' || $rc === '00') {
            return $this->accept($transaction, $data, VipTransaction::STATUS_SUCCESS, $sn !== '' ? $sn : $message, $price, $applied);
        }

        if ($status === 'pending' || in_array($rc, self::PENDING_RC, true)) {
            return $this->accept($transaction, $data, VipTransaction::STATUS_PROCESSING, $message ?: null, $price, $applied);
        }

        // Callback "Gagal" selalu berarti transaksi sudah terbentuk (sebelumnya pending): final.
        if ($source === 'webhook' && $status === 'gagal') {
            return $this->accept($transaction, $data, VipTransaction::STATUS_ERROR, $this->safeNote($rc, $message), $price, $applied);
        }

        if ($status === 'gagal') {
            if ($rc === '49') {
                $this->setDispatch($transaction, VipTransaction::DISPATCH_AMBIGUOUS, ['reason' => 'RC 49: ref_id sudah dipakai dengan parameter lain', 'rc' => $rc]);
                throw new VipaymentDispatchBlockedException("Pesanan {$transaction->reference}: Digiflazz melaporkan ref_id tidak unik (RC 49). Periksa dashboard Digiflazz.", true);
            }

            if (in_array($rc, self::BALANCE_RC, true)) {
                $detail = "Saldo/deposit Digiflazz kurang (RC {$rc}).";
                $this->setDispatch($transaction, VipTransaction::DISPATCH_BALANCE, [
                    'reason' => 'RC ' . $rc,
                    'rc'     => $rc,
                    'detail' => $detail,
                ]);
                $this->saveProviderFields($transaction, $data);
                // Hanya untuk admin (OrderAttention::BALANCE_SHORTAGE), tidak pernah dikirim ke pelanggan.
                $this->flag($transaction, OrderAttention::BALANCE_SHORTAGE, $detail);

                $saldo = isset($data['buyer_last_saldo']) && is_numeric($data['buyer_last_saldo'])
                    ? max(0, (int) $data['buyer_last_saldo'])
                    : $transaction->buyer_last_saldo;
                $reqCost = $price > 0 ? $price : max(0, (int) $transaction->cost_price);
                app(DigiflazzBalanceRecoveryService::class)->recordWaitingForBalance(
                    $transaction->refresh(),
                    $saldo,
                    $reqCost,
                    $rc,
                    $detail
                );

                return $transaction->refresh();
            }

            if (in_array($rc, self::TRANSIENT_NOT_FORMED, true)) {
                $this->setDispatch($transaction, VipTransaction::DISPATCH_NOT_RECEIVED, ['reason' => 'RC ' . $rc, 'rc' => $rc]);
                $this->saveProviderFields($transaction, $data);

                return $transaction->refresh();
            }

            if ($rc === '69') {
                // Race condition proteksi harga: harga modal seller naik di atas max_price saat
                // transaksi dikirim ke Digiflazz (Terbentuk Transaksi: Tidak, saldo Rp0 terpotong).
                // Tahan ke Antrean Keputusan Admin — JANGAN tandai gagal permanen / auto-refund.
                $this->saveProviderFields($transaction, $data);

                $sentMaxPrice = (int) data_get($transaction->meta, 'provider_request.max_price', 0);
                $costMeta = $this->priceProtection->resolveActualCostPrice($transaction, allowLiveFetch: true);
                $respPrice = isset($data['price']) && is_numeric($data['price']) ? (int) $data['price'] : 0;

                $isEstimated = false;
                if ($respPrice > $sentMaxPrice) {
                    $actualCost = $respPrice;
                    $costMeta['source'] = 'digiflazz_rc69_response';
                } elseif ((int) $costMeta['cost_price'] > $sentMaxPrice) {
                    $actualCost = (int) $costMeta['cost_price'];
                } else {
                    // Cache price-list 5 menit belum menyegarkan harga baru: tandai estimasi minimal > sentMaxPrice.
                    $actualCost = max((int) $costMeta['cost_price'], $sentMaxPrice + 1);
                    $isEstimated = true;
                }

                $eval = $this->priceProtection->evaluate($transaction, $actualCost);

                return $this->holdForPriceDecision($transaction, $eval, $costMeta, 'digiflazz_rc69_race', [
                    'rc'                    => '69',
                    'provider_message'      => $message !== '' ? $message : 'Harga seller lebih besar dari ketentuan harga Buyer',
                    'rc69_sent_max_price'   => $sentMaxPrice,
                    'actual_cost_estimated' => $isEstimated,
                ]);
            }

            if (in_array($rc, self::REJECTED_NOT_FORMED, true)) {
                // Ditolak eksplisit, pasti tanpa transaksi: aman ditandai error & antrekan pending refund.
                $this->setDispatch($transaction, VipTransaction::DISPATCH_REJECTED, ['reason' => 'RC ' . $rc, 'rc' => $rc]);
                $this->saveProviderFields($transaction, $data);
                $note = $this->safeNote($rc, $message);
                $this->updater->markError($transaction, $note);
                $this->flag($transaction, OrderAttention::PROVIDER_REJECTED, "Digiflazz menolak pesanan (RC {$rc}).", false);
                app(\App\Services\Payment\TransactionRefundService::class)->queuePendingRefund(
                    $transaction->refresh(),
                    "Fulfillment Digiflazz ditolak final ({$note}).",
                    'digiflazz_rejected_not_formed'
                );

                return $transaction->refresh();
            }

            // Gagal dan transaksi terbentuk di Digiflazz (RC 01/02/5x/7x/84-86/...): final.
            return $this->accept($transaction, $data, VipTransaction::STATUS_ERROR, $this->safeNote($rc, $message), $price, $applied);
        }

        // Bentuk respons tak dikenal: jangan menebak.
        $this->setDispatch($transaction, VipTransaction::DISPATCH_AMBIGUOUS, ['reason' => 'respons tidak dikenal (RC ' . $rc . ')', 'rc' => $rc]);
        throw new VipaymentDispatchBlockedException("Respons Digiflazz untuk {$transaction->reference} tidak dikenali; ditahan untuk diperiksa admin.", true);
    }

    /** Transaksi terbentuk di Digiflazz: simpan provider_*, tandai accepted, terapkan status lewat TransactionUpdater. */
    private function accept(VipTransaction $transaction, array $data, string $status, ?string $note, int $price, ?bool &$applied = null): VipTransaction
    {
        $applied = false;

        // Satu-satunya tempat status berubah (kunci baris, cek ulang status final
        // di dalam transaksi yang sama sehingga callback/polling bersamaan tidak
        // dapat menimpa field provider maupun metadata transaksi final).
        $payload = ['status' => $status, 'note' => $note];
        if ($price > 0) {
            $payload['price'] = $price;
        }

        $this->updater->apply($transaction, $payload, function (VipTransaction $fresh) use ($data, &$applied) {
            $applied = true;
            $fresh->trx_id = $fresh->trx_id ?? $fresh->provider_ref_id;   // penanda "diterima provider" yang dipakai seluruh alur lama
            $this->fillProviderFields($fresh, $data);
            $this->writeDispatchRow($fresh, VipTransaction::DISPATCH_ACCEPTED, ['rc' => (string) ($data['rc'] ?? '')]);
            $fresh->meta = OrderAttention::resolveInMeta((array) $fresh->meta);
        });

        $refreshed = $transaction->refresh();
        $syncableRecoveryStates = $status === VipTransaction::STATUS_SUCCESS
            ? [VipTransaction::RECOVERY_WAITING_BALANCE, VipTransaction::RECOVERY_RECOVERING, VipTransaction::RECOVERY_NEEDS_REVIEW]
            : [VipTransaction::RECOVERY_WAITING_BALANCE, VipTransaction::RECOVERY_RECOVERING];
        if (in_array($status, [VipTransaction::STATUS_SUCCESS, VipTransaction::STATUS_ERROR], true)
            && in_array($refreshed->recovery_status, $syncableRecoveryStates, true)) {
            app(DigiflazzBalanceRecoveryService::class)->syncTerminalOutcome(
                $refreshed,
                $status,
                $this->nullable($data['rc'] ?? null),
                $note
            );
        }

        return $refreshed;
    }

    private function saveProviderFields(VipTransaction $transaction, array $data): void
    {
        DB::transaction(function () use ($transaction, $data) {
            $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();
            if ($fresh) {
                $this->fillProviderFields($fresh, $data);
                $fresh->save();
                $transaction->setRawAttributes($fresh->getAttributes(), true);
            }
        });
    }

    /** Hanya field relevan; tidak pernah menyimpan username/sign/key. */
    private function fillProviderFields(VipTransaction $t, array $data): void
    {
        $t->provider_rc = $this->nullable($data['rc'] ?? null);
        $t->provider_message = $this->nullable($data['message'] ?? null) !== null ? mb_substr((string) $data['message'], 0, 500) : null;

        if (($sn = $this->nullable($data['sn'] ?? null)) !== null) {
            $t->provider_sn = $sn;
        }

        if (isset($data['buyer_last_saldo']) && is_numeric($data['buyer_last_saldo'])) {
            $t->buyer_last_saldo = max(0, (int) $data['buyer_last_saldo']);
        }

        $t->last_status_at = Carbon::now();
    }

    private function flag(VipTransaction $t, string $reason, string $detail, bool $alert = true): void
    {
        if ($t->channel === VipTransaction::CHANNEL_WEB) {
            app(OrderAttention::class)->flag($t, $reason, $detail, alert: $alert);
        }
    }

    private function safeNote(string $rc, string $message): string
    {
        return mb_substr(trim("RC {$rc}" . ($message !== '' ? ": {$message}" : '')), 0, 250);
    }

    private function nullable(mixed $v): ?string
    {
        $v = is_scalar($v) ? trim((string) $v) : '';

        return $v === '' ? null : $v;
    }

    /**
     * Tahan pesanan di Antrean Keputusan Admin ketika kenaikan harga modal seller membuat
     * keuntungan bersih < Rp50 (termasuk Rp0 atau negatif). Tidak mengirim transaksi & tidak auto-refund.
     *
     * @param  array<string, mixed>  $eval
     * @param  array<string, mixed>  $costMeta
     * @param  array<string, mixed>  $extra
     */
    private function holdForPriceDecision(
        VipTransaction $transaction,
        array $eval,
        array $costMeta,
        string $trigger,
        array $extra = [],
        bool $allowFromError = false
    ): VipTransaction {
        $now = Carbon::now();
        $profitText = (int) $eval['net_profit'] < 0
            ? '-Rp' . number_format(abs((int) $eval['net_profit']), 0, ',', '.')
            : 'Rp' . number_format((int) $eval['net_profit'], 0, ',', '.');
        $detail = "Harga modal seller naik (Rp" . number_format((int) $eval['original_cost_price'], 0, ',', '.')
            . ' -> Rp' . number_format((int) $eval['actual_cost_price'], 0, ',', '.')
            . "), estimasi keuntungan bersih {$profitText} (< Rp" . DynamicPriceProtectionService::MIN_AUTO_NET_PROFIT
            . '). Menunggu keputusan admin (LANJUTKAN / JANGAN LANJUTKAN).';

        DB::transaction(function () use ($transaction, $eval, $costMeta, $trigger, $extra, $allowFromError, $now, $detail) {
            /** @var VipTransaction|null $fresh */
            $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();
            if ($fresh === null) {
                return;
            }
            if (!$allowFromError && ($fresh->trx_id !== null || $fresh->is_final)) {
                return;
            }
            if ($allowFromError && ($fresh->status !== VipTransaction::STATUS_ERROR || $fresh->isRefunded())) {
                return;
            }

            $meta = (array) ($fresh->meta ?? []);

            // Bila dipicu dari retryFailed() (attempt lama sudah terkonfirmasi gagal final),
            // arsipkan attempt lama sebelum menahan ke Antrean Keputusan Admin agar histori utuh.
            if ($allowFromError && (filled($fresh->provider_ref_id) || filled($fresh->trx_id) || filled($fresh->provider_rc))) {
                $attempts = (array) ($meta['previous_provider_attempts'] ?? []);
                $attempts[] = [
                    'attempt'           => count($attempts) + 1,
                    'provider_ref_id'   => $fresh->provider_ref_id,
                    'trx_id'            => $fresh->trx_id,
                    'status'            => $fresh->status,
                    'provider_rc'       => $fresh->provider_rc,
                    'provider_message'  => $fresh->provider_message,
                    'provider_sn'       => $fresh->provider_sn,
                    'note'              => $fresh->note,
                    'provider_request'  => $meta['provider_request'] ?? null,
                    'provider_dispatch' => $meta['provider_dispatch'] ?? null,
                    'archived_at'       => $now->toIso8601String(),
                    'retried_by'        => $extra['retried_by'] ?? null,
                    'retried_by_name'   => $extra['retried_by_name'] ?? null,
                ];
                $meta['previous_provider_attempts'] = $attempts;
                unset($meta['provider_request']);
                $fresh->trx_id = null;
                $fresh->provider_rc = null;
                $fresh->provider_message = null;
                $fresh->note = null;
            }

            $record = array_merge($eval, [
                'state'                 => 'pending',
                'trigger'               => $trigger,
                'detected_at'           => $now->toIso8601String(),
                'cost_source'           => $costMeta['source'] ?? null,
                'seller_name'           => $costMeta['seller_name'] ?? null,
                'actual_cost_estimated' => (bool) ($extra['actual_cost_estimated'] ?? false),
                'rc69_sent_max_price'   => $extra['rc69_sent_max_price'] ?? null,
                'provider_message'      => $extra['provider_message'] ?? null,
                'detail'                => $detail,
            ]);

            $history = (array) ($meta['price_decision_history'] ?? []);
            $history[] = $record;

            $meta['price_decision'] = $record;
            $meta['price_decision_history'] = $history;

            $fresh->meta = $meta;
            $fresh->status = VipTransaction::STATUS_WAITING;
            // JANGAN menulis pesan internal harga/profit ke kolom `note` (admin-only di meta.price_decision & meta.attention).
            $this->writeDispatchRow($fresh, VipTransaction::DISPATCH_PRICE_HOLD, array_filter([
                'reason' => $trigger,
                'rc'     => $extra['rc'] ?? null,
                'detail' => $detail,
            ], fn ($v) => $v !== null));

            $fresh->save();
            $transaction->setRawAttributes($fresh->getAttributes(), true);
        });

        app(OrderAttention::class)->flag(
            $transaction,
            OrderAttention::PRICE_PROTECTION_HOLD,
            $detail,
            alert: true,
            override: true
        );

        Log::warning('digiflazz.price_decision.held', [
            'transaction_id'      => $transaction->id,
            'reference'           => $transaction->reference,
            'service_code'        => $transaction->service_code,
            'trigger'             => $trigger,
            'original_cost_price' => $eval['original_cost_price'],
            'actual_cost_price'   => $eval['actual_cost_price'],
            'net_revenue'         => $eval['net_revenue'],
            'gateway_fee'         => $eval['gateway_fee'],
            'other_variable_costs'=> $eval['other_variable_costs'],
            'net_profit'          => $eval['net_profit'],
            'is_loss'             => $eval['is_loss'],
        ]);

        return $transaction->refresh();
    }

    private function shouldCheckBalanceBeforeDispatch(): bool
    {
        return strtolower((string) config('digiflazz.mode', 'development')) === 'production'
            || (bool) config('digiflazz.check_balance_before_dispatch', false);
    }

    private function shouldCheckBalanceOnRetry(): bool
    {
        return strtolower((string) config('digiflazz.mode', 'development')) === 'production'
            || (bool) config('digiflazz.check_balance_on_retry', false)
            || (bool) config('digiflazz.check_balance_before_dispatch', false);
    }

    private function checkSupplierBalanceBeforeAutoDispatch(VipTransaction $transaction, int $actualCost): bool
    {
        if ($actualCost <= 0) {
            return true;
        }

        try {
            $bal = $this->client->balance();
        } catch (DigiflazzException $e) {
            Log::warning('digiflazz.balance_precheck_skipped', [
                'reference' => $transaction->reference,
                'error'     => $e->getMessage(),
            ]);

            // Jika cek-saldo gagal karena gangguan sementara, biarkan /transaction menangani secara atomik (RC 44 bila kurang).
            return true;
        }

        $deposit = (int) ($bal['deposit'] ?? 0);
        if ($deposit >= $actualCost) {
            return true;
        }

        $detail = 'Saldo Digiflazz tidak mencukupi sebelum pengiriman (saldo Rp'
            . number_format($deposit, 0, ',', '.')
            . ', modal aktual Rp' . number_format($actualCost, 0, ',', '.') . ').';

        $this->setDispatch($transaction, VipTransaction::DISPATCH_BALANCE, [
            'reason' => 'insufficient_balance_precheck',
            'detail' => $detail,
        ]);
        DB::transaction(function () use ($transaction, $deposit) {
            $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();
            if ($fresh && !$fresh->is_final) {
                $fresh->buyer_last_saldo = max(0, $deposit);
                $fresh->status = VipTransaction::STATUS_PENDING;
                // JANGAN menulis pesan saldo internal ke kolom `note` (admin-only di meta.provider_dispatch & meta.attention).
                $fresh->save();
                $transaction->setRawAttributes($fresh->getAttributes(), true);
            }
        });
        $this->flag($transaction, OrderAttention::BALANCE_SHORTAGE, $detail);
        app(DigiflazzBalanceRecoveryService::class)->recordWaitingForBalance(
            $transaction->refresh(),
            $deposit,
            $actualCost,
            null,
            $detail
        );

        return false;
    }

    /** @param array<string, mixed> $extra */
    private function writeDispatchRow(VipTransaction $t, string $state, array $extra = []): void
    {
        $meta = (array) ($t->meta ?? []);
        $prev = (array) ($meta['provider_dispatch'] ?? []);
        $meta['provider_dispatch'] = array_filter(
            array_merge($prev, ['state' => $state, 'at' => Carbon::now()->toIso8601String()], $extra),
            fn ($v) => $v !== null
        );
        $t->meta = $meta;
    }

    /** @param array<string, mixed> $extra */
    private function setDispatch(VipTransaction $t, string $state, array $extra = []): void
    {
        DB::transaction(function () use ($t, $state, $extra) {
            $fresh = VipTransaction::whereKey($t->getKey())->lockForUpdate()->first();
            if ($fresh && !$fresh->is_final) {
                $this->writeDispatchRow($fresh, $state, $extra);
                $fresh->save();
                $t->setRawAttributes($fresh->getAttributes(), true);
            }
        });
    }
}
