<?php

namespace App\Services\Vipayment;

use App\Models\VipTransaction;
use App\Models\VipWebhookLog;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Jaring pengaman untuk dua hal yang pasti terjadi cepat atau lambat:
 * callback yang hilang, dan callback yang tiba sebelum trx_id tersimpan.
 */
class Reconciler
{
    /** Callback yatim lebih tua dari ini dianggap tidak akan pernah cocok. */
    private const ORPHAN_TTL_HOURS = 24;

    public function __construct(
        private readonly VipaymentClient $client,
        private readonly TransactionUpdater $updater,
    ) {}

    /**
     * Putar ulang callback yang belum menemukan transaksinya.
     *
     * @return array{replayed: int, expired: int}
     */
    public function replayOrphanWebhooks(): array
    {
        $replayed = 0;

        // Hanya callback ber-signature valid yang boleh diputar ulang. Callback
        // yang ditolak (401) tetap tercatat sebagai jejak, tapi tidak boleh
        // pernah menyentuh status transaksi.
        VipWebhookLog::where('matched', false)
            ->where('signature_valid', true)
            ->whereNotNull('trx_id')
            ->where('created_at', '>=', Carbon::now()->subHours(self::ORPHAN_TTL_HOURS))
            ->orderBy('id')
            ->chunkById(200, function ($logs) use (&$replayed) {
                foreach ($logs as $log) {
                    $transaction = VipTransaction::where('trx_id', $log->trx_id)->first();

                    $log->increment('attempts');

                    if ($transaction === null) {
                        continue;
                    }

                    $this->updater->apply($transaction, $this->rowFrom($log->payload));
                    $log->update(['matched' => true]);
                    $replayed++;
                }
            });

        $expired = VipWebhookLog::where('matched', false)
            ->where('signature_valid', true)
            ->where('created_at', '<', Carbon::now()->subHours(self::ORPHAN_TTL_HOURS))
            ->count();

        return ['replayed' => $replayed, 'expired' => $expired];
    }

    /**
     * Tanya ulang status transaksi yang belum final.
     *
     * @return array{checked: int, updated: int, failed: int}
     */
    public function pollOpenTransactions(int $limit = 200, int $minAgeSeconds = 60): array
    {
        $checked = $updated = $failed = 0;

        VipTransaction::open()
            ->whereNotNull('trx_id')
            ->where('created_at', '<=', Carbon::now()->subSeconds($minAgeSeconds))
            ->orderBy('last_status_at')
            ->limit($limit)
            ->get()
            ->each(function (VipTransaction $transaction) use (&$checked, &$updated, &$failed) {
                $checked++;

                try {
                    $row = $this->client->status($transaction->kind, $transaction->trx_id);
                } catch (Throwable $e) {
                    $failed++;
                    report($e);

                    return;
                }

                if ($row === null) {
                    return;
                }

                $before = $transaction->status;
                $this->updater->apply($transaction, $row);

                if ($transaction->status !== $before) {
                    $updated++;
                }
            });

        return ['checked' => $checked, 'updated' => $updated, 'failed' => $failed];
    }

    /**
     * Payload callback membungkus baris dalam "data", kadang sebagai array
     * kadang sebagai objek tunggal.
     *
     * @param  array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function rowFrom(array $payload): array
    {
        $data = $payload['data'] ?? $payload;

        if (is_array($data) && isset($data[0]) && is_array($data[0])) {
            return $data[0];
        }

        return is_array($data) ? $data : [];
    }
}
