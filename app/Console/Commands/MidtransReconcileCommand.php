<?php

namespace App\Console\Commands;

use App\Models\VipTransaction;
use App\Services\Midtrans\MidtransClient;
use App\Services\Midtrans\PaymentService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Cocokkan ulang transaksi yang masih "menunggu pembayaran" dengan status
 * sebenarnya di Midtrans.
 *
 * Webhook adalah jalur utama dan tetap yang tercepat. Perintah ini jaring
 * pengaman untuk kasus notifikasi tidak pernah sampai: server sedang mati,
 * URL notifikasi salah/berubah (tunnel ngrok atau cloudflare yang alamatnya
 * berganti tiap restart), atau — seperti yang sudah terjadi — endpoint-nya
 * ditolak middleware sebelum controller jalan.
 *
 * Aman dijalankan berulang: pemroses yang dipakai sama persis dengan yang
 * dipakai webhook (PaymentService::handleNotification), jadi kunci baris,
 * penolakan status mundur, dan pencegahan kirim ulang order ke provider
 * semuanya tetap berlaku. Payload dari endpoint /status Midtrans tidak
 * mengandung signature_key, jadi di sini ditandai sebagai terpercaya karena
 * datanya kita tarik sendiri dari API Midtrans, bukan diterima dari luar.
 */
class MidtransReconcileCommand extends Command
{
    protected $signature = 'midtrans:reconcile
                            {--hours=48 : Rentang jam ke belakang yang diperiksa}
                            {--reference= : Periksa satu reference saja}
                            {--dry-run : Tampilkan saja, jangan ubah apa pun}';

    protected $description = 'Sinkronkan status pembayaran Midtrans untuk transaksi yang masih menunggu pembayaran.';

    public function handle(MidtransClient $midtrans, PaymentService $payments): int
    {
        if (!$midtrans->isConfigured()) {
            $this->error('Kredensial Midtrans belum diisi.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        $query = VipTransaction::query()
            ->whereNotNull('payment_reference')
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

        $applied = 0;

        foreach ($transactions as $transaction) {
            $orderId = (string) $transaction->payment_reference;

            try {
                $status = $midtrans->status($orderId);
            } catch (Throwable $e) {
                // 404 wajar: tagihan yang tokennya terbit tapi tidak pernah
                // dibuka pelanggan tidak punya catatan di Midtrans.
                $this->line("  {$transaction->reference}: gagal cek ({$e->getMessage()})");

                continue;
            }

            $trxStatus = (string) data_get($status, 'transaction_status', '-');

            if ($dryRun) {
                $this->line("  {$transaction->reference}: {$trxStatus}");

                continue;
            }

            try {
                $log = $payments->handleNotification($status + ['trusted_source' => true], 'console');
            } catch (Throwable $e) {
                $this->line("  {$transaction->reference}: gagal diproses ({$e->getMessage()})");

                continue;
            }

            $this->line("  {$transaction->reference}: {$trxStatus} — " . ($log->note ?? '-'));

            if ($log->applied) {
                $applied++;
            }
        }

        $this->info($dryRun ? 'Selesai (dry run).' : "Selesai. {$applied} transaksi diperbarui.");

        return self::SUCCESS;
    }
}
