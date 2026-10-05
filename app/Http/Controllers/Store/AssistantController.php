<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Services\Assistant\AssistantService;
use App\Support\FlashSaleIp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Endpoint chat asisten ALIGO. Stateless: tidak ada tabel, tidak ada sesi,
 * riwayat datang dari browser dan dibuang setelah request. Rate limit dipasang
 * di route (lihat routes/web.php).
 */
class AssistantController extends Controller
{
    public function chat(Request $request, AssistantService $assistant): JsonResponse
    {
        $limits = config('assistant.limits');

        // Batas ukuran body sebelum diproses lebih jauh (frontend bukan batas keamanan).
        if (strlen($request->getContent()) > (int) $limits['request_bytes']) {
            return response()->json(['reply' => 'Permintaan terlalu besar. Mohon persingkat pesan Anda.', 'fallback' => true], 413);
        }

        $validator = Validator::make($request->all(), [
            'message'           => ['required', 'string', 'max:' . $limits['message_chars']],
            'history'           => ['nullable', 'array', 'max:' . $limits['history_items']],
            'history.*.role'    => ['required', 'in:user,assistant'],
            // Balasan asisten sebelumnya (hingga reply_chars) ikut dikirim ulang sebagai riwayat; jangan
            // ditolak karena panjang, cukup dipotong di bawah. Batas keras di sini hanya anti-penyalahgunaan.
            'history.*.content' => ['required', 'string', 'max:' . ($limits['reply_chars'] * 2)],
        ]);

        if ($validator->errors()->has('message')) {
            return response()->json([
                'reply'    => 'Pesan terlalu panjang. Mohon persingkat pesan Anda (maksimal ' . $limits['message_chars'] . ' karakter).',
                'fallback' => true,
            ], 422);
        }

        if ($validator->fails()) {
            return response()->json([
                'reply'    => 'Percakapan tidak dapat dilanjutkan. Silakan muat ulang halaman lalu coba lagi.',
                'fallback' => true,
            ], 422);
        }

        $message = trim((string) $request->input('message'));
        if ($message === '') {
            return response()->json(['reply' => 'Silakan tulis pertanyaan Anda terlebih dahulu.', 'fallback' => true], 422);
        }

        // Hanya role + content yang diteruskan; kunci lain dari klien dibuang.
        $history = collect($request->input('history', []))
            ->map(fn($row) => ['role' => $row['role'], 'content' => Str::limit(trim((string) $row['content']), $limits['history_chars'] - 3, '...')])
            ->filter(fn($row) => $row['content'] !== '')
            ->values()
            ->all();

        return response()->json($assistant->reply($message, $history, FlashSaleIp::hashFor($request->ip())));
    }
}
