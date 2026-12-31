<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DigiflazzRecoveryLog extends Model
{
    protected $fillable = [
        'vip_transaction_id',
        'reference',
        'event',
        'recovery_status',
        'attempt_no',
        'supplier_balance',
        'required_cost',
        'provider_rc',
        'message',
        'actor_id',
        'meta',
    ];

    protected $casts = [
        'attempt_no'       => 'integer',
        'supplier_balance' => 'integer',
        'required_cost'    => 'integer',
        'meta'             => 'array',
    ];

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(VipTransaction::class, 'vip_transaction_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
