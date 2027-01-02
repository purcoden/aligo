<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CheckoutGuardEvent;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\View\View;
use Throwable;

class CheckoutGuardController extends Controller
{
    public function index(Request $request): View
    {
        $period = (string) $request->query('period', '7d');
        if (! in_array($period, ['24h', '7d', '30d', 'all'], true)) {
            $period = '7d';
        }

        $limiter = (string) $request->query('limiter', 'all');
        if (! in_array($limiter, ['all', 'ip', 'device', 'target_ip'], true)) {
            $limiter = 'all';
        }

        $eventType = (string) $request->query('event_type', 'all');
        if (! in_array($eventType, ['all', 'blocked', 'allowed', 'idempotent_replay', 'checkout_failed'], true)) {
            $eventType = 'all';
        }

        $fpOnly = $request->boolean('fp_only');

        $since = match ($period) {
            '24h'   => now()->subHours(24),
            '7d'    => now()->subDays(7),
            '30d'   => now()->subDays(30),
            default => null,
        };

        $baseQuery = CheckoutGuardEvent::query();
        if ($since !== null) {
            $baseQuery->where('occurred_at', '>=', $since);
        }

        // Statistik agregat nyata dari database histori
        $totalEvents = (clone $baseQuery)->count();
        $totalAllowed = (clone $baseQuery)->where('event_type', CheckoutGuardEvent::TYPE_ALLOWED)->count();
        $totalBlocked = (clone $baseQuery)->where('event_type', CheckoutGuardEvent::TYPE_BLOCKED)->count();
        $totalReplay = (clone $baseQuery)->where('event_type', CheckoutGuardEvent::TYPE_IDEMPOTENT_REPLAY)->count();
        $totalFailed = (clone $baseQuery)->where('event_type', CheckoutGuardEvent::TYPE_CHECKOUT_FAILED)->count();

        $blockedQuery = (clone $baseQuery)->where('event_type', CheckoutGuardEvent::TYPE_BLOCKED);
        $uniqueBlockedIps = (clone $blockedQuery)->distinct('ip_hash')->count('ip_hash');
        $uniqueBlockedDevices = (clone $blockedQuery)->whereNotNull('device_hash')->distinct('device_hash')->count('device_hash');
        $suspectedFpCount = (clone $blockedQuery)->where('false_positive_suspected', true)->count();

        $reasonBreakdown = [
            'ip'        => (clone $blockedQuery)->where('limiter', CheckoutGuardEvent::LIMITER_IP)->count(),
            'device'    => (clone $blockedQuery)->where('limiter', CheckoutGuardEvent::LIMITER_DEVICE)->count(),
            'target_ip' => (clone $blockedQuery)->where('limiter', CheckoutGuardEvent::LIMITER_TARGET_IP)->count(),
        ];

        // Grafik aktivitas per jam (24h) atau per hari (7d/30d/all) dari data nyata
        $chartSeries = $this->buildChartSeries($since, $period === '24h');

        // Indikator lonjakan pembatasan (informasional saja — tanpa auto-block/whitelist/ubah limit)
        $spikeAlert = $this->evaluateSpikeAlert();

        // Status real-time Redis (READ-ONLY: tidak pernah memodifikasi/menghapus key Redis)
        $redisRealtime = $this->inspectRedisRealtimeReadOnly();

        // Ringkasan false-positive yang dapat ditelusuri
        $falsePositiveCases = (clone $blockedQuery)
            ->where('false_positive_suspected', true)
            ->with('reviewer:id,name')
            ->orderByDesc('occurred_at')
            ->limit(15)
            ->get();

        // Query tabel riwayat dengan filter & pagination
        $eventsQuery = (clone $baseQuery)->with('reviewer:id,name');
        if ($limiter !== 'all') {
            $eventsQuery->where('limiter', $limiter);
        }
        if ($eventType !== 'all') {
            $eventsQuery->where('event_type', $eventType);
        }
        if ($fpOnly) {
            $eventsQuery->where('false_positive_suspected', true);
        }

        $events = $eventsQuery
            ->orderByDesc('occurred_at')
            ->paginate(20)
            ->withQueryString();

        // Audit log tindakan admin terkait Checkout Guard
        $auditLogs = ActivityLog::query()
            ->with('user:id,name')
            ->where('activity', 'like', 'CHECKOUT_GUARD%')
            ->latest('created_at')
            ->limit(15)
            ->get();

        $canReview = (bool) (auth()->user()?->hasAccess('roles', 'edit') ?? false);

        return view('admin.security.checkout-guard', [
            'period'             => $period,
            'limiter'            => $limiter,
            'eventType'          => $eventType,
            'fpOnly'             => $fpOnly,
            'summary'            => [
                'total_events'           => $totalEvents,
                'total_allowed'          => $totalAllowed,
                'total_blocked'          => $totalBlocked,
                'total_replay'           => $totalReplay,
                'total_failed'           => $totalFailed,
                'unique_blocked_ips'     => $uniqueBlockedIps,
                'unique_blocked_devices' => $uniqueBlockedDevices,
                'suspected_fp_count'     => $suspectedFpCount,
            ],
            'reasonBreakdown'    => $reasonBreakdown,
            'chartSeries'        => $chartSeries,
            'spikeAlert'         => $spikeAlert,
            'redisRealtime'      => $redisRealtime,
            'falsePositiveCases' => $falsePositiveCases,
            'events'             => $events,
            'auditLogs'          => $auditLogs,
            'canReview'          => $canReview,
        ]);
    }

