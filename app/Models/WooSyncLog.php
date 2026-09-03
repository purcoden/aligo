<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class WooSyncLog extends Model
{
    protected $table = 'woo_sync_logs';

    protected $fillable = [
        'syncable_type',
        'syncable_id',
        'direction',
        'action',
        'status',
        'message',
        'woo_id',
        'payload',
        'user_id',
    ];

    protected $casts = [
        'payload' => 'array',
    ];

    public function syncable()
    {
        return $this->morphTo();
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public static function record($model, string $direction, string $action, string $status, ?string $message = null, array $payload = []): void
    {
        static::create([
            'syncable_type' => $model ? get_class($model) : null,
            'syncable_id'   => $model?->id,
            'direction'     => $direction,
            'action'        => $action,
            'status'        => $status,
            'message'       => $message ? mb_substr($message, 0, 2000) : null,
            'woo_id'        => $model?->woo_id,
            'payload'       => $payload ?: null,
            'user_id'       => Auth::id(),
        ]);
    }
}
