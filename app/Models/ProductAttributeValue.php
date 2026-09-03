<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ProductAttributeValue extends Model
{
    protected $table = 'product_attribute_values';

    protected $fillable = [
        'attribute_id',
        'woo_id',
        'name',
        'slug',
        'description',
        'menu_order',
        'last_synced_at',
    ];

    protected $casts = [
        'last_synced_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::saving(function (ProductAttributeValue $val) {
            if (blank($val->slug)) {
                $val->slug = Str::slug($val->name);
            }
        });
    }

    public function attribute()
    {
        return $this->belongsTo(ProductAttribute::class, 'attribute_id');
    }
}
