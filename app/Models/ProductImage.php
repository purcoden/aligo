<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductImage extends Model
{
    protected $table = 'product_images';

    protected $fillable = [
        'product_id',
        'path',
        'thumb',
        'woo_media_id',
        'woo_src',
        'alt',
        'sort_order',
        'is_primary',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function getUrlAttribute(): ?string
    {
        if ($this->path) {
            return asset('storage/' . $this->path);
        }

        // Gambar yang masih tersimpan di WordPress
        return $this->woo_src;
    }

    public function getThumbUrlAttribute(): ?string
    {
        $path = $this->thumb ?: $this->path;

        return $path ? asset('storage/' . $path) : $this->woo_src;
    }
}
