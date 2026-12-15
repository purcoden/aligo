<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProviderWebhookLog extends Model
{
    protected $table = 'provider_webhook_logs';

    protected $fillable = [
        'provider',
        'vip_transaction_id',
        'ref_id',
        'trx_id',
        'buyer_sku_code',
        'customer_no',
        'status',
        'rc',
        'sn',
        'buyer_last_saldo',
        'signature_header',
        'signature_valid',
        'applied',
        'note',
        'payload',
        'ip',
    ];

    protected $casts = [
        'buyer_last_saldo' => 'integer',
        'signature_valid'  => 'boolean',
        'applied'          => 'boolean',
        'payload'          => 'array',
    ];

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(VipTransaction::class, 'vip_transaction_id');
    }
}
