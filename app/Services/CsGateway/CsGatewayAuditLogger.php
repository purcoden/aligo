<?php

namespace App\Services\CsGateway;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Audit trail khusus CS Gateway ke channel log terpisah (cs_gateway).
 *
 * Prinsip privasi ketat:
 * - Tidak pernah mencatat Bearer token / X-CS-Gateway-Token.
 * - Tidak pernah mencatat email, nomor WhatsApp, password, atau hasil fulfillment mentah.
 * - Nomor referensi transaksi dicatat dalam bentuk hash SHA256 singkat (16 hex).
 */
class CsGatewayAuditLogger
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function record(
        Request $request,
        int $statusCode,
        string $outcome,
        ?string $reference = null,
        array $context = [],
        ?float $startedAt = null,
    ): void {
        $channel = (string) config('cs_gateway.log_channel', 'cs_gateway');
        $requestId = (string) $request->attributes->get('cs_gateway_request_id', '');
        $latencyMs = $startedAt !== null ? round((microtime(true) - $startedAt) * 1000, 2) : null;

        $payload = array_filter([
            'request_id' => $requestId !== '' ? $requestId : null,
            'endpoint' => '/' . ltrim($request->path(), '/'),
            'method' => $request->method(),
            'client_ip' => $request->ip(),
            'status' => $statusCode,
            'outcome' => $outcome,
            'reference_hash' => $reference !== null && trim($reference) !== ''
                ? substr(hash('sha256', mb_strtolower(trim($reference))), 0, 16)
                : null,
            'latency_ms' => $latencyMs,
            'meta' => $this->sanitizeContext($context),
        ], static fn ($value) => $value !== null && $value !== []);

        $level = match (true) {
            in_array($outcome, ['auth_failed', 'ip_denied', 'injection_blocked', 'ownership_denied', 'rate_limited'], true) => 'warning',
            $statusCode >= 500 => 'error',
            default => 'info',
        };

        Log::channel($channel)->log($level, 'cs_gateway.audit', $payload);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function sanitizeContext(array $context): array
    {
        $blockedKeys = [
            'token', 'authorization', 'password', 'secret', 'api_key',
            'contact', 'email', 'phone', 'customer_email', 'customer_phone',
            'result_payload', 'provider_sn', 'note',
        ];

        $clean = [];

        foreach ($context as $key => $value) {
            $lowerKey = strtolower((string) $key);

            if (in_array($lowerKey, $blockedKeys, true)) {
                $clean[$key] = '[REDACTED]';
                continue;
            }

            if (is_string($value)) {
                $clean[$key] = mb_substr($value, 0, 120);
            } elseif (is_scalar($value) || is_null($value)) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
