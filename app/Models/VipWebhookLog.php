<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VipWebhookLog extends Model
{
    protected $table = 'vip_webhook_logs';

    protected $fillable = [
        'trx_id',
        'status',
        'payload',
        'ip',
        'signature_valid',
        'matched',
        'attempts',
    ];

    protected $casts = [
        'payload'         => 'array',
        'signature_valid' => 'boolean',
        'matched'         => 'boolean',
        'attempts'        => 'integer',
    ];
}
