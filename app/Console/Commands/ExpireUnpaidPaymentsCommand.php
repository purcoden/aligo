<?php

namespace App\Console\Commands;

use App\Models\VipTransaction;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tutup pesanan pembayaran manual (transfer bank & QRIS statis merchant)
 * yang tidak pernah dibayar.
 *
 * Kanal gateway tidak butuh ini: Midtrans punya expiry sendiri dan
 * mengirim notifikasi 'expire', yang kalaupun hilang tetap tertangkap
 * midtrans:reconcile. Transfer manual tidak lewat gateway sama sekali —
 * tanpa perintah ini, pesanan yang ditinggal pelanggan menggantung sebagai
 * "menunggu pembayaran" selamanya, mengotori daftar transaksi admin dan
 * membuat laporan konversi tidak berarti.
 *
 * Yang SENGAJA tidak disentuh:
 *   - PAY_AWAITING_VERIFICATION — pelanggan sudah transfer dan mengonfirmasi;
 *     uangnya mungkin benar-benar masuk. Hanya admin yang boleh memutuskan.
 *   - Transaksi yang sudah punya trx_id — sudah terlanjur diteruskan ke
 *     provider, apa pun status pembayarannya.
 */
class ExpireUnpaidPaymentsCommand extends Command
{
    protected $signature = 'payments:expire-unpaid
        {--limit=500 : Maksimal transaksi yang ditutup dalam satu jalan}
        {--dry-run : Tampilkan yang akan ditutup tanpa mengubah apa pun}';

    protected $description = 'Tutup pesanan pembayaran manual (transfer & QRIS manual) yang melewati batas waktu';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $now    = Carbon::now();

        $query = VipTransaction::query()
            ->whereIn('payment_group', VipTransaction::MANUAL_GROUPS)
            ->where('payment_status', VipTransaction::PAY_UNPAID)
            ->whereNull('trx_id')
            ->whereNotNull('payment_expired_at')
            ->where('payment_expired_at', '<', $now)
            ->orderBy('payment_expired_at')
            ->limit((int) $this->option('limit'));

        $closed = 0;

        foreach ($query->get() as $transaction) {
            $this->line(sprintf(
                '%s — %s — kedaluwarsa %s',
                $transaction->reference,
                $transaction->buyer_name,
                $transaction->payment_expired_at->format('d/m/Y H:i')
            ));

            if ($dryRun) {
                continue;
            }

            // Kunci baris + cek ulang: pelanggan bisa saja baru mengunggah bukti
            // (status berubah) di antara query di atas dan update ini.
            $done = DB::transaction(function () use ($transaction, $now) {
                $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();

                if ($fresh === null
                    || $fresh->payment_status !== VipTransaction::PAY_UNPAID
                    || $fresh->trx_id !== null
                    || $fresh->payment_expired_at === null
                    || !$fresh->payment_expired_at->lt($now)) {
                    return false;
                }

                $fresh->update([
                    'payment_status' => VipTransaction::PAY_EXPIRED,
                    'status'         => VipTransaction::STATUS_CANCELED,
                    'note'           => 'Batas waktu konfirmasi pembayaran manual terlewat.',
                    // Lepas slot kode unik supaya bisa dipakai transaksi manual
                    // aktif berikutnya di scope yang sama — payment_amount
                    // historis tidak ikut diubah.
                    'payment_unique_code'  => null,
                    'payment_unique_scope' => null,
                ]);

                return true;
            });

            if ($done) {
                $closed++;
            }
        }

        $this->info($dryRun
            ? 'Dry-run selesai. Tidak ada data yang diubah.'
            : "Selesai: {$closed} pesanan pembayaran manual ditutup.");

        return self::SUCCESS;
    }
}
