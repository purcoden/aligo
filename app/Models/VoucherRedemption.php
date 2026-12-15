<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VoucherRedemption extends Model
{
    protected $fillable = [
        'voucher_id', 'vip_transaction_id', 'customer_id', 'email', 'active_email_key', 'active_ip_key', 'ip_masked',
        'original_amount', 'discount_amount', 'final_amount', 'redeemed_at', 'released_at', 'release_reason',
    ];

    protected $casts = [
        'original_amount' => 'integer',
        'discount_amount' => 'integer',
        'final_amount' => 'integer',
        'redeemed_at' => 'datetime',
        'released_at' => 'datetime',
    ];

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withTrashed();
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(VipTransaction::class, 'vip_transaction_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
