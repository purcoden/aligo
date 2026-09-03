<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Midtrans\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class MidtransWebhookController extends Controller
{
    /**
     * Midtrans memberi batas 30 detik dan menganggap balasan non-2xx sebagai
     * kegagalan lalu mengirim ulang. Karena itu apa pun yang terjadi di sisi
     * kami dibalas 200 selama payload-nya berbentuk benar — kegagalan internal
     * sudah tercatat di tabel midtrans_notifications dan bisa diputar ulang.
     */
    public function __invoke(Request $request, PaymentService $payments): JsonResponse
    {
        $payload = $request->json()->all();

        if (!is_array($payload) || !isset($payload['order_id'])) {
            return response()->json(['message' => 'Payload tidak dikenali.'], 400);
        }

        try {
            $log = $payments->handleNotification($payload, $request->ip());
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Diterima, gagal diproses.'], 200);
        }

        return response()->json([
            'message' => $log->applied ? 'Diterapkan.' : ($log->note ?? 'Diabaikan.'),
        ]);
    }
}
