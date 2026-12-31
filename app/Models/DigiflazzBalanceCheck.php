<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DigiflazzBalanceCheck extends Model
{
    public const STATUS_OK = 'ok';
    public const STATUS_ERROR = 'error';

    public const TRIGGER_SCHEDULER = 'scheduler';
    public const TRIGGER_MANUAL_REFRESH = 'manual_refresh';
    public const TRIGGER_MANUAL_RECOVERY = 'manual_recovery';
    public const TRIGGER_PRE_DISPATCH = 'pre_dispatch';

    protected $fillable = [
        'checked_at',
        'balance',
        'status',
        'trigger',
        'triggered_by',
        'waiting_count',
        'recovered_count',
        'review_count',
        'error_message',
        'meta',
    ];

    protected $casts = [
        'checked_at'      => 'datetime',
        'balance'         => 'integer',
        'waiting_count'   => 'integer',
        'recovered_count' => 'integer',
        'review_count'    => 'integer',
        'meta'            => 'array',
    ];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }
}
