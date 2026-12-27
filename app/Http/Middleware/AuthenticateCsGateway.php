<?php

namespace App\Http\Middleware;

use App\Services\CsGateway\CsGatewayAuditLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware autentikasi & isolasi khusus layanan AI CS Gateway.
 *
 * Jaminan keamanan:
 * 1. Paksa respons JSON (cegah redirect HTML 302 bila klien tidak kirim Accept header).
 * 2. Fail-closed bila CS_GATEWAY_ENABLED=false atau token kosong / < 32 char / entropi rendah.
 * 3. Hanya menerima metode read-only (GET dan POST untuk lookup ber-body).
 * 4. Batasi ukuran body request (cegah payload DoS).
 * 5. Tolak request yang melalui proxy publik / Cloudflare (header X-Forwarded-For,
 *    Forwarded, X-Real-IP, CF-Connecting-IP, CF-Ray) & verifikasi REMOTE_ADDR
 *    maupun request->ip() terhadap IP/CIDR allowlist via Symfony IpUtils::checkIp().
 * 6. Rate limiting pra-autentikasi (anti brute-force token & log flooding) dan
 *    rate limiting global dinamis sesuai config('cs_gateway.rate_limits.global_per_minute').
 * 7. Verifikasi token timing-safe menggunakan hash_equals().
 * 8. Header keamanan anti-cache & audit trail tanpa menyimpan token atau PII.
 */
class AuthenticateCsGateway
{
    /** @var array<int, string> */
    private const PROXY_HEADERS = [
        'CF-Ray',
        'CF-Connecting-IP',
        'X-Forwarded-For',
        'Forwarded',
        'X-Real-IP',
    ];

    public function __construct(private readonly CsGatewayAuditLogger $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = microtime(true);
        $requestId = (string) Str::uuid();
        $request->attributes->set('cs_gateway_request_id', $requestId);
        $request->attributes->set('cs_gateway_started_at', $startedAt);

        // Paksa JSON agar error validasi / exception tidak pernah memicu redirect HTML.
        $request->headers->set('Accept', 'application/json');

        if (! (bool) config('cs_gateway.enabled', false)) {
            return $this->deny($request, 503, 'CS Gateway belum diaktifkan.', 'gateway_disabled', $startedAt);
        }

        $configuredToken = (string) config('cs_gateway.token', '');
        $minLength = max(32, (int) config('cs_gateway.min_token_length', 32));
        $minUnique = max(8, (int) config('cs_gateway.min_token_unique_chars', 10));

        if ($configuredToken === ''
            || strlen($configuredToken) < $minLength
            || count(array_unique(str_split($configuredToken))) < $minUnique) {
            return $this->deny($request, 503, 'CS Gateway belum terkonfigurasi dengan aman.', 'gateway_misconfigured', $startedAt);
        }

        if (! in_array(strtoupper($request->method()), ['GET', 'POST'], true)) {
            return $this->deny($request, 405, 'Metode HTTP tidak diizinkan pada CS Gateway read-only.', 'method_not_allowed', $startedAt);
        }

        // Batas ukuran body untuk mencegah payload DoS sebelum parsing/validasi.
        $maxBodyBytes = max(1024, (int) config('cs_gateway.max_body_bytes', 8192));
        $contentLength = (int) $request->header('Content-Length', 0);
        if ($contentLength > $maxBodyBytes || strlen((string) $request->getContent()) > $maxBodyBytes) {
            return $this->deny($request, 413, 'Ukuran payload melebihi batas CS Gateway.', 'payload_too_large', $startedAt);
        }

        // Rate limit khusus kegagalan auth/IP (anti brute-force token & log flooding DoS).
        $remoteAddr = trim((string) ($request->server('REMOTE_ADDR') ?? ''));
        $effectiveIp = $remoteAddr !== '' ? $remoteAddr : (string) $request->ip();
        $authFailKey = 'cs-gateway:auth-fail:' . sha1($effectiveIp);
        $authFailLimit = max(1, (int) config('cs_gateway.rate_limits.auth_failure_per_ip_per_minute', 20));

        if (RateLimiter::tooManyAttempts($authFailKey, $authFailLimit)) {
            $retryAfter = RateLimiter::availableIn($authFailKey);

            return $this->deny(
                $request,
                429,
                "Terlalu banyak percobaan gagal pada CS Gateway. Coba lagi dalam {$retryAfter} detik.",
                'rate_limited',
                $startedAt,
                ['Retry-After' => (string) $retryAfter]
            );
        }

        // Tolak request yang membawa header proxy/Cloudflare (anti IP spoofing lewat proxy publik).
        if ((bool) config('cs_gateway.reject_proxied_requests', true) && $this->hasProxyHeaders($request)) {
            RateLimiter::hit($authFailKey, 60);

            return $this->deny($request, 403, 'Akses CS Gateway melalui proxy publik ditolak.', 'proxied_access_denied', $startedAt);
        }

        // Verifikasi REMOTE_ADDR soket langsung DAN request->ip() terhadap IP/CIDR allowlist.
        $allowedIps = (array) config('cs_gateway.allowed_ips', ['127.0.0.1', '::1']);
        $resolvedIp = (string) $request->ip();

        if (! $this->ipAllowed($remoteAddr, $allowedIps) || ! $this->ipAllowed($resolvedIp, $allowedIps)) {
            RateLimiter::hit($authFailKey, 60);

            return $this->deny($request, 403, 'Akses CS Gateway ditolak dari alamat IP ini.', 'ip_denied', $startedAt);
        }

        $providedToken = $this->extractToken($request);

        if ($providedToken === '' || ! hash_equals($configuredToken, $providedToken)) {
            RateLimiter::hit($authFailKey, 60);

            return $this->deny($request, 401, 'Autentikasi CS Gateway tidak valid.', 'auth_failed', $startedAt);
        }

        // Rate limit global dinamis mengikuti config('cs_gateway.rate_limits.global_per_minute').
        $globalLimit = max(1, (int) config('cs_gateway.rate_limits.global_per_minute', 60));
        $globalKey = 'cs-gateway:global:' . sha1($effectiveIp);

        if (RateLimiter::tooManyAttempts($globalKey, $globalLimit)) {
            $retryAfter = RateLimiter::availableIn($globalKey);

            return $this->deny(
                $request,
                429,
                "Batas permintaan CS Gateway tercapai. Coba lagi dalam {$retryAfter} detik.",
                'rate_limited',
                $startedAt,
                ['Retry-After' => (string) $retryAfter]
            );
        }

        RateLimiter::hit($globalKey, 60);

        /** @var Response $response */
        $response = $next($request);

        $this->applySecurityHeaders($response, $requestId);

        if (! $request->attributes->get('cs_gateway_audit_logged', false)) {
            $status = $response->getStatusCode();
            $outcome = match (true) {
                $status === 429 => 'rate_limited',
                $status === 422 => 'validation_failed',
                $status === 404 => 'not_found',
                $status >= 500 => 'server_error',
                $status >= 400 => 'client_error',
                default => 'allowed',
            };
            $this->audit->record($request, $status, $outcome, null, [], $startedAt);
        }

        return $response;
    }

