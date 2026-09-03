<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductAttributeItem extends Model
{
    protected $table = 'product_attribute_items';

    protected $fillable = [
        'product_id',
        'attribute_id',
        'value_ids',
        'custom_values',
        'is_visible',
        'is_variation',
        'position',
    ];

    protected $casts = [
        'value_ids'     => 'array',
        'custom_values' => 'array',
        'is_visible'    => 'boolean',
        'is_variation'  => 'boolean',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function attribute()
    {
        return $this->belongsTo(ProductAttribute::class, 'attribute_id');
    }

    /** Daftar nama opsi (gabungan taxonomy value + custom value) */
    public function optionNames(): array
    {
        $names = ProductAttributeValue::whereIn('id', $this->value_ids ?? [])
            ->pluck('name')
            ->toArray();

        return array_values(array_filter(array_merge($names, $this->custom_values ?? [])));
    }
}
