<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Duitku\DuitkuCallbackRetryException;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

class DuitkuWebhookController extends Controller
{
    /**
     * Endpoint callback resmi Duitku (POST /webhooks/duitku).
     *
     * Duitku mengirim payload application/x-www-form-urlencoded (atau JSON) berisi:
     * merchantCode, amount, merchantOrderId, productDetail, additionalParam,
     * paymentCode, resultCode (00 = sukses, 01 = gagal), merchantUserId,
     * reference, publisherOrderId, signature (HMAC-SHA256 sesuai signatureVersion).
     *
     * Verifikasi signature dilakukan sebelum menyimpan log agar endpoint publik
     * tidak bisa di-spam. Kegagalan sementara dibalas 503 agar Duitku mengirim ulang.
     */
    public function __invoke(Request $request, PaymentService $payments): JsonResponse
    {
        $maxBytes = (int) config('duitku.callback_max_bytes', 65536);

        if ((int) $request->headers->get('Content-Length', 0) > $maxBytes || strlen($request->getContent()) > $maxBytes) {
            return response()->json(['success' => false, 'message' => 'Payload terlalu besar.'], 413);
        }

        $allowedIps = (array) config('duitku.callback_ips', []);

        if ($allowedIps !== [] && ! IpUtils::checkIp((string) $request->ip(), $allowedIps)) {
            return response()->json(['success' => false, 'message' => 'IP tidak diizinkan.'], 403);
        }

        $payload = $request->post();
        if (! is_array($payload) || $payload === []) {
            $decoded = json_decode($request->getContent(), true);
            $payload = is_array($decoded) ? $decoded : $request->all();
        }

        try {
            $log = $payments->handleDuitkuCallback($payload, $request->ip());
        } catch (Throwable $e) {
            report($e);

            return response()->json(
                ['success' => false, 'message' => 'Callback belum dapat diproses.'],
                $e instanceof DuitkuCallbackRetryException ? 503 : 500
            );
        }

        if (! $log->signature_valid) {
            return response()->json(['success' => false, 'message' => 'Invalid signature'], 403);
        }

        return response()->json(['success' => true]);
    }
}
