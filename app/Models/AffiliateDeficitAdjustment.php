<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catatan penyesuaian defisit immutable ketika transaksi asal direfund setelah
 * komisi affiliate terlanjur dicairkan (approved payout).
 */
class AffiliateDeficitAdjustment extends Model
{
    public $timestamps = false;

    protected $table = 'affiliate_deficit_adjustments';

    protected $fillable = [
        'affiliate_id',
        'vip_transaction_id',
        'affiliate_commission_id',
        'deficit_amount',
        'reason',
        'created_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'deficit_amount' => 'integer',
            'created_at' => 'datetime',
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

    public function commission(): BelongsTo
    {
        return $this->belongsTo(AffiliateCommission::class, 'affiliate_commission_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
