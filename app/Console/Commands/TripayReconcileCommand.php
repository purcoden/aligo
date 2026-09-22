<?php

namespace App\Console\Commands;

use App\Models\VipTransaction;
use App\Services\Payment\PaymentService;
use App\Services\Tripay\TripayClient;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Cocokkan transaksi Tripay yang masih "menunggu pembayaran" dengan status
 * resmi dari transaction/detail — jaring pengaman bila callback tidak pernah
 * sampai (server mati, URL callback salah, diblok firewall).
 *
 * Aman diulang: pemrosesnya sama dengan callback (kunci baris, tolak status
 * mundur, tidak kirim ulang order ke provider).
 */
class TripayReconcileCommand extends Command
{
    protected $signature = 'tripay:reconcile
                            {--hours=48 : Rentang jam ke belakang yang diperiksa}
                            {--reference= : Periksa satu reference ALIGO saja}
                            {--dry-run : Tampilkan saja, jangan ubah apa pun}';

    protected $description = 'Sinkronkan status pembayaran Tripay untuk transaksi yang masih menunggu pembayaran.';

    public function handle(TripayClient $tripay, PaymentService $payments): int
    {
        if (!$tripay->isConfigured()) {
            $this->error('Kredensial Tripay belum diisi.');

            return self::FAILURE;
        }

        $query = VipTransaction::query()
            ->where('payment_gateway', VipTransaction::GATEWAY_TRIPAY)
            ->where('payment_status', VipTransaction::PAY_UNPAID);

        if ($reference = $this->option('reference')) {
            $query->where('reference', $reference);
        } else {
            $query->where('created_at', '>=', Carbon::now()->subHours((int) $this->option('hours')));
        }

        $transactions = $query->orderBy('id')->get();

        if ($transactions->isEmpty()) {
            $this->info('Tidak ada transaksi yang perlu dicocokkan.');

            return self::SUCCESS;
        }

        $this->info("Memeriksa {$transactions->count()} transaksi...");

        $dryRun  = (bool) $this->option('dry-run');
        $applied = 0;

        foreach ($transactions as $transaction) {
            $tripayReference = (string) data_get($transaction->meta, 'tripay_reference');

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

            $this->line("  {$transaction->reference}: " . ($log?->status ?? '-') . ' — ' . ($log?->note ?? '-'));

            if ($log?->applied) {
                $applied++;
            }
        }

        $this->info($dryRun ? 'Selesai (dry run).' : "Selesai. {$applied} transaksi diperbarui.");

        return self::SUCCESS;
    }
}
