<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Affiliate extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_DISABLED = 'disabled';

    protected $table = 'affiliates';

    protected $fillable = [
        'customer_id',
        'referral_code',
        'status',
        'terms_accepted_at',
        'clicks_count',
        'payout_channel',
        'payout_account_number',
        'payout_account_name',
        'disabled_reason',
        'disabled_at',
        'disabled_by',
    ];

    protected function casts(): array
    {
        return [
            'payout_hold' => 'boolean',
            'payout_held_at' => 'datetime',
            'payout_hold_resolved_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'disabled_at' => 'datetime',
            'clicks_count' => 'integer',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isPayoutHeld(): bool
    {
        return (bool) $this->payout_hold;
    }

    public function hasPayoutAccount(): bool
    {
        return filled($this->payout_channel)
            && filled($this->payout_account_number)
            && filled($this->payout_account_name);
    }

    public function referralUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/?ref='.urlencode($this->referral_code);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function referredCustomers(): HasMany
    {
        return $this->hasMany(Customer::class, 'referred_by_affiliate_id');
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(AffiliateCommission::class, 'affiliate_id');
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(AffiliatePayout::class, 'affiliate_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AffiliateAuditLog::class, 'affiliate_id');
    }

    public function deficitAdjustments(): HasMany
    {
        return $this->hasMany(AffiliateDeficitAdjustment::class, 'affiliate_id');
    }

    public function payoutHoldResolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payout_hold_resolved_by');
    }
}
