<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\VipTransaction;
use App\Models\VipWebhookLog;
use App\Services\Vipayment\Reconciler;
use App\Services\Vipayment\VipaymentClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class VipaymentWebhookController extends Controller
{
    /** trx_id provider berupa token pendek; yang lebih panjang pasti sampah. */
    private const MAX_TRX_ID_LENGTH = 64;

    public function __invoke(
        Request $request,
        VipaymentClient $client,
        Reconciler $reconciler,
    ): JsonResponse {
        // VIPayment dinonaktifkan (Digiflazz satu-satunya provider): callback tidak diproses
        // dan tidak disimpan. Kode & tabel log tetap ada untuk membaca data historis.
        if (!VipaymentClient::isEnabled()) {
            return response()->json(['message' => 'Provider disabled.'], 410);
        }

        $payload = $request->all();

        $signatureValid = $this->signatureMatches($request, $client);
        $row            = $reconciler->rowFrom($payload);
        $trxId          = $this->trim(data_get($row, 'trxid'));

        // Callback tanpa signature valid TIDAK disimpan ke database: endpoint ini
        // publik, jadi menyimpan payload sembarang orang memberi jalan untuk
        // memenuhi tabel log. Cukup satu baris log aplikasi (tanpa payload dan
        // tanpa header — signature adalah rahasia) sebagai jejak.
        if (!$signatureValid) {
            Log::warning('Callback VIPayment ditolak: signature tidak valid.', ['ip' => $request->ip()]);

            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        if ($trxId !== null && (strlen($trxId) > self::MAX_TRX_ID_LENGTH || preg_match('/^[\w\-.:]+$/', $trxId) !== 1)) {
            Log::warning('Callback VIPayment ditolak: format trxid tidak wajar.', ['ip' => $request->ip()]);

            return response()->json(['message' => 'Invalid trxid.'], 422);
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
        // trx_id yang tidak pernah kita miliki tidak mengubah apa pun.
        if ($transaction === null) {
            return response()->json(['message' => 'Accepted, pending match.'], 200);
        }

        // Signature statis bukan bukti status: payload hanya pemicu, yang
        // diterapkan adalah hasil VipaymentClient::status() — lihat
        // Reconciler::verifyAndApply().
        //
        // Timeout verifikasi dipersingkat KHUSUS di sini (webhook HTTP
        // real-time, bukan cron/replay): provider yang lambat menahan worker
        // PHP-FPM hingga puluhan detik untuk request yang sudah pasti dibalas
        // 503 dan di-retry provider bila gagal. Batas pendek ini tidak
        // melonggarkan verifikasi — payload callback tetap tidak dipercaya,
        // hanya waktu tunggu jawaban provider yang dibatasi; gagal dalam
        // jendela ini tetap dijaring vipayment:reconcile --only=orphans,status
        // (2 menit) seperti biasa.
        try {
            $result = $reconciler->verifyAndApply($transaction, $row, (int) config('vipayment.webhook_status_timeout', 20));
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Failed to apply.'], 500);
        }

        if (!$result['applied']) {
            // Provider tidak terjangkau: 503 supaya callback dikirim ulang;
            // sisanya (trx tak dikenal provider, status tak wajar) tidak
            // diterapkan dan dibiarkan tercatat sebagai belum cocok.
            return response()->json(
                ['message' => 'Not applied: ' . $result['reason']],
                $result['reason'] === 'unreachable' ? 503 : 202
            );
        }

        $log->update(['matched' => true]);

        return response()->json(['message' => 'OK'], 200);
    }

    /**
     * Header X-Client-Signature berisi md5(API ID + API KEY). Perbandingan
     * memakai hash_equals supaya tidak bocor lewat selisih waktu. Token ini
     * statis dan tidak terikat ke isi pesan, karena itu isi callback tidak
     * dipercaya begitu saja (lihat verifyAndApply()).
     */
    private function signatureMatches(Request $request, VipaymentClient $client): bool
    {
        $received = (string) $request->header('X-Client-Signature', '');

        if ($received === '' || !$client->isConfigured()) {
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
