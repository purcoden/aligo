<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Identitas klien untuk batas "1 IP = 1 pembelian Flash Sale".
 *
 * Satu-satunya sumber IP adalah $request->ip() (Laravel/Symfony TrustProxies):
 * X-Forwarded-For hanya dipercaya bila REMOTE_ADDR termasuk proxy tepercaya
 * (config/trustedproxies.php). Header mentah tidak pernah dibaca di sini.
 *
 * Yang disimpan hanya HMAC IP (kunci APP_KEY), bukan IP mentah.
 */
class FlashSaleIp
{
    /**
     * @return string|null HMAC IP, atau null bila batas tidak berlaku/tidak bisa
     *                     dipercaya (dimatikan, IP tidak valid, atau IP proxy).
     */
    public static function hashFor(?string $ip): ?string
    {
        if (!config('flash_sale.ip_limit.enabled', true) || $ip === null || $ip === '') {
            return null;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        if (!config('flash_sale.ip_limit.allow_private', false) && self::isProxyAddress($ip)) {
            // ip() berisi IP edge Cloudflare / proxy lokal: tanda TRUSTED_PROXIES belum
            // benar. Memberlakukan batas di sini berarti SEMUA pembeli berbagi satu jatah.
            if (Cache::add('flash-sale-ip-proxy-warning', 1, now()->addHour())) {
                Log::warning('Batas 1 IP Flash Sale tidak diberlakukan: request->ip() berisi IP proxy/privat ('
                    . $ip . '). Set TRUSTED_PROXIES=cloudflare,private di .env produksi.');
            }

            return null;
        }

        return hash_hmac('sha256', self::normalize($ip), (string) config('app.key'));
    }

    /** Rentang Cloudflare + privat/loopback (config/trustedproxies.php). */
    public static function isProxyAddress(string $ip): bool
    {
        $ranges = array_merge(
            (array) config('trustedproxies.private', []),
            (array) config('trustedproxies.cloudflare', []),
        );

        return $ranges !== [] && IpUtils::checkIp($ip, $ranges);
    }

    /**
     * IPv4 apa adanya; IPv4-mapped IPv6 jadi IPv4; IPv6 disatukan per /64 (satu
     * pelanggan rumahan biasanya memegang seluruh /64, jadi berputar di dalamnya
     * tidak boleh menghasilkan jatah baru).
     */
    public static function normalize(string $ip): string
    {
        $packed = @inet_pton($ip);

        if ($packed === false || strlen($packed) !== 16) {
            return $ip;
        }

        if (str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
            return (string) inet_ntop(substr($packed, 12));
        }

        return inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8)) . '/64';
    }
}
