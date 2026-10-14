<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class VipTransaction extends Model
{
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

    /** Pelanggan sudah unggah bukti transfer manual, menunggu admin
     *  approve/reject — beda dari PAY_MANUAL (order input admin, tidak
     *  lewat gateway sama sekali, tidak pernah butuh verifikasi). */
    public const PAY_AWAITING_VERIFICATION = 'awaiting_verification';

    public const GATEWAY_TRIPAY = 'tripay';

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
        'kind',
        'vip_service_id',
        'flash_sale_item_id',
        'service_code',
        'service_name',
        'target',
        'zone',
        'additional_data',
        'quantity',
        'cost_price',
        'sell_price',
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
    ];

    protected $casts = [
        'meta'           => 'array',
        'quantity'       => 'integer',
        'cost_price'     => 'integer',
        'sell_price'     => 'integer',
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
    ];

    /**
     * Pesanan yang MENAHAN kuota Flash Sale. Tiga himpunan, digabung:
     *
     *  1. Sudah lunas (payment_status = paid) — SELALU menahan, apa pun status
     *     pesanannya. Pesanan lunas yang sempat berstatus `canceled` (callback
     *     PAID tiba setelah EXPIRED/FAILED, sebelum fulfill membukanya lagi)
     *     tetap utang ke pelanggan.
     *  2. Pesanan hidup: bukan batal dan pembayarannya belum gagal/kedaluwarsa/refund
     *     (himpunan "mati" yang sama dengan CheckoutController::replayFor()).
     *  3. Pembayaran MANUAL yang kedaluwarsa tetapi masih dalam masa tenggang
     *     bukti terlambat (config payment.manual_late_proof_grace_minutes,
     *     default 120 menit setelah payment_expired_at; lihat
     *     getIsLateProofWindowOpenAttribute()). Bukti terlambat bisa
     *     menghidupkannya lagi, jadi kuotanya baru dilepas setelah masa
     *     tenggang benar-benar lewat. Hanya yang belum diteruskan ke provider
     *     (trx_id kosong); yang ditolak admin berstatus failed dan tidak ikut.
     *  4. Pesanan TRIPAY yang EXPIRED/FAILED tetapi masih dalam masa tahan
     *     payment.flash_late_paid_grace_minutes: notifikasi lunas yang terlambat
     *     tetap diterima PaymentService::apply() (uang sudah masuk), jadi unitnya
     *     belum dilepas ke pembeli lain.
     *
     * Hanya hitungan kuota — tidak mengubah status/harga pesanan manapun.
     */
    public function scopeHoldingFlashQuota($query)
    {
        $graceStart = now()->subMinutes(max(0, (int) config('payment.manual_late_proof_grace_minutes', 120)));
        $lateStart  = now()->subMinutes(max(0, (int) config('payment.flash_late_paid_grace_minutes', 120)));

        return $query->where(function ($any) use ($graceStart, $lateStart) {
            $any->where('payment_status', self::PAY_PAID)
                ->orWhere(fn($live) => $live
                    ->where('status', '!=', self::STATUS_CANCELED)
                    ->where(fn($pay) => $pay
                        ->whereNull('payment_status')
                        ->orWhereNotIn('payment_status', [self::PAY_FAILED, self::PAY_EXPIRED, self::PAY_REFUND])))
                ->orWhere(fn($grace) => $grace
                    ->whereIn('payment_group', self::MANUAL_GROUPS)
                    ->where('payment_status', self::PAY_EXPIRED)
                    ->whereNull('trx_id')
                    ->whereNotNull('payment_expired_at')
                    ->where('payment_expired_at', '>', $graceStart))
                ->orWhere(fn($late) => $late
                    ->where('payment_gateway', self::GATEWAY_TRIPAY)
                    ->whereNull('trx_id')
                    ->where(fn($t) => $t
                        ->where(fn($e) => $e
                            ->where('payment_status', self::PAY_EXPIRED)
                            ->where(fn($w) => $w
                                ->where('payment_expired_at', '>', $lateStart)
                                // Tanpa batas waktu tercatat: waktu status berubah yang dipakai.
                                ->orWhere(fn($n) => $n->whereNull('payment_expired_at')->where('updated_at', '>', $lateStart))))
                        ->orWhere(fn($f) => $f
                            ->where('payment_status', self::PAY_FAILED)
                            ->where('updated_at', '>', $lateStart))));
        });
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

    public function getIsFinalAttribute(): bool
    {
        return in_array($this->status, self::FINAL_STATUSES, true);
    }

    public function getProfitAttribute(): int
    {
        return $this->sell_price - $this->cost_price;
    }

    /**
     * URL bukti transfer — SELALU presigned (kedaluwarsa), TIDAK PERNAH URL
     * publik statis. Bucket 'r2_private' sengaja tidak punya config 'url'
     * (lihat config/filesystems.php), jadi satu-satunya cara membaca berkas
     * ini adalah temporaryUrl() per pemanggilan — dihitung ulang tiap kali
     * accessor ini diakses, tidak pernah disimpan ke DB/cache.
     *
     * Fail-closed: jika berkas tidak (lagi) ada di disk private, TIDAK ada
     * fallback ke disk public. Jalankan `storage:migrate-r2` untuk
     * memindahkan berkas legacy sebelum baris ini bisa menampilkan buktinya.
     */
    public function getPaymentProofUrlAttribute(): ?string
    {
        if (!$this->payment_proof_path) {
            return null;
        }

        if (Storage::disk('r2_private')->exists($this->payment_proof_path)) {
            return Storage::disk('r2_private')->temporaryUrl(
                $this->payment_proof_path,
                now()->addMinutes(15)
            );
        }

        return null;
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
            ->when($filters['status'] ?? null, fn(Builder $q, string $s) => $q->where('status', $s))
            ->when($filters['payment_status'] ?? null, fn(Builder $q, string $s) => $q->where('payment_status', $s))
            ->when($filters['channel'] ?? null, fn(Builder $q, string $c) => $q->where('channel', $c))
            ->when($filters['customer_id'] ?? null, fn(Builder $q, $id) => $q->where('customer_id', $id))
            ->when($filters['from'] ?? null, fn(Builder $q, string $d) => $q->whereDate('created_at', '>=', $d))
            ->when($filters['to'] ?? null, fn(Builder $q, string $d) => $q->whereDate('created_at', '<=', $d));
    }
}
