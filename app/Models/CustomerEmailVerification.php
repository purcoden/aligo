<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu pengiriman kode OTP verifikasi email. Kode TIDAK disimpan; hanya hash HMAC.
 * Baris dipertahankan sebagai riwayat kirim (cooldown, batas laju, kunci akun,
 * dan pemantauan keterkiriman) sampai dibersihkan `customers:purge-unverified`.
 */
class CustomerEmailVerification extends Model
{
    public const PURPOSE_REGISTER     = 'register';
    public const PURPOSE_EMAIL_CHANGE = 'email_change';

    public const DELIVERY_SENT   = 'sent';
    public const DELIVERY_FAILED = 'failed';

    protected $table = 'customer_email_verifications';

    /**
     * Seluruh kolom sensitif (kepemilikan akun, hash OTP, status verifikasi/kirim,
     * masa berlaku) sengaja ditutup dari mass assignment. Penulisan resmi hanya
     * dilakukan secara eksplisit lewat forceCreate()/forceFill() di EmailOtpService.
     *
     * @var array<int, string>
     */
    protected $fillable = [];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return [
            'attempts'       => 'integer',
            'sent_at'        => 'datetime',
            'expires_at'     => 'datetime',
            'consumed_at'    => 'datetime',
            'invalidated_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** Kode yang masih bisa dipakai: terkirim, belum dipakai, belum dibatalkan, belum kedaluwarsa. */
    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->where('delivery_status', self::DELIVERY_SENT)
            ->whereNull('consumed_at')
            ->whereNull('invalidated_at')
            ->where('expires_at', '>', now());
    }
}
