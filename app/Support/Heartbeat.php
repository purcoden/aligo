<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Denyut sederhana untuk proses terjadwal (reconcile, antrean email).
 * Ditulis tiap proses berjalan; ops:watchdog membacanya dan memberi tahu
 * admin bila salah satunya berhenti. Disimpan di cache (database di
 * produksi, jadi tahan restart) — bukan tabel baru.
 */
class Heartbeat
{
    public const DUITKU_RECONCILE    = 'duitku-reconcile';
    public const VIP_PAID         = 'vipayment-paid';
    public const VIP_STATUS       = 'vipayment-status';
    public const DIGIFLAZZ_RECONCILE = 'digiflazz-reconcile';
    public const DIGIFLAZZ_RECOVERY  = 'digiflazz-recovery';
    public const QUEUE_WORKER     = 'queue-worker';

    public static function beat(string $name): void
    {
        try {
            Cache::forever("heartbeat:{$name}", Carbon::now()->timestamp);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function last(string $name): ?Carbon
    {
        try {
            $ts = Cache::get("heartbeat:{$name}");
        } catch (Throwable) {
            return null;
        }

        return is_numeric($ts) ? Carbon::createFromTimestamp((int) $ts, config('app.timezone')) : null;
    }
}
