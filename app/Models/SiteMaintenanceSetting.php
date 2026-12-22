<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SiteMaintenanceSetting extends Model
{
    public const CACHE_KEY = 'site_maintenance_settings.current.v1';

    public const DEFAULT_CHECKOUT_MESSAGE = 'Checkout sedang dinonaktifkan sementara karena maintenance. Silakan coba beberapa saat lagi.';

    public const DEFAULT_MAINTENANCE_TITLE = 'ALIGO Sedang Dalam Pemeliharaan';

    public const DEFAULT_MAINTENANCE_MESSAGE = 'Kami sedang melakukan pemeliharaan sistem untuk meningkatkan kualitas layanan. Transaksi yang sudah dibayar tetap diproses secara normal. Silakan kembali beberapa saat lagi.';

    protected $table = 'site_maintenance_settings';

    protected $fillable = [
        'checkout_enabled',
        'checkout_disabled_message',
        'popup_enabled',
        'popup_title',
        'popup_message',
        'popup_version',
        'popup_starts_at',
        'popup_ends_at',
        'full_maintenance_enabled',
        'full_maintenance_title',
        'full_maintenance_message',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'checkout_enabled' => 'boolean',
            'popup_enabled' => 'boolean',
            'full_maintenance_enabled' => 'boolean',
            'popup_starts_at' => 'datetime',
            'popup_ends_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(static fn () => self::flushCache());
        static::deleted(static fn () => self::flushCache());
    }

    public static function flushCache(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable) {
            // Abaikan bila cache driver sedang tidak tersedia.
        }
    }

    public static function current(): self
    {
        try {
            return Cache::remember(self::CACHE_KEY, 60, static function (): self {
                if (! Schema::hasTable('site_maintenance_settings')) {
                    return self::fallbackInstance();
                }

                return self::query()->firstOrCreate(
                    ['id' => 1],
                    [
                        'checkout_enabled' => true,
                        'checkout_disabled_message' => self::DEFAULT_CHECKOUT_MESSAGE,
                        'popup_enabled' => false,
                        'popup_version' => 'v1',
                        'full_maintenance_enabled' => false,
                        'full_maintenance_title' => self::DEFAULT_MAINTENANCE_TITLE,
                        'full_maintenance_message' => self::DEFAULT_MAINTENANCE_MESSAGE,
                    ]
                );
            });
        } catch (Throwable) {
            return self::fallbackInstance();
        }
    }

    public static function fallbackInstance(): self
    {
        return new self([
            'checkout_enabled' => true,
            'checkout_disabled_message' => self::DEFAULT_CHECKOUT_MESSAGE,
            'popup_enabled' => false,
            'popup_version' => 'v1',
            'full_maintenance_enabled' => false,
            'full_maintenance_title' => self::DEFAULT_MAINTENANCE_TITLE,
            'full_maintenance_message' => self::DEFAULT_MAINTENANCE_MESSAGE,
        ]);
    }

    public function isCheckoutEnabled(): bool
    {
        return (bool) $this->checkout_enabled;
    }

    public function checkoutMessage(): string
    {
        $msg = trim((string) $this->checkout_disabled_message);

        return $msg !== '' ? $msg : self::DEFAULT_CHECKOUT_MESSAGE;
    }

    public function isFullMaintenanceActive(): bool
    {
        return (bool) $this->full_maintenance_enabled;
    }

    public function isPopupActiveNow(): bool
    {
        if (! $this->popup_enabled) {
            return false;
        }

        if (trim((string) $this->popup_title) === '' && trim((string) $this->popup_message) === '') {
            return false;
        }

        $now = now();

        if ($this->popup_starts_at !== null && $now->lt($this->popup_starts_at)) {
            return false;
        }

        if ($this->popup_ends_at !== null && $now->gt($this->popup_ends_at)) {
            return false;
        }

        return true;
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
