<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Periode Flash Sale. Hanya jendela waktu + saklar aktif; harga & kuota ada di
 * FlashSaleItem. Lihat database/migrations/2026_10_01_000100_create_flash_sales_tables.php.
 */
class FlashSale extends Model
{
    protected $table = 'flash_sales';

    // created_by sengaja tidak fillable: diisi controller dari user login.
    protected $fillable = [
        'title',
        'starts_at',
        'ends_at',
        'is_active',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at'   => 'datetime',
        'is_active' => 'boolean',
    ];

    public function items()
    {
        return $this->hasMany(FlashSaleItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /** Aktif dan sedang berada di dalam jendela waktunya. */
    public function scopeRunning(Builder $query): Builder
    {
        $now = now();

        return $query
            ->where('is_active', true)
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>', $now);
    }

    public function getIsRunningAttribute(): bool
    {
        return $this->is_active && $this->starts_at <= now() && $this->ends_at > now();
    }

    /** Label status untuk admin. */
    public function getStatusLabelAttribute(): string
    {
        if (!$this->is_active) {
            return 'Nonaktif';
        }

        if ($this->ends_at <= now()) {
            return 'Berakhir';
        }

        return $this->starts_at > now() ? 'Terjadwal' : 'Berjalan';
    }
}
