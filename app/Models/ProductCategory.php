<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class ProductCategory extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'product_categories';

    protected $fillable = [
        'woo_id',
        'name',
        'slug',
        'parent_id',
        'description',
        'image_path',
        'image_thumb',
        'woo_image_id',
        'display',
        'menu_order',
        'is_active',
        'sync_status',
        'sync_message',
        'last_synced_at',
    ];

    protected $casts = [
        'is_active'      => 'boolean',
        'last_synced_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::saving(function (ProductCategory $cat) {
            if (blank($cat->slug)) {
                $cat->slug = Str::slug($cat->name);
            }
        });

        static::deleting(function (ProductCategory $cat) {
            if ($cat->children()->exists()) {
                throw new \Exception("Kategori '{$cat->name}' masih memiliki sub-kategori.");
            }
            if ($cat->products()->exists()) {
                throw new \Exception("Kategori '{$cat->name}' masih dipakai oleh produk.");
            }
        });
    }

    public function parent()
    {
        return $this->belongsTo(ProductCategory::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(ProductCategory::class, 'parent_id');
    }

    public function products()
    {
        return $this->belongsToMany(
            Product::class,
            'product_category_product',
            'product_category_id',
            'product_id'
        );
    }

    public function syncLogs()
    {
        return $this->morphMany(WooSyncLog::class, 'syncable')->latest();
    }

    public function getThumbUrlAttribute(): ?string
    {
        $path = $this->image_thumb ?: $this->image_path;
        return $path ? asset('storage/' . $path) : null;
    }

    public function getFullNameAttribute(): string
    {
        return $this->parent ? "{$this->parent->name} › {$this->name}" : $this->name;
    }

    public function scopeFilter($query, array $f)
    {
        return $query
            ->when($f['q'] ?? null, function ($q, $keyword) {
                $q->where(function ($sub) use ($keyword) {
                    $sub->where('name', 'like', "%{$keyword}%")
                        ->orWhere('slug', 'like', "%{$keyword}%")
                        ->orWhere('description', 'like', "%{$keyword}%");
                });
            })
            ->when($f['parent_id'] ?? null, function ($q, $v) {
                $v === 'root' ? $q->whereNull('parent_id') : $q->where('parent_id', $v);
            })
            ->when($f['sync_status'] ?? null, function ($q, $v) {
                $v === 'not_synced' ? $q->whereNull('woo_id') : $q->where('sync_status', $v);
            })
            ->when(isset($f['is_active']) && $f['is_active'] !== '', fn($q) => $q->where('is_active', (int) $f['is_active']));
    }
}
