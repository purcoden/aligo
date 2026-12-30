<?php

namespace App\Console\Commands;

use App\Models\VipTransaction;
use App\Services\Payment\TransactionRefundService;
use Illuminate\Console\Command;

/**
 * Command rekonsiliasi aman untuk mencatat refund manual yang SUDAH dilakukan
 * oleh pemilik/admin tanpa mengirim uang atau memanggil API payment gateway.
 *
 * Default adalah dry-run; perubahan DB hanya ditulis bila `--apply` diberikan.
 */
class RecordManualRefundCommand extends Command
{
    protected $signature = 'transactions:record-manual-refund
        {transaction : ID atau nomor reference transaksi}
        {--amount= : Nominal refund dalam IDR}
        {--method= : Metode refund (mis. dana_manual, transfer_bca)}
        {--reference= : Nomor referensi/bukti refund resmi (wajib, tidak boleh dikarang)}
        {--actor= : Nama pelaksana refund (mis. Owner ALIGO)}
        {--reason= : Alasan refund (mis. Fulfillment Digiflazz gagal RC 43)}
        {--refunded-at= : Waktu refund aktual (YYYY-MM-DD HH:MM:SS WIB)}
        {--apply : Simpan pencatatan refund ke database}';

    protected $description = 'Catat rekonsiliasi refund manual (idempotent, tanpa mengirim dana / API eksternal).';

    public function handle(TransactionRefundService $refundService): int
    {
        $identifier = trim((string) $this->argument('transaction'));
        $tx = is_numeric($identifier)
            ? VipTransaction::find((int) $identifier)
            : VipTransaction::where('reference', $identifier)->first();

        if (! $tx) {
            $this->error("Transaksi '{$identifier}' tidak ditemukan.");

            return self::FAILURE;
        }

        $amount = (int) ($this->option('amount') ?: 0);
        $method = trim((string) ($this->option('method') ?? ''));
        $reference = trim((string) ($this->option('reference') ?? ''));
        $actor = trim((string) ($this->option('actor') ?? ''));
        $reason = trim((string) ($this->option('reason') ?? ''));
        $refundedAt = trim((string) ($this->option('refunded-at') ?? ''));

        if ($amount <= 0 || $method === '' || $reference === '' || $actor === '' || $reason === '') {
            $this->error('Seluruh field wajib diisi: --amount, --method, --reference, --actor, --reason.');

            return self::FAILURE;
        }

        $this->table(
            ['Field', 'Nilai'],
            [
                ['Transaction ID', (string) $tx->id],
                ['Reference', $tx->reference],
                ['Payment Status (tetap)', (string) $tx->payment_status],
                ['Fulfillment Status (tetap)', (string) $tx->status],
                ['Refund Status Saat Ini', $tx->isRefunded() ? 'refunded' : 'none'],
                ['Nominal Refund', 'Rp ' . number_format($amount, 0, ',', '.')],
                ['Metode Refund', $method],
                ['Referensi Bukti', $reference],
                ['Pelaksana', $actor],
                ['Waktu Refund', $refundedAt !== '' ? $refundedAt : 'now()'],
                ['Alasan', $reason],
            ]
        );

        if ($tx->isRefunded()) {
            $this->warn("Transaksi {$tx->reference} sudah tercatat refund sebelumnya (idempotent no-op).");

            return self::SUCCESS;
        }

        if (! $this->option('apply')) {
            $this->info('[DRY-RUN] Tidak ada perubahan ditulis. Tambahkan --apply untuk mencatat rekonsiliasi refund.');

            return self::SUCCESS;
        }

        $res = $refundService->record($tx, [
            'mode'        => VipTransaction::REFUND_MODE_MANUAL,
            'amount'      => $amount,
            'method'      => $method,
            'reference'   => $reference,
            'actor_name'  => $actor,
            'reason'      => $reason,
            'refunded_at' => $refundedAt !== '' ? $refundedAt : null,
            'idempotent'  => true,
        ]);

        if ($res['recorded']) {
            $this->info("OK: Refund manual untuk {$tx->reference} berhasil dicatat (payment_status={$res['transaction']->payment_status}, status={$res['transaction']->status}, refund_status={$res['transaction']->refund_status}).");
        } else {
            $this->warn("Transaksi {$tx->reference} sudah berstatus refund (tidak diproses ulang).");
        }

        return self::SUCCESS;
    }
}
