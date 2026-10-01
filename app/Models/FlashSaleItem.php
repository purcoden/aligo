<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu layanan di dalam Flash Sale.
 *
 * KUOTA = jumlah PESANAN (bukan unit). Flash Sale hanya berlaku untuk game dan
 * prepaid, yang selalu 1 unit per pesanan (OrderService::resolveQuantity), jadi
 * pesanan dan unit identik; tetap dinyatakan per pesanan supaya satu aturan
 * dipakai di seluruh alur.
 *
 * Terjual = sold_offset (angka awal/penyesuaian admin) + jumlah pesanan yang
 * MENAHAN kuota (VipTransaction::scopeHoldingFlashQuota: hidup, lunas, atau
 * manual kedaluwarsa yang masih dalam masa tenggang bukti terlambat). Dihitung
 * dari vip_transactions, bukan dari penghitung yang di-increment: pesanan yang
 * benar-benar selesai (kedaluwarsa/gagal/dibatalkan/dihapus) otomatis tidak
 * lagi dihitung, sehingga tidak ada jalur pelepasan kuota yang bisa terlewat.
 */
class FlashSaleItem extends Model
{
    protected $table = 'flash_sale_items';

    protected $fillable = [
        'flash_sale_id',
        'vip_service_id',
        'promo_price',
        'compare_at_price',
        'quota',
        'sold_offset',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'promo_price'    => 'integer',
        'compare_at_price' => 'integer',
        'quota'          => 'integer',
        'sold_offset'    => 'integer',
        'sort_order'     => 'integer',
        'is_active'      => 'boolean',
    ];

    public function flashSale()
    {
        return $this->belongsTo(FlashSale::class, 'flash_sale_id');
    }

    public function service()
    {
        return $this->belongsTo(VipService::class, 'vip_service_id');
    }

    /** Item aktif milik Flash Sale yang sedang berjalan. */
    public function scopeRunning(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->whereHas('flashSale', fn(Builder $q) => $q->running());
    }

    /** Jumlah pesanan hidup yang menahan kuota item ini. */
    public function liveOrderCount(): int
    {
        return VipTransaction::query()
            ->where('flash_sale_item_id', $this->getKey())
            ->holdingFlashQuota()
            ->count();
    }

    public function soldCount(): int
    {
        return $this->sold_offset + $this->liveOrderCount();
    }

    public function remaining(?int $sold = null): int
    {
        return max(0, $this->quota - ($sold ?? $this->soldCount()));
    }

    public function getDiscountAttribute(): int
    {
        return max(0, $this->compare_at_price - $this->promo_price);
    }

    /** Diskon dalam persen dari harga coret (untuk badge "-28%"). */
    public function getDiscountPercentAttribute(): int
    {
        return $this->compare_at_price > 0
            ? (int) round($this->discount / $this->compare_at_price * 100)
            : 0;
    }
}
