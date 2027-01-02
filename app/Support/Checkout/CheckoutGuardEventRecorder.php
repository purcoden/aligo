<?php

namespace App\Support\Checkout;

use App\Models\CheckoutGuardEvent;
use App\Support\Registration\ClientKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Pencatat histori permanen kejadian Checkout Velocity Guard ke database.
 *
 * - Terpisah sepenuhnya dari counter real-time Redis (tidak pernah mengubah,
 *   menghapus, atau memanipulasi key Redis).
 * - Seluruh identifier (IP, perangkat, target) dimasking atau dipseudonimkan
 *   (hash pendek 16 hex) sehingga tidak menyimpan token perangkat mentah,
 *   secret, atau PII pelanggan.
 * - Dieksekusi non-blocking melalui defer() dan dibungkus try/catch sehingga
 *   kegagalan pencatatan TIDAK PERNAH memperlambat atau menggagalkan checkout.
 */
class CheckoutGuardEventRecorder
{
    public function recordDeferred(
        Request $request,
        string $eventType,
        ?string $limiter = null,
        ?string $target = null,
        int $retryAfter = 0,
        int $httpStatus = 200,
        bool $isAuthenticated = false,
        ?string $serviceCode = null
    ): void {
        $ip = ClientKey::ip($request);
        $device = ClientKey::device($request);

        $payload = [
            'event_type'       => $eventType,
            'limiter'          => $limiter,
            'ip_masked'        => self::maskIp($ip),
            'ip_hash'          => self::pseudonym('ip', $ip),
            'device_hash'      => ($device !== null && $device !== '') ? self::pseudonym('dev', $device) : null,
            'target_masked'    => self::maskTarget($target),
            'target_hash'      => ($target !== null && trim($target) !== '') ? self::pseudonym('tgt', trim($target)) : null,
            'retry_after'      => max(0, $retryAfter),
            'http_status'      => $httpStatus,
            'is_authenticated' => $isAuthenticated,
            'service_code'     => $serviceCode !== null ? mb_substr(trim($serviceCode), 0, 64) : null,
            'occurred_at'      => now(),
            'created_at'       => now(),
        ];

        defer(function () use ($payload) {
            $this->persist($payload);
        }, always: true);
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function persist(array $payload): void
    {
        try {
            $suspected = false;
            if (($payload['event_type'] ?? null) === CheckoutGuardEvent::TYPE_BLOCKED) {
                $suspected = $this->detectPotentialFalsePositive(
                    (string) ($payload['ip_hash'] ?? ''),
                    $payload['device_hash'] ?? null,
                    $payload['target_hash'] ?? null,
                    $payload['limiter'] ?? null,
                    (bool) ($payload['is_authenticated'] ?? false)
                );
            }

            $payload['false_positive_suspected'] = $suspected;
            CheckoutGuardEvent::create($payload);
        } catch (Throwable $e) {
            Log::warning('checkout_guard.event_persist_failed', [
                'event_type' => $payload['event_type'] ?? null,
                'error'      => $e->getMessage(),
            ]);
        }
    }

    /**
     * Heuristik read-only untuk menandai indikasi false-positive agar mudah ditelusuri admin:
     * - Pelanggan terautentikasi yang baru saja memiliki checkout berhasil di jendela 15 menit, ATAU
     * - IP/perangkat yang dibatasi namun dalam 15 menit terakhir melayani >= 2 target berbeda
     *   (indikasi IP bersama / Wi-Fi publik / CGNAT / reseller sah), ATAU
     * - IP/perangkat memiliki >= 2 checkout gagal sebelumnya (mis. salah voucher/gangguan provider).
     */
    private function detectPotentialFalsePositive(
        string $ipHash,
        ?string $deviceHash,
        ?string $targetHash,
        ?string $limiter,
        bool $isAuthenticated
    ): bool {
        $windowStart = now()->subSeconds(max(60, (int) config('checkout.velocity.ttl_seconds', 900)));

        $recent = CheckoutGuardEvent::query()
            ->where('occurred_at', '>=', $windowStart)
            ->where(function ($q) use ($ipHash, $deviceHash) {
                $q->where('ip_hash', $ipHash);
                if ($deviceHash !== null) {
                    $q->orWhere('device_hash', $deviceHash);
                }
            })
            ->get(['event_type', 'target_hash']);

        $allowedCount = $recent->where('event_type', CheckoutGuardEvent::TYPE_ALLOWED)->count();
        $failedCount = $recent->where('event_type', CheckoutGuardEvent::TYPE_CHECKOUT_FAILED)->count();
        $distinctTargets = $recent->pluck('target_hash')->filter()->unique()->count();

        if ($failedCount >= 2) {
            return true;
        }

        if ($limiter === CheckoutGuardEvent::LIMITER_IP && $distinctTargets >= 2 && $allowedCount >= 1) {
            return true;
        }

        if ($isAuthenticated && $allowedCount >= 2) {
            return true;
        }

        return false;
    }

    public static function maskIp(string $ip): string
    {
        $ip = trim($ip);
        if ($ip === '') {
            return 'unknown';
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $ip);
            return "{$parts[0]}.{$parts[1]}.{$parts[2]}.xxx";
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $parts = explode(':', $ip);
            $prefix = implode(':', array_slice($parts, 0, 3));
            return $prefix . ':xxxx::';
        }

        return 'masked';
    }

    public static function maskTarget(?string $target): ?string
    {
        $t = trim((string) $target);
        if ($t === '') {
            return null;
        }

        $len = mb_strlen($t);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }

        return mb_substr($t, 0, 3) . '***' . mb_substr($t, -2);
    }

    public static function pseudonym(string $namespace, string $raw): string
    {
        $salt = (string) config('app.key', 'aligo-guard');
        return substr(hash_hmac('sha256', $namespace . '|' . $raw, $salt), 0, 16);
    }
}
