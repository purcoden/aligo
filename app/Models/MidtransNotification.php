<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MidtransNotification extends Model
{
    protected $table = 'midtrans_notifications';

    protected $fillable = [
        'order_id',
        'transaction_status',
        'fraud_status',
        'payment_type',
        'gross_amount',
        'payload',
        'ip',
        'signature_valid',
        'applied',
        'note',
    ];

    protected $casts = [
        'payload'         => 'array',
        'signature_valid' => 'boolean',
        'applied'         => 'boolean',
    ];
}
