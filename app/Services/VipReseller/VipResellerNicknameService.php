<?php

namespace App\Services\VipReseller;

use App\Services\Vipayment\VipaymentRejectedException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

/**
 * Service khusus pengecekan nickname game via VIP Reseller (`POST /game-feature`, `type=get-nickname`).
 * Terpisah sepenuhnya dari Digiflazz (fulfillment) dan tidak pernah melakukan transaksi pembelian.
 */
class VipResellerNicknameService
{
    public static function isEnabled(): bool
    {
        return (bool) config('vip_reseller.enabled', false)
            && trim((string) config('vip_reseller.api_id', '')) !== ''
            && trim((string) config('vip_reseller.api_key', '')) !== '';
    }

    public static function isGameActive(string $gameCode): bool
    {
        if (! self::isEnabled()) {
            return false;
        }

        $active = (array) config('vip_reseller.active_games', []);

        return in_array(strtolower(trim($gameCode)), $active, true);
    }

    /**
     * Simpan bukti validasi nickname di server (maks. 5 menit), terikat ke sesi/IP + game + target + zone.
     * Tidak bisa dimanipulasi dari frontend.
     */
    public function rememberVerified(string $ownerKey, string $gameCode, string $target, ?string $zone, string $nickname): void
    {
        $ttl = max(60, min(300, (int) config('vip_reseller.verify_ttl', 300)));
        \Illuminate\Support\Facades\Cache::put(
            $this->verificationCacheKey($ownerKey, $gameCode, $target, $zone),
            ['nickname' => $nickname, 'verified_at' => now()->timestamp],
            $ttl
        );
    }

    /** Periksa apakah (game, target, zone) telah lolos validasi dalam 5 menit terakhir untuk pemilik sesi ini. */
    public function hasValidVerification(string $ownerKey, string $gameCode, string $target, ?string $zone): bool
    {
        $entry = \Illuminate\Support\Facades\Cache::get(
            $this->verificationCacheKey($ownerKey, $gameCode, $target, $zone)
        );

        return is_array($entry) && ! empty($entry['nickname']);
    }

    public static function ownerKeyFromRequest(\Illuminate\Http\Request $request): string
    {
        $sid = $request->hasSession() ? (string) $request->session()->getId() : '';

        return $sid !== '' ? 's:' . $sid : 'ip:' . (string) $request->ip();
    }

    private function verificationCacheKey(string $ownerKey, string $gameCode, string $target, ?string $zone): string
    {
        $raw = implode('|', [
            trim($ownerKey),
            strtolower(trim($gameCode)),
            trim($target),
            trim((string) ($zone ?? '')),
        ]);

        return 'vip_reseller_nick_ok:' . hash_hmac('sha256', $raw, (string) config('app.key'));
    }

