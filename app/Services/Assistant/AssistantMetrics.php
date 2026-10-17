<?php

namespace App\Services\Assistant;

use App\Models\AssistantEvent;
use Throwable;

/**
 * Log minim data: satu baris metrik per pesan. TIDAK pernah menerima isi pesan, jawaban, IP, email, atau kode.
 * Hanya nilai dari daftar tertutup (outcome, nama tool) yang boleh masuk. Kegagalan menulis tidak boleh
 * mengganggu jawaban ke pelanggan.
 */
class AssistantMetrics
{
    private const OUTCOMES = [
        'ok', 'fallback', 'refused_override', 'refused_internal', 'replaced_leak', 'replaced_internal',
        'ungrounded_price', 'throttled', 'unclear',
    ];

    /** @param array<int, string> $tools nama tool (opsional akhiran ":miss" untuk jawaban kosong) */
    public function record(string $outcome, array $tools, int $latencyMs, ?int $providerStatus, int $redactions, ?string $intent = null): void
    {
        if (!config('assistant.metrics.enabled')) {
            return;
        }

        try {
            AssistantEvent::query()->create([
                'outcome'         => in_array($outcome, self::OUTCOMES, true) ? $outcome : 'ok',
                'tools'           => $tools === [] ? null : substr(implode(',', array_unique(array_map(
                    fn($t) => preg_replace('/[^a-z_:]/', '', (string) $t),
                    $tools
                ))), 0, 255),
                'latency_ms'      => max(0, min($latencyMs, 600000)),
                'provider_status' => $providerStatus !== null && $providerStatus >= 0 && $providerStatus < 1000 ? $providerStatus : null,
                'redactions'      => max(0, min($redactions, 60000)),
                'intent'          => $intent !== null && array_key_exists($intent, (new IntentClassifier())->intents()) ? $intent : null,
                'created_at'      => now(),
            ]);
        } catch (Throwable) {
            // Metrik adalah pelengkap; tabel belum ada / database sibuk tidak boleh memengaruhi chat.
        }
    }
}
