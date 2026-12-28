<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AffiliateSetting extends Model
{
    protected $table = 'affiliate_settings';

    protected $fillable = [
        'is_enabled',
        'commission_percent',
        'min_margin_rupiah',
        'clearance_hours',
        'min_withdrawal_rupiah',
        'attribution_days',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'commission_percent' => 'float',
            'min_margin_rupiah' => 'integer',
            'clearance_hours' => 'integer',
            'min_withdrawal_rupiah' => 'integer',
            'attribution_days' => 'integer',
        ];
    }

    public static function current(): self
    {
        return static::query()->orderBy('id')->first() ?? static::query()->firstOrCreate([], [
            'is_enabled' => true,
            'commission_percent' => 20.00,
            'min_margin_rupiah' => 200,
            'clearance_hours' => 24,
            'min_withdrawal_rupiah' => 25000,
            'attribution_days' => 30,
        ]);
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
