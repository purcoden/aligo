<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProviderBalanceLog extends Model
{
    protected $table = 'provider_balance_logs';

    public const SOURCE_DEPOSIT_CHECK = 'deposit_check';
    public const SOURCE_TRANSACTION   = 'transaction_response';
    public const SOURCE_WEBHOOK       = 'webhook';

    protected $fillable = [
        'provider',
        'source',
        'balance_before',
        'balance_after',
        'vip_transaction_id',
        'checked_at',
        'meta',
    ];

    protected $casts = [
        'balance_before' => 'integer',
        'balance_after'  => 'integer',
        'checked_at'     => 'datetime',
        'meta'           => 'array',
    ];

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(VipTransaction::class, 'vip_transaction_id');
    }
}
