<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Log mentah callback & hasil reconcile Duitku — jejak audit jalur uang. */
class DuitkuCallback extends Model
{
    protected $fillable = [
        'reference',
        'merchant_order_id',
        'event',
        'result_code',
        'payment_code',
        'amount',
        'payload',
        'ip',
        'signature_valid',
        'applied',
        'note',
    ];

    protected $casts = [
        'payload'         => 'array',
        'amount'          => 'integer',
        'signature_valid' => 'boolean',
        'applied'         => 'boolean',
    ];
}