    /**
     * Simpan catatan investigasi admin pada kejadian false-positive (hanya anotasi DB,
     * tidak mengubah/mereset counter Redis atau transaksi).
     */
    public function review(Request $request, CheckoutGuardEvent $event): RedirectResponse
    {
        $data = $request->validate([
            'false_positive_suspected' => ['required', 'boolean'],
            'false_positive_note'      => ['nullable', 'string', 'max:255'],
        ]);

        $event->update([
            'false_positive_suspected' => (bool) $data['false_positive_suspected'],
            'false_positive_note'      => isset($data['false_positive_note']) ? trim((string) $data['false_positive_note']) : null,
            'reviewed_by'              => auth()->id(),
            'reviewed_at'              => now(),
        ]);

        ActivityLog::create([
            'user_id'     => auth()->id(),
            'activity'    => 'CHECKOUT_GUARD_REVIEW',
            'description' => sprintf(
                'Meninjau event #%d (ip=%s, limiter=%s, suspected_fp=%s)%s',
                $event->id,
                $event->ip_masked ?? '-',
                $event->limiter ?? '-',
                $event->false_positive_suspected ? 'ya' : 'tidak',
                filled($event->false_positive_note) ? ': ' . $event->false_positive_note : ''
            ),
            'ip_address'  => $request->ip(),
        ]);

        return back()->with('success', 'Catatan tinjauan kejadian Checkout Guard berhasil disimpan.');
    }

    /**
     * @return array{labels: array<int, string>, allowed: array<int, int>, blocked: array<int, int>, replay: array<int, int>, granularity: string}
     */
    private function buildChartSeries(?Carbon $since, bool $hourly): array
    {
        $rows = CheckoutGuardEvent::query()
            ->when($since !== null, fn ($q) => $q->where('occurred_at', '>=', $since))
            ->get(['event_type', 'occurred_at']);

        $buckets = [];
        if ($hourly) {
            for ($i = 23; $i >= 0; $i--) {
                $dt = now()->subHours($i);
                $key = $dt->format('Y-m-d H:00');
                $buckets[$key] = ['label' => $dt->format('H:00'), 'allowed' => 0, 'blocked' => 0, 'replay' => 0];
            }
        } else {
            $days = $since !== null ? max(1, (int) $since->diffInDays(now())) : 14;
            $days = min($days, 30);
            for ($i = $days; $i >= 0; $i--) {
                $dt = now()->subDays($i);
                $key = $dt->format('Y-m-d');
                $buckets[$key] = ['label' => $dt->format('d M'), 'allowed' => 0, 'blocked' => 0, 'replay' => 0];
            }
        }

        foreach ($rows as $row) {
            if ($row->occurred_at === null) {
                continue;
            }
            $key = $hourly ? $row->occurred_at->format('Y-m-d H:00') : $row->occurred_at->format('Y-m-d');
            if (! isset($buckets[$key])) {
                $buckets[$key] = [
                    'label'   => $hourly ? $row->occurred_at->format('H:00') : $row->occurred_at->format('d M'),
                    'allowed' => 0,
                    'blocked' => 0,
                    'replay'  => 0,
                ];
            }

            if ($row->event_type === CheckoutGuardEvent::TYPE_ALLOWED) {
                $buckets[$key]['allowed']++;
            } elseif ($row->event_type === CheckoutGuardEvent::TYPE_BLOCKED) {
                $buckets[$key]['blocked']++;
            } elseif ($row->event_type === CheckoutGuardEvent::TYPE_IDEMPOTENT_REPLAY) {
                $buckets[$key]['replay']++;
            }
        }

        ksort($buckets);

        return [
            'granularity' => $hourly ? 'Per Jam (24 Jam Terakhir)' : 'Per Hari',
            'labels'      => array_values(array_column($buckets, 'label')),
            'allowed'     => array_values(array_column($buckets, 'allowed')),
            'blocked'     => array_values(array_column($buckets, 'blocked')),
            'replay'      => array_values(array_column($buckets, 'replay')),
        ];
    }

