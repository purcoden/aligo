<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServicePriceHistory extends Model
{
    protected $table = 'service_price_histories';

    protected $fillable = [
        'vip_service_id',
        'provider',
        'old_cost',
        'new_cost',
        'old_sell',
        'new_sell',
        'synced_at',
    ];

    protected $casts = [
        'old_cost'  => 'integer',
        'new_cost'  => 'integer',
        'old_sell'  => 'integer',
        'new_sell'  => 'integer',
        'synced_at' => 'datetime',
    ];

    public function service(): BelongsTo
    {
        return $this->belongsTo(VipService::class, 'vip_service_id');
    }
}
