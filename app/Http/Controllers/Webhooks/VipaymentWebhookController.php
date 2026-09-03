<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\VipTransaction;
use App\Models\VipWebhookLog;
use App\Services\Vipayment\Reconciler;
use App\Services\Vipayment\TransactionUpdater;
use App\Services\Vipayment\VipaymentClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class VipaymentWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        VipaymentClient $client,
        TransactionUpdater $updater,
        Reconciler $reconciler,
    ): JsonResponse {
        $payload = $request->all();

        $signatureValid = $this->signatureMatches($request, $client);
        $row            = $reconciler->rowFrom($payload);
        $trxId          = $this->trim(data_get($row, 'trxid'));

        // Selalu dicatat lebih dulu, apa pun hasil verifikasinya. Callback yang
        // ditolak tetap berguna sebagai jejak saat menelusuri transaksi hilang.
        $log = VipWebhookLog::create([
            'trx_id'          => $trxId,
            'status'          => VipTransaction::normalizeStatus(data_get($row, 'status')),
            'payload'         => $payload,
            'ip'              => $request->ip(),
            'signature_valid' => $signatureValid,
            'matched'         => false,
        ]);

        if (!$signatureValid) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        if ($trxId === null) {
            return response()->json(['message' => 'Missing trxid.'], 422);
        }

        $transaction = VipTransaction::where('trx_id', $trxId)->first();

        // Callback bisa mendahului response order. Balas 200 supaya provider
        // tidak menganggapnya gagal; vipayment:reconcile yang memutar ulang.
        if ($transaction === null) {
            return response()->json(['message' => 'Accepted, pending match.'], 200);
        }

        try {
            $updater->apply($transaction, $row);
            $log->update(['matched' => true]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Failed to apply.'], 500);
        }

        return response()->json(['message' => 'OK'], 200);
    }

    /**
     * Header X-Client-Signature berisi md5(API ID + API KEY). Perbandingan
     * memakai hash_equals supaya tidak bocor lewat selisih waktu.
     */
    private function signatureMatches(Request $request, VipaymentClient $client): bool
    {
        $received = (string) $request->header('X-Client-Signature', '');

        if ($received === '') {
            return false;
        }

        return hash_equals($client->signature(), $received);
    }

    private function trim(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? null : $value;
    }
}
