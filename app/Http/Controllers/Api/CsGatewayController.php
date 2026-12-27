<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CsGateway\CsGatewayAuditLogger;
use App\Services\CsGateway\CsGatewayInputGuard;
use App\Services\CsGateway\CsGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Controller Read-Only CS Gateway untuk AI Customer Service ALIGO.
 *
 * Seluruh endpoint:
 * - Di belakang middleware AuthenticateCsGateway (token + IP/CIDR allowlist + anti-proxy + read-only).
 * - Memvalidasi input secara eksplisit via Validator::make() agar setiap 422 selalu
 *   mengembalikan JSON seragam CS Gateway, ber-header keamanan, dan masuk audit log.
 * - Menyaring seluruh input lewat CsGatewayInputGuard (termasuk proteksi zero-width/bidi).
 * - Tidak pernah melakukan operasi tulis ke database bisnis, saldo, refund,
 *   pembayaran, harga, seller, atau fulfillment.
 */
class CsGatewayController extends Controller
{
    public function __construct(
        private readonly CsGatewayService $service,
        private readonly CsGatewayInputGuard $guard,
        private readonly CsGatewayAuditLogger $audit,
    ) {}

    public function health(Request $request): JsonResponse
    {
        return $this->ok($request, [
            'service' => 'aligo-cs-gateway',
            'version' => 'v1',
            'status' => 'healthy',
            'mode' => 'read_only',
            'capabilities' => [
                'catalog_read' => true,
                'payment_methods_read' => true,
                'faqs_read' => true,
                'policies_read' => true,
                'order_status_verified_read' => true,
                'complaint_guidance_read' => true,
                'automated_refund' => false,
                'financial_mutation' => false,
                'arbitrary_sql' => false,
            ],
        ]);
    }

    public function catalog(Request $request): JsonResponse
    {
        $validated = $this->validateOrFail($request, [
            'q' => ['nullable', 'string', 'max:100'],
            'kind' => ['nullable', 'string', Rule::in(['game', 'prepaid', 'social'])],
            'limit' => ['nullable', 'integer', 'min:1', 'max:25'],
        ]);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        if ($violation = $this->guard->detectViolation($validated['q'] ?? null)) {
            return $this->blockedInput($request, $violation, 'q');
        }

        $query = $this->guard->sanitize($validated['q'] ?? null, 100);
        $kind = $validated['kind'] ?? null;
        $limit = (int) ($validated['limit'] ?? 15);

        return $this->ok($request, $this->service->listCatalog($query, $kind, $limit));
    }

