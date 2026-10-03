<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Catatan derivatif gambar teroptimasi. Lihat migrasi create_image_derivatives_table.
 */
class ImageDerivative extends Model
{
    public const READY   = 'ready';
    public const SKIPPED = 'skipped';
    public const FAILED  = 'failed';

    protected $table = 'image_derivatives';

    protected $fillable = [
        'disk', 'source_path', 'variant', 'source_size', 'source_sha1', 'source_mime', 'source_width', 'source_height',
        'derivative_path', 'derivative_size', 'derivative_width', 'derivative_height', 'quality',
        'status', 'reason', 'verified_at',
    ];

    protected $casts = [
        'source_size'       => 'integer',
        'derivative_size'   => 'integer',
        'source_width'      => 'integer',
        'source_height'     => 'integer',
        'derivative_width'  => 'integer',
        'derivative_height' => 'integer',
        'quality'           => 'integer',
        'verified_at'       => 'datetime',
    ];
}
