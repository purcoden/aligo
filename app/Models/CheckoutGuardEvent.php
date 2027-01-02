<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CheckoutGuardEvent extends Model
{
    public const TYPE_ALLOWED = 'allowed';
    public const TYPE_BLOCKED = 'blocked';
    public const TYPE_IDEMPOTENT_REPLAY = 'idempotent_replay';
    public const TYPE_CHECKOUT_FAILED = 'checkout_failed';

    public const LIMITER_IP = 'ip';
    public const LIMITER_DEVICE = 'device';
    public const LIMITER_TARGET_IP = 'target_ip';

    public $timestamps = false;

    protected $table = 'checkout_guard_events';

    protected $fillable = [
        'event_type',
        'limiter',
        'ip_masked',
        'ip_hash',
        'device_hash',
        'target_masked',
        'target_hash',
        'retry_after',
        'http_status',
        'is_authenticated',
        'service_code',
        'false_positive_suspected',
        'false_positive_note',
        'reviewed_by',
        'reviewed_at',
        'occurred_at',
        'created_at',
    ];

    protected $casts = [
        'retry_after'              => 'integer',
        'http_status'              => 'integer',
        'is_authenticated'         => 'boolean',
        'false_positive_suspected' => 'boolean',
        'reviewed_at'              => 'datetime',
        'occurred_at'              => 'datetime',
        'created_at'               => 'datetime',
    ];

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function limiterLabel(): string
    {
        return match ($this->limiter) {
            self::LIMITER_IP        => 'Batas per IP',
            self::LIMITER_DEVICE    => 'Batas per Perangkat',
            self::LIMITER_TARGET_IP => 'Batas Target + IP',
            default                 => '-',
        };
    }

    public function eventLabel(): string
    {
        return match ($this->event_type) {
            self::TYPE_ALLOWED           => 'Checkout Berhasil',
            self::TYPE_BLOCKED           => 'Dibatasi (429)',
            self::TYPE_IDEMPOTENT_REPLAY => 'Retry Idempotent',
            self::TYPE_CHECKOUT_FAILED   => 'Checkout Gagal',
            default                      => $this->event_type,
        };
    }
}
