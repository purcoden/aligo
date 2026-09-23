<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

class TripayWebhookController extends Controller
{
    /**
     * Tripay menganggap callback gagal bila balasan bukan {"success": true}
     * dan mengirim ulang (jeda 2 menit, maks. 3 kali). Callback yang sah
     * selalu dibalas success=true — kegagalan internal tercatat di
     * tripay_callbacks dan dipulihkan tripay:reconcile.
     */
    public function __invoke(Request $request, PaymentService $payments): JsonResponse
    {
        // Callback Tripay hanya beberapa KB. Body besar hampir pasti bukan
        // dari Tripay; ditolak sebelum di-HMAC atau di-decode.
        $maxBytes = (int) config('tripay.callback_max_bytes', 65536);

        if ((int) $request->headers->get('Content-Length', 0) > $maxBytes || strlen($request->getContent()) > $maxBytes) {
            return response()->json(['success' => false, 'message' => 'Payload terlalu besar.'], 413);
        }

        $allowedIps = (array) config('tripay.callback_ips', []);

        if ($allowedIps !== [] && !IpUtils::checkIp((string) $request->ip(), $allowedIps)) {
            return response()->json(['success' => false, 'message' => 'IP tidak diizinkan.'], 403);
        }

        try {
            $log = $payments->handleCallback(
                $request->getContent(),
                $request->header('X-Callback-Signature'),
                $request->header('X-Callback-Event'),
                $request->ip()
            );
        } catch (Throwable $e) {
            report($e);

            return response()->json(['success' => true]);
        }

        if (!$log->signature_valid) {
            return response()->json(['success' => false, 'message' => 'Invalid signature'], 403);
        }

        return response()->json(['success' => true]);
    }
}
