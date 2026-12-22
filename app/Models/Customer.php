<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Akun pelanggan storefront. Terpisah dari User (operator panel admin):
 * keduanya punya siklus hidup, hak akses, dan jalur autentikasi berbeda —
 * menggabungkannya berarti satu kebocoran izin bisa menembus panel admin.
 */
class Customer extends Authenticatable
{
    use HasApiTokens, Notifiable, SoftDeletes;

    protected $table = 'customers';

    protected $fillable = [
        'name',
        'username',
        'email',
        'phone',
        'password',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password'      => 'hashed',
            'is_active'     => 'boolean',
            'last_login_at' => 'datetime',
            'email_verified_at' => 'datetime',
        ];
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(VipTransaction::class, 'customer_id');
    }

    public function affiliate(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Affiliate::class, 'customer_id');
    }

    public function referrerAffiliate(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Affiliate::class, 'referred_by_affiliate_id');
    }

    /**
     * Override bawaan Authenticatable: tanpa ini, link reset akan menunjuk
     * ke route('password.reset', $token) yang TIDAK ADA untuk pelanggan
     * (route dengan nama itu, kalau ada, milik panel admin) — link di email
     * akan 404. Diarahkan ke halaman reset storefront, dan memakai
     * notifikasi custom (bukan Illuminate\Auth\Notifications\ResetPassword
     * bawaan) supaya emailnya berbahasa Indonesia dan bermerek ALIGO,
     * konsisten dengan email transaksi lain (lihat app/Mail).
     */
    public function emailVerifications(): HasMany
    {
        return $this->hasMany(CustomerEmailVerification::class, 'customer_id');
    }

    /**
     * Email sudah terbukti dikuasai pemilik akun (OTP, reset sandi, atau ditandai
     * operator/admin). `email_verified_at` sengaja TIDAK ada di $fillable: hanya
     * kode di server yang boleh mengisinya, tidak pernah dari input request.
     */
    public function hasVerifiedEmail(): bool
    {
        return $this->email_verified_at !== null;
    }

    public function markEmailAsVerified(): bool
    {
        if ($this->hasVerifiedEmail()) {
            return false;
        }

        $saved = $this->forceFill(['email_verified_at' => now()])->save();

        // Kepemilikan email baru saja terbukti: riwayat pesanan tamu dengan email yang
        // SAMA PERSIS ikut ditautkan. Nomor saja tidak pernah cukup (lihat GuestHistoryLinker).
        if ($saved) {
            try {
                app(\App\Services\Customers\GuestHistoryLinker::class)->linkVerifiedEmail($this);
            } catch (\Throwable $e) {
                report($e); // gagal menaut tidak boleh menggagalkan verifikasi
            }
        }

        return $saved;
    }

    /** Email selalu disimpan huruf kecil tanpa spasi: "A@x.com" dan "a@x.com" satu identitas. */
    protected function email(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::set(fn ($v) => self::normalizeEmail($v));
    }

    public static function normalizeEmail(?string $email): ?string
    {
        $email = mb_strtolower(trim((string) $email));

        return $email === '' ? null : $email;
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new \App\Notifications\CustomerResetPassword($token));
    }

    /**
     * Normalisasi nomor WhatsApp ke format 62xxxx. Nomor dipakai sebagai
     * identitas login alternatif, jadi "08123", "+628123", dan "628123"
     * harus menghasilkan satu nilai yang sama.
     */
    public static function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        } elseif (!str_starts_with($digits, '62')) {
            $digits = '62' . ltrim($digits, '62');
        }

        return $digits;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** @param array<string, mixed> $filters */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['q'] ?? null, function (Builder $q, string $term) {
                $term = '%' . str_replace(['%', '_'], ['\%', '\_'], $term) . '%';
                $q->where(fn(Builder $w) => $w
                    ->where('name', 'like', $term)
                    ->orWhere('username', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('phone', 'like', $term));
            })
            ->when(
                ($filters['active'] ?? null) !== null && ($filters['active'] ?? '') !== '',
                fn(Builder $q) => $q->where('is_active', (bool) $filters['active'])
            );
    }
}