    /**
     * @return array{is_spike: bool, blocked_last_1h: int, avg_hourly_24h: float, severity: string, message: string}
     */
    private function evaluateSpikeAlert(): array
    {
        $blockedLast1h = CheckoutGuardEvent::query()
            ->where('event_type', CheckoutGuardEvent::TYPE_BLOCKED)
            ->where('occurred_at', '>=', now()->subHour())
            ->count();

        $blockedLast24h = CheckoutGuardEvent::query()
            ->where('event_type', CheckoutGuardEvent::TYPE_BLOCKED)
            ->where('occurred_at', '>=', now()->subHours(24))
            ->count();

        $avgHourly24h = round($blockedLast24h / 24, 2);
        $isSpike = $blockedLast1h >= 10 || ($avgHourly24h > 0 && $blockedLast1h >= max(5, (int) ceil($avgHourly24h * 3)));

        if ($isSpike) {
            return [
                'is_spike'        => true,
                'blocked_last_1h' => $blockedLast1h,
                'avg_hourly_24h'  => $avgHourly24h,
                'severity'        => $blockedLast1h >= 25 ? 'danger' : 'warning',
                'message'         => "Terdeteksi lonjakan pembatasan checkout ({$blockedLast1h} kejadian dalam 1 jam terakhir vs rata-rata {$avgHourly24h}/jam). Tinjau indikasi false positive sebelum mengambil keputusan manual. Sistem tidak mengubah limit atau memblokir otomatis.",
            ];
        }

        return [
            'is_spike'        => false,
            'blocked_last_1h' => $blockedLast1h,
            'avg_hourly_24h'  => $avgHourly24h,
            'severity'        => 'success',
            'message'         => "Aktivitas pembatasan normal ({$blockedLast1h} kejadian dalam 1 jam terakhir; rata-rata {$avgHourly24h}/jam dalam 24 jam). Tidak ada lonjakan abnormal.",
        ];
    }

    /**
     * Inspeksi READ-ONLY terhadap konfigurasi & jumlah counter aktif di Redis.
     * Tidak pernah mengubah, menghapus, atau memanipulasi key Redis.
     *
     * @return array{enabled: bool, ttl_seconds: int, ip_max: int, device_max: int, target_ip_max: int, cache_driver: string, active_keys_count: ?int, ip_keys: int, device_keys: int, target_ip_keys: int}
     */
    private function inspectRedisRealtimeReadOnly(): array
    {
        $driver = (string) config('cache.default', 'redis');
        $activeCount = null;
        $ipKeys = 0;
        $deviceKeys = 0;
        $targetIpKeys = 0;

        if ($driver === 'redis') {
            try {
                $redis = Redis::connection((string) config('cache.stores.redis.connection', 'cache'));
                $cursor = null;
                $seen = [];
                $iterations = 0;

                // Gunakan SCAN bertahap (read-only, non-blocking) maks 10 iterasi agar ringan
                do {
                    $res = $redis->scan($cursor, ['match' => '*checkout-vel:*', 'count' => 200]);
                    if (! is_array($res)) {
                        break;
                    }
                    $keys = $res;
                    foreach ($keys as $k) {
                        if (! is_string($k) || isset($seen[$k]) || str_ends_with($k, ':timer')) {
                            continue;
                        }
                        $seen[$k] = true;
                        if (str_contains($k, 'checkout-vel:ip:')) {
                            $ipKeys++;
                        } elseif (str_contains($k, 'checkout-vel:dev:')) {
                            $deviceKeys++;
                        } elseif (str_contains($k, 'checkout-vel:target-ip:')) {
                            $targetIpKeys++;
                        }
                    }
                    $iterations++;
                } while ($cursor !== 0 && $cursor !== '0' && $cursor !== null && $iterations < 10);

                $activeCount = count($seen);
            } catch (Throwable) {
                $activeCount = null;
            }
        }

        return [
            'enabled'           => (bool) config('checkout.velocity.enabled', true),
            'ttl_seconds'       => (int) config('checkout.velocity.ttl_seconds', 900),
            'ip_max'            => (int) config('checkout.velocity.ip_max', 8),
            'device_max'        => (int) config('checkout.velocity.device_max', 8),
            'target_ip_max'     => (int) config('checkout.velocity.target_ip_max', 5),
            'cache_driver'      => $driver,
            'active_keys_count' => $activeCount,
            'ip_keys'           => $ipKeys,
            'device_keys'       => $deviceKeys,
            'target_ip_keys'    => $targetIpKeys,
        ];
    }
}
