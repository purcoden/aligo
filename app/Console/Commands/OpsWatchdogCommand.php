<?php

namespace App\Console\Commands;

use App\Mail\OpsAlertMail;
use App\Models\VipTransaction;
use App\Services\Payment\OrderAttention;
use App\Support\Heartbeat;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Pemantau jaring pengaman: memastikan reconcile & antrean email benar-benar
 * berjalan, dan tidak ada pesanan lunas yang menggantung tanpa hasil
 * pengiriman. Hanya membaca dan memberi tahu — tidak mengirim ulang order,
 * tidak mengubah status pembayaran atau pesanan.
 *
 * Keterbatasan: ikut mati bila cron `schedule:run` itu sendiri mati. Untuk
 * itu pantau `ops:watchdog` dari luar (mis. uptime monitor yang memanggil
 * healthcheck) — di luar cakupan kode ini.
 */
class OpsWatchdogCommand extends Command
{
    protected $signature = 'ops:watchdog {--dry-run : Tampilkan temuan tanpa mengirim email atau menandai transaksi}';

    protected $description = 'Periksa denyut reconcile/antrean dan pesanan lunas yang tertahan, lalu beri tahu admin.';

    public function handle(): int
    {
        $dry      = (bool) $this->option('dry-run');
        $findings = [];

        // Awal pemantauan: denyut yang belum pernah ada baru dianggap mati
        // sesudah watchdog sendiri berjalan lebih lama dari ambangnya (deploy baru).
        $since = Cache::rememberForever('ops:watchdog:since', fn() => Carbon::now()->timestamp);
        $since = Carbon::createFromTimestamp((int) $since, config('app.timezone'));

        foreach ((array) config('ops.stale_after_minutes', []) as $name => $minutes) {
            $last  = Heartbeat::last($name);
            $limit = Carbon::now()->subMinutes(max(1, (int) $minutes));

            if (($last ?? $since)->lt($limit)) {
                $findings["stale:{$name}"] = $last === null
                    ? "Proses '{$name}' belum pernah tercatat berjalan sejak pemantauan dimulai ({$since->format('d/m H:i')})."
                    : "Proses '{$name}' terakhir berjalan {$last->format('d/m H:i')} (lebih dari {$minutes} menit lalu).";
            }
        }

        $overdue = Carbon::now()->subMinutes(max(1, (int) config('ops.paid_unfulfilled_minutes', 30)));

        $stuck = VipTransaction::query()
            ->where('payment_status', VipTransaction::PAY_PAID)
            ->whereNull('trx_id')
            ->whereIn('status', [VipTransaction::STATUS_PENDING, VipTransaction::STATUS_UNPAID, VipTransaction::STATUS_CANCELED])
            ->where(fn($q) => $q->where('paid_at', '<=', $overdue)->orWhere(fn($q) => $q->whereNull('paid_at')->where('updated_at', '<=', $overdue)))
            ->orderBy('id')
            ->limit(100)
            ->get();

        if ($stuck->isNotEmpty()) {
            $findings['paid-unfulfilled'] = $stuck->count() . ' pesanan lunas belum punya hasil pengiriman > '
                . config('ops.paid_unfulfilled_minutes') . " menit: " . $stuck->pluck('reference')->take(10)->implode(', ') . '.';
        }

        if ($findings === []) {
            $this->info('Semua normal.');

            return self::SUCCESS;
        }

        foreach ($findings as $line) {
            $this->warn($line);
        }

        if ($dry) {
            return self::SUCCESS;
        }

        // Penanda di panel (tanpa email per transaksi — ringkasannya satu email di bawah).
        foreach ($stuck as $transaction) {
            $current = $transaction->attention_reason;

            if ($current === null || $current === OrderAttention::PAID_UNFULFILLED) {
                app(OrderAttention::class)->flag($transaction, OrderAttention::PAID_UNFULFILLED, 'Terdeteksi ops:watchdog.', alert: false);
            }
        }

        $this->alertAdmin($findings);

        return self::SUCCESS;
    }

    /** @param array<string, string> $findings */
    private function alertAdmin(array $findings): void
    {
        $to = config('mail-notifications.admin_email');

        if (blank($to)) {
            return;
        }

        $hours = max(1, (int) config('ops.alert_interval_hours', 6));
        $lines = [];

        foreach ($findings as $key => $line) {
            // Cache::add atomik: hanya satu proses yang lolos per jendela.
            if (Cache::add("ops:watchdog:alert:{$key}", 1, now()->addHours($hours))) {
                $lines[] = '- ' . $line;
            }
        }

        if ($lines === []) {
            return;
        }

        try {
            Mail::to($to)->send(new OpsAlertMail(
                '[ALIGO] Peringatan sistem: reconcile/antrean bermasalah',
                "Pemantau ALIGO menemukan masalah pada jaring pengaman pembayaran/pesanan:\n\n"
                . implode("\n", $lines)
                . "\n\nPeriksa cron `schedule:run`, log aplikasi, dan halaman Transaksi di panel admin."
                . "\nPeringatan yang sama dikirim ulang paling cepat {$hours} jam kemudian."
            ));
        } catch (Throwable $e) {
            Log::error("Gagal mengirim peringatan watchdog: {$e->getMessage()}");
        }
    }
}