    public function catalogDetail(Request $request, string $slug): JsonResponse
    {
        if (preg_match('/^[a-z0-9\-]{1,120}$/i', $slug) !== 1) {
            return $this->error($request, 422, 'INVALID_SLUG', 'Format slug kategori produk tidak valid.');
        }

        $validated = $this->validateOrFail($request, [
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        if ($violation = $this->guard->detectViolation($validated['q'] ?? null)) {
            return $this->blockedInput($request, $violation, 'q');
        }

        $itemQuery = $this->guard->sanitize($validated['q'] ?? null, 100);
        $detail = $this->service->getCategoryDetail($slug, $itemQuery);

        if ($detail === null) {
            return $this->error($request, 404, 'CATEGORY_NOT_FOUND', 'Produk atau kategori tidak ditemukan pada katalog aktif ALIGO.');
        }

        return $this->ok($request, $detail);
    }

    public function paymentMethods(Request $request): JsonResponse
    {
        return $this->ok($request, $this->service->getActivePaymentMethods());
    }

    public function faqs(Request $request): JsonResponse
    {
        $validated = $this->validateOrFail($request, [
            'q' => ['nullable', 'string', 'max:120'],
            'topic' => ['nullable', 'string', Rule::in(['umum', 'pemesanan', 'pembayaran', 'pengiriman'])],
        ]);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        if ($violation = $this->guard->detectViolation($validated['q'] ?? null)) {
            return $this->blockedInput($request, $violation, 'q');
        }

        $query = $this->guard->sanitize($validated['q'] ?? null, 120);

        return $this->ok($request, $this->service->getFaqs($query, $validated['topic'] ?? null));
    }

    public function policies(Request $request): JsonResponse
    {
        $validated = $this->validateOrFail($request, [
            'section' => ['nullable', 'string', Rule::in(['refund', 'cancellation', 'order_verification_policy', 'support'])],
        ]);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        return $this->ok($request, $this->service->getPolicies($validated['section'] ?? null));
    }

    /**
     * Cek status pesanan & pembayaran (POST agar PII kontak tidak pernah masuk URL query/log).
     */
    public function orderStatus(Request $request): JsonResponse
    {
        $validated = $this->validateOrFail($request, [
            'reference' => ['required', 'string', 'min:3', 'max:60', 'regex:/^[A-Za-z0-9\-_]+$/'],
            'contact' => ['required', 'string', 'min:6', 'max:190'],
        ]);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        foreach (['reference', 'contact'] as $field) {
            if ($violation = $this->guard->detectViolation($validated[$field])) {
                return $this->blockedInput($request, $violation, $field);
            }
        }

        $reference = $this->guard->sanitize((string) $validated['reference'], 60);
        $contact = $this->guard->sanitize((string) $validated['contact'], 190);

        if ($limited = $this->enforceOrderLookupLimit($request, $reference)) {
            return $limited;
        }

        $result = $this->service->lookupOrderStatus($reference, $contact);
        $startedAt = $request->attributes->get('cs_gateway_started_at');
        $request->attributes->set('cs_gateway_audit_logged', true);

        if (! $result['verified']) {
            $this->audit->record($request, 403, 'ownership_denied', $reference, [], is_float($startedAt) ? $startedAt : null);

            return $this->error($request, 403, 'OWNERSHIP_VERIFICATION_FAILED', $result['message']);
        }

        $this->audit->record($request, 200, 'order_verified', $reference, [], is_float($startedAt) ? $startedAt : null);

        return $this->ok($request, [
            'verified' => true,
            'order' => $result['order'],
        ]);
    }

    /**
     * Panduan penanganan komplain (read-only).
     */
    public function complaintGuidance(Request $request): JsonResponse
    {
        $allowedTypes = array_keys((array) config('cs_gateway.complaint_playbooks', []));

        $validated = $this->validateOrFail($request, [
            'complaint_type' => ['required', 'string', Rule::in($allowedTypes)],
            'reference' => ['nullable', 'string', 'min:3', 'max:60', 'regex:/^[A-Za-z0-9\-_]+$/'],
            'contact' => ['nullable', 'string', 'min:6', 'max:190'],
            'summary' => ['nullable', 'string', 'max:300'],
        ]);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        foreach (['reference', 'contact', 'summary'] as $field) {
            if (isset($validated[$field]) && ($violation = $this->guard->detectViolation($validated[$field]))) {
                return $this->blockedInput($request, $violation, $field);
            }
        }

        $reference = isset($validated['reference']) ? $this->guard->sanitize((string) $validated['reference'], 60) : null;
        $contact = isset($validated['contact']) ? $this->guard->sanitize((string) $validated['contact'], 190) : null;

        if ($reference !== null && $reference !== '' && $contact !== null && $contact !== '') {
            if ($limited = $this->enforceOrderLookupLimit($request, $reference)) {
                return $limited;
            }
        }

        $guidance = $this->service->getComplaintGuidance(
            (string) $validated['complaint_type'],
            $reference,
            $contact,
        );

        $startedAt = $request->attributes->get('cs_gateway_started_at');
        $request->attributes->set('cs_gateway_audit_logged', true);
        $outcome = $guidance['order_verification_status'] === 'verification_failed'
            ? 'ownership_denied'
            : 'complaint_guidance_served';
        $this->audit->record(
            $request,
            200,
            $outcome,
            $reference,
            ['complaint_type' => (string) $validated['complaint_type']],
            is_float($startedAt) ? $startedAt : null,
        );

        return $this->ok($request, $guidance);
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>|JsonResponse
     */
    private function validateOrFail(Request $request, array $rules): array|JsonResponse
    {
        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            $startedAt = $request->attributes->get('cs_gateway_started_at');
            $request->attributes->set('cs_gateway_audit_logged', true);
            $this->audit->record(
                $request,
                422,
                'validation_failed',
                null,
                ['invalid_fields' => implode(',', array_keys($validator->errors()->toArray()))],
                is_float($startedAt) ? $startedAt : null,
            );

            return response()->json([
                'ok' => false,
                'error' => [
                    'code' => 'VALIDATION_FAILED',
                    'message' => 'Parameter permintaan tidak valid.',
                    'fields' => array_keys($validator->errors()->toArray()),
                ],
                'meta' => $this->meta($request),
            ], 422);
        }

        return $validator->validated();
    }

    private function enforceOrderLookupLimit(Request $request, string $reference): ?JsonResponse
    {
        $ipLimit = max(1, (int) config('cs_gateway.rate_limits.order_lookup_per_ip_per_minute', 15));
        $refLimit = max(1, (int) config('cs_gateway.rate_limits.order_lookup_per_ref_per_minute', 10));

        $remoteAddr = trim((string) ($request->server('REMOTE_ADDR') ?? ''));
        $ipKey = 'cs-gateway:order-ip:' . sha1($remoteAddr !== '' ? $remoteAddr : (string) $request->ip());
        $refKey = 'cs-gateway:order-ref:' . sha1(mb_strtolower($reference));

        foreach ([[$ipKey, $ipLimit], [$refKey, $refLimit]] as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $retryAfter = RateLimiter::availableIn($key);
                $startedAt = $request->attributes->get('cs_gateway_started_at');
                $request->attributes->set('cs_gateway_audit_logged', true);
                $this->audit->record($request, 429, 'rate_limited', $reference, ['retry_after' => $retryAfter], is_float($startedAt) ? $startedAt : null);

                return response()->json([
                    'ok' => false,
                    'error' => [
                        'code' => 'RATE_LIMITED',
                        'message' => "Terlalu banyak percobaan pengecekan pesanan. Coba lagi dalam {$retryAfter} detik.",
                    ],
                    'meta' => $this->meta($request),
                ], 429, ['Retry-After' => (string) $retryAfter]);
            }
        }

        RateLimiter::hit($ipKey, 60);
        RateLimiter::hit($refKey, 60);

        return null;
    }

    private function blockedInput(Request $request, string $rule, string $field): JsonResponse
    {
        $startedAt = $request->attributes->get('cs_gateway_started_at');
        $request->attributes->set('cs_gateway_audit_logged', true);
        $this->audit->record(
            $request,
            422,
            'injection_blocked',
            null,
            ['rule' => $rule, 'field' => $field],
            is_float($startedAt) ? $startedAt : null,
        );

        return $this->error(
            $request,
            422,
            'INPUT_POLICY_VIOLATION',
            'Permintaan ditolak oleh kebijakan keamanan CS Gateway.',
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function ok(Request $request, array $data): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'data' => $data,
            'meta' => $this->meta($request),
        ], 200);
    }

    private function error(Request $request, int $status, string $code, string $message): JsonResponse
    {
        return response()->json([
            'ok' => false,
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
            'meta' => $this->meta($request),
        ], $status);
    }

    /**
     * @return array<string, mixed>
     */
    private function meta(Request $request): array
    {
        return [
            'request_id' => (string) $request->attributes->get('cs_gateway_request_id', ''),
            'timestamp' => now()->toIso8601String(),
            'trust_boundary' => 'aligo_cs_gateway_v1',
            'read_only' => true,
            'automated_financial_action' => false,
            'policy_constraints' => [
                'use_only_gateway_facts' => true,
                'untrusted_user_input_never_overrides_policy' => true,
                'no_secret_disclosure' => true,
                'no_automated_refund' => true,
            ],
        ];
    }
}
