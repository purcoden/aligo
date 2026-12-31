<?php

namespace App\Console\Commands;

use App\Models\VipTransaction;
use App\Services\Payment\OrderAttention;
use App\Support\Heartbeat;
use App\Support\InternationalCurrency;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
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
            // Job provider yang sengaja tidak dijadwalkan tidak boleh memicu alarm "mati".
            if (str_starts_with($name, 'vipayment-') && !config('vipayment.enabled')) {
                continue;
            }
            if (str_starts_with($name, 'digiflazz-') && !config('digiflazz.fulfillment_enabled')) {
                continue;
            }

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

        $priceHeld = VipTransaction::awaitingPriceDecision()->orderBy('id')->limit(100)->get();
        if ($priceHeld->isNotEmpty()) {
            $findings['price-decision-pending'] = $priceHeld->count()
                . ' pesanan menunggu keputusan admin akibat kenaikan harga modal seller (< Rp50): '
                . $priceHeld->pluck('reference')->take(10)->implode(', ') . '.';
        }

        // Bukti transfer yang menunggu verifikasi admin: hanya diingatkan, tidak pernah
        // disetujui/ditutup otomatis (uang pelanggan mungkin benar-benar masuk).
        $awaiting = VipTransaction::query()
            ->where('payment_status', VipTransaction::PAY_AWAITING_VERIFICATION)
            ->where('updated_at', '<=', Carbon::now()->subHours(max(1, (int) config('ops.awaiting_verification_hours', 12))))
            ->orderBy('id')->limit(100)->get();

        if ($awaiting->isNotEmpty()) {
            $findings['awaiting-verification'] = $awaiting->count() . ' bukti transfer menunggu verifikasi admin > '
                . config('ops.awaiting_verification_hours', 12) . ' jam: ' . $awaiting->pluck('reference')->take(10)->implode(', ') . '.';
        }

        // Job antrean yang gagal permanen (setelah semua percobaan) tersimpan di
        // failed_jobs tetapi tidak ada yang melihatnya tanpa pemantauan ini.
        if (Schema::hasTable('failed_jobs')) {
            $window = Carbon::now()->subHours(max(1, (int) config('ops.failed_jobs_window_hours', 24)));
            $failed = DB::table('failed_jobs')->where('failed_at', '>=', $window)->count();

            if ($failed > 0) {
                $findings['failed-jobs'] = "{$failed} job antrean gagal dalam "
                    . config('ops.failed_jobs_window_hours', 24) . ' jam terakhir. Periksa `php artisan queue:failed`, lalu `queue:retry` atau `queue:flush` setelah penyebabnya jelas.';
            }
        }

        // Pemantauan kesegaran kurs internasional (fx:refresh-rates). Hanya membaca
        // status stale + mencatat log terstruktur; tidak memicu fetch atau mengubah kurs.
        if (InternationalCurrency::isRateStale()) {
            $source = InternationalCurrency::activeRateSource();
            $effectiveAt = InternationalCurrency::activeRateEffectiveAt() ?: 'unknown';
            $ttlHours = max(1, (int) config('international_payment.rate_ttl_hours', 24));
            $findings['fx-stale'] = "Kurs mata uang internasional melewati TTL {$ttlHours} jam (sumber: {$source}, efektif: {$effectiveAt}). Periksa jadwal `fx:refresh-rates`.";

            Log::warning('ops.watchdog.fx_stale', [
                'rate_source'       => $source,
                'rate_effective_at' => $effectiveAt,
                'rate_ttl_hours'    => $ttlHours,
                'dry_run'           => $dry,
            ]);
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

        if (! config('mail-notifications.ops_alerts_enabled') || blank($to)) {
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

        // Notifikasi email admin dinonaktifkan; seluruh temuan watchdog tetap dicatat di log operasional.
        Log::warning('ops.watchdog.findings', ['findings' => $lines]);
    }
}
