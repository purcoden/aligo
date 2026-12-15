<?php

namespace App\Console\Commands;

use App\Services\Vipayment\Reconciler;
use App\Support\Heartbeat;
use Illuminate\Console\Command;

/**
 * Tiga tugas rekonsiliasi VIP Reseller, dipilih lewat --only:
 *
 *   orphans  putar ulang callback yang belum menemukan transaksinya   (baca provider)
 *   status   tarik status pesanan yang belum final                    (baca provider)
 *   paid     teruskan pesanan LUNAS yang belum sampai ke provider     (BISA MEMBUAT ORDER)
 *
 * Dipisah karena profil risikonya beda: `orphans` dan `status` hanya membaca
 * dan boleh sering (dijadwalkan tiap 2 menit), sedangkan `paid` satu-satunya
 * yang bisa memicu OrderService::fulfill() — tetap konservatif (tiap 5 menit).
 * Tanpa --only semuanya dijalankan, seperti sebelum dipisah.
 */
class VipaymentReconcileCommand extends Command
{
    private const TASKS = ['orphans', 'status', 'paid'];

    protected $signature = 'vipayment:reconcile
        {--only= : Tugas yang dijalankan, dipisah koma: orphans,status,paid (default: semua)}
        {--limit=200 : Maksimal transaksi yang dipoll dalam satu jalan}
        {--budget=90 : Batas waktu (detik) untuk polling status dalam satu jalan}';

    protected $description = 'Cocokkan callback yatim, tarik status transaksi yang belum final, dan teruskan pesanan lunas yang tertahan';

    public function handle(Reconciler $reconciler): int
    {
        if (!config('vipayment.enabled')) {
            $this->warn('VIP Reseller dinonaktifkan (VIPAYMENT_ENABLED=false). Digiflazz adalah provider operasional; tidak ada yang dijalankan.');

            return self::SUCCESS;
        }

        $tasks = $this->tasks();

        if ($tasks === null) {
            $this->error('Nilai --only tidak dikenal. Gunakan: ' . implode(', ', self::TASKS) . '.');

            return self::FAILURE;
        }

        @set_time_limit(0);

        // Urutannya penting: callback yatim diputar dulu supaya transaksi yang
        // sudah punya jawaban tidak ikut dipoll ke provider.
        if (in_array('orphans', $tasks, true)) {
            $orphans = $reconciler->replayOrphanWebhooks();
            $this->info("Callback yatim: {$orphans['replayed']} cocok, {$orphans['expired']} kedaluwarsa.");
        }

        if (in_array('status', $tasks, true)) {
            $poll = $reconciler->pollOpenTransactions((int) $this->option('limit'), 60, (int) $this->option('budget'));
            Heartbeat::beat(Heartbeat::VIP_STATUS);
            $this->info("Polling status: {$poll['checked']} dicek, {$poll['updated']} berubah, {$poll['failed']} gagal."
                . ($poll['timed_out'] ? ' Batas waktu tercapai, sisanya di jalan berikutnya.' : ''));
        }

        // Pesanan yang sudah dibayar tetapi tidak pernah sampai ke provider.
        // Yang hasil pengirimannya ambigu TIDAK dikirim ulang — hanya diperingatkan.
        if (in_array('paid', $tasks, true)) {
            $paid = $reconciler->reconcilePaidUnfulfilled();
            Heartbeat::beat(Heartbeat::VIP_PAID);
            $this->info("Lunas belum terkirim: {$paid['checked']} dicek, {$paid['fulfilled']} diteruskan, {$paid['in_flight']} sedang dikirim, {$paid['stuck']} tertahan (butuh admin), {$paid['failed']} gagal.");
        }

        return self::SUCCESS;
    }

    /** @return array<int, string>|null null bila ada nilai yang tidak dikenal */
    private function tasks(): ?array
    {
        $only = trim((string) $this->option('only'));

        if ($only === '') {
            return self::TASKS;
        }

        $tasks = array_values(array_unique(array_filter(array_map('trim', explode(',', $only)))));

        return $tasks !== [] && array_diff($tasks, self::TASKS) === [] ? $tasks : null;
    }
}
