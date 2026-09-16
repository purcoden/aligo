<?php

namespace App\Models;

use App\Support\Media;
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
        // Gambar yang masih tersimpan di WordPress (belum ditarik) tetap
        // memakai URL eksternal apa adanya — di luar cakupan storage R2.
        return Media::publicUrl($this->path) ?? $this->woo_src;
    }

    public function getThumbUrlAttribute(): ?string
    {
        return Media::publicUrl($this->thumb ?: $this->path) ?? $this->woo_src;
    }
}
