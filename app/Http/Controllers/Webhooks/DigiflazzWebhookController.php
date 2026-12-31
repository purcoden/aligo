<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\ProviderWebhookLog;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Digiflazz\DigiflazzFulfillmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Webhook Digiflazz.
 *
 * - Fail closed: tanpa DIGIFLAZZ_WEBHOOK_SECRET semua callback ditolak (503).
 * - Signature = "sha1=" . HMAC-SHA1(raw body, secret) pada header X-Hub-Signature,
 *   dihitung dari BODY MENTAH (bukan JSON hasil parse) dan dibandingkan timing-safe.
 * - Callback tanpa signature valid TIDAK disimpan (endpoint publik); hanya satu
 *   baris log aplikasi tanpa payload/header.
 * - Idempoten: callback duplikat atau yang datang setelah status final tidak
 *   mengubah apa pun (TransactionUpdater menolak mundur dari final).
 * - Log hanya menyimpan payload callback; tidak ada secret/kredensial.
 */
class DigiflazzWebhookController extends Controller
{
    private const MAX_BODY_BYTES = 65536;
    private const MAX_REF_LENGTH = 64;

    public function __invoke(Request $request, DigiflazzFulfillmentService $fulfillment): JsonResponse
    {
        $secret = trim((string) config('digiflazz.webhook_secret'));

        if ($secret === '') {
            Log::warning('Webhook Digiflazz ditolak: DIGIFLAZZ_WEBHOOK_SECRET belum diisi.');

            return response()->json(['message' => 'Webhook not configured.'], 503);
        }

        $raw = $request->getContent();

        if (strlen($raw) > self::MAX_BODY_BYTES) {
            return response()->json(['message' => 'Payload too large.'], 413);
        }

        $header = strtolower(trim((string) $request->header('X-Hub-Signature', '')));
        $expected = 'sha1=' . hash_hmac('sha1', $raw, $secret);

        if ($header === '' || !hash_equals($expected, $header)) {
            $reason = $header === ''
                ? 'missing_signature_header'
                : (!str_starts_with($header, 'sha1=') ? 'missing_sha1_prefix' : 'signature_mismatch');

            Log::warning('Webhook Digiflazz ditolak: signature tidak valid.', [
                'ip'              => $request->ip(),
                'reason'          => $reason,
                'header_present'  => $header !== '',
                'has_sha1_prefix' => str_starts_with($header, 'sha1='),
                'event'           => $this->str($request->header('X-Digiflazz-Event')),
                'body_bytes'      => strlen($raw),
            ]);

            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $payload = json_decode($raw, true);

        if (!is_array($payload)) {
            return response()->json(['message' => 'Invalid payload.'], 400);
        }

        // Event ping saat webhook disimpan/diuji: tidak berisi transaksi.
        if (!isset($payload['data']) && isset($payload['hook_id'])) {
            return response()->json(['message' => 'pong'], 200);
        }

        // Hanya transaksi prepaid; pascabayar/hotel belum didukung FAVOR (dicatat, dibalas 200).
        $agent = (string) $request->userAgent();
        $data = $payload['data'] ?? null;

        if (!is_array($data)) {
            return response()->json(['message' => 'Missing data.'], 422);
        }

        $refId = trim((string) ($data['ref_id'] ?? ''));

        if ($refId === '' || strlen($refId) > self::MAX_REF_LENGTH || preg_match('/^[\w\-.:]+$/', $refId) !== 1) {
            return response()->json(['message' => 'Invalid ref_id.'], 422);
        }

        $transaction = VipTransaction::where('provider', VipService::PROVIDER_DIGIFLAZZ)
            ->where('provider_ref_id', $refId)
            ->first();

        $event = $this->str($request->header('X-Digiflazz-Event'));

        $log = ProviderWebhookLog::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'vip_transaction_id' => $transaction?->id,
            'ref_id' => $refId,
            'buyer_sku_code' => $this->str($data['buyer_sku_code'] ?? null),
            'customer_no' => $this->str($data['customer_no'] ?? null),
            'status' => $this->str($data['status'] ?? null),
            'rc' => $this->str($data['rc'] ?? null),
            'sn' => $this->str($data['sn'] ?? null),
            'buyer_last_saldo' => isset($data['buyer_last_saldo']) && is_numeric($data['buyer_last_saldo']) ? (int) $data['buyer_last_saldo'] : null,
            'signature_header' => null,          // header sudah tervalidasi; tidak disimpan
            'signature_valid' => true,
            'applied' => false,
            'note' => $this->formatNote($event, 'received'),
            'payload' => $payload,
            'ip' => $request->ip(),
        ]);

        if (stripos($agent, 'Hotel') !== false) {
            $log->update(['note' => $this->formatNote($event, 'ignored:unsupported-type')]);

            return response()->json(['message' => 'Ignored.'], 200);
        }

        if ($transaction === null) {
            $note = stripos($agent, 'Pasca') !== false ? 'ignored:pasca-no-matching-order' : 'orphan';
            $log->update(['note' => $this->formatNote($event, $note)]);

            return response()->json(['message' => 'Accepted, no matching order.'], 200);
        }

        $result = $fulfillment->applyCallback($transaction, $data);
        $log->update(['applied' => $result === 'applied', 'note' => $this->formatNote($event, $result)]);

        return response()->json(['message' => $result], 200);
    }

    private function formatNote(?string $event, string $result): string
    {
        if ($event === null) {
            return mb_substr($result, 0, 255);
        }

        return mb_substr("event:{$event}|{$result}", 0, 255);
    }

    private function str(mixed $v): ?string
    {
        $v = is_scalar($v) ? trim((string) $v) : '';

        return $v === '' ? null : mb_substr($v, 0, 250);
    }
}
