<?php

namespace App\Services\Affiliate;

use App\Models\Affiliate;
use App\Models\AffiliateAuditLog;
use App\Models\AffiliateCommission;
use App\Models\AffiliateDeficitAdjustment;
use App\Models\AffiliatePayout;
use App\Models\AffiliateSetting;
use App\Models\Customer;
use App\Models\User;
use App\Models\VipTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Layanan inti Program Affiliate / Referral ALIGO V1.
 *
 * Aturan finansial & keamanan:
 * - Single-level referral; atribusi terkunci permanen saat registrasi.
 * - Anti self-referral (customer_id, email, maupun nomor telepon sama ditolak).
 * - Komisi dihitung dari margin transaksi aktual (sell_price - cost_price),
 *   bukan harga katalog terkini, dengan pembulatan integer Rupiah (floor).
 * - Ledger komisi bersifat immutable: refund/pembatalan mencatat entri reversal
 *   negatif tanpa menghapus histori kredit.
 * - Seluruh proses kredit, reversal, dan payout menggunakan DB::transaction() +
 *   lockForUpdate() + unique constraint untuk mencegah komisi/payout ganda.
 */
class AffiliateService
{
    public const COOKIE_NAME = 'aligo_ref';

    public function settings(): AffiliateSetting
    {
        return AffiliateSetting::current();
    }

    public function join(Customer $customer, bool $acceptedTerms): Affiliate
    {
        $settings = $this->settings();

        if (! $settings->is_enabled) {
            throw new RuntimeException('Program Affiliate sedang tidak aktif saat ini.');
        }

        if (! $customer->hasVerifiedEmail()) {
            throw new RuntimeException('Verifikasi email akun terlebih dahulu sebelum bergabung ke Program Affiliate.');
        }

        if (! $acceptedTerms) {
            throw new RuntimeException('Anda wajib menyetujui Syarat & Ketentuan Program Affiliate.');
        }

        return DB::transaction(function () use ($customer): Affiliate {
            $existing = Affiliate::where('customer_id', $customer->getKey())->lockForUpdate()->first();
            if ($existing !== null) {
                if (! $existing->isActive()) {
                    throw new RuntimeException("Akun affiliate Anda saat ini berstatus {$existing->status}. Aktivasi kembali hanya dapat dilakukan oleh admin.");
                }

                return $existing;
            }

            $affiliate = Affiliate::create([
                'customer_id' => $customer->getKey(),
                'referral_code' => $this->generateUniqueCode(),
                'status' => Affiliate::STATUS_ACTIVE,
                'terms_accepted_at' => now(),
                'clicks_count' => 0,
            ]);

            $this->audit(
                affiliateId: $affiliate->getKey(),
                actorType: 'customer',
                actorId: $customer->getKey(),
                action: 'affiliate.joined',
                description: "Pelanggan bergabung ke Program Affiliate dengan kode {$affiliate->referral_code}.",
                meta: ['referral_code' => $affiliate->referral_code],
            );

            return $affiliate;
        });
    }

    /**
     * @param  array{payout_channel: string, payout_account_number: string, payout_account_name: string}  $data
     */
    public function updatePayoutInfo(Affiliate $affiliate, array $data): Affiliate
    {
        return DB::transaction(function () use ($affiliate, $data): Affiliate {
            /** @var Affiliate $locked */
            $locked = Affiliate::whereKey($affiliate->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isActive()) {
                throw new RuntimeException('Akun affiliate Anda sedang tidak aktif sehingga tidak dapat mengubah informasi rekening pencairan.');
            }

            $locked->forceFill([
                'payout_channel' => trim($data['payout_channel']),
                'payout_account_number' => trim($data['payout_account_number']),
                'payout_account_name' => trim($data['payout_account_name']),
            ])->save();

            $this->audit(
                affiliateId: $locked->getKey(),
                actorType: 'customer',
                actorId: $locked->customer_id,
                action: 'affiliate.payout_info_updated',
                description: "Memperbarui rekening/e-wallet pencairan ({$locked->payout_channel}).",
            );

            return $locked->fresh();
        });
    }

    public function trackClick(string $rawCode, ?string $ip = null, ?string $existingCookieCode = null): ?Affiliate
    {
        if (! $this->settings()->is_enabled) {
            return null;
        }

        $code = strtoupper(trim($rawCode));
        if ($code === '' || ! preg_match('/^[A-Z0-9_-]{4,24}$/', $code)) {
            return null;
        }

        $affiliate = Affiliate::where('referral_code', $code)
            ->where('status', Affiliate::STATUS_ACTIVE)
            ->first();

        if ($affiliate === null) {
            return null;
        }

        // Deduplikasi klik: hindari write amplification ke MariaDB dari cookie yang sama
        // maupun spam berulang dari IP yang sama dalam 1 jam terakhir.
        $sameCookie = $existingCookieCode !== null && strtoupper(trim($existingCookieCode)) === $affiliate->referral_code;
        if ($sameCookie) {
            return $affiliate;
        }

        $dedupIp = trim((string) ($ip ?? ''));
        if ($dedupIp !== '') {
            $cacheKey = 'affiliate:click:' . sha1($affiliate->getKey() . '|' . $dedupIp);
            if (! \Illuminate\Support\Facades\Cache::add($cacheKey, 1, 3600)) {
                return $affiliate;
            }
        }

        Affiliate::whereKey($affiliate->getKey())->increment('clicks_count');

        return $affiliate;
    }

