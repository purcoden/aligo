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
use Illuminate\Support\Facades\Log;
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

        // Callback tanpa signature valid TIDAK disimpan ke database: endpoint ini
        // publik, jadi menyimpan payload sembarang orang memberi jalan untuk
        // memenuhi tabel log. Cukup satu baris log aplikasi (payload tidak
        // ikut dicatat) sebagai jejak.
        if (!$signatureValid) {
            Log::warning('Callback VIPayment ditolak: signature tidak valid.', ['ip' => $request->ip()]);

            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $log = VipWebhookLog::create([
            'trx_id'          => $trxId,
            'status'          => VipTransaction::normalizeStatus(data_get($row, 'status')),
            'payload'         => $payload,
            'ip'              => $request->ip(),
            'signature_valid' => true,
            'matched'         => false,
        ]);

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
