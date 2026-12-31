<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class VipTransaction extends Model
{
    use SoftDeletes;

    protected $table = 'vip_transactions';

    /** Menunggu pembayaran; provider belum disentuh sama sekali. */
    public const STATUS_UNPAID = 'unpaid';

    /** Pembayaran batal atau kedaluwarsa sebelum diteruskan ke provider. */
    public const STATUS_CANCELED = 'canceled';

    /** Status lokal sebelum provider membalas. */
    public const STATUS_PENDING = 'pending';

    /** Status milik provider. */
    public const STATUS_WAITING    = 'waiting';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_SUCCESS    = 'success';
    public const STATUS_ERROR      = 'error';

    /** Status yang masih mungkin berubah, jadi layak dipoll. */
    public const OPEN_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_WAITING,
        self::STATUS_PROCESSING,
    ];

    public const FINAL_STATUSES = [
        self::STATUS_SUCCESS,
        self::STATUS_ERROR,
        self::STATUS_CANCELED,
    ];

    /** Status pembayaran. `manual` = input admin, tidak lewat gateway. */
    public const PAY_UNPAID  = 'unpaid';
    public const PAY_PAID    = 'paid';
    public const PAY_FAILED  = 'failed';
    public const PAY_EXPIRED = 'expired';
    public const PAY_REFUND  = 'refund';
    public const PAY_MANUAL  = 'manual';

    /** Status refund terpisah agar tidak menimpa `payment_status` maupun `status` fulfillment. */
    public const REFUND_NONE       = 'none';
    public const REFUND_PENDING    = 'pending';
    public const REFUND_PROCESSING = 'processing';
    public const REFUND_REFUNDED   = 'refunded';
    public const REFUND_FAILED     = 'failed';

    public const REFUND_MODE_MANUAL    = 'manual';
    public const REFUND_MODE_AUTOMATIC = 'automatic';

    /** Status recovery khusus untuk transaksi yang tertahan karena saldo supplier (Digiflazz) kurang. */
    public const RECOVERY_WAITING_BALANCE = 'waiting_supplier_balance';
    public const RECOVERY_RECOVERING      = 'recovering';
    public const RECOVERY_RECOVERED       = 'recovered';
    public const RECOVERY_NEEDS_REVIEW    = 'needs_admin_review';

    /** @var array<string, string> */
    public const RECOVERY_STATUSES = [
        self::RECOVERY_WAITING_BALANCE => 'Menunggu Saldo',
        self::RECOVERY_RECOVERING      => 'Sedang Diproses',
        self::RECOVERY_RECOVERED       => 'Berhasil Dipulihkan',
        self::RECOVERY_NEEDS_REVIEW    => 'Membutuhkan Pemeriksaan',
    ];

    private static ?bool $cachedHasRecoveryColumns = null;

    /**
     * Tepat 8 status tampilan & filter final di seluruh sistem ALIGO.
     * Status fulfillment asli (`error`) tetap disimpan di kolom `status` sebagai histori internal;
     * tampilan utama `Refund` hanya aktif bila refund benar-benar sudah berhasil (`isRefunded()`).
     *
     * @var array<string, string>
     */
    public const DISPLAY_STATUSES = [
        self::STATUS_UNPAID             => 'Menunggu Pembayaran',
        self::PAY_AWAITING_VERIFICATION => 'Menunggu Konfirmasi',
        self::STATUS_WAITING            => 'Antri',
        self::STATUS_PROCESSING         => 'Diproses',
        self::STATUS_SUCCESS            => 'Berhasil',
        self::STATUS_ERROR              => 'Gagal',
        self::STATUS_CANCELED           => 'Batal',
        self::PAY_REFUND                => 'Refund',
    ];

    private static ?bool $cachedHasRefundColumns = null;

    /** Pelanggan sudah unggah bukti transfer manual, menunggu admin
     *  approve/reject — beda dari PAY_MANUAL (order input admin, tidak
     *  lewat gateway sama sekali, tidak pernah butuh verifikasi). */
    public const PAY_AWAITING_VERIFICATION = 'awaiting_verification';

    public const GATEWAY_TRIPAY = 'tripay';
    public const GATEWAY_DUITKU = 'duitku';

    public const CHANNEL_WEB   = 'web';
    public const CHANNEL_ADMIN = 'admin';

    /**
     * Penanda pengiriman ke provider, disimpan di meta['provider_dispatch'].
     * Hanya state di ALLOWED_TO_SEND yang boleh mengirim order (lagi); sisanya
     * berarti order MUNGKIN sudah ada di provider dan tidak boleh dikirim ulang
     * sebelum operator memutuskan.
     */
    public const DISPATCH_SENDING      = 'sending';       // request sedang/terputus di tengah jalan
    public const DISPATCH_AMBIGUOUS    = 'ambiguous';     // timeout/HTTP error/balasan tak terbaca
    public const DISPATCH_ACCEPTED     = 'accepted';      // provider menerima (trx_id tercatat)
    public const DISPATCH_REJECTED     = 'rejected';      // provider menolak eksplisit, pasti tanpa order
    public const DISPATCH_BALANCE      = 'balance';       // saldo reseller kurang, pasti tanpa order
    public const DISPATCH_NOT_RECEIVED = 'not_received';  // operator memastikan provider tidak menerima
    public const DISPATCH_PRICE_HOLD   = 'price_hold';    // ditahan: kenaikan harga seller membuat profit < Rp50, menunggu keputusan admin

    public const DISPATCH_ALLOWED_TO_SEND = [
        self::DISPATCH_REJECTED,
        self::DISPATCH_BALANCE,
        self::DISPATCH_NOT_RECEIVED,
    ];

    /** Grup kanal pembayaran — lihat config/payment_channels.php. */
    public const GROUP_VIRTUAL_ACCOUNT = 'virtual_account';
    public const GROUP_CSTORE          = 'cstore';
    public const GROUP_QRIS            = 'qris';
    public const GROUP_EWALLET         = 'ewallet';
    public const GROUP_MANUAL_TRANSFER = 'manual_transfer';

    /** QRIS statis milik merchant sendiri — tidak lewat gateway, dibuktikan
     *  pelanggan dengan unggah bukti bayar seperti transfer manual. */
    public const GROUP_QRIS_MANUAL = 'qris_manual';

    /** Grup yang pelunasannya diverifikasi admin dari bukti unggahan
     *  pelanggan, bukan dari notifikasi gateway. Dipakai di mana pun
     *  perlakuannya harus sama untuk keduanya (halaman pembayaran, form
     *  konfirmasi, penutupan otomatis pesanan kedaluwarsa). */
    public const MANUAL_GROUPS = [
        self::GROUP_MANUAL_TRANSFER,
        self::GROUP_QRIS_MANUAL,
    ];

    protected $fillable = [
        'reference',
        'trx_id',
        'provider',
        'provider_ref_id',
        'provider_rc',
        'provider_sn',
        'provider_message',
        'buyer_last_saldo',
        'kind',
        'vip_service_id',
        'service_code',
        'service_name',
        'target',
        'zone',
        'additional_data',
        'quantity',
        'cost_price',
        'sell_price',
        'margin_snapshot',
        'affiliate_id',
        'referral_code_snapshot',
        'status',
        'note',
        'meta',
        'checkout_key',
        'last_status_at',
        'created_by',
        'customer_id',
        'identity_flag',
        'matched_customer_id',
        'customer_name',
        'customer_email',
        'customer_phone',
        'channel',
        'payment_status',
        'payment_gateway',
        'payment_reference',
        'payment_attempt',
        'payment_method',
        'payment_amount',
        'payment_unique_code',
        'payment_unique_scope',
        'payment_group',
        'payment_channel_code',
        'payment_fee',
        'manual_transfer_account_id',
        'payment_proof_path',
        'payment_proof_uploaded_at',
        'transfer_sender_name',
        'transfer_sender_bank',
        'transfer_amount',
        'transferred_at',
        'transfer_note',
        'payment_verified_by',
        'payment_verified_at',
        'payment_reject_reason',
        'paid_at',
        'payment_expired_at',
        'refund_status',
        'refund_mode',
        'refund_amount',
        'refunded_at',
        'refund_method',
        'refund_reference',
        'refunded_by',
        'refund_actor_name',
        'refund_reason',
        'recovery_status',
        'recovery_attempts',
        'recovery_failed_at',
        'recovery_last_attempt_at',
        'recovery_last_error',
        'recovered_at',
    ];

    protected $casts = [
        'meta'           => 'array',
        'quantity'       => 'integer',
        'cost_price'     => 'integer',
        'sell_price'     => 'integer',
        'margin_snapshot' => 'integer',
        'last_status_at'     => 'datetime',
        'payment_amount'     => 'integer',
        'payment_unique_code'  => 'integer',
        'payment_unique_scope' => 'integer',
        'payment_fee'        => 'integer',
        'payment_attempt'    => 'integer',
        'paid_at'            => 'datetime',
        'payment_expired_at' => 'datetime',
        'payment_proof_uploaded_at' => 'datetime',
        'payment_verified_at'       => 'datetime',
        'transfer_amount'           => 'integer',
        'transferred_at'            => 'date',
        'buyer_last_saldo'          => 'integer',
        'refund_amount'             => 'integer',
        'refunded_at'               => 'datetime',
        'recovery_attempts'         => 'integer',
        'recovery_failed_at'        => 'datetime',
        'recovery_last_attempt_at'  => 'datetime',
        'recovered_at'              => 'datetime',
    ];

    public static function hasRecoveryColumns(): bool
    {
        if (self::$cachedHasRecoveryColumns !== null) {
            return self::$cachedHasRecoveryColumns;
        }

        try {
            return self::$cachedHasRecoveryColumns = \Illuminate\Support\Facades\Schema::hasColumn('vip_transactions', 'recovery_status');
        } catch (\Throwable) {
            return false;
        }
    }

    public static function resetRecoveryColumnCache(): void
    {
        self::$cachedHasRecoveryColumns = null;
    }

    public function recoveryLogs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(DigiflazzRecoveryLog::class, 'vip_transaction_id')->latest('id');
    }

    public function isWaitingSupplierBalance(): bool
    {
        return $this->recovery_status === self::RECOVERY_WAITING_BALANCE
            || $this->dispatch_state === self::DISPATCH_BALANCE;
    }

    public static function hasRefundAuditColumns(): bool
    {
        if (app()->runningUnitTests()) {
            return \Illuminate\Support\Facades\Schema::hasColumn('vip_transactions', 'refund_status');
        }

        return self::$cachedHasRefundColumns ??= \Illuminate\Support\Facades\Schema::hasColumn('vip_transactions', 'refund_status');
    }

    public function isRefunded(): bool
    {
        return strtolower(trim((string) ($this->refund_status ?? ''))) === self::REFUND_REFUNDED
            || strtolower(trim((string) $this->payment_status)) === self::PAY_REFUND;
    }

    /**
     * Ringkasan audit trail refund untuk admin & pelaporan (null bila belum refund).
     *
     * @return array<string, mixed>|null
     */
    public function refundAuditSummary(): ?array
    {
        if (! $this->isRefunded()) {
            return null;
        }

        return [
            'status'      => self::REFUND_REFUNDED,
            'mode'        => $this->refund_mode ?: (string) data_get($this->meta, 'refund.mode', 'legacy'),
            'amount'      => $this->refund_amount ?? (int) data_get($this->meta, 'refund.amount', $this->payment_amount ?: $this->sell_price),
            'refunded_at' => optional($this->refunded_at)->format('d/m/Y H:i:s') ?: (string) data_get($this->meta, 'refund.refunded_at', ''),
            'method'      => $this->refund_method ?: (string) data_get($this->meta, 'refund.method', '-'),
            'reference'   => $this->refund_reference ?: (string) data_get($this->meta, 'refund.reference', '-'),
            'actor'       => $this->refund_actor_name ?: (string) data_get($this->meta, 'refund.actor_name', '-'),
            'reason'      => $this->refund_reason ?: (string) data_get($this->meta, 'refund.reason', '-'),
        ];
    }

    public static function newReference(): string
    {
        // Nomor referensi juga berfungsi sebagai kunci akses halaman pembayaran
        // publik, jadi bagian acaknya dibuat panjang (10 karakter, ~50 bit)
        // — timestamp-nya sendiri bisa ditebak. Kolom `reference` varchar(32).
        return 'ALG' . now()->format('ymdHis') . Str::upper(Str::random(10));
    }

    /** "budi.santoso@gmail.com" -> "bu***@gmail.com" — untuk halaman publik. */
    public function getMaskedEmailAttribute(): ?string
    {
        $email = (string) $this->customer_email;

        if ($email === '' || !str_contains($email, '@')) {
            return null;
        }

        [$local, $domain] = explode('@', $email, 2);

        return mb_substr($local, 0, 2) . str_repeat('*', 3) . '@' . $domain;
    }

    /** Normalisasi status provider; nilai tak dikenal tidak boleh menimpa data. */
    public static function normalizeStatus(?string $status): ?string
    {
        $status = strtolower(trim((string) $status));

        return in_array($status, [
            self::STATUS_WAITING,
            self::STATUS_PROCESSING,
            self::STATUS_SUCCESS,
            self::STATUS_ERROR,
        ], true) ? $status : null;
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(VipService::class, 'vip_service_id');
    }

    /** Hasil pesanan untuk pelanggan (App\Services\Fulfillment); BUKAN note mentah provider. */
    public function fulfillmentResult(): HasOne
    {
        return $this->hasOne(CustomerFulfillmentResult::class, 'vip_transaction_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(Affiliate::class, 'affiliate_id');
    }

    public function manualTransferAccount(): BelongsTo
    {
        return $this->belongsTo(ManualTransferAccount::class, 'manual_transfer_account_id');
    }

    public function paymentVerifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payment_verified_by');
    }

    public function getIsAwaitingVerificationAttribute(): bool
    {
        return $this->payment_status === self::PAY_AWAITING_VERIFICATION;
    }

    /** Batas akhir masa tenggang unggah bukti untuk pembayaran manual yang
     *  sudah kedaluwarsa (payment_expired_at + config payment.
     *  manual_late_proof_grace_minutes). Null bila tidak ada batas waktu. */
    public function getLateProofDeadlineAttribute(): ?\Illuminate\Support\Carbon
    {
        if ($this->payment_expired_at === null) {
            return null;
        }

        return $this->payment_expired_at->copy()
            ->addMinutes(max(0, (int) config('payment.manual_late_proof_grace_minutes', 120)));
    }

    /** Pembayaran manual yang sudah kedaluwarsa tetapi masih dalam masa tenggang
     *  unggah bukti. Hanya yang belum pernah diteruskan ke provider dan belum
     *  ditolak admin (payment_status failed tidak pernah masuk sini). */
    public function getIsLateProofWindowOpenAttribute(): bool
    {
        // Yang sudah dibuka kembali lewat bukti terlambat (menunggu verifikasi,
        // bertanda late_payment) boleh memperbaiki kirimannya selama masa tenggang;
        // menunggu verifikasi yang masuk tepat waktu tidak ikut jendela ini.
        $statuses = $this->is_late_payment
            ? [self::PAY_UNPAID, self::PAY_EXPIRED, self::PAY_AWAITING_VERIFICATION]
            : [self::PAY_UNPAID, self::PAY_EXPIRED];

        if (!in_array($this->payment_group, self::MANUAL_GROUPS, true)
            || $this->trx_id !== null
            || !in_array($this->payment_status, $statuses, true)
            || $this->payment_expired_at === null
            || !$this->payment_expired_at->isPast()) {
            return false;
        }

        return now()->lte($this->late_proof_deadline);
    }

    /** Bukti pembayaran ini diterima SETELAH batas waktu (lihat meta.late_payment). */
    public function getIsLatePaymentAttribute(): bool
    {
        return filled(data_get($this->meta, 'late_payment.submitted_at'));
    }

    /** Selisih antara nominal yang diklaim pelanggan dan tagihan resmi.
     *  Null bila pelanggan belum mengonfirmasi nominalnya. */
    public function getTransferDifferenceAttribute(): ?int
    {
        return $this->transfer_amount === null
            ? null
            : (int) $this->transfer_amount - (int) $this->payment_amount;
    }

    /** Sudah dibayar, atau memang tidak perlu bayar (input manual admin). */
    public function getIsSettledAttribute(): bool
    {
        return in_array($this->payment_status, [self::PAY_PAID, self::PAY_MANUAL], true);
    }

    public function getIsAwaitingPaymentAttribute(): bool
    {
        return $this->payment_status === self::PAY_UNPAID;
    }

    /** Nama tampil: kontak pada transaksi, jatuh ke akun pelanggan bila kosong. */
    public function getBuyerNameAttribute(): string
    {
        return $this->customer_name ?: (optional($this->customer)->name ?? 'Tamu');
    }

    /** State pengiriman ke provider (null = belum pernah dicoba). */
    public function getDispatchStateAttribute(): ?string
    {
        $state = data_get($this->meta, 'provider_dispatch.state');

        return is_string($state) && $state !== '' ? $state : null;
    }

    /** Penyebab pesanan butuh penanganan admin (meta.attention), null bila tidak ada. */
    public function getAttentionReasonAttribute(): ?string
    {
        $reason = data_get($this->meta, 'attention.reason');

        return is_string($reason) && $reason !== '' ? $reason : null;
    }

    public function getNeedsAttentionAttribute(): bool
    {
        return $this->attention_reason !== null;
    }

    /**
     * Transaksi ditahan karena kenaikan harga modal seller membuat keuntungan bersih < Rp50
     * dan sedang menunggu keputusan admin (LANJUTKAN / JANGAN LANJUTKAN).
     */
    public function isAwaitingPriceDecision(): bool
    {
        return $this->dispatch_state === self::DISPATCH_PRICE_HOLD
            && data_get($this->meta, 'price_decision.state') === 'pending'
            && $this->trx_id === null
            && !$this->isRefunded();
    }

    /**
     * Ringkasan data keputusan harga seller untuk dashboard & detail transaksi admin.
     *
     * @return array<string, mixed>|null
     */
    public function priceDecisionSummary(): ?array
    {
        $pd = data_get($this->meta, 'price_decision');
        if (!is_array($pd) || empty($pd['state'])) {
            return null;
        }

        return array_merge($pd, [
            'is_pending' => $this->isAwaitingPriceDecision(),
        ]);
    }

    public function scopeAwaitingPriceDecision(Builder $query): Builder
    {
        return $query->whereNull('trx_id')
            ->whereNotRefunded()
            ->where('meta->provider_dispatch->state', self::DISPATCH_PRICE_HOLD)
            ->where('meta->price_decision->state', 'pending');
    }

    /** Layanan joki: `zone` berisi PASSWORD akun, bukan server. */
    public function getIsJokiAttribute(): bool
    {
        return (bool) data_get($this->service?->meta, 'joki');
    }

    /** Server untuk ditampilkan; null untuk joki agar password tidak bocor. */
    public function getDisplayZoneAttribute(): ?string
    {
        return $this->is_joki ? null : ($this->zone ?: null);
    }

    public function isOwnerReplacement(): bool
    {
        return data_get($this->meta, 'owner_replacement.replaces_order_id') !== null;
    }

    public function hasCompletedReplacement(): bool
    {
        return strtolower(trim((string) data_get($this->meta, 'replacement_order.status'))) === self::STATUS_SUCCESS
            && filled(data_get($this->meta, 'replacement_order.provider_sn'));
    }

    public function isEffectivelySuccess(): bool
    {
        if ($this->isRefunded()) {
            return false;
        }

        if ($this->status === self::STATUS_SUCCESS) {
            return true;
        }

        return $this->status === self::STATUS_ERROR
            && $this->payment_status === self::PAY_PAID
            && $this->hasCompletedReplacement();
    }

    public function replacesOriginalTransaction(): ?self
    {
        if (! $this->isOwnerReplacement()) {
            return null;
        }

        $originalId = data_get($this->meta, 'owner_replacement.replaces_order_id');
        if (is_numeric($originalId) && (int) $originalId > 0) {
            $found = static::find((int) $originalId);
            if ($found !== null && (int) $found->getKey() !== (int) $this->getKey()) {
                return $found;
            }
        }

        $originalRef = trim((string) data_get($this->meta, 'owner_replacement.replaces_order_reference', ''));
        if ($originalRef !== '') {
            $found = static::where('reference', $originalRef)->first();
            if ($found !== null && (int) $found->getKey() !== (int) $this->getKey()) {
                return $found;
            }
        }

        return null;
    }

    public function completedReplacementTransaction(): ?self
    {
        if (! $this->hasCompletedReplacement()) {
            return null;
        }

        $repId = data_get($this->meta, 'replacement_order.id');
        if (is_numeric($repId) && (int) $repId > 0) {
            $found = static::find((int) $repId);
            if ($found !== null && (int) $found->getKey() !== (int) $this->getKey()) {
                return $found;
            }
        }

        $repRef = trim((string) data_get($this->meta, 'replacement_order.reference', ''));
        if ($repRef !== '') {
            $found = static::where('reference', $repRef)->first();
            if ($found !== null && (int) $found->getKey() !== (int) $this->getKey()) {
                return $found;
            }
        }

        return null;
    }

    public function effectiveFinishedAt(): ?\Carbon\CarbonInterface
    {
        if ($this->hasCompletedReplacement()) {
            $completedAt = data_get($this->meta, 'replacement_order.completed_at');
            if (is_string($completedAt) && trim($completedAt) !== '') {
                try {
                    return \Illuminate\Support\Carbon::parse($completedAt);
                } catch (\Throwable) {
                    // Fallback ke last_status_at
                }
            }
        }

        return $this->last_status_at;
    }

    public function effectiveProviderSn(): ?string
    {
        if (filled($this->provider_sn)) {
            return (string) $this->provider_sn;
        }

        return $this->hasCompletedReplacement()
            ? (string) data_get($this->meta, 'replacement_order.provider_sn')
            : null;
    }

    public function scopeExcludeOwnerReplacements(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->whereNull('meta')
                ->orWhereNull('meta->owner_replacement->replaces_order_id');
        });
    }

    public function scopeWhereCompletedReplacement(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ERROR)
            ->where('meta->replacement_order->status', self::STATUS_SUCCESS)
            ->whereNotNull('meta->replacement_order->provider_sn')
            ->where('meta->replacement_order->provider_sn', '!=', '');
    }

    public function scopeWhereNotCompletedReplacement(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->whereNull('meta')
                ->orWhereNull('meta->replacement_order->status')
                ->orWhere('meta->replacement_order->status', '!=', self::STATUS_SUCCESS)
                ->orWhereNull('meta->replacement_order->provider_sn')
                ->orWhere('meta->replacement_order->provider_sn', '');
        });
    }

    public function scopeWhereEffectivelySuccess(Builder $query): Builder
    {
        return $query->whereNotRefunded()->where(function (Builder $q): void {
            $q->where('status', self::STATUS_SUCCESS)
                ->orWhere(fn (Builder $r) => $r->whereCompletedReplacement());
        });
    }

    public function getIsFinalAttribute(): bool
    {
        return in_array($this->status, self::FINAL_STATUSES, true);
    }

    /**
     * Satu dari tepat 8 kode status tampilan final (`unpaid`, `awaiting_verification`,
     * `waiting`, `processing`, `success`, `error`, `canceled`, `refund`).
     * Refund yang masih pending/processing/failed tetap tampil sebagai `error` (Gagal).
     */
    public function getDisplayStatusAttribute(): string
    {
        if ($this->isRefunded()) {
            return self::PAY_REFUND;
        }

        $pay = strtolower(trim((string) $this->payment_status));
        $trx = strtolower(trim((string) $this->status));

        if ($pay === self::PAY_AWAITING_VERIFICATION) {
            return self::PAY_AWAITING_VERIFICATION;
        }

        if ($pay === self::PAY_EXPIRED || $trx === self::STATUS_CANCELED) {
            return self::STATUS_CANCELED;
        }

        if ($pay === self::PAY_UNPAID
            && $trx === self::STATUS_UNPAID
            && $this->payment_expired_at !== null
            && $this->payment_expired_at->isPast()) {
            return self::STATUS_CANCELED;
        }

        if ($pay === self::PAY_FAILED || $trx === self::STATUS_ERROR) {
            if ($trx === self::STATUS_ERROR && $pay === self::PAY_PAID && $this->hasCompletedReplacement()) {
                return self::STATUS_SUCCESS;
            }

            return self::STATUS_ERROR;
        }

        return match ($trx) {
            self::STATUS_UNPAID     => self::STATUS_UNPAID,
            // Pesanan yang sudah lunas/settled tetapi masih pending (mis. tertahan saldo internal
            // atau belum menerima balasan provider) tidak boleh tampil sebagai "Menunggu Konfirmasi"
            // yang khusus untuk bukti transfer manual.
            self::STATUS_PENDING    => $this->is_settled ? self::STATUS_PROCESSING : self::PAY_AWAITING_VERIFICATION,
            self::STATUS_WAITING    => self::STATUS_WAITING,
            self::STATUS_PROCESSING => self::STATUS_PROCESSING,
            self::STATUS_SUCCESS    => self::STATUS_SUCCESS,
            default                 => self::STATUS_ERROR,
        };
    }

    public function scopeWhereRefunded(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->where('payment_status', self::PAY_REFUND);
            if (self::hasRefundAuditColumns()) {
                $q->orWhere('refund_status', self::REFUND_REFUNDED);
            }
        });
    }

    public function scopeWhereNotRefunded(Builder $query): Builder
    {
        $query->where(function (Builder $q): void {
            $q->whereNull('payment_status')
                ->orWhere('payment_status', '!=', self::PAY_REFUND);
        });

        if (self::hasRefundAuditColumns()) {
            $query->where(function (Builder $q): void {
                $q->whereNull('refund_status')
                    ->orWhere('refund_status', '!=', self::REFUND_REFUNDED);
            });
        }

        return $query;
    }

    public function scopeFilterStatus(Builder $query, string $status): Builder
    {
        return match ($status) {
            self::PAY_REFUND => $query->whereRefunded(),
            self::STATUS_ERROR => $query->whereNotRefunded()
                ->whereNotCompletedReplacement()
                ->where(function (Builder $q): void {
                    $q->where('status', self::STATUS_ERROR)
                        ->orWhere('payment_status', self::PAY_FAILED);
                }),
            self::STATUS_SUCCESS => $query->whereEffectivelySuccess(),
            self::STATUS_CANCELED => $query->whereNotRefunded()->where(function (Builder $q): void {
                $q->where('status', self::STATUS_CANCELED)
                    ->orWhere('payment_status', self::PAY_EXPIRED);
            }),
            self::PAY_AWAITING_VERIFICATION, self::STATUS_PENDING => $query->whereNotRefunded()->where(function (Builder $q): void {
                $q->where('payment_status', self::PAY_AWAITING_VERIFICATION)
                    ->orWhere('status', self::STATUS_PENDING);
            }),
            self::STATUS_UNPAID => $query->whereNotRefunded()
                ->where('status', self::STATUS_UNPAID)
                ->where(function (Builder $q): void {
                    $q->whereNull('payment_status')
                        ->orWhere('payment_status', self::PAY_UNPAID);
                }),
            self::STATUS_WAITING => $query->whereNotRefunded()->where('status', self::STATUS_WAITING),
            self::STATUS_PROCESSING => $query->whereNotRefunded()->where('status', self::STATUS_PROCESSING),
            default => $query->where('status', $status),
        };
    }

    public function getProfitAttribute(): int
    {
        return $this->sell_price - $this->cost_price;
    }

    /**
     * URL bukti transfer untuk ADMIN. Bukti ada di disk lokal privat VPS
     * (config payment.proof_disk) yang tidak punya URL publik, jadi URL-nya
     * adalah endpoint admin terotorisasi (route transactions.payment-proof,
     * di belakang login + checkAccess). Disk non-lokal (mis. S3 lama) tetap
     * memakai presigned temporaryUrl. Fail-closed: berkas tidak ada => null;
     * TIDAK ADA fallback ke disk public.
     */
    public function getPaymentProofUrlAttribute(): ?string
    {
        if (!$this->payment_proof_path || !$this->exists) {
            return null;
        }

        $disk = Storage::disk(\App\Services\Payment\PaymentService::proofDisk());

        if (!$disk->exists($this->payment_proof_path)) {
            return null;
        }

        if (config('filesystems.disks.' . \App\Services\Payment\PaymentService::proofDisk() . '.driver') === 'local') {
            return route('transactions.payment-proof', $this);
        }

        return $disk->temporaryUrl($this->payment_proof_path, now()->addMinutes(15));
    }

    /**
     * Menghasilkan & mengunci `provider_ref_id` secara unik dan idempotent
     * (mis. untuk field `ref_id` Digiflazz). Pemanggilan ulang pada transaksi
     * yang sama selalu mengembalikan ref_id yang sama agar retry tidak
     * pernah menciptakan pesanan ganda di sisi provider.
     */
    public function ensureProviderRefId(string $prefix = 'FVR'): string
    {
        if (filled($this->provider_ref_id)) {
            return (string) $this->provider_ref_id;
        }

        $base = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $prefix) ?: 'FVR');
        $candidate = $base . '-' . ($this->reference ?: Str::upper(Str::random(12)));

        if (static::where('provider_ref_id', $candidate)->whereKeyNot($this->getKey())->exists()) {
            $candidate .= '-' . Str::upper(Str::random(6));
        }

        $this->forceFill(['provider_ref_id' => $candidate])->save();

        return $candidate;
    }

    public function providerWebhookLogs()
    {
        return $this->hasMany(ProviderWebhookLog::class, 'vip_transaction_id');
    }

    public function providerBalanceLogs()
    {
        return $this->hasMany(ProviderBalanceLog::class, 'vip_transaction_id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    /** @param array<string, mixed> $filters */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['q'] ?? null, function (Builder $q, string $term) {
                $term = '%' . str_replace(['%', '_'], ['\%', '\_'], $term) . '%';
                $q->where(fn(Builder $w) => $w
                    ->where('reference', 'like', $term)
                    ->orWhere('trx_id', 'like', $term)
                    ->orWhere('target', 'like', $term)
                    ->orWhere('service_code', 'like', $term)
                    ->orWhere('service_name', 'like', $term)
                    ->orWhere('customer_name', 'like', $term)
                    ->orWhere('customer_phone', 'like', $term)
                    ->orWhere('payment_reference', 'like', $term));
            })
            ->when($filters['kind'] ?? null, fn(Builder $q, string $k) => $q->where('kind', $k))
            ->when($filters['status'] ?? null, fn(Builder $q, string $s) => $q->filterStatus($s))
            ->when($filters['payment_status'] ?? null, fn(Builder $q, string $s) => $q->where('payment_status', $s))
            ->when($filters['payment_group'] ?? null, fn(Builder $q, string $g) => $q->where('payment_group', $g))
            ->when($filters['account_type'] ?? null, function (Builder $q, string $type) {
                if ($type === 'registered') {
                    $q->whereNotNull('customer_id')->whereHas('customer');
                } elseif ($type === 'guest') {
                    $q->whereNull('customer_id');
                }
            })
            ->when($filters['channel'] ?? null, fn(Builder $q, string $c) => $q->where('channel', $c))
            ->when($filters['customer_id'] ?? null, fn(Builder $q, $id) => $q->where('customer_id', $id))
            ->when($filters['from'] ?? null, fn(Builder $q, string $d) => $q->where('created_at', '>=', \Illuminate\Support\Carbon::parse($d)->startOfDay()))
            ->when($filters['to'] ?? null, fn(Builder $q, string $d) => $q->where('created_at', '<=', \Illuminate\Support\Carbon::parse($d)->endOfDay()));
    }
}