    /**
     * @return array{nickname: string, country: ?string}
     *
     * @throws InvalidArgumentException    bila input game code / target tidak valid
     * @throws VipaymentRejectedException  bila VIP Reseller menjawab ID tidak ditemukan
     * @throws RuntimeException            bila service nonaktif, timeout, atau error HTTP
     */
    public function lookup(string $gameCode, string $target, ?string $zone = null): array
    {
        if (! self::isEnabled()) {
            throw new RuntimeException('Layanan cek nickname VIP Reseller sedang nonaktif atau belum dikonfigurasi.');
        }

        $gameCode = trim($gameCode);
        $target = trim($target);
        $zone = $zone !== null ? trim($zone) : null;

        if ($gameCode === '' || ! preg_match('/^[a-z0-9\-_]{2,64}$/i', $gameCode)) {
            throw new InvalidArgumentException('Kode game tidak valid.');
        }

        if ($target === '' || strlen($target) > 64) {
            throw new InvalidArgumentException('User ID tidak valid.');
        }

        if ($zone !== null && strlen($zone) > 64) {
            throw new InvalidArgumentException('Zone/Server ID tidak valid.');
        }

        // Cache hasil lookup valid (TTL 5 menit) agar cek ulang ID yang sama tidak
        // memicu rate-limit 5 detik per-IP milik VIP Reseller.
        $lookupCacheKey = 'vip_reseller_nick_res:' . sha1(strtolower($gameCode) . '|' . $target . '|' . (string) ($zone ?? ''));
        $cached = \Illuminate\Support\Facades\Cache::get($lookupCacheKey);
        if (is_array($cached) && ! empty($cached['nickname'])) {
            return [
                'nickname' => (string) $cached['nickname'],
                'country'  => isset($cached['country']) && is_string($cached['country']) && trim($cached['country']) !== ''
                    ? trim($cached['country'])
                    : null,
            ];
        }

        $apiId = trim((string) config('vip_reseller.api_id'));
        $apiKey = trim((string) config('vip_reseller.api_key'));
        $baseUrl = rtrim((string) config('vip_reseller.base_url', 'https://vip-reseller.co.id/api'), '/');
        $endpoint = str_ends_with($baseUrl, '/api') ? "{$baseUrl}/game-feature" : "{$baseUrl}/api/game-feature";
        $timeout = max(2, min(15, (int) config('vip_reseller.timeout', 8)));

        $payload = [
            'key'    => $apiKey,
            'sign'   => md5($apiId . $apiKey),
            'type'   => 'get-nickname',
            'code'   => $gameCode,
            'target' => $target,
        ];

        if ($zone !== null && $zone !== '') {
            $payload['additional_target'] = $zone;
        }

        $options = ['force_ip_resolve' => 'v4'];
        if (empty(ini_get('curl.cainfo')) && empty(ini_get('openssl.cafile'))) {
            foreach (['C:\\Program Files\\Git\\mingw64\\etc\\ssl\\certs\\ca-bundle.crt', 'C:\\php\\extras\\ssl\\cacert.pem'] as $caPath) {
                if (is_file($caPath)) {
                    $options['verify'] = $caPath;
                    break;
                }
            }
        }

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->withOptions($options)
                ->timeout($timeout)
                ->connectTimeout(min(5, $timeout))
                ->post($endpoint, $payload);
        } catch (ConnectionException) {
            throw new RuntimeException('Koneksi ke layanan cek nickname timed out.');
        }

        if (! $response->successful()) {
            throw new RuntimeException(sprintf('Layanan cek nickname membalas HTTP %d.', $response->status()));
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new RuntimeException('Respons layanan cek nickname tidak valid.');
        }

        if (($json['result'] ?? false) !== true) {
            $msg = is_string($json['message'] ?? null) ? $this->redact($json['message'], $apiId, $apiKey) : 'Nickname tidak ditemukan.';

            if (self::isRateLimitMessage($msg) || self::isOperationalErrorMessage($msg)) {
                throw new RuntimeException($msg);
            }

            throw new VipaymentRejectedException($msg);
        }

        $nickname = trim((string) ($json['data'] ?? ''));
        if ($nickname === '') {
            throw new VipaymentRejectedException('Nickname tidak ditemukan.');
        }

        $country = data_get($json, 'country.name');
        $resolved = [
            'nickname' => $nickname,
            'country'  => is_string($country) && trim($country) !== '' ? trim($country) : null,
        ];

        $cacheTtl = max(60, min(300, (int) config('vip_reseller.verify_ttl', 300)));
        \Illuminate\Support\Facades\Cache::put($lookupCacheKey, $resolved, $cacheTtl);

        return $resolved;
    }

    public static function isRateLimitMessage(string $message): bool
    {
        $lower = mb_strtolower($message);

        return str_contains($lower, 'terlalu banyak request')
            || str_contains($lower, 'too many request')
            || str_contains($lower, 'rate limit')
            || str_contains($lower, 'coba lagi dalam');
    }

    public static function extractRetryAfterSeconds(string $message): ?int
    {
        if (preg_match('/(\d+)\s*(?:detik|second|sec|s\b)/i', $message, $m)) {
            return max(1, min(15, (int) $m[1]));
        }

        return self::isRateLimitMessage($message) ? 5 : null;
    }

    public static function isOperationalErrorMessage(string $message): bool
    {
        $lower = mb_strtolower($message);

        foreach ([
            'tidak diizinkan',
            'not allowed',
            'whitelist',
            'maintenance',
            'gangguan',
            'timeout',
            'timed out',
            'server sibuk',
            'service unavailable',
            'api key',
            'invalid sign',
            'saldo',
        ] as $needle) {
            if (str_contains($lower, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function redact(string $message, string $apiId, string $apiKey): string
    {
        return str_replace([$apiKey, $apiId], ['[REDACTED]', '[REDACTED]'], $message);
    }
}
