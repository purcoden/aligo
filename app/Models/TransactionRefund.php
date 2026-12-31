<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransactionRefund extends Model
{
    protected $table = 'transaction_refunds';

    public const STATUS_PENDING    = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_REFUNDED   = 'refunded';
    public const STATUS_FAILED     = 'failed';
    public const STATUS_CANCELED   = 'canceled';

    public const MODE_MANUAL = 'manual';

    protected $fillable = [
        'vip_transaction_id',
        'idempotency_key',
        'mode',
        'status',
        'amount',
        'method',
        'reference',
        'actor_user_id',
        'actor_name',
        'reason',
        'processed_at',
        'refunded_at',
        'failed_at',
    ];

    protected $casts = [
        'amount'        => 'integer',
        'actor_user_id' => 'integer',
        'processed_at'  => 'datetime',
        'refunded_at'   => 'datetime',
        'failed_at'     => 'datetime',
    ];

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(VipTransaction::class, 'vip_transaction_id')->withTrashed();
    }
}
