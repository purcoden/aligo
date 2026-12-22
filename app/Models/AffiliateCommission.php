<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AffiliateCommission extends Model
{
    public const ENTRY_CREDIT = 'credit';

    public const ENTRY_REVERSAL = 'reversal';

    public const STATUS_PENDING_CLEARANCE = 'pending_clearance';

    public const STATUS_AVAILABLE = 'available';

    public const STATUS_REVERSED = 'reversed';

    public const STATUS_CANCELED = 'canceled';

    protected $table = 'affiliate_commissions';

    protected $fillable = [
        'affiliate_id',
        'vip_transaction_id',
        'referred_customer_id',
        'entry_type',
        'status',
        'sell_price_snapshot',
        'cost_price_snapshot',
        'margin_snapshot',
        'commission_percent_snapshot',
        'amount',
        'available_at',
        'cleared_at',
        'reversed_at',
        'reason',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'sell_price_snapshot' => 'integer',
            'cost_price_snapshot' => 'integer',
            'margin_snapshot' => 'integer',
            'commission_percent_snapshot' => 'float',
            'amount' => 'integer',
            'available_at' => 'datetime',
            'cleared_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(Affiliate::class, 'affiliate_id');
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(VipTransaction::class, 'vip_transaction_id');
    }

    public function referredCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'referred_customer_id');
    }
}
