<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CatalogSyncRun extends Model
{
    protected $fillable = [
        'provider', 'mode', 'status', 'source', 'triggered_by', 'trigger', 'fetched', 'created', 'updated',
        'failed_rows', 'summary', 'error', 'started_at', 'finished_at',
    ];

    protected $casts = [
        'summary' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    /** Sinkronisasi terakhir yang benar-benar menulis katalog dan berhasil. */
    public static function lastApplied(string $provider = 'digiflazz'): ?self
    {
        return static::where('provider', $provider)->where('mode', 'apply')->where('status', 'success')->orderByDesc('finished_at')->first();
    }
}
