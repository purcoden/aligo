<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AffiliateAuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'affiliate_audit_logs';

    protected $fillable = [
        'affiliate_id',
        'actor_type',
        'actor_id',
        'action',
        'description',
        'meta',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(Affiliate::class, 'affiliate_id');
    }
}
