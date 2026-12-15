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
 * Kanal gateway tidak butuh ini: Tripay punya expiry sendiri dan
 * mengirim callback EXPIRED, yang kalaupun hilang tetap tertangkap
 * tripay:reconcile. Transfer manual tidak lewat gateway sama sekali —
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

        $orphans = $this->closeOrphanDrafts($now, $dryRun);

        $this->info($dryRun
            ? 'Dry-run selesai. Tidak ada data yang diubah.'
            : "Selesai: {$closed} pesanan pembayaran manual ditutup, {$orphans} draft tanpa tagihan ditutup.");

        return self::SUCCESS;
    }

    /**
     * Draft yatim: pesanan yang dibuat (CheckoutController -> OrderService::draft())
     * tetapi prosesnya mati sebelum PaymentService::charge() menulis tagihan.
     * Barisnya TIDAK punya payment_group/payment_gateway/payment_reference dan
     * payment_expired_at, jadi tidak tersentuh penutupan di atas maupun callback
     * (callback hanya mencari lewat payment_reference). Tanpa ini draft itu
     * tampil selamanya sebagai "menunggu pembayaran" di riwayat pelanggan.
     *
     * Aman karena tidak pernah ada tagihan yang bisa dibayar untuk baris ini:
     *   - tidak ada payment_group, payment_gateway, payment_reference;
     *   - tidak ada trx_id dan tidak bertanda "create pending" (tagihan Tripay
     *     yang mungkin sudah terbentuk — itu urusan tripay:reconcile);
     *   - payment_status masih unpaid dan sudah lebih tua dari batas jendela
     *     checkout (kunci klik-ganda hanya 45 dtk), jadi bukan checkout yang
     *     sedang berjalan.
     * Baris TIDAK dihapus: status menjadi canceled + payment_status expired,
     * disimpan lewat model supaya voucher yang dipakai draft dilepas (observer).
     */
    private function closeOrphanDrafts(Carbon $now, bool $dryRun): int
    {
        $minutes = max(10, (int) config('ops.orphan_draft_minutes', 30));
        $cutoff  = $now->copy()->subMinutes($minutes);

        $candidates = VipTransaction::query()
            ->where('payment_status', VipTransaction::PAY_UNPAID)
            ->where('status', VipTransaction::STATUS_UNPAID)
            ->whereNull('payment_group')
            ->whereNull('payment_gateway')
            ->whereNull('payment_reference')
            ->whereNull('payment_expired_at')
            ->whereNull('trx_id')
            ->where('created_at', '<', $cutoff)
            ->orderBy('id')
            ->limit((int) $this->option('limit'))
            ->get();

        $closed = 0;

        foreach ($candidates as $transaction) {
            $this->line("{$transaction->reference} — draft tanpa tagihan sejak {$transaction->created_at->format('d/m/Y H:i')}");

            if ($dryRun) {
                continue;
            }

            $done = DB::transaction(function () use ($transaction, $cutoff) {
                $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();

                if ($fresh === null
                    || $fresh->payment_status !== VipTransaction::PAY_UNPAID
                    || $fresh->status !== VipTransaction::STATUS_UNPAID
                    || filled($fresh->payment_group)
                    || filled($fresh->payment_gateway)
                    || filled($fresh->payment_reference)
                    || $fresh->payment_expired_at !== null
                    || $fresh->trx_id !== null
                    || data_get($fresh->meta, \App\Services\Payment\PaymentService::CREATE_PENDING_KEY)
                    || $fresh->created_at === null
                    || !$fresh->created_at->lt($cutoff)) {
                    return false;
                }

                $fresh->update([
                    'payment_status' => VipTransaction::PAY_EXPIRED,
                    'status'         => VipTransaction::STATUS_CANCELED,
                    'note'           => 'Pesanan ditutup otomatis: tagihan pembayaran tidak pernah terbit.',
                    'checkout_key'   => null,
                ]);

                return true;
            });

            if ($done) {
                $closed++;
            }
        }

        return $closed;
    }
}
