<?php

namespace App\Console\Commands;

use App\Models\VipTransaction;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Mengarsipkan (soft-delete) transaksi non-lunas / expired agar keluar dari
 * daftar operasional aktif TANPA melakukan hard-delete terhadap catatan
 * keuangan maupun histori audit.
 *
 * Default adalah dry-run; soft-delete hanya ditulis bila `--apply` diberikan.
 */
class ArchiveExpiredTransactionCommand extends Command
{
    protected $signature = 'transactions:archive-expired
        {transactions* : Satu atau lebih ID atau reference transaksi}
        {--actor= : Nama pelaksana pengarsipan (mis. Owner ALIGO)}
        {--reason= : Alasan pengarsipan}
        {--apply : Terapkan soft-delete (arsip non-destruktif)}';

    protected $description = 'Arsipkan (soft-delete) transaksi expired/batal dari daftar operasional tanpa hard-delete.';

    private const ARCHIVABLE_PAYMENT_STATUSES = [
        VipTransaction::PAY_EXPIRED,
        VipTransaction::PAY_FAILED,
        VipTransaction::PAY_UNPAID,
    ];

    private const ARCHIVABLE_FULFILLMENT_STATUSES = [
        VipTransaction::STATUS_CANCELED,
        VipTransaction::STATUS_UNPAID,
    ];

    public function handle(): int
    {
        $identifiers = (array) $this->argument('transactions');
        $actor = trim((string) ($this->option('actor') ?? ''));
        $reason = trim((string) ($this->option('reason') ?? ''));
        $apply = (bool) $this->option('apply');

        if ($actor === '' || $reason === '') {
            $this->error('Parameter wajib: --actor dan --reason harus diisi.');

            return self::FAILURE;
        }

        $targets = [];
        $rows = [];

        foreach ($identifiers as $identifier) {
            $idStr = trim((string) $identifier);
            $tx = is_numeric($idStr)
                ? VipTransaction::withTrashed()->find((int) $idStr)
                : VipTransaction::withTrashed()->where('reference', $idStr)->first();

            if (! $tx) {
                $this->error("Transaksi '{$idStr}' tidak ditemukan.");

                return self::FAILURE;
            }

            if ($tx->trashed()) {
                $rows[] = [
                    (string) $tx->id,
                    $tx->reference,
                    (string) $tx->payment_status,
                    (string) $tx->status,
                    'Rp ' . number_format((int) $tx->payment_amount, 0, ',', '.'),
                    'ALREADY_ARCHIVED (no-op)',
                ];
                continue;
            }

            // Guard ketat: DILARANG mengarsipkan transaksi lunas, sudah dibayar, atau pernah dikirim ke supplier.
            $eligible = in_array($tx->payment_status, self::ARCHIVABLE_PAYMENT_STATUSES, true)
                && in_array($tx->status, self::ARCHIVABLE_FULFILLMENT_STATUSES, true)
                && $tx->paid_at === null
                && $tx->trx_id === null;

            if (! $eligible) {
                $this->error(
                    "DITOLAK: Transaksi {$tx->reference} (ID {$tx->id}) tidak memenuhi syarat arsip "
                    . "(payment_status={$tx->payment_status}, status={$tx->status}, paid_at="
                    . ($tx->paid_at ? 'SET' : 'null') . ', trx_id=' . ($tx->trx_id ?? 'null') . ').'
                );

                return self::FAILURE;
            }

            $targets[] = $tx;
            $rows[] = [
                (string) $tx->id,
                $tx->reference,
                (string) $tx->payment_status,
                (string) $tx->status,
                'Rp ' . number_format((int) $tx->payment_amount, 0, ',', '.'),
                $apply ? 'WILL_ARCHIVE' : 'DRY_RUN_ELIGIBLE',
            ];
        }

        $this->table(
            ['ID', 'Reference', 'Payment Status', 'Fulfillment Status', 'Nominal', 'Aksi'],
            $rows
        );

        if ($targets === []) {
            $this->info('Seluruh transaksi yang diminta sudah berstatus archived (idempotent no-op).');

            return self::SUCCESS;
        }

        if (! $apply) {
            $this->info('[DRY-RUN] Tidak ada perubahan ditulis. Tambahkan --apply untuk mengarsipkan (soft-delete).');

            return self::SUCCESS;
        }

        $nowIso = Carbon::now()->toIso8601String();

        DB::transaction(function () use ($targets, $actor, $reason, $nowIso): void {
            foreach ($targets as $tx) {
                /** @var VipTransaction $fresh */
                $fresh = VipTransaction::withTrashed()->whereKey($tx->id)->lockForUpdate()->firstOrFail();

                if ($fresh->trashed()) {
                    continue;
                }

                $meta = is_array($fresh->meta) ? $fresh->meta : [];
                $meta['archived'] = [
                    'at'     => $nowIso,
                    'by'     => $actor,
                    'reason' => $reason,
                ];

                $fresh->forceFill(['meta' => $meta])->save();
                $fresh->delete(); // SoftDeletes — TIDAK pernah hard-delete!

                Log::info('transaction.archived', [
                    'transaction_id' => $fresh->id,
                    'reference'      => $fresh->reference,
                    'payment_status' => $fresh->payment_status,
                    'status'         => $fresh->status,
                    'actor'          => $actor,
                    'reason'         => $reason,
                ]);
            }
        });

        $this->info('OK: ' . count($targets) . ' transaksi berhasil diarsipkan (soft-delete). Histori audit tetap tersimpan.');

        return self::SUCCESS;
    }
}
