<?php

namespace App\Console\Commands;

use App\Models\DigiflazzBalanceCheck;
use App\Services\Digiflazz\DigiflazzBalanceRecoveryService;
use Illuminate\Console\Command;

/**
 * Scheduler & CLI command untuk memantau saldo Digiflazz dan secara otomatis
 * melanjutkan transaksi berstatus `waiting_supplier_balance` begitu saldo cukup.
 */
class DigiflazzRecoverBalanceCommand extends Command
{
    protected $signature = 'digiflazz:recover-balance
                            {--refresh-only : Hanya periksa saldo Digiflazz tanpa melanjutkan transaksi}
                            {--force-cooldown : Abaikan jeda cooldown antar percobaan untuk eksekusi manual}';

    protected $description = 'Periksa saldo Digiflazz dan pulihkan otomatis transaksi tertunda (waiting_supplier_balance)';

    public function handle(DigiflazzBalanceRecoveryService $recovery): int
    {
        if (!config('digiflazz.fulfillment_enabled')) {
            $this->warn('Fulfillment Digiflazz dinonaktifkan (DIGIFLAZZ_FULFILLMENT_ENABLED=false). Tidak ada yang diproses.');

            return self::SUCCESS;
        }

        $res = $recovery->runAutoRecovery(
            trigger: DigiflazzBalanceCheck::TRIGGER_SCHEDULER,
            actor: null,
            forceCooldown: (bool) $this->option('force-cooldown'),
            refreshOnly: (bool) $this->option('refresh-only')
        );

        if ($res['skipped_disabled']) {
            $this->info('Auto-recovery saldo Digiflazz sedang nonaktif.');

            return self::SUCCESS;
        }

        if ($res['skipped_locked']) {
            $this->info('Siklus recovery lain sedang berjalan (terkunci). Dilewati dengan aman.');

            return self::SUCCESS;
        }

        $saldoTxt = $res['balance'] !== null ? 'Rp' . number_format((int) $res['balance'], 0, ',', '.') : 'ERR';

        $this->info(sprintf(
            'Selesai: saldo=%s, antrean=%d, diproses=%d, pulih=%d, diproses_provider=%d, menunggu=%d, perlu_review=%d, cooldown=%d',
            $saldoTxt,
            $res['waiting_before'],
            $res['processed'],
            $res['recovered'],
            $res['recovering'],
            $res['still_waiting'],
            $res['needs_review'],
            $res['skipped_cooldown']
        ));

        return self::SUCCESS;
    }
}
