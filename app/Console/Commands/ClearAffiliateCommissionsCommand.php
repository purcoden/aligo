<?php

namespace App\Console\Commands;

use App\Services\Affiliate\AffiliateService;
use Illuminate\Console\Command;

/**
 * Promosikan komisi affiliate yang telah melewati masa tunggu (holding period 24 jam)
 * dari status `pending_clearance` menjadi `available` secara otomatis dan idempoten.
 */
class ClearAffiliateCommissionsCommand extends Command
{
    protected $signature = 'affiliate:clear-commissions
                            {--affiliate= : ID affiliate tertentu (opsional; kosong = semua affiliate)}';

    protected $description = 'Memindahkan komisi affiliate yang telah melewati masa tunggu 24 jam dari Pending ke Saldo Tersedia';

    public function handle(AffiliateService $affiliates): int
    {
        $rawId = $this->option('affiliate');
        $affiliateId = ($rawId !== null && $rawId !== '') ? (int) $rawId : null;

        if ($affiliateId !== null && $affiliateId <= 0) {
            $this->error('Parameter --affiliate harus berupa ID bilangan bulat positif.');

            return self::FAILURE;
        }

        $promoted = $affiliates->clearMaturedCommissions($affiliateId);

        $this->info("Clearance komisi affiliate selesai: {$promoted} komisi dipindahkan ke Saldo Tersedia.");

        return self::SUCCESS;
    }
}