    /**
     * Kunci atribusi referrer saat registrasi (sekali seumur hidup akun).
     */
    public function attributeOnRegister(Customer $customer, ?string $rawCode): bool
    {
        if (! $this->settings()->is_enabled) {
            return false;
        }

        if ($customer->referred_by_affiliate_id !== null) {
            return false; // Sudah terkunci, tidak boleh diubah.
        }

        $code = strtoupper(trim((string) $rawCode));
        if ($code === '') {
            return false;
        }

        return DB::transaction(function () use ($customer, $code): bool {
            $affiliate = Affiliate::with('customer')
                ->where('referral_code', $code)
                ->lockForUpdate()
                ->first();

            if ($affiliate === null || ! $affiliate->isActive()) {
                return false;
            }

            if ($this->isSelfReferral($affiliate, $customer)) {
                $this->audit(
                    affiliateId: $affiliate->getKey(),
                    actorType: 'system',
                    actorId: $customer->getKey(),
                    action: 'affiliate.self_referral_blocked',
                    description: 'Percobaan self-referral saat registrasi ditolak otomatis.',
                );

                return false;
            }

            $updated = Customer::whereKey($customer->getKey())
                ->whereNull('referred_by_affiliate_id')
                ->update([
                    'referred_by_affiliate_id' => $affiliate->getKey(),
                    'referred_by_code' => $affiliate->referral_code,
                    'referred_at' => now(),
                ]);

            if ($updated === 1) {
                $customer->referred_by_affiliate_id = $affiliate->getKey();
                $customer->referred_by_code = $affiliate->referral_code;
                $customer->referred_at = now();

                $this->audit(
                    affiliateId: $affiliate->getKey(),
                    actorType: 'system',
                    actorId: $customer->getKey(),
                    action: 'affiliate.customer_attributed',
                    description: "Pelanggan #{$customer->getKey()} ter-atribusi ke kode {$affiliate->referral_code}.",
                    meta: ['customer_id' => $customer->getKey()],
                );

                return true;
            }

            return false;
        });
    }

    /**
     * Snapshot atribusi affiliate untuk transaksi baru berdasarkan customer yang terkunci.
     *
     * @return array{affiliate_id: int|null, referral_code_snapshot: string|null}
     */
    public function snapshotForCustomer(?int $customerId): array
    {
        if ($customerId === null) {
            return ['affiliate_id' => null, 'referral_code_snapshot' => null];
        }

        $customer = Customer::find($customerId);
        if ($customer === null || $customer->referred_by_affiliate_id === null) {
            return ['affiliate_id' => null, 'referral_code_snapshot' => null];
        }

        $affiliate = Affiliate::with('customer')->find($customer->referred_by_affiliate_id);
        if ($affiliate === null || ! $affiliate->isActive() || $this->isSelfReferral($affiliate, $customer)) {
            return ['affiliate_id' => null, 'referral_code_snapshot' => null];
        }

        return [
            'affiliate_id' => $affiliate->getKey(),
            'referral_code_snapshot' => $affiliate->referral_code,
        ];
    }

    /**
     * Proses kredit komisi idempoten saat transaksi benar-benar PAID & SUCCESS.
     */
    public function processCommissionForTransaction(VipTransaction $transaction): ?AffiliateCommission
    {
        $settings = $this->settings();
        if (! $settings->is_enabled) {
            return null;
        }

        try {
            return DB::transaction(function () use ($transaction, $settings): ?AffiliateCommission {
                /** @var VipTransaction|null $tx */
                $tx = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();
                if ($tx === null) {
                    return null;
                }

                // Wajib PAID DAN SUCCESS.
                if ($tx->payment_status !== VipTransaction::PAY_PAID || $tx->status !== VipTransaction::STATUS_SUCCESS) {
                    return null;
                }

                // Sudah ada entri kredit? Idempoten — kembalikan tanpa duplikasi.
                $existing = AffiliateCommission::where('vip_transaction_id', $tx->getKey())
                    ->where('entry_type', AffiliateCommission::ENTRY_CREDIT)
                    ->first();
                if ($existing !== null) {
                    return $existing;
                }

                $affiliateId = $tx->affiliate_id;
                if ($affiliateId === null && $tx->customer_id !== null) {
                    $snap = $this->snapshotForCustomer($tx->customer_id);
                    $affiliateId = $snap['affiliate_id'];
                    if ($affiliateId !== null) {
                        $tx->forceFill($snap)->save();
                    }
                }

                if ($affiliateId === null) {
                    return null;
                }

                $affiliate = Affiliate::with('customer')->whereKey($affiliateId)->lockForUpdate()->first();
                if ($affiliate === null || ! $affiliate->isActive()) {
                    return null;
                }

                // Cek self-referral (customer_id, email, atau nomor HP sama).
                $buyer = $tx->customer_id ? Customer::find($tx->customer_id) : null;
                if ($buyer !== null && $this->isSelfReferral($affiliate, $buyer)) {
                    return null;
                }
                if ($tx->customer_email && $affiliate->customer && strtolower($tx->customer_email) === strtolower((string) $affiliate->customer->email)) {
                    return null;
                }
                $txPhone = Customer::normalizePhone($tx->customer_phone);
                $ownerPhone = $affiliate->customer ? Customer::normalizePhone($affiliate->customer->phone) : null;
                if ($txPhone !== null && $ownerPhone !== null && $txPhone === $ownerPhone) {
                    return null;
                }

                $sellPrice = (int) $tx->sell_price;
                $costPrice = (int) $tx->cost_price;
                $margin = $sellPrice - $costPrice;

                if ($tx->margin_snapshot !== $margin) {
                    $tx->forceFill(['margin_snapshot' => $margin])->save();
                }

                if ($margin < (int) $settings->min_margin_rupiah) {
                    return null;
                }

                $commissionAmount = self::calculateCommissionAmount($margin, (float) $settings->commission_percent);
                if ($commissionAmount <= 0) {
                    return null;
                }

                $availableAt = now()->addHours((int) $settings->clearance_hours);

                $entry = AffiliateCommission::create([
                    'affiliate_id' => $affiliate->getKey(),
                    'vip_transaction_id' => $tx->getKey(),
                    'referred_customer_id' => $tx->customer_id,
                    'entry_type' => AffiliateCommission::ENTRY_CREDIT,
                    'status' => AffiliateCommission::STATUS_PENDING_CLEARANCE,
                    'sell_price_snapshot' => $sellPrice,
                    'cost_price_snapshot' => $costPrice,
                    'margin_snapshot' => $margin,
                    'commission_percent_snapshot' => (float) $settings->commission_percent,
                    'amount' => $commissionAmount,
                    'available_at' => $availableAt,
                ]);

                $this->audit(
                    affiliateId: $affiliate->getKey(),
                    actorType: 'system',
                    actorId: null,
                    action: 'commission.credited',
                    description: 'Komisi Rp'.number_format($commissionAmount, 0, ',', '.')." dicatat (pending clearance) dari {$tx->reference}.",
                    meta: [
                        'vip_transaction_id' => $tx->getKey(),
                        'reference' => $tx->reference,
                        'margin' => $margin,
                        'amount' => $commissionAmount,
                    ],
                );

                return $entry;
            });
        } catch (UniqueConstraintViolationException) {
            return AffiliateCommission::where('vip_transaction_id', $transaction->getKey())
                ->where('entry_type', AffiliateCommission::ENTRY_CREDIT)
                ->first();
        }
    }

