<?php

namespace App\Support\Checkout;

use App\Support\Registration\ClientKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Penjaga kecepatan (velocity guard) pembuatan invoice unpaid/pending pada
 * endpoint /checkout.
 *
 * - Menggunakan Laravel RateLimiter (Redis di Production) dengan TTL otomatis
 *   sehingga pemulihan berjalan mandiri tanpa intervensi manual.
 * - Tiga bucket terpisah:
 *   1) per IP (default 8 / 15 menit)
 *   2) per perangkat via cookie ClientKey (default 8 / 15 menit)
 *   3) per kombinasi target transaksi + IP (default 5 / 15 menit) — mencegah
 *      penyerang mengunci target milik pelanggan sah dari IP berbeda.
 * - Log hanya mencatat nama bucket & IP (tanpa PII, nomor tujuan, email, atau secret).
 */
class CheckoutVelocityGuard
{
    /**
     * Periksa apakah permintaan checkout baru masih dalam batas wajar.
     *
     * @return array{blocked: bool, retry_after: int, limiter: ?string}
     */
    public function check(Request $request, ?string $target): array
    {
        if (! (bool) config('checkout.velocity.enabled', true)) {
            return ['blocked' => false, 'retry_after' => 0, 'limiter' => null];
        }

        foreach ($this->buckets($request, $target) as [$key, $max, $name]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $retryAfter = max(1, (int) RateLimiter::availableIn($key));

                Log::warning('checkout.velocity_limited', [
                    'limiter'     => $name,
                    'ip'          => ClientKey::ip($request),
                    'retry_after' => $retryAfter,
                ]);

                return [
                    'blocked'     => true,
                    'retry_after' => $retryAfter,
                    'limiter'     => $name,
                ];
            }
        }

        return ['blocked' => false, 'retry_after' => 0, 'limiter' => null];
    }

    /**
     * Catat percobaan pembuatan invoice baru ke seluruh bucket velocity.
     */
    public function hit(Request $request, ?string $target): void
    {
        if (! (bool) config('checkout.velocity.enabled', true)) {
            return;
        }

        $ttl = max(60, (int) config('checkout.velocity.ttl_seconds', 900));

        foreach ($this->buckets($request, $target) as [$key]) {
            RateLimiter::hit($key, $ttl);
        }
    }

    /**
     * Bersihkan seluruh bucket velocity (mis. setelah pembayaran terkonfirmasi
     * atau untuk pemulihan manual/otomatis).
     */
    public function clear(Request $request, ?string $target): void
    {
        foreach ($this->buckets($request, $target) as [$key]) {
            RateLimiter::clear($key);
        }
    }

    /**
     * @return array<int, array{0: string, 1: int, 2: string}>
     */
    private function buckets(Request $request, ?string $target): array
    {
        $ip     = ClientKey::ip($request);
        $ipHash = sha1($ip);
        $device = ClientKey::device($request);
        $normTarget = trim((string) $target);

        $buckets = [
            ['checkout-vel:ip:' . $ipHash, max(1, (int) config('checkout.velocity.ip_max', 8)), 'ip'],
        ];

        if ($device !== null && $device !== '') {
            $buckets[] = ['checkout-vel:dev:' . sha1($device), max(1, (int) config('checkout.velocity.device_max', 8)), 'device'];
        }

        if ($normTarget !== '') {
            $buckets[] = [
                'checkout-vel:target-ip:' . sha1($normTarget . '|' . $ipHash),
                max(1, (int) config('checkout.velocity.target_ip_max', 5)),
                'target_ip',
            ];
        }

        return $buckets;
    }
}