    private function hasProxyHeaders(Request $request): bool
    {
        foreach (self::PROXY_HEADERS as $header) {
            if ($request->headers->has($header)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<int, string> $allowedIps */
    private function ipAllowed(string $ip, array $allowedIps): bool
    {
        if ($ip === '' || $allowedIps === [] || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        // Normalisasi IPv4-mapped IPv6 (mis. ::ffff:127.0.0.1 -> 127.0.0.1)
        if (str_starts_with(strtolower($ip), '::ffff:')) {
            $mapped = substr($ip, 7);
            if (filter_var($mapped, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                $ip = $mapped;
            }
        }

        return IpUtils::checkIp($ip, $allowedIps);
    }

    private function extractToken(Request $request): string
    {
        $bearer = trim((string) $request->bearerToken());

        if ($bearer !== '') {
            return $bearer;
        }

        return trim((string) $request->header('X-CS-Gateway-Token', ''));
    }

    /** @param array<string, string> $extraHeaders */
    private function deny(
        Request $request,
        int $status,
        string $message,
        string $outcome,
        float $startedAt,
        array $extraHeaders = [],
    ): Response {
        $requestId = (string) $request->attributes->get('cs_gateway_request_id', '');
        $request->attributes->set('cs_gateway_audit_logged', true);
        $this->audit->record($request, $status, $outcome, null, [], $startedAt);

        $response = response()->json([
            'ok' => false,
            'error' => [
                'code' => strtoupper($outcome),
                'message' => $message,
            ],
            'meta' => [
                'request_id' => $requestId,
                'read_only' => true,
            ],
        ], $status, $extraHeaders);

        $this->applySecurityHeaders($response, $requestId);

        return $response;
    }

    private function applySecurityHeaders(Response $response, string $requestId): void
    {
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('X-CS-Gateway-Read-Only', 'true');
        if ($requestId !== '') {
            $response->headers->set('X-CS-Gateway-Request-Id', $requestId);
        }
    }
}
