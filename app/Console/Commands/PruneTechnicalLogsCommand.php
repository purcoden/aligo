<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Membersihkan log teknis non-finansial yang sudah melampaui masa retensi
 * secara bertahap (chunk 1.000 baris per transaksi) tanpa pernah menyentuh
 * histori finansial (vip_transactions, duitku_callbacks, voucher_redemptions,
 * affiliate_commissions, affiliate_payouts, service_price_histories).
 */
class PruneTechnicalLogsCommand extends Command
{
    protected $signature = 'ops:prune-technical-logs
        {--days=180 : Jumlah hari retensi minimal untuk log teknis}
        {--dry-run : Tampilkan estimasi baris tanpa menghapus apa pun}';

    protected $description = 'Prune log teknis non-finansial (provider_webhook_logs, catalog_sync_runs, activity_logs) di luar masa retensi.';

    /** @var array<string, string> table => timestamp column */
    private const ALLOWED_TECHNICAL_TABLES = [
        'provider_webhook_logs' => 'created_at',
        'catalog_sync_runs' => 'created_at',
        'activity_logs' => 'created_at',
    ];

    public function handle(): int
    {
        $days = max(30, (int) $this->option('days'));
        $dryRun = (bool) $this->option('dry-run');
        $cutoff = Carbon::now()->subDays($days);

        $this->info(sprintf(
            '[%s] Retensi log teknis non-finansial: hapus sebelum %s (%d hari).',
            $dryRun ? 'DRY-RUN' : 'APPLY',
            $cutoff->toDateTimeString(),
            $days
        ));

        foreach (self::ALLOWED_TECHNICAL_TABLES as $table => $column) {
            if (! Schema::hasTable($table)) {
                $this->line(" - {$table}: tabel tidak ditemukan, dilewati.");

                continue;
            }

            $count = DB::table($table)->where($column, '<', $cutoff)->count();

            if ($dryRun || $count === 0) {
                $this->line(" - {$table}: {$count} baris kandidat.");

                continue;
            }

            $deletedTotal = 0;
            do {
                $ids = DB::table($table)
                    ->where($column, '<', $cutoff)
                    ->orderBy('id')
                    ->limit(1000)
                    ->pluck('id');

                if ($ids->isEmpty()) {
                    break;
                }

                $deleted = DB::table($table)->whereIn('id', $ids)->delete();
                $deletedTotal += $deleted;
            } while ($ids->count() === 1000);

            $this->line(" - {$table}: {$deletedTotal} baris dihapus.");
        }

        return self::SUCCESS;
    }
}
