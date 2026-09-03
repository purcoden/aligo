<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'products';

    protected $fillable = [
        'woo_id',
        'sku',
        'name',
        'slug',
        'type',
        'status',
        'catalog_visibility',
        'featured',
        'short_description',
        'description',
        'regular_price',
        'sale_price',
        'sale_start',
        'sale_end',
        'manage_stock',
        'stock_quantity',
        'stock_status',
        'backorders',
        'low_stock_amount',
        'weight',
        'length',
        'width',
        'height',
        'shipping_class',
        'tax_status',
        'tax_class',
        'image_path',
        'image_thumb',
        'sync_status',
        'sync_message',
        'woo_permalink',
        'last_synced_at',
        'created_by',
    ];

    protected $casts = [
        'featured'       => 'boolean',
        'manage_stock'   => 'boolean',
        'regular_price'  => 'float',
        'sale_price'     => 'float',
        'weight'         => 'float',
        'length'         => 'float',
        'width'          => 'float',
        'height'         => 'float',
        'sale_start'     => 'date',
        'sale_end'       => 'date',
        'last_synced_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::saving(function (Product $product) {
            if (blank($product->slug)) {
                $product->slug = Str::slug($product->name);
            }
        });
    }

    /* ===================== RELASI ===================== */

    public function categories()
    {
        return $this->belongsToMany(
            ProductCategory::class,
            'product_category_product',
            'product_id',
            'product_category_id'
        );
    }

    public function images()
    {
        return $this->hasMany(ProductImage::class, 'product_id')->orderBy('sort_order');
    }

    public function attributeItems()
    {
        return $this->hasMany(ProductAttributeItem::class, 'product_id')->orderBy('position');
    }

    public function variations()
    {
        return $this->hasMany(ProductVariation::class, 'product_id');
    }

    public function syncLogs()
    {
        return $this->morphMany(WooSyncLog::class, 'syncable')->latest();
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /* ===================== ACCESSOR ===================== */

    public function getThumbUrlAttribute(): ?string
    {
        $path = $this->image_thumb ?: $this->image_path;

        if ($path) {
            return asset('storage/' . $path);
        }

        // Produk hasil tarik data yang gambarnya masih di WordPress
        return $this->relationLoaded('images')
            ? $this->images->first()?->thumb_url
            : null;
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image_path ? asset('storage/' . $this->image_path) : null;
    }

    public function getFinalPriceAttribute(): ?float
    {
        return $this->sale_price ?: $this->regular_price;
    }

    public function getIsSyncedAttribute(): bool
    {
        return $this->woo_id && $this->sync_status === 'synced';
    }

    /* ===================== SCOPE FILTER ===================== */

    public function scopeFilter($query, array $f)
    {
        $query
            ->when($f['q'] ?? null, function ($q, $keyword) {
                $q->where(function ($sub) use ($keyword) {
                    $sub->where('name', 'like', "%{$keyword}%")
                        ->orWhere('sku', 'like', "%{$keyword}%")
                        ->orWhere('slug', 'like', "%{$keyword}%")
                        ->orWhere('short_description', 'like', "%{$keyword}%");
                });
            })
            ->when($f['status'] ?? null, fn($q, $v) => $q->where('status', $v))
            ->when($f['type'] ?? null, fn($q, $v) => $q->where('type', $v))
            ->when($f['stock_status'] ?? null, fn($q, $v) => $q->where('stock_status', $v))
            ->when($f['sync_status'] ?? null, function ($q, $v) {
                $v === 'not_synced'
                    ? $q->whereNull('woo_id')
                    : $q->where('sync_status', $v);
            })
            ->when(isset($f['featured']) && $f['featured'] !== '', fn($q) => $q->where('featured', (int) $f['featured']))
            ->when($f['price_min'] ?? null, fn($q, $v) => $q->where('regular_price', '>=', $v))
            ->when($f['price_max'] ?? null, fn($q, $v) => $q->where('regular_price', '<=', $v))
            ->when(isset($f['stock_min']) && $f['stock_min'] !== '', fn($q) => $q->where('stock_quantity', '>=', $f['stock_min']))
            ->when(isset($f['stock_max']) && $f['stock_max'] !== '', fn($q) => $q->where('stock_quantity', '<=', $f['stock_max']))
            ->when($f['date_from'] ?? null, fn($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($f['date_to'] ?? null, fn($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->when($f['has_image'] ?? null, function ($q, $v) {
                $v === 'yes' ? $q->whereNotNull('image_path') : $q->whereNull('image_path');
            })
            ->when($f['category_id'] ?? null, function ($q, $ids) {
                $ids = is_array($ids) ? $ids : [$ids];
                $q->whereHas('categories', fn($c) => $c->whereIn('product_categories.id', $ids));
            })
            ->when($f['attribute_id'] ?? null, function ($q, $attrId) use ($f) {
                $q->whereHas('attributeItems', function ($a) use ($attrId, $f) {
                    $a->where('attribute_id', $attrId);
                    if (!empty($f['value_id'])) {
                        $a->whereJsonContains('value_ids', (int) $f['value_id']);
                    }
                });
            });

        $sort = $f['sort'] ?? 'newest';
        match ($sort) {
            'oldest'      => $query->oldest(),
            'name_asc'    => $query->orderBy('name'),
            'name_desc'   => $query->orderByDesc('name'),
            'price_asc'   => $query->orderBy('regular_price'),
            'price_desc'  => $query->orderByDesc('regular_price'),
            'stock_asc'   => $query->orderBy('stock_quantity'),
            'stock_desc'  => $query->orderByDesc('stock_quantity'),
            default       => $query->latest(),
        };

        return $query;
    }
}
