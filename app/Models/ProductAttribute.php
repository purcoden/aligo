<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class ProductAttribute extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'product_attributes';

    protected $fillable = [
        'woo_id',
        'name',
        'slug',
        'type',
        'order_by',
        'has_archives',
        'is_active',
        'sync_status',
        'sync_message',
        'last_synced_at',
    ];

    protected $casts = [
        'has_archives'   => 'boolean',
        'is_active'      => 'boolean',
        'last_synced_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::saving(function (ProductAttribute $attr) {
            if (blank($attr->slug)) {
                $attr->slug = Str::slug($attr->name);
            }
        });

        static::deleting(function (ProductAttribute $attr) {
            if ($attr->items()->exists()) {
                throw new \Exception("Atribut '{$attr->name}' masih dipakai oleh produk.");
            }
        });
    }

    public function values()
    {
        return $this->hasMany(ProductAttributeValue::class, 'attribute_id')->orderBy('menu_order');
    }

    public function items()
    {
        return $this->hasMany(ProductAttributeItem::class, 'attribute_id');
    }

    public function syncLogs()
    {
        return $this->morphMany(WooSyncLog::class, 'syncable')->latest();
    }

    /** Nama taxonomy di WooCommerce, contoh: pa_ukuran */
    public function getTaxonomyAttribute(): string
    {
        return 'pa_' . $this->slug;
    }

    public function scopeFilter($query, array $f)
    {
        return $query
            ->when($f['q'] ?? null, fn($q, $v) => $q->where(fn($s) => $s->where('name', 'like', "%$v%")->orWhere('slug', 'like', "%$v%")))
            ->when($f['type'] ?? null, fn($q, $v) => $q->where('type', $v))
            ->when($f['sync_status'] ?? null, function ($q, $v) {
                $v === 'not_synced' ? $q->whereNull('woo_id') : $q->where('sync_status', $v);
            })
            ->when(isset($f['is_active']) && $f['is_active'] !== '', fn($q) => $q->where('is_active', (int) $f['is_active']));
    }
}
