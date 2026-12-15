<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Voucher extends Model
{
    use SoftDeletes;

    public const TYPE_PERCENT = 'percent';
    public const TYPE_FIXED = 'fixed';

    protected $fillable = [
        'code', 'name', 'type', 'value', 'min_purchase', 'max_discount', 'quota',
        'starts_at', 'expires_at', 'is_active', 'created_by',
    ];

    protected $casts = [
        'value' => 'integer',
        'min_purchase' => 'integer',
        'max_discount' => 'integer',
        'quota' => 'integer',
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function redemptions(): HasMany
    {
        return $this->hasMany(VoucherRedemption::class);
    }

    /** Pemakaian yang masih menahan kuota (belum dilepas). */
    public function activeRedemptions(): HasMany
    {
        return $this->redemptions()->whereNull('released_at');
    }

    public function getStatusLabelAttribute(): string
    {
        return match (true) {
            !$this->is_active => 'Nonaktif',
            $this->expires_at !== null && $this->expires_at->isPast() => 'Kedaluwarsa',
            $this->starts_at !== null && $this->starts_at->isFuture() => 'Belum mulai',
            default => 'Aktif',
        };
    }
}
