<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Log mentah callback & hasil reconcile Tripay — jejak audit jalur uang. */
class TripayCallback extends Model
{
    protected $fillable = [
        'reference',
        'merchant_ref',
        'event',
        'status',
        'method_code',
        'total_amount',
        'payload',
        'ip',
        'signature_valid',
        'applied',
        'note',
    ];

    protected $casts = [
        'payload'         => 'array',
        'total_amount'    => 'integer',
        'signature_valid' => 'boolean',
        'applied'         => 'boolean',
    ];
}
