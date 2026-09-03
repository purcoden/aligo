<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductVariation extends Model
{
    protected $table = 'product_variations';

    protected $fillable = [
        'product_id',
        'woo_id',
        'sku',
        'regular_price',
        'sale_price',
        'manage_stock',
        'stock_quantity',
        'stock_status',
        'weight',
        'length',
        'width',
        'height',
        'image_path',
        'image_thumb',
        'variation_attributes',
        'last_synced_at',
    ];

    protected $casts = [
        'variation_attributes' => 'array',
        'manage_stock'         => 'boolean',
        'regular_price'        => 'float',
        'sale_price'           => 'float',
        'last_synced_at'       => 'datetime',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /** Contoh hasil: "Merah / XL" */
    public function getLabelAttribute(): string
    {
        return collect($this->variation_attributes ?? [])->pluck('option')->filter()->implode(' / ');
    }

    public function getThumbUrlAttribute(): ?string
    {
        $path = $this->image_thumb ?: $this->image_path;
        return $path ? asset('storage/' . $path) : null;
    }
}