    /**
     * Pembatalan / reversal komisi saat refund (immutable ledger).
     *
     * Mengunci baris `affiliates` terlebih dahulu (lock ordering seragam dengan
     * requestPayout/approvePayout/rejectPayout) agar bebas race condition dan deadlock.
     */
    public function reverseCommissionForTransaction(VipTransaction $transaction, string $reason = 'Transaksi di-refund', ?User $actor = null): ?AffiliateCommission
    {
        $affiliateId = AffiliateCommission::where('vip_transaction_id', $transaction->getKey())
            ->where('entry_type', AffiliateCommission::ENTRY_CREDIT)
            ->value('affiliate_id');

        if ($affiliateId === null) {
            return null;
        }

        try {
            return DB::transaction(function () use ($transaction, $affiliateId, $reason, $actor): ?AffiliateCommission {
                // Kunci agregat affiliate terlebih dahulu agar konsisten dengan jalur payout.
                /** @var Affiliate|null $lockedAffiliate */
                $lockedAffiliate = Affiliate::whereKey((int) $affiliateId)->lockForUpdate()->first();

                /** @var AffiliateCommission|null $credit */
                $credit = AffiliateCommission::where('vip_transaction_id', $transaction->getKey())
                    ->where('entry_type', AffiliateCommission::ENTRY_CREDIT)
                    ->lockForUpdate()
                    ->first();

                if ($credit === null) {
                    return null;
                }

                $existingReversal = AffiliateCommission::where('vip_transaction_id', $transaction->getKey())
                    ->where('entry_type', AffiliateCommission::ENTRY_REVERSAL)
                    ->lockForUpdate()
                    ->first();
                if ($existingReversal !== null) {
                    return $existingReversal;
                }

                $wasPending = $credit->status === AffiliateCommission::STATUS_PENDING_CLEARANCE;
                $approvedPayouts = (int) AffiliatePayout::where('affiliate_id', $credit->affiliate_id)
                    ->where('status', AffiliatePayout::STATUS_APPROVED)
                    ->sum('amount');
                $rawBefore = $wasPending
                    ? 0
                    : ($this->netClearedCommissionPool((int) $credit->affiliate_id) - $approvedPayouts);

                $credit->forceFill([
                    'status' => $wasPending ? AffiliateCommission::STATUS_CANCELED : AffiliateCommission::STATUS_REVERSED,
                    'reversed_at' => now(),
                    'reason' => $reason,
                ])->save();

                $reversal = AffiliateCommission::create([
                    'affiliate_id' => $credit->affiliate_id,
                    'vip_transaction_id' => $credit->vip_transaction_id,
                    'referred_customer_id' => $credit->referred_customer_id,
                    'entry_type' => AffiliateCommission::ENTRY_REVERSAL,
                    'status' => AffiliateCommission::STATUS_REVERSED,
                    'sell_price_snapshot' => $credit->sell_price_snapshot,
                    'cost_price_snapshot' => $credit->cost_price_snapshot,
                    'margin_snapshot' => $credit->margin_snapshot,
                    'commission_percent_snapshot' => $credit->commission_percent_snapshot,
                    'amount' => -abs((int) $credit->amount),
                    'reversed_at' => now(),
                    'reason' => $reason,
                    'created_by' => $actor?->getKey(),
                ]);

                $this->audit(
                    affiliateId: $credit->affiliate_id,
                    actorType: $actor ? 'admin' : 'system',
                    actorId: $actor?->getKey(),
                    action: 'commission.reversed',
                    description: 'Komisi Rp'.number_format(abs((int) $credit->amount), 0, ',', '.')." dibatalkan/di-reversal ({$reason}).",
                    meta: [
                        'vip_transaction_id' => $transaction->getKey(),
                        'reference' => $transaction->reference,
                        'was_pending' => $wasPending,
                    ],
                );

                // Deteksi dampak reversal terhadap payout pending maupun payout yang sudah disetujui
                // tanpa menghapus histori payout secara destruktif.
                if (! $wasPending) {
                    $netPool = $this->netClearedCommissionPool((int) $credit->affiliate_id);
                    $pendingPayouts = (int) AffiliatePayout::where('affiliate_id', $credit->affiliate_id)
                        ->where('status', AffiliatePayout::STATUS_PENDING)
                        ->sum('amount');

                    $afterApproved = $netPool - $approvedPayouts;

                    if ($pendingPayouts > 0 && $afterApproved < $pendingPayouts) {
                        $this->audit(
                            affiliateId: $credit->affiliate_id,
                            actorType: 'system',
                            actorId: null,
                            action: 'commission.reversed_with_pending_payout',
                            description: 'Reversal menyebabkan pengajuan penarikan pending melebihi saldo tersedia; persetujuan payout ditahan untuk tinjauan admin.',
                            meta: [
                                'vip_transaction_id' => $transaction->getKey(),
                                'reference' => $transaction->reference,
                                'pending_payouts' => $pendingPayouts,
                                'backing_available' => max(0, $afterApproved),
                            ],
                        );
                    }

                    // Opsi C (Hold & Review + Auto-Offset Transparan):
                    // Reversal setelah payout dibayarkan mencatat penyesuaian defisit immutable
                    // dan otomatis menahan pengajuan/persetujuan payout baru sampai admin meninjau.
                    $incrementalDeficit = max(0, -$afterApproved) - max(0, -$rawBefore);
                    if ($incrementalDeficit > 0) {
                        AffiliateDeficitAdjustment::firstOrCreate(
                            ['vip_transaction_id' => $transaction->getKey()],
                            [
                                'affiliate_id' => $credit->affiliate_id,
                                'affiliate_commission_id' => $reversal->getKey(),
                                'deficit_amount' => $incrementalDeficit,
                                'reason' => Str::limit($reason, 250),
                                'created_by' => $actor?->getKey(),
                                'created_at' => now(),
                            ]
                        );

                        $holdReason = "Penarikan ditahan untuk tinjauan admin akibat refund transaksi {$transaction->reference} setelah pencairan komisi.";

                        if ($lockedAffiliate !== null) {
                            $lockedAffiliate->forceFill([
                                'payout_hold' => true,
                                'payout_hold_reason' => Str::limit($holdReason, 250),
                                'payout_held_at' => $lockedAffiliate->payout_held_at ?? now(),
                                'payout_hold_resolved_at' => null,
                                'payout_hold_resolved_by' => null,
                                'payout_hold_resolution_note' => null,
                            ])->save();
                        }

                        $this->audit(
                            affiliateId: $credit->affiliate_id,
                            actorType: 'system',
                            actorId: null,
                            action: 'commission.reversed_after_payout_deficit',
                            description: 'Reversal pasca-pencairan mencatat defisit Rp'.number_format($incrementalDeficit, 0, ',', '.').' dan menahan payout baru hingga tinjauan admin selesai.',
                            meta: [
                                'vip_transaction_id' => $transaction->getKey(),
                                'reference' => $transaction->reference,
                                'deficit_amount' => $incrementalDeficit,
                                'total_deficit_remaining' => max(0, -$afterApproved),
                                'approved_payouts' => $approvedPayouts,
                                'payout_hold' => true,
                            ],
                        );
                    }
                }

                return $reversal;
            });
        } catch (UniqueConstraintViolationException) {
            return AffiliateCommission::where('vip_transaction_id', $transaction->getKey())
                ->where('entry_type', AffiliateCommission::ENTRY_REVERSAL)
                ->first();
        }
    }

