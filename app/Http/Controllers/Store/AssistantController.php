<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Services\Assistant\AssistantService;
use App\Support\FlashSaleIp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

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

        $validator = Validator::make($request->all(), [
            'message'           => ['required', 'string', 'max:' . $limits['message_chars']],
            'history'           => ['nullable', 'array', 'max:' . $limits['history_items']],
            'history.*.role'    => ['required', 'in:user,assistant'],
            'history.*.content' => ['required', 'string', 'max:' . $limits['history_chars']],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'reply'    => 'Pesan tidak dapat diproses. Mohon tulis pertanyaan singkat (maksimal ' . $limits['message_chars'] . ' karakter).',
                'fallback' => true,
            ], 422);
        }

        $message = trim((string) $request->input('message'));
        if ($message === '') {
            return response()->json(['reply' => 'Silakan tulis pertanyaan Anda terlebih dahulu.', 'fallback' => true], 422);
        }

        // Hanya role + content yang diteruskan; kunci lain dari klien dibuang.
        $history = collect($request->input('history', []))
            ->map(fn($row) => ['role' => $row['role'], 'content' => trim((string) $row['content'])])
            ->filter(fn($row) => $row['content'] !== '')
            ->values()
            ->all();

        return response()->json($assistant->reply($message, $history, FlashSaleIp::hashFor($request->ip())));
    }
}
