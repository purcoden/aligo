<?php

namespace App\Models;

use App\Support\Media;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SiteMaintenanceSetting extends Model
{
    public const CACHE_KEY = 'site_maintenance_settings.current.v1';

    public const INIT_LOCK_KEY = 'site_maintenance_settings.init.lock';

    public const DEFAULT_CHECKOUT_MESSAGE = 'Checkout sedang dinonaktifkan sementara karena maintenance. Silakan coba beberapa saat lagi.';

    public const DEFAULT_MAINTENANCE_TITLE = 'ALIGO Sedang Dalam Pemeliharaan';

    public const DEFAULT_MAINTENANCE_MESSAGE = 'Kami sedang melakukan pemeliharaan sistem untuk meningkatkan kualitas layanan. Transaksi yang sudah dibayar tetap diproses secara normal. Silakan kembali beberapa saat lagi.';

    public const DEFAULT_MAINTENANCE_IMAGE = 'assets/images/maintenance/maintenance-illustration.webp';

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
        'full_maintenance_image_path',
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
            $cached = Cache::get(self::CACHE_KEY);

            if ($cached instanceof self) {
                return $cached;
            }

            if (! Schema::hasTable('site_maintenance_settings')) {
                return self::fallbackInstance();
            }

            $existing = self::query()->orderBy('id')->first();

            if ($existing !== null) {
                Cache::put(self::CACHE_KEY, $existing, 60);

                return $existing;
            }

            // Tabel kosong (cold start): kunci terdistribusi mencegah dua request
            // bersamaan membuat baris duplikat pada site_maintenance_settings.
            $lock = Cache::lock(self::INIT_LOCK_KEY, 10);
            $acquired = false;

            try {
                $lock->block(2);
                $acquired = true;

                $setting = self::query()->orderBy('id')->first() ?? self::query()->create([
                    'checkout_enabled' => true,
                    'checkout_disabled_message' => self::DEFAULT_CHECKOUT_MESSAGE,
                    'popup_enabled' => false,
                    'popup_version' => 'v1',
                    'full_maintenance_enabled' => false,
                    'full_maintenance_title' => self::DEFAULT_MAINTENANCE_TITLE,
                    'full_maintenance_message' => self::DEFAULT_MAINTENANCE_MESSAGE,
                ]);

                Cache::put(self::CACHE_KEY, $setting, 60);

                return $setting;
            } catch (LockTimeoutException) {
                $existing = self::query()->orderBy('id')->first();

                if ($existing !== null) {
                    Cache::put(self::CACHE_KEY, $existing, 60);

                    return $existing;
                }

                // Jangan cache fallbackInstance agar request berikutnya membaca baris resmi.
                return self::fallbackInstance();
            } finally {
                if ($acquired) {
                    $lock->release();
                }
            }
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

    public function hasCustomMaintenanceImage(): bool
    {
        $path = trim((string) ($this->full_maintenance_image_path ?? ''));

        return $path !== '' && Media::publicUrl($path) !== null;
    }

    public function fullMaintenanceImageUrl(): ?string
    {
        $path = trim((string) ($this->full_maintenance_image_path ?? ''));
        if ($path !== '') {
            $customUrl = Media::publicUrl($path);
            if ($customUrl !== null) {
                return $customUrl;
            }
        }

        if (is_file(public_path(self::DEFAULT_MAINTENANCE_IMAGE))) {
            return asset(self::DEFAULT_MAINTENANCE_IMAGE);
        }

        return null;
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
