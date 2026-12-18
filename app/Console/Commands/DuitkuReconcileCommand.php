<?php

namespace App\Console\Commands;

use App\Models\VipTransaction;
use App\Services\Duitku\DuitkuClient;
use App\Services\Payment\PaymentService;
use App\Support\Heartbeat;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Cocokkan transaksi Duitku yang masih "menunggu pembayaran" dengan status
 * resmi dari POST /transactionStatus — jaring pengaman bila callback tidak
 * pernah sampai.
 */
class DuitkuReconcileCommand extends Command
{
    public const GAP_TIERS = [
        [1200, 0],           // < 20 menit : setiap putaran
        [7200, 300],         // 20 menit – 2 jam : paling cepat tiap 5 menit
        [PHP_INT_MAX, 900],  // > 2 jam : paling cepat tiap 15 menit
    ];

    protected $signature = 'duitku:reconcile
                            {--hours=48 : Rentang jam ke belakang yang diperiksa}
                            {--reference= : Periksa satu reference ALIGO saja (mengabaikan jeda per umur)}
                            {--budget=90 : Batas waktu (detik) satu jalan}
                            {--dry-run : Tampilkan saja, jangan ubah apa pun}';

    protected $description = 'Sinkronkan status pembayaran Duitku untuk transaksi yang masih menunggu pembayaran.';

    public function handle(DuitkuClient $duitku, PaymentService $payments): int
    {
        if (!$duitku->isConfigured()) {
            $this->error('Kredensial Duitku belum diisi.');

            return self::FAILURE;
        }

        Heartbeat::beat(Heartbeat::DUITKU_RECONCILE);

        $query = VipTransaction::query()
            ->where('payment_gateway', VipTransaction::GATEWAY_DUITKU)
            ->where('payment_status', VipTransaction::PAY_UNPAID);

        if ($reference = $this->option('reference')) {
            $query->where('reference', $reference);
        } else {
            $query->where('created_at', '>=', Carbon::now()->subHours((int) $this->option('hours')));
        }

        $transactions = $query->orderBy('id')->limit(300)->get();

        if ($transactions->isEmpty()) {
            $this->info('Tidak ada transaksi Duitku yang perlu dicocokkan.');

            return self::SUCCESS;
        }

        $this->info("Memeriksa {$transactions->count()} transaksi Duitku...");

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

            if (data_get($transaction->meta, PaymentService::CREATE_PENDING_KEY)) {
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
                    } catch (Throwable) {
                        $this->line("  {$transaction->reference}: sinkronisasi gagal");
                    }
                }

                continue;
            }

            $merchantOrderId = (string) $transaction->payment_reference;

            if ($merchantOrderId === '') {
                $this->line("  {$transaction->reference}: tanpa merchantOrderId Duitku, dilewati");

                continue;
            }

            try {
                if ($dryRun) {
                    $status = (string) data_get($duitku->transactionStatus($merchantOrderId), 'statusCode', '-');
                    $this->line("  {$transaction->reference}: statusCode={$status}");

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

            $this->line("  {$transaction->reference}: " . ($log->result_code ?? '-') . ' — ' . ($log->note ?? '-'));

            if ($log->applied) {
                $applied++;
            }
        }

        $this->info($dryRun ? 'Selesai (dry run).' : "Selesai. {$applied} transaksi diperbarui.");

        return self::SUCCESS;
    }

    private function gapFor(VipTransaction $transaction): int
    {
        $age = $transaction->created_at
            ? (int) $transaction->created_at->diffInSeconds(Carbon::now())
            : 0;

        foreach (self::GAP_TIERS as [$maxAge, $gap]) {
            if ($age < $maxAge) {
                return $gap;
            }
        }

        return 900;
    }

    private function due(VipTransaction $transaction): bool
    {
        $gap = $this->gapFor($transaction);

        if ($gap <= 0) {
            return true;
        }

        $key = 'duitku-reconcile:last:' . $transaction->getKey();

        return Cache::add($key, Carbon::now()->timestamp, $gap);
    }
}
