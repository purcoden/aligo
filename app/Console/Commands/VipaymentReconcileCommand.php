<?php

namespace App\Console\Commands;

use App\Services\Vipayment\Reconciler;
use Illuminate\Console\Command;

class VipaymentReconcileCommand extends Command
{
    protected $signature = 'vipayment:reconcile
        {--limit=200 : Maksimal transaksi yang dipoll dalam satu jalan}';

    protected $description = 'Cocokkan callback yatim dan tarik status transaksi yang belum final';

    public function handle(Reconciler $reconciler): int
    {
        @set_time_limit(0);

        // Urutannya penting: callback yatim diputar dulu supaya transaksi yang
        // sudah punya jawaban tidak ikut dipoll ke provider.
        $orphans = $reconciler->replayOrphanWebhooks();
        $this->info("Callback yatim: {$orphans['replayed']} cocok, {$orphans['expired']} kedaluwarsa.");

        $poll = $reconciler->pollOpenTransactions((int) $this->option('limit'));
        $this->info("Polling status: {$poll['checked']} dicek, {$poll['updated']} berubah, {$poll['failed']} gagal.");

        return self::SUCCESS;
    }
}