    /**
     * Hitung nominal komisi integer Rupiah (floor) menggunakan aritmatika integer eksak
     * berbasis basis point (persen * 100) agar bebas galat floating-point IEEE-754.
     */
    public static function calculateCommissionAmount(int $margin, float $percent): int
    {
        if ($margin <= 0 || $percent <= 0) {
            return 0;
        }

        $basisPoints = (int) round($percent * 100);

        return intdiv($margin * $basisPoints, 10000);
    }

    /**
     * Promosikan komisi pending_clearance yang sudah melewati masa tunggu menjadi available.
     *
     * Idempoten, aman terhadap proses bersamaan (per-row lockForUpdate di dalam transaksi DB),
     * memverifikasi ulang kelayakan transaksi (wajib PAID & SUCCESS tanpa reversal),
     * dan mencatat setiap perpindahan saldo pada affiliate_audit_logs.
     *
     * @param  int|list<int>|null  $affiliateIds
     */
    public function clearMaturedCommissions(int|array|null $affiliateIds = null): int
    {
        $query = AffiliateCommission::query()
            ->where('entry_type', AffiliateCommission::ENTRY_CREDIT)
            ->where('status', AffiliateCommission::STATUS_PENDING_CLEARANCE)
            ->whereNotNull('available_at')
            ->where('available_at', '<=', now())
            ->orderBy('id');

        if (is_int($affiliateIds)) {
            $query->where('affiliate_id', $affiliateIds);
        } elseif (is_array($affiliateIds)) {
            $ids = array_values(array_unique(array_filter(array_map('intval', $affiliateIds), fn (int $id) => $id > 0)));
            if ($ids === []) {
                return 0;
            }
            $query->whereIn('affiliate_id', $ids);
        }

        $candidateIds = $query->pluck('id');
        if ($candidateIds->isEmpty()) {
            return 0;
        }

        $promoted = 0;

        foreach ($candidateIds as $commissionId) {
            $didPromote = DB::transaction(function () use ($commissionId): bool {
                /** @var AffiliateCommission|null $credit */
                $credit = AffiliateCommission::whereKey($commissionId)
                    ->lockForUpdate()
                    ->first();

                if ($credit === null
                    || $credit->entry_type !== AffiliateCommission::ENTRY_CREDIT
                    || $credit->status !== AffiliateCommission::STATUS_PENDING_CLEARANCE
                    || $credit->available_at === null
                    || $credit->available_at->gt(now())) {
                    return false;
                }

                $hasReversal = AffiliateCommission::where('vip_transaction_id', $credit->vip_transaction_id)
                    ->where('entry_type', AffiliateCommission::ENTRY_REVERSAL)
                    ->lockForUpdate()
                    ->exists();

                if ($hasReversal) {
                    $credit->forceFill([
                        'status' => AffiliateCommission::STATUS_CANCELED,
                        'reversed_at' => $credit->reversed_at ?? now(),
                        'reason' => $credit->reason ?? 'Transaksi sudah memiliki reversal.',
                    ])->save();

                    return false;
                }

                /** @var VipTransaction|null $tx */
                $tx = VipTransaction::whereKey($credit->vip_transaction_id)
                    ->lockForUpdate()
                    ->first();

                if ($tx === null
                    || $tx->payment_status !== VipTransaction::PAY_PAID
                    || $tx->status !== VipTransaction::STATUS_SUCCESS) {
                    $reason = $tx === null
                        ? 'Transaksi asal tidak ditemukan saat clearance.'
                        : "Transaksi tidak lagi memenuhi syarat saat clearance (payment={$tx->payment_status}, status={$tx->status}).";

                    $credit->forceFill([
                        'status' => AffiliateCommission::STATUS_CANCELED,
                        'reversed_at' => now(),
                        'reason' => $reason,
                    ])->save();

                    AffiliateCommission::create([
                        'affiliate_id' => $credit->affiliate_id,
                        'vip_transaction_id' => $credit->vip_transaction_id,
                        'referred_customer_id' => $credit->referred_customer_id,
                        'entry_type' => AffiliateCommission::ENTRY_REVERSAL,
                        'status' => AffiliateCommission::STATUS_REVERSED,
                        'sell_price_snapshot' => $credit->sell_price_snapshot,
                        'cost_price_snapshot' => $credit->cost_price_snapshot,
                        'margin_snapshot' => $credit->margin_snapshot,
                        'commission_percent_snapshot' => $credit->commission_percent_snapshot,
                        'amount' => -abs((int) $credit->amount),
                        'reversed_at' => now(),
                        'reason' => $reason,
                    ]);

                    $this->audit(
                        affiliateId: $credit->affiliate_id,
                        actorType: 'system',
                        actorId: null,
                        action: 'commission.clearance_blocked',
                        description: 'Clearance komisi Rp'.number_format(abs((int) $credit->amount), 0, ',', '.')." dibatalkan: {$reason}",
                        meta: [
                            'commission_id' => $credit->getKey(),
                            'vip_transaction_id' => $credit->vip_transaction_id,
                            'amount' => (int) $credit->amount,
                        ],
                    );

                    return false;
                }

                $clearedAt = now();
                $credit->forceFill([
                    'status' => AffiliateCommission::STATUS_AVAILABLE,
                    'cleared_at' => $clearedAt,
                ])->save();

                $this->audit(
                    affiliateId: $credit->affiliate_id,
                    actorType: 'system',
                    actorId: null,
                    action: 'commission.cleared',
                    description: 'Komisi Rp'.number_format((int) $credit->amount, 0, ',', '.')." dari {$tx->reference} berpindah ke Saldo Tersedia.",
                    meta: [
                        'commission_id' => $credit->getKey(),
                        'vip_transaction_id' => $credit->vip_transaction_id,
                        'reference' => $tx->reference,
                        'amount' => (int) $credit->amount,
                        'available_at' => $credit->available_at->toIso8601String(),
                        'cleared_at' => $clearedAt->toIso8601String(),
                    ],
                );

                return true;
            });

            if ($didPromote) {
                $promoted++;
            }
        }

        return $promoted;
    }

