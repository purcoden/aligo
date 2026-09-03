<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class GameService extends Model
{
    protected $table = 'game_services';

    protected $fillable = [
        'code',
        'game',
        'name',
        'description',
        'server',
        'price_basic',
        'price_premium',
        'price_special',
        'sell_price',
        'status',
        'is_active',
        'margin_type',
        'margin_value',
        'last_synced_at',
    ];

    protected $casts = [
        'price_basic'    => 'integer',
        'price_premium'  => 'integer',
        'price_special'  => 'integer',
        'sell_price'     => 'integer',
        'is_active'      => 'boolean',
        'margin_value'   => 'float',
        'last_synced_at' => 'datetime',
    ];

    /** Kolom yang boleh ditimpa oleh sinkronisasi API. */
    public const SYNCABLE = [
        'game',
        'name',
        'description',
        'server',
        'price_basic',
        'price_premium',
        'price_special',
        'status',
        'last_synced_at',
    ];

    protected static function booted(): void
    {
        // Harga jual selalu ikut berubah saat margin atau harga modal berubah.
        static::saving(function (self $service) {
            $service->sell_price = $service->calculateSellPrice();
        });
    }

    /** Nama kolom harga modal sesuai tier akun reseller. */
    public static function baseColumn(): string
    {
        $tier = config('vipayment.price_tier', 'basic');

        return in_array($tier, ['basic', 'premium', 'special'], true)
            ? 'price_' . $tier
            : 'price_basic';
    }

    public function getBasePriceAttribute(): int
    {
        return (int) $this->{static::baseColumn()};
    }

    /**
     * Sumber tunggal rumus harga jual. Versi SQL-nya ada di
     * GameServiceSyncService::recalculateSellPrices() untuk recompute massal,
     * dan versi JS-nya di index.blade.php untuk preview live di modal.
     */
    public function calculateSellPrice(): int
    {
        $base  = $this->base_price;
        $value = (float) $this->margin_value;

        $price = $this->margin_type === 'flat'
            ? $base + $value
            : $base * (1 + $value / 100);

        $price = (int) max(0, ceil($price));

        $step = (int) config('vipayment.price_rounding', 0);

        return $step > 1 ? (int) (ceil($price / $step) * $step) : $price;
    }

    public function getProfitAttribute(): int
    {
        return $this->sell_price - $this->base_price;
    }

    public function getIsSellableAttribute(): bool
    {
        return $this->is_active && $this->status === 'available';
    }

    /**
     * Keterangan dari API datang sebagai potongan HTML tidak seimbang
     * (mis. "teks</li>\r\n"). Dipecah jadi baris polos supaya aman dirender.
     *
     * @return array<int, string>
     */
    public function getDescriptionLinesAttribute(): array
    {
        $raw = (string) $this->description;

        if ($raw === '') {
            return [];
        }

        $raw = preg_replace('/<\/(li|p|div)>|<br\s*\/?>/i', "\n", $raw) ?? $raw;
        $raw = html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return collect(preg_split('/\R/', $raw) ?: [])
            ->map(fn($line) => trim($line))
            ->filter()
            ->values()
            ->all();
    }

    public function scopeSellable(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('status', 'available');
    }

    /** @param array<string, mixed> $filters */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['q'] ?? null, function (Builder $q, string $term) {
                $term = '%' . str_replace(['%', '_'], ['\%', '\_'], $term) . '%';
                $q->where(fn(Builder $w) => $w
                    ->where('code', 'like', $term)
                    ->orWhere('name', 'like', $term)
                    ->orWhere('game', 'like', $term));
            })
            ->when($filters['game'] ?? null, fn(Builder $q, string $game) => $q->where('game', $game))
            ->when($filters['status'] ?? null, fn(Builder $q, string $status) => $q->where('status', $status))
            ->when(
                ($filters['active'] ?? null) !== null && ($filters['active'] ?? '') !== '',
                fn(Builder $q) => $q->where('is_active', (bool) $filters['active'])
            );
    }
}
