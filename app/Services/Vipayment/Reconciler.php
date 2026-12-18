<?php

namespace App\Services\Vipayment;

use App\Models\VipTransaction;
use App\Models\VipWebhookLog;
use App\Services\Payment\OrderAttention;
use App\Support\SafeMailLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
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

    /**
     * Jeda minimal antar-poll status per umur transaksi: [umur di bawah (detik), jeda (detik)].
     * Transaksi baru dicek tiap run; yang sudah lama (mis. sosial media yang
     * berjam-jam `processing`) tidak perlu dipukul ke provider tiap 2 menit —
     * webhook tetap jalur utamanya.
     */
    public const POLL_TIERS = [
        [1800, 0],           // < 30 menit : setiap run
        [21600, 600],        // 30 menit – 6 jam : paling cepat tiap 10 menit
        [PHP_INT_MAX, 1800], // > 6 jam : paling cepat tiap 30 menit
    ];

    /** Acuan umur untuk tier polling: waktu bayar bila ada, kalau tidak waktu dibuat. */
    private const AGE_BASIS = 'COALESCE(paid_at, created_at)';

    /** Transaksi yang tidak dikenali provider ditanya ulang paling cepat sekali per interval ini (detik). */
    private const UNKNOWN_RECHECK_SECONDS = 1800;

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
            ->where('attempts', '<', 10)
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
     * Putar ulang callback yatim milik SATU transaksi yang baru saja mendapat
     * trx_id (dipanggil OrderService segera setelah response order disimpan).
     *
     * Callback VIP bisa tiba sementara request order masih berjalan, sebelum
     * trx_id tersimpan: tercatat yatim dan baru diputar oleh cron orphans.
     * Di sini jendela itu ditutup tanpa menunggu cron. Sama seperti jalur
     * lain, payload callback TIDAK dipercaya: verifyAndApply() menanyakan
     * status ke provider dan menerapkannya lewat TransactionUpdater::apply().
     * Tidak pernah membuat order; tidak memanggil fulfill().
     *
     * Aman terhadap callback yang tiba bersamaan: log dibuat SEBELUM pencarian
     * transaksi di webhook, sedangkan pemanggil ini berjalan SESUDAH trx_id
     * ter-commit, jadi salah satunya pasti melihat yang lain. Sekali
     * diterapkan, log ditandai matched sehingga tidak diputar lagi.
     *
     * @return bool true bila ada callback yatim dan penerapannya berhasil
     */
    public function replayOrphansFor(VipTransaction $transaction): bool
    {
        if ($transaction->trx_id === null || $transaction->is_final) {
            return false;
        }

        $logs = VipWebhookLog::where('matched', false)
            ->where('signature_valid', true)
            ->where('trx_id', $transaction->trx_id)
            ->where('created_at', '>=', Carbon::now()->subHours(self::ORPHAN_TTL_HOURS))
            ->orderBy('id')
            ->get();

        if ($logs->isEmpty()) {
            return false;
        }

        VipWebhookLog::whereKey($logs->modelKeys())->increment('attempts');

        // Hasilnya ditentukan status dari provider, bukan isi callback, jadi
        // satu verifikasi cukup untuk seluruh callback yatim transaksi ini.
        $result = $this->verifyAndApply($transaction, $this->rowFrom((array) $logs->last()->payload));

        if ($result['applied']) {
            VipWebhookLog::whereKey($logs->modelKeys())->update(['matched' => true]);
        }

        return $result['applied'];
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
     * @param  int|null             $statusTimeout Detik untuk panggilan status() di bawah.
     *                              Null (default) = 'timeout' biasa (60 dtk) — dipakai
     *                              replayOrphansFor() dan replayOrphanWebhooks() (cron
     *                              orphans), supaya proses batch/latar belakang tidak
     *                              berubah. HANYA webhook HTTP real-time
     *                              (VipaymentWebhookController) yang meneruskan
     *                              config('vipayment.webhook_status_timeout'); provider
     *                              yang lambat di jendela pendek ini dibalas 503 (retry)
     *                              dan tetap dijaring reconcile 2 menit — tidak pernah
     *                              membuat status final dari payload callback.
     * @return array{applied: bool, reason: string}
     */
    public function verifyAndApply(VipTransaction $transaction, array $callbackRow, ?int $statusTimeout = null): array
    {
        // Sudah final: apply() hanya menyentuh last_status_at. Tanpa panggilan
        // API, supaya callback berulang murah dan idempoten.
        if ($transaction->is_final || $transaction->trx_id === null) {
            $this->updater->apply($transaction, []);

            return ['applied' => true, 'reason' => 'final'];
        }

        try {
            $row = $this->client->status($transaction->kind, $transaction->trx_id, $statusTimeout);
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
     * Tanya ulang status transaksi yang belum final. HANYA membaca status dari
     * provider — tidak pernah membuat order, jadi aman dijalankan sering.
     *
     * Beban ke provider dibatasi dua cara: jeda antar-poll makin panjang seiring
     * umur transaksi (POLL_TIERS; pesanan sosial media bisa berjam-jam di
     * `processing`), dan satu run berhenti setelah $budgetSeconds supaya tidak
     * melewati jadwal berikutnya bila provider lambat. Sisanya diambil run
     * berikutnya (urutan last_status_at menaruh yang paling lama tidak dicek di depan).
     *
     * @return array{checked: int, updated: int, failed: int, timed_out: bool}
     */
    public function pollOpenTransactions(int $limit = 200, int $minAgeSeconds = 60, int $budgetSeconds = 90): array
    {
        $checked = $updated = $failed = 0;
        $timedOut = false;
        $now      = Carbon::now();
        $deadline = $budgetSeconds > 0 ? microtime(true) + $budgetSeconds : null;

        $transactions = VipTransaction::open()
            ->where('provider', 'vipayment')   // transaksi Digiflazz punya rekonsiliasi sendiri
            ->whereNotNull('trx_id')
            ->where('created_at', '<=', $now->copy()->subSeconds($minAgeSeconds))
            ->where(function ($q) use ($now) {
                $lower = 0;

                foreach (self::POLL_TIERS as [$maxAge, $gap]) {
                    $q->orWhere(function ($tier) use ($now, $lower, $maxAge, $gap) {
                        // Umur transaksi berada di [$lower, $maxAge) detik, dihitung
                        // dari saat dibayar (fallback created_at): checkout lama
                        // yang baru dibayar tetap diperlakukan sebagai transaksi baru.
                        $tier->whereRaw(self::AGE_BASIS . ' <= ?', [$now->copy()->subSeconds($lower)->toDateTimeString()]);

                        if ($maxAge < PHP_INT_MAX) {
                            $tier->whereRaw(self::AGE_BASIS . ' > ?', [$now->copy()->subSeconds($maxAge)->toDateTimeString()]);
                        }

                        if ($gap > 0) {
                            $tier->where(fn($w) => $w
                                ->whereNull('last_status_at')
                                ->orWhere('last_status_at', '<=', $now->copy()->subSeconds($gap)));
                        }
                    });

                    $lower = $maxAge;
                }
            })
            ->orderBy('last_status_at')
            ->limit($limit)
            ->get();

        foreach ($transactions as $transaction) {
            if ($deadline !== null && microtime(true) >= $deadline) {
                $timedOut = true;

                break;
            }

            // Provider sebelumnya tidak mengenali trx_id ini: jangan ditanya tiap
            // putaran. last_status_at sengaja TIDAK disentuh (tampil ke admin dan
            // di email sebagai waktu status terakhir), jadi penandanya di cache.
            $unknownKey = 'vipayment-poll:unknown:' . $transaction->getKey();

            if (Cache::has($unknownKey)) {
                continue;
            }

            $checked++;

            try {
                $row = $this->client->status($transaction->kind, $transaction->trx_id);
            } catch (Throwable $e) {
                $failed++;
                report($e);

                continue;
            }

            if ($row === null) {
                Cache::put($unknownKey, true, self::UNKNOWN_RECHECK_SECONDS);

                continue;
            }

            $before = $transaction->status;
            $this->updater->apply($transaction, $row);

            if ($transaction->status !== $before) {
                $updated++;
            }
        }

        return ['checked' => $checked, 'updated' => $updated, 'failed' => $failed, 'timed_out' => $timedOut];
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
     * Pengiriman berstatus `sending` yang masih di dalam jendela
     * OrderService::SENDING_WINDOW_SECONDS berarti proses lain (callback/admin)
     * SEDANG mengirim — bukan macet. Dilewati diam-diam, tanpa alarm; kalau
     * sampai jendela habis dan tak kunjung selesai, barulah dianggap ambigu.
     *
     * @return array{checked: int, fulfilled: int, stuck: int, failed: int, in_flight: int}
     */
    public function reconcilePaidUnfulfilled(int $limit = 50, int $minAgeSeconds = 120): array
    {
        $checked = $fulfilled = $stuck = $failed = $inFlight = 0;
        $cutoff  = Carbon::now()->subSeconds($minAgeSeconds);

        VipTransaction::query()
            ->where('provider', 'vipayment')
            ->where('payment_status', VipTransaction::PAY_PAID)
            ->whereNull('trx_id')
            // canceled ikut: lunas yang sempat berstatus batal (mis. EXPIRED lalu PAID)
            // tetap harus dipulihkan — claimDispatch() membuka kembali statusnya.
            ->whereIn('status', [VipTransaction::STATUS_PENDING, VipTransaction::STATUS_UNPAID, VipTransaction::STATUS_CANCELED])
            ->where(fn($q) => $q->where('paid_at', '<=', $cutoff)->orWhere(fn($q) => $q->whereNull('paid_at')->where('updated_at', '<=', $cutoff)))
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->each(function (VipTransaction $transaction) use (&$checked, &$fulfilled, &$stuck, &$failed, &$inFlight) {
                $checked++;

                // Sedang dikirim proses lain dan masih dalam jendela: bukan macet,
                // dan JANGAN dikirim ulang. Dicek ulang di run berikutnya.
                if ($this->sendingInFlight($transaction)) {
                    $inFlight++;

                    return;
                }

                $this->escalateIfOverdue($transaction);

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
                    } elseif ($this->sendingInFlight($result)) {
                        // fulfill() kalah kunci dari proses yang sedang mengirim.
                        $inFlight++;
                    } elseif ($result->dispatch_state !== null
                        && !in_array($result->dispatch_state, VipTransaction::DISPATCH_ALLOWED_TO_SEND, true)) {
                        $stuck++;
                        $this->alertStuck($result, $result->dispatch_state);
                    }
                } catch (VipaymentDispatchBlockedException $e) {
                    $transaction->refresh();

                    // Ditolak karena proses lain masih mengirim (jendela belum habis).
                    if ($this->sendingInFlight($transaction)) {
                        $inFlight++;

                        return;
                    }

                    $stuck++;
                    $this->alertStuck($transaction, $transaction->dispatch_state);
                } catch (Throwable $e) {
                    $failed++;
                    report($e);
                    Log::error("Rekonsiliasi pesanan lunas {$transaction->reference} gagal: {$e->getMessage()}");
                }
            });

        return ['checked' => $checked, 'fulfilled' => $fulfilled, 'stuck' => $stuck, 'failed' => $failed, 'in_flight' => $inFlight];
    }

    /**
     * Lunas tetapi terlalu lama belum punya hasil pengiriman: tandai butuh
     * penanganan (apa pun penyebabnya — saldo, macet, proses mati, ambigu)
     * supaya tidak menggantung tanpa batas. Hanya menandai dan memberi tahu;
     * tidak mengubah status dan tidak mengirim ulang. Penanda dengan penyebab
     * lain (mis. layanan tidak tersedia) dibiarkan — sudah lebih spesifik.
     */
    private function escalateIfOverdue(VipTransaction $transaction): void
    {
        $limit = max(1, (int) config('vipayment.paid_unfulfilled_alert_minutes', 30));
        $since = $transaction->paid_at ?? $transaction->updated_at;

        if ($since === null || $since->gt(Carbon::now()->subMinutes($limit))) {
            return;
        }

        $current = $transaction->attention_reason;

        if ($current !== null && $current !== OrderAttention::PAID_UNFULFILLED) {
            return;
        }

        app(OrderAttention::class)->flag(
            $transaction,
            OrderAttention::PAID_UNFULFILLED,
            'Lunas sejak ' . $since->format('d/m/Y H:i') . ', status pengiriman: ' . ($transaction->dispatch_state ?? 'belum dicoba') . '.'
        );
    }

    /** True bila penanda `sending` masih di dalam jendela OrderService::SENDING_WINDOW_SECONDS. */
    private function sendingInFlight(VipTransaction $transaction): bool
    {
        if ($transaction->dispatch_state !== VipTransaction::DISPATCH_SENDING) {
            return false;
        }

        $at = data_get($transaction->meta, 'provider_dispatch.at');

        return $at !== null
            && Carbon::parse($at)->gt(Carbon::now()->subSeconds(OrderService::SENDING_WINDOW_SECONDS));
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

            if (config('mail-notifications.ops_alerts_enabled') && filled($to)) {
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
            SafeMailLog::error('mail.reconciler.stuck_alert_failed', $e, ['reference' => $transaction->reference]);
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