    /**
     * Perkiraan waktu tercepat komisi pending milik affiliate berpindah ke Saldo Tersedia.
     */
    public function nextPendingAvailableAt(Affiliate $affiliate): ?\Illuminate\Support\Carbon
    {
        $min = AffiliateCommission::where('affiliate_id', $affiliate->getKey())
            ->where('entry_type', AffiliateCommission::ENTRY_CREDIT)
            ->where('status', AffiliateCommission::STATUS_PENDING_CLEARANCE)
            ->whereNotNull('available_at')
            ->min('available_at');

        return $min ? \Illuminate\Support\Carbon::parse($min) : null;
    }

    /**
     * Hitung ringkasan saldo & statistik komisi satu affiliate menggunakan satu sumber
     * perhitungan ledger tunggal (`balancesForMany`) agar 100% sinkron antara member,
     * admin, dan proses payout.
     *
     * @return array<string, int>
     */
    public function balances(Affiliate $affiliate): array
    {
        return $this->balancesForMany([$affiliate->getKey()])[$affiliate->getKey()];
    }

    /**
     * Satu sumber kebenaran perhitungan saldo & defisit/auto-offset dari ledger immutable.
     * Berjalan dalam maksimal 4 query (termasuk pengecekan clearance) untuk banyak affiliate
     * sekaligus (menghilangkan N+1 di dashboard admin).
     *
     * @param  list<int>  $affiliateIds
     * @return array<int, array<string, int>>
     */
    public function balancesForMany(array $affiliateIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $affiliateIds), fn (int $id) => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $this->clearMaturedCommissions($ids);

        $creditType = AffiliateCommission::ENTRY_CREDIT;
        $reversalType = AffiliateCommission::ENTRY_REVERSAL;
        $pendingStatus = AffiliateCommission::STATUS_PENDING_CLEARANCE;
        $availableStatus = AffiliateCommission::STATUS_AVAILABLE;
        $reversedStatus = AffiliateCommission::STATUS_REVERSED;

        $commissionAgg = AffiliateCommission::query()
            ->from('affiliate_commissions as c')
            ->leftJoin('affiliate_commissions as cr', function ($join) use ($creditType, $reversalType): void {
                $join->on('cr.vip_transaction_id', '=', 'c.vip_transaction_id')
                    ->where('cr.entry_type', '=', $creditType)
                    ->where('c.entry_type', '=', $reversalType);
            })
            ->whereIn('c.affiliate_id', $ids)
            ->groupBy('c.affiliate_id')
            ->selectRaw(
                'c.affiliate_id,
                COALESCE(SUM(CASE WHEN c.entry_type = ? AND c.status = ? THEN c.amount ELSE 0 END), 0) as pending_clearance,
                COALESCE(SUM(CASE WHEN c.entry_type = ? AND c.status IN (?, ?) THEN c.amount ELSE 0 END), 0) as cleared_credits,
                COALESCE(SUM(CASE WHEN c.entry_type = ? THEN c.amount ELSE 0 END), 0) as raw_reversed_total,
                COALESCE(SUM(CASE WHEN c.entry_type = ? AND cr.status = ? THEN c.amount ELSE 0 END), 0) as available_reversals',
                [$creditType, $pendingStatus, $creditType, $availableStatus, $reversedStatus, $reversalType, $reversalType, $reversedStatus]
            )
            ->get()
            ->keyBy('affiliate_id');

        $payoutPending = AffiliatePayout::STATUS_PENDING;
        $payoutApproved = AffiliatePayout::STATUS_APPROVED;

        $payoutAgg = AffiliatePayout::query()
            ->whereIn('affiliate_id', $ids)
            ->groupBy('affiliate_id')
            ->selectRaw(
                'affiliate_id,
                COALESCE(SUM(CASE WHEN status = ? THEN amount ELSE 0 END), 0) as pending_payouts,
                COALESCE(SUM(CASE WHEN status = ? THEN amount ELSE 0 END), 0) as approved_payouts',
                [$payoutPending, $payoutApproved]
            )
            ->get()
            ->keyBy('affiliate_id');

        $deficitAgg = AffiliateDeficitAdjustment::query()
            ->whereIn('affiliate_id', $ids)
            ->groupBy('affiliate_id')
            ->selectRaw('affiliate_id, COALESCE(SUM(deficit_amount), 0) as deficit_recorded_total')
            ->pluck('deficit_recorded_total', 'affiliate_id');

        $result = [];
        foreach ($ids as $id) {
            $comm = $commissionAgg->get($id);
            $pay = $payoutAgg->get($id);

            $pendingClearance = (int) ($comm->pending_clearance ?? 0);
            $clearedCredits = (int) ($comm->cleared_credits ?? 0);
            $reversedTotal = abs((int) ($comm->raw_reversed_total ?? 0));
            $availRev = (int) ($comm->available_reversals ?? 0);
            $pendingPayouts = (int) ($pay->pending_payouts ?? 0);
            $approvedPayouts = (int) ($pay->approved_payouts ?? 0);
            $deficitRecorded = (int) ($deficitAgg[$id] ?? 0);

            $rawAfterApproved = $clearedCredits + $availRev - $approvedPayouts;
            $deficitRemaining = max(0, -$rawAfterApproved);
            $deficitOffsetTotal = max(0, $deficitRecorded - $deficitRemaining);

            $result[$id] = [
                'total_earned' => max(0, $pendingClearance + $clearedCredits + $availRev),
                'pending_clearance' => $pendingClearance,
                'available_balance' => max(0, $rawAfterApproved - $pendingPayouts),
                'reversed_total' => $reversedTotal,
                'pending_payouts' => $pendingPayouts,
                'withdrawn_total' => $approvedPayouts,
                'deficit_recorded_total' => $deficitRecorded,
                'deficit_offset_total' => $deficitOffsetTotal,
                'deficit_remaining' => $deficitRemaining,
            ];
        }

