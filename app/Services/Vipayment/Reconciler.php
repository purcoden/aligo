<?php

namespace App\Services\Vipayment;

use App\Models\VipTransaction;
use App\Models\VipWebhookLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Jaring pengaman untuk hal yang pasti terjadi cepat atau lambat: callback yang
 * hilang, callback yang tiba sebelum trx_id tersimpan, dan pesanan yang sudah
 * dibayar tetapi tidak pernah sampai ke provider.
 */
class Reconciler
{
    /** Callback yatim lebih tua dari ini dianggap tidak akan pernah cocok. */
    private const ORPHAN_TTL_HOURS = 24;

    /** Jeda minimal antar email peringatan untuk transaksi yang sama. */
    private const ALERT_INTERVAL_HOURS = 6;

    /** Saldo kurang dicoba lagi paling cepat sekali per interval ini (menit). */
    private const BALANCE_RETRY_MINUTES = 30;

    public function __construct(
        private readonly VipaymentClient $client,
        private readonly TransactionUpdater $updater,
        private readonly OrderService $orders,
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

                    // Sama seperti callback langsung: status dari payload TIDAK
                    // dipercaya, dikonfirmasi ulang ke provider lebih dulu.
                    if ($this->verifyAndApply($transaction, $this->rowFrom($log->payload))['applied']) {
                        $log->update(['matched' => true]);
                        $replayed++;
                    }
                }
            });

        $expired = VipWebhookLog::where('matched', false)
            ->where('signature_valid', true)
            ->where('created_at', '<', Carbon::now()->subHours(self::ORPHAN_TTL_HOURS))
            ->count();

        return ['replayed' => $replayed, 'expired' => $expired];
    }

    /**
     * Terapkan callback provider ke transaksi lokal — HANYA setelah status-nya
     * dikonfirmasi lewat endpoint status milik provider.
     *
     * Signature callback VIP Reseller adalah token statis (md5 id+key) yang
     * tidak terikat ke isi pesan, jadi payload callback hanya diperlakukan
     * sebagai PEMICU. Yang diterapkan adalah baris dari VipaymentClient::status():
     * callback palsu atau yang isinya berbeda dari kenyataan tidak bisa
     * mengubah status apa pun.
     *
     * @param  array<string, mixed> $callbackRow
     * @return array{applied: bool, reason: string}
     */
    public function verifyAndApply(VipTransaction $transaction, array $callbackRow): array
    {
        // Sudah final: apply() hanya menyentuh last_status_at. Tanpa panggilan
        // API, supaya callback berulang murah dan idempoten.
        if ($transaction->is_final || $transaction->trx_id === null) {
            $this->updater->apply($transaction, []);

            return ['applied' => true, 'reason' => 'final'];
        }

        try {
            $row = $this->client->status($transaction->kind, $transaction->trx_id);
        } catch (Throwable $e) {
            report($e);
            Log::warning("Callback VIPayment untuk {$transaction->reference} belum bisa diverifikasi: status provider tidak terjangkau.");

            return ['applied' => false, 'reason' => 'unreachable'];
        }

        if ($row === null) {
            Log::warning("Callback VIPayment untuk {$transaction->reference} diabaikan: provider tidak mengenali trx_id.");

            return ['applied' => false, 'reason' => 'unknown_to_provider'];
        }

        $rowTrxId = trim((string) data_get($row, 'trxid', ''));

        if ($rowTrxId !== '' && $rowTrxId !== (string) $transaction->trx_id) {
            Log::warning("Callback VIPayment untuk {$transaction->reference} diabaikan: trx_id balasan status tidak cocok.");

            return ['applied' => false, 'reason' => 'trx_mismatch'];
        }

        $verified = VipTransaction::normalizeStatus(data_get($row, 'status'));

        if ($verified === null) {
            return ['applied' => false, 'reason' => 'unknown_status'];
        }

        $claimed = VipTransaction::normalizeStatus(data_get($callbackRow, 'status'));

        if ($claimed !== null && $claimed !== $verified) {
            Log::warning("Callback VIPayment {$transaction->reference} mengklaim '{$claimed}' tetapi provider melaporkan '{$verified}'. Status provider yang dipakai.");
        }

        $this->updater->apply($transaction, $row);

        return ['applied' => true, 'reason' => $claimed !== null && $claimed !== $verified ? 'mismatch_used_provider' : 'verified'];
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
     * Temukan pesanan yang SUDAH LUNAS tetapi tidak pernah diteruskan ke provider
     * (payment_status = paid, trx_id kosong, status masih pending/unpaid) dan
     * pulihkan dengan aman:
     *
     *  - Belum pernah dicoba (atau operator memastikan "tidak diterima") →
     *    diteruskan lewat OrderService::fulfill(), yang memakai kunci yang sama
     *    dengan callback/tombol admin sehingga tidak bisa dobel.
     *  - Saldo kurang → dicoba lagi berjeda, supaya pesanan jalan sendiri
     *    begitu saldo diisi.
     *  - Ambigu / sedang berjalan / diterima tanpa trxid → TIDAK disentuh; hanya
     *    diperingatkan ke admin, karena mengirim ulang berisiko order ganda.
     *
     * @return array{checked: int, fulfilled: int, stuck: int, failed: int}
     */
    public function reconcilePaidUnfulfilled(int $limit = 50, int $minAgeSeconds = 120): array
    {
        $checked = $fulfilled = $stuck = $failed = 0;
        $cutoff  = Carbon::now()->subSeconds($minAgeSeconds);

        VipTransaction::query()
            ->where('payment_status', VipTransaction::PAY_PAID)
            ->whereNull('trx_id')
            ->whereIn('status', [VipTransaction::STATUS_PENDING, VipTransaction::STATUS_UNPAID])
            ->where(fn($q) => $q->where('paid_at', '<=', $cutoff)->orWhere(fn($q) => $q->whereNull('paid_at')->where('updated_at', '<=', $cutoff)))
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->each(function (VipTransaction $transaction) use (&$checked, &$fulfilled, &$stuck, &$failed) {
                $checked++;

                $state = $transaction->dispatch_state;

                // Penanda `sending` yang basi = proses mati di tengah request.
                // fulfill() akan mengubahnya menjadi ambigu dan menolak.
                $retryable = $state === null
                    || $state === VipTransaction::DISPATCH_NOT_RECEIVED
                    || $state === VipTransaction::DISPATCH_SENDING
                    || ($state === VipTransaction::DISPATCH_BALANCE && $this->balanceRetryDue($transaction));

                // Saldo kurang yang belum waktunya dicoba lagi sudah diberitahukan
                // ke admin oleh OrderService; tidak perlu peringatan kedua.
                if ($state === VipTransaction::DISPATCH_BALANCE && !$retryable) {
                    return;
                }

                if (!$retryable) {
                    $stuck++;
                    $this->alertStuck($transaction, $state);

                    return;
                }

                try {
                    $result = $this->orders->fulfill($transaction);

                    if ($result->trx_id !== null) {
                        $fulfilled++;
                    } elseif ($result->dispatch_state !== null
                        && !in_array($result->dispatch_state, VipTransaction::DISPATCH_ALLOWED_TO_SEND, true)) {
                        $stuck++;
                        $this->alertStuck($result, $result->dispatch_state);
                    }
                } catch (VipaymentDispatchBlockedException $e) {
                    $stuck++;
                    $this->alertStuck($transaction->refresh(), $transaction->dispatch_state);
                } catch (Throwable $e) {
                    $failed++;
                    report($e);
                    Log::error("Rekonsiliasi pesanan lunas {$transaction->reference} gagal: {$e->getMessage()}");
                }
            });

        return ['checked' => $checked, 'fulfilled' => $fulfilled, 'stuck' => $stuck, 'failed' => $failed];
    }

    private function balanceRetryDue(VipTransaction $transaction): bool
    {
        $at = data_get($transaction->meta, 'provider_dispatch.at');

        return $at === null
            || Carbon::parse($at)->lt(Carbon::now()->subMinutes(self::BALANCE_RETRY_MINUTES));
    }

    /**
     * Peringatan keras untuk pesanan lunas yang tidak bisa diteruskan otomatis.
     * Log critical setiap putaran; email admin dibatasi sekali per interval per
     * transaksi supaya kotak masuk tidak banjir.
     */
    private function alertStuck(VipTransaction $transaction, ?string $state): void
    {
        Log::critical("Pesanan LUNAS {$transaction->reference} belum diteruskan ke provider (state: " . ($state ?? 'kosong') . '). Butuh tindakan admin.');

        $alertedAt = data_get($transaction->meta, 'stuck_alert_at');

        if ($alertedAt !== null && Carbon::parse($alertedAt)->gt(Carbon::now()->subHours(self::ALERT_INTERVAL_HOURS))) {
            return;
        }

        DB::transaction(function () use ($transaction) {
            $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();

            if ($fresh === null) {
                return;
            }

            $fresh->meta = array_merge($fresh->meta ?? [], ['stuck_alert_at' => Carbon::now()->toIso8601String()]);
            $fresh->save();
        });

        try {
            $to = config('mail-notifications.admin_email');

            if (filled($to)) {
                Mail::raw(
                    "Pesanan {$transaction->reference} sudah dibayar tetapi belum bisa diteruskan ke VIP Reseller.\n"
                    . 'Status pengiriman: ' . ($state ?? 'kosong') . "\n"
                    . "Layanan: {$transaction->service_name} — tujuan {$transaction->target}\n\n"
                    . "Jangan kirim ulang sebelum memeriksa dashboard VIP Reseller (mungkin order sudah diterima).\n"
                    . 'Buka detail transaksi di panel admin untuk menandai hasilnya (diterima / belum diterima).',
                    fn($m) => $m->to($to)->subject("[ALIGO] Pesanan lunas tertahan: {$transaction->reference}")
                );
            }
        } catch (Throwable $e) {
            Log::error("Gagal mengirim peringatan pesanan tertahan {$transaction->reference}: {$e->getMessage()}");
        }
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
