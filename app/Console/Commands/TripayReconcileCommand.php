<?php

namespace App\Console\Commands;

use App\Models\VipTransaction;
use App\Services\Payment\PaymentService;
use App\Services\Tripay\TripayClient;
use App\Support\Heartbeat;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Cocokkan transaksi Tripay yang masih "menunggu pembayaran" dengan status
 * resmi dari transaction/detail — jaring pengaman bila callback tidak pernah
 * sampai (server mati, URL callback salah, diblok firewall).
 *
 * Aman diulang: pemrosesnya sama dengan callback (kunci baris, tolak status
 * mundur, tidak kirim ulang order ke provider).
 *
 * Callback tetap jalur utama; ini cadangan yang dijadwalkan tiap 2 menit.
 * Supaya tidak memukul API Tripay untuk semua tagihan di setiap putaran, jeda
 * antar-pengecekan per tagihan makin panjang seiring umurnya (GAP_TIERS), dan
 * satu jalan berhenti setelah --budget detik supaya tidak melewati jadwal berikutnya.
 */
class TripayReconcileCommand extends Command
{
    /**
     * Jeda minimal antar-pengecekan per tagihan: [umur tagihan di bawah (detik), jeda (detik)].
     * Tagihan baru dicek tiap putaran; yang sudah lama tidak perlu dipukul tiap 2 menit.
     */
    public const GAP_TIERS = [
        [1200, 0],           // < 20 menit : setiap putaran
        [7200, 300],         // 20 menit – 2 jam : paling cepat tiap 5 menit
        [PHP_INT_MAX, 900],  // > 2 jam : paling cepat tiap 15 menit
    ];

    protected $signature = 'tripay:reconcile
                            {--hours=48 : Rentang jam ke belakang yang diperiksa}
                            {--reference= : Periksa satu reference ALIGO saja (mengabaikan jeda per umur)}
                            {--budget=90 : Batas waktu (detik) satu jalan}
                            {--dry-run : Tampilkan saja, jangan ubah apa pun}';

    protected $description = 'Sinkronkan status pembayaran Tripay untuk transaksi yang masih menunggu pembayaran.';

    public function handle(TripayClient $tripay, PaymentService $payments): int
    {
        if (!$tripay->isConfigured()) {
            $this->error('Kredensial Tripay belum diisi.');

            return self::FAILURE;
        }

        Heartbeat::beat(Heartbeat::TRIPAY_RECONCILE);

        $query = VipTransaction::query()
            ->where('payment_gateway', VipTransaction::GATEWAY_TRIPAY)
            ->where('payment_status', VipTransaction::PAY_UNPAID);

        if ($reference = $this->option('reference')) {
            $query->where('reference', $reference);
        } else {
            $query->where('created_at', '>=', Carbon::now()->subHours((int) $this->option('hours')));
        }

        $transactions = $query->orderBy('id')->limit(300)->get();

        if ($transactions->isEmpty()) {
            $this->info('Tidak ada transaksi yang perlu dicocokkan.');

            return self::SUCCESS;
        }

        $this->info("Memeriksa {$transactions->count()} transaksi...");

        $dryRun   = (bool) $this->option('dry-run');
        $applied  = 0;
        $explicit = (bool) $this->option('reference');
        $budget   = (int) $this->option('budget');
        $deadline = $budget > 0 ? microtime(true) + $budget : null;

        foreach ($transactions as $transaction) {
            if ($deadline !== null && microtime(true) >= $deadline) {
                $this->line('  Batas waktu tercapai, sisanya di jalan berikutnya.');

                break;
            }

            if (!$explicit && !$dryRun && !$this->due($transaction)) {
                continue;
            }

            $tripayReference = (string) data_get($transaction->meta, 'tripay_reference');

            // Create Tripay yang jawabannya tidak sampai: cari tagihannya lewat
            // merchant_ref (dipasang bila ada, ditutup bila pasti tidak ada).
            if ($tripayReference === '' && data_get($transaction->meta, PaymentService::CREATE_PENDING_KEY)) {
                if ($dryRun) {
                    $this->line("  {$transaction->reference}: tagihan tertahan (dry run)");

                    continue;
                }

                $outcome = $payments->recoverPendingCreate($transaction);
                $this->line("  {$transaction->reference}: tagihan tertahan -> {$outcome}");

                if ($outcome === 'adopted') {
                    $applied++;

                    try {
                        $payments->syncFromGateway($transaction->refresh());
                    } catch (Throwable $e) {
                        $this->line("  {$transaction->reference}: sinkronisasi gagal");
                    }
                }

                continue;
            }

            if ($tripayReference === '') {
                $this->line("  {$transaction->reference}: tanpa reference Tripay, dilewati");

                continue;
            }

            try {
                if ($dryRun) {
                    $status = (string) data_get($tripay->transactionDetail($tripayReference), 'status', '-');
                    $this->line("  {$transaction->reference}: {$status}");

                    continue;
                }

                $log = $payments->syncFromGateway($transaction);
            } catch (Throwable $e) {
                $this->line("  {$transaction->reference}: gagal ({$e->getMessage()})");

                continue;
            }

            if ($log === null) {
                $this->line("  {$transaction->reference}: belum ada perubahan");

                continue;
            }

            $this->line("  {$transaction->reference}: " . ($log->status ?? '-') . ' — ' . ($log->note ?? '-'));

            if ($log->applied) {
                $applied++;
            }
        }

        $this->info($dryRun ? 'Selesai (dry run).' : "Selesai. {$applied} transaksi diperbarui.");

        return self::SUCCESS;
    }

    /** Jeda minimal (detik) antar-pengecekan untuk tagihan seumur ini. */
    public static function minGapSeconds(int $ageSeconds): int
    {
        foreach (self::GAP_TIERS as [$below, $gap]) {
            if ($ageSeconds < $below) {
                return $gap;
            }
        }

        return 0;
    }

    /**
     * Apakah tagihan ini sudah waktunya dicek lagi. Penanda "terakhir dicek"
     * disimpan di cache (bukan di baris transaksi/log) supaya mencatat
     * pengecekan tidak menambah tulisan berat ke tabel; kalau cache hilang,
     * akibatnya hanya satu pengecekan ekstra.
     */
    private function due(VipTransaction $transaction): bool
    {
        $gap = self::minGapSeconds($this->ageSeconds($transaction));
        $key = 'tripay-reconcile:last:' . $transaction->getKey();

        // Tagihan baru dicek tiap putaran dan tidak perlu penanda; begitu masuk
        // tingkat berjeda, pengecekan pertama langsung jalan (belum ada penanda).
        if ($gap === 0) {
            return true;
        }

        $last = Cache::get($key);

        if ($last !== null && (Carbon::now()->timestamp - (int) $last) < $gap) {
            return false;
        }

        Cache::put($key, Carbon::now()->timestamp, 3600);

        return true;
    }

    /**
     * Umur tagihan yang sedang aktif. Tagihan bisa diterbitkan ulang untuk
     * transaksi lama (payment_attempt naik), jadi awalnya diperkirakan dari
     * payment_expired_at bila itu lebih baru daripada created_at.
     */
    private function ageSeconds(VipTransaction $transaction): int
    {
        $issued = $transaction->created_at ?? Carbon::now();

        if ($transaction->payment_expired_at !== null) {
            $estimated = $transaction->payment_expired_at->copy()
                ->subMinutes(max(5, (int) config('tripay.expiry_minutes', 60)));

            if ($estimated->gt($issued)) {
                $issued = $estimated;
            }
        }

        return max(0, (int) $issued->diffInSeconds(Carbon::now(), false));
    }
}