        return $result;
    }

    /**
     * Ringkasan global untuk dashboard admin, dihitung dari sumber ledger tunggal
     * (`balancesForMany`) sehingga total Pending, Available, Reversed, Defisit,
     * dan Payout selalu 100% konsisten dengan saldo tiap affiliate.
     *
     * @return array<string, int>
     */
    public function globalSummary(): array
    {
        $allIds = Affiliate::query()->pluck('id')->all();
        $map = $allIds !== [] ? $this->balancesForMany($allIds) : [];

        $pendingCommission = 0;
        $availableCommission = 0;
        $reversedCommission = 0;
        $deficitRecorded = 0;
        $deficitOffset = 0;
        $deficitRemaining = 0;
        $pendingPayoutsAmount = 0;
        $approvedPayoutsAmount = 0;

        foreach ($map as $b) {
            $pendingCommission += $b['pending_clearance'];
            $availableCommission += $b['available_balance'];
            $reversedCommission += $b['reversed_total'];
            $deficitRecorded += $b['deficit_recorded_total'];
            $deficitOffset += $b['deficit_offset_total'];
            $deficitRemaining += $b['deficit_remaining'];
            $pendingPayoutsAmount += $b['pending_payouts'];
            $approvedPayoutsAmount += $b['withdrawn_total'];
        }

        return [
            'total_affiliates' => count($allIds),
            'active_affiliates' => Affiliate::where('status', Affiliate::STATUS_ACTIVE)->count(),
            'restricted_affiliates' => Affiliate::whereIn('status', [Affiliate::STATUS_SUSPENDED, Affiliate::STATUS_DISABLED])->count(),
            'held_affiliates' => Affiliate::where('payout_hold', true)->count(),
            'pending_commission_amount' => $pendingCommission,
            'available_commission_amount' => $availableCommission,
            'reversed_commission_amount' => $reversedCommission,
            'deficit_recorded_total' => $deficitRecorded,
            'deficit_offset_total' => $deficitOffset,
            'deficit_remaining_total' => $deficitRemaining,
            'pending_payouts_count' => AffiliatePayout::where('status', AffiliatePayout::STATUS_PENDING)->count(),
            'pending_payouts_amount' => $pendingPayoutsAmount,
            'approved_payouts_amount' => $approvedPayoutsAmount,
            'rejected_payouts_count' => AffiliatePayout::where('status', AffiliatePayout::STATUS_REJECTED)->count(),
        ];
    }

    public function requestPayout(Affiliate $affiliate, int $amount): AffiliatePayout
    {
        $settings = $this->settings();

        return DB::transaction(function () use ($affiliate, $amount, $settings): AffiliatePayout {
            /** @var Affiliate $locked */
            $locked = Affiliate::whereKey($affiliate->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isActive()) {
                throw new RuntimeException('Akun affiliate Anda sedang tidak aktif sehingga tidak dapat mengajukan penarikan.');
            }

            if ($locked->isPayoutHeld()) {
                throw new RuntimeException(
                    'Penarikan komisi sedang ditahan sementara untuk tinjauan admin'
                    .($locked->payout_hold_reason ? " ({$locked->payout_hold_reason})" : '.')
                );
            }

            if (! $locked->hasPayoutAccount()) {
                throw new RuntimeException('Lengkapi informasi rekening bank atau e-wallet terlebih dahulu.');
            }

            $min = (int) $settings->min_withdrawal_rupiah;
            if ($amount < $min) {
                throw new RuntimeException('Minimum penarikan komisi adalah Rp'.number_format($min, 0, ',', '.').'.');
            }

            $balances = $this->balances($locked);
            if ($amount > $balances['available_balance']) {
                throw new RuntimeException('Saldo komisi tersedia tidak mencukupi untuk nominal penarikan tersebut.');
            }

            $payout = AffiliatePayout::create([
                'reference' => AffiliatePayout::newReference(),
                'affiliate_id' => $locked->getKey(),
                'amount' => $amount,
                'status' => AffiliatePayout::STATUS_PENDING,
                'payout_channel' => (string) $locked->payout_channel,
                'payout_account_number' => (string) $locked->payout_account_number,
                'payout_account_name' => (string) $locked->payout_account_name,
            ]);

            $this->audit(
                affiliateId: $locked->getKey(),
                actorType: 'customer',
                actorId: $locked->customer_id,
                action: 'payout.requested',
                description: "Pengajuan penarikan {$payout->reference} sebesar Rp".number_format($amount, 0, ',', '.').'.',
                meta: ['payout_id' => $payout->getKey(), 'amount' => $amount],
            );

            return $payout;
        });
    }

    public function approvePayout(AffiliatePayout $payout, User $admin, string $paymentReference, ?string $adminNote = null): AffiliatePayout
    {
        $blockedMeta = null;

        $approved = DB::transaction(function () use ($payout, $admin, $paymentReference, $adminNote, &$blockedMeta): ?AffiliatePayout {
            // Lock ordering seragam: affiliates -> affiliate_payouts
            /** @var Affiliate $lockedAffiliate */
            $lockedAffiliate = Affiliate::whereKey($payout->affiliate_id)->lockForUpdate()->firstOrFail();

            /** @var AffiliatePayout $locked */
            $locked = AffiliatePayout::whereKey($payout->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== AffiliatePayout::STATUS_PENDING) {
                throw new RuntimeException('Pengajuan penarikan ini sudah diproses sebelumnya.');
            }

            if ($lockedAffiliate->isPayoutHeld()) {
                $blockedMeta = [
                    'affiliate_id' => (int) $locked->affiliate_id,
                    'payout_id' => $locked->getKey(),
                    'reference' => $locked->reference,
                    'requested_amount' => (int) $locked->amount,
                    'hold_reason' => $lockedAffiliate->payout_hold_reason,
                    'block_type' => 'payout_hold',
                ];

                return null;
            }

            $this->clearMaturedCommissions((int) $locked->affiliate_id);

            // Verifikasi ulang saldo tersedia aktual di bawah kunci: mencegah persetujuan
            // payout pending apabila komisi asal telah di-reversal sebelum admin approve.
            $netPool = $this->netClearedCommissionPool((int) $locked->affiliate_id);
            $approvedPayouts = (int) AffiliatePayout::where('affiliate_id', $locked->affiliate_id)
                ->where('status', AffiliatePayout::STATUS_APPROVED)
                ->sum('amount');
            $otherPendingPayouts = (int) AffiliatePayout::where('affiliate_id', $locked->affiliate_id)
                ->where('status', AffiliatePayout::STATUS_PENDING)
                ->where('id', '!=', $locked->getKey())
                ->sum('amount');

            $backingAvailable = $netPool - $approvedPayouts - $otherPendingPayouts;
            if ((int) $locked->amount > $backingAvailable) {
                $blockedMeta = [
                    'affiliate_id' => (int) $locked->affiliate_id,
                    'payout_id' => $locked->getKey(),
                    'reference' => $locked->reference,
                    'requested_amount' => (int) $locked->amount,
                    'backing_available' => max(0, $backingAvailable),
                    'block_type' => 'insufficient_balance',
                ];

                return null;
            }

            $locked->forceFill([
                'status' => AffiliatePayout::STATUS_APPROVED,
                'payment_reference' => trim($paymentReference),
                'admin_note' => $adminNote ? trim($adminNote) : null,
                'processed_by' => $admin->getKey(),
                'processed_at' => now(),
            ])->save();

            $this->audit(
                affiliateId: $locked->affiliate_id,
                actorType: 'admin',
                actorId: $admin->getKey(),
                action: 'payout.approved',
                description: "Penarikan {$locked->reference} disetujui (Ref: {$locked->payment_reference}).",
                meta: [
                    'payout_id' => $locked->getKey(),
                    'old_status' => AffiliatePayout::STATUS_PENDING,
                    'new_status' => AffiliatePayout::STATUS_APPROVED,
                    'amount' => (int) $locked->amount,
                    'payment_reference' => $locked->payment_reference,
                    'reason' => $locked->admin_note,
                ],
            );

            return $locked;
        });

        if ($approved === null && $blockedMeta !== null) {
            if (($blockedMeta['block_type'] ?? '') === 'payout_hold') {
                $this->audit(
                    affiliateId: $blockedMeta['affiliate_id'],
                    actorType: 'admin',
                    actorId: $admin->getKey(),
                    action: 'payout.approve_blocked_hold',
                    description: "Persetujuan penarikan {$blockedMeta['reference']} ditolak sistem karena akun affiliate sedang dalam penahanan payout (Hold & Review).",
                    meta: $blockedMeta,
                );

                throw new RuntimeException(
                    'Penarikan tidak dapat disetujui selama akun affiliate sedang dalam penahanan payout (Hold & Review). Selesaikan tinjauan kasus terlebih dahulu.'
                );
            }

            $this->audit(
                affiliateId: $blockedMeta['affiliate_id'],
                actorType: 'admin',
                actorId: $admin->getKey(),
                action: 'payout.approve_blocked_insufficient_balance',
                description: "Persetujuan penarikan {$blockedMeta['reference']} ditolak sistem karena saldo tersedia tidak lagi mencukupi (kemungkinan ada reversal komisi).",
                meta: $blockedMeta,
            );

            throw new RuntimeException(
                'Saldo komisi tersedia tidak lagi mencukupi untuk menyetujui penarikan ini (tersedia Rp'
                .number_format($blockedMeta['backing_available'], 0, ',', '.')
                .'). Periksa riwayat reversal dan tolak pengajuan jika diperlukan.'
            );
        }

        return $approved;
    }

    /**
     * Selesaikan peninjauan kasus Hold & Review dan buka kembali pencairan affiliate.
     *
     * TIDAK pernah menghapus catatan defisit maupun ledger reversal: bila masih ada
     * sisa defisit, mekanisme auto-offset dari komisi berikutnya tetap berlaku utuh.
     */
    public function resolvePayoutHold(Affiliate $affiliate, User $admin, string $resolutionNote): Affiliate
    {
        $cleanNote = trim($resolutionNote);
        if ($cleanNote === '') {
            throw new RuntimeException('Catatan hasil tinjauan admin wajib diisi untuk membuka kembali pencairan.');
        }

        return DB::transaction(function () use ($affiliate, $admin, $cleanNote): Affiliate {
            /** @var Affiliate $locked */
            $locked = Affiliate::whereKey($affiliate->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isPayoutHeld()) {
                throw new RuntimeException('Akun affiliate ini tidak sedang dalam status penahanan payout.');
            }

            $balances = $this->balances($locked);
            $previousReason = $locked->payout_hold_reason;

            $locked->forceFill([
                'payout_hold' => false,
                'payout_hold_reason' => null,
                'payout_hold_resolved_at' => now(),
                'payout_hold_resolved_by' => $admin->getKey(),
                'payout_hold_resolution_note' => Str::limit($cleanNote, 500),
            ])->save();

            $this->audit(
                affiliateId: $locked->getKey(),
                actorType: 'admin',
                actorId: $admin->getKey(),
                action: 'affiliate.payout_hold_resolved',
                description: "Penahanan payout {$locked->referral_code} diselesaikan admin dan pencairan dibuka kembali ({$cleanNote}).",
                meta: [
                    'previous_hold_reason' => $previousReason,
                    'resolution_note' => $cleanNote,
                    'deficit_recorded_total' => $balances['deficit_recorded_total'],
                    'deficit_offset_total' => $balances['deficit_offset_total'],
                    'deficit_remaining' => $balances['deficit_remaining'],
                    'available_balance' => $balances['available_balance'],
                ],
            );

            return $locked->fresh();
        });
    }

    public function rejectPayout(AffiliatePayout $payout, User $admin, string $reason): AffiliatePayout
    {
        return DB::transaction(function () use ($payout, $admin, $reason): AffiliatePayout {
            Affiliate::whereKey($payout->affiliate_id)->lockForUpdate()->firstOrFail();

            /** @var AffiliatePayout $locked */
            $locked = AffiliatePayout::whereKey($payout->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== AffiliatePayout::STATUS_PENDING) {
                throw new RuntimeException('Pengajuan penarikan ini sudah diproses sebelumnya.');
            }

            $locked->forceFill([
                'status' => AffiliatePayout::STATUS_REJECTED,
                'admin_note' => trim($reason),
                'processed_by' => $admin->getKey(),
                'processed_at' => now(),
            ])->save();

            $this->audit(
                affiliateId: $locked->affiliate_id,
                actorType: 'admin',
                actorId: $admin->getKey(),
                action: 'payout.rejected',
                description: "Penarikan {$locked->reference} ditolak: {$locked->admin_note}",
                meta: [
                    'payout_id' => $locked->getKey(),
                    'old_status' => AffiliatePayout::STATUS_PENDING,
                    'new_status' => AffiliatePayout::STATUS_REJECTED,
                    'amount' => (int) $locked->amount,
                    'reason' => $locked->admin_note,
                ],
            );

            return $locked;
        });
    }

    public function setAffiliateStatus(Affiliate $affiliate, string $status, User $admin, ?string $reason = null): Affiliate
    {
        if (! in_array($status, [Affiliate::STATUS_ACTIVE, Affiliate::STATUS_SUSPENDED, Affiliate::STATUS_DISABLED], true)) {
            throw new RuntimeException('Status affiliate tidak valid.');
        }

        return DB::transaction(function () use ($affiliate, $status, $admin, $reason): Affiliate {
            /** @var Affiliate $locked */
            $locked = Affiliate::whereKey($affiliate->getKey())->lockForUpdate()->firstOrFail();
            $old = $locked->status;

            $locked->forceFill([
                'status' => $status,
                'disabled_reason' => $status === Affiliate::STATUS_ACTIVE ? null : ($reason ? trim($reason) : null),
                'disabled_at' => $status === Affiliate::STATUS_ACTIVE ? null : now(),
                'disabled_by' => $status === Affiliate::STATUS_ACTIVE ? null : $admin->getKey(),
            ])->save();

            $cleanReason = $reason ? trim($reason) : null;
            $desc = "Status affiliate {$locked->referral_code} diubah dari {$old} menjadi {$status}"
                .($cleanReason ? " (Alasan: {$cleanReason})." : '.');

            $this->audit(
                affiliateId: $locked->getKey(),
                actorType: 'admin',
                actorId: $admin->getKey(),
                action: 'affiliate.status_changed',
                description: $desc,
                meta: [
                    'old' => $old,
                    'new' => $status,
                    'old_status' => $old,
                    'new_status' => $status,
                    'reason' => $cleanReason,
                ],
            );

            return $locked->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSettings(array $data, User $admin): AffiliateSetting
    {
        $settings = $this->settings();
        $before = $settings->only(['is_enabled', 'commission_percent', 'min_margin_rupiah', 'clearance_hours', 'min_withdrawal_rupiah', 'attribution_days']);

        $settings->forceFill([
            'is_enabled' => (bool) ($data['is_enabled'] ?? $settings->is_enabled),
            'commission_percent' => (float) $data['commission_percent'],
            'min_margin_rupiah' => (int) $data['min_margin_rupiah'],
            'clearance_hours' => (int) $data['clearance_hours'],
            'min_withdrawal_rupiah' => (int) $data['min_withdrawal_rupiah'],
            'attribution_days' => (int) $data['attribution_days'],
            'updated_by' => $admin->getKey(),
        ])->save();

        $this->audit(
            affiliateId: null,
            actorType: 'admin',
            actorId: $admin->getKey(),
            action: 'settings.updated',
            description: 'Pengaturan Program Affiliate diperbarui oleh admin.',
            meta: ['before' => $before, 'after' => $settings->only(array_keys($before))],
        );

        return $settings->fresh();
    }

    public function isSelfReferral(Affiliate $affiliate, Customer $customer): bool
    {
        if ((int) $affiliate->customer_id === (int) $customer->getKey()) {
            return true;
        }

        $owner = $affiliate->customer;
        if ($owner === null) {
            return false;
        }

        if (filled($owner->email) && filled($customer->email)
            && strtolower($owner->email) === strtolower($customer->email)) {
            return true;
        }

        $ownerPhone = Customer::normalizePhone($owner->phone);
        $customerPhone = Customer::normalizePhone($customer->phone);
        if ($ownerPhone !== null && $customerPhone !== null && $ownerPhone === $customerPhone) {
            return true;
        }

        return false;
    }

    private function generateUniqueCode(): string
    {
        for ($i = 0; $i < 10; $i++) {
            $code = 'ALG'.Str::upper(Str::random(6));
            if (! Affiliate::where('referral_code', $code)->exists()) {
                return $code;
            }
        }

        return 'ALG'.Str::upper(Str::random(10));
    }

    /**
     * Total bersih komisi yang sudah melewati clearance (kredit available/reversed + reversal terkait).
     */
    private function netClearedCommissionPool(int $affiliateId): int
    {
        $clearedCredits = (int) AffiliateCommission::where('affiliate_id', $affiliateId)
            ->where('entry_type', AffiliateCommission::ENTRY_CREDIT)
            ->whereIn('status', [AffiliateCommission::STATUS_AVAILABLE, AffiliateCommission::STATUS_REVERSED])
            ->sum('amount');

        $availableReversals = (int) AffiliateCommission::query()
            ->from('affiliate_commissions as rev')
            ->join('affiliate_commissions as cr', function ($join): void {
                $join->on('cr.vip_transaction_id', '=', 'rev.vip_transaction_id')
                    ->where('cr.entry_type', '=', AffiliateCommission::ENTRY_CREDIT);
            })
            ->where('rev.affiliate_id', $affiliateId)
            ->where('rev.entry_type', AffiliateCommission::ENTRY_REVERSAL)
            ->where('cr.status', AffiliateCommission::STATUS_REVERSED)
            ->sum('rev.amount');

        return $clearedCredits + $availableReversals;
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    private function audit(
        ?int $affiliateId,
        string $actorType,
        ?int $actorId,
        string $action,
        string $description,
        ?array $meta = null,
    ): void {
        AffiliateAuditLog::create([
            'affiliate_id' => $affiliateId,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'action' => $action,
            'description' => Str::limit($description, 250),
            'meta' => $meta,
            'created_at' => now(),
        ]);
    }
}
