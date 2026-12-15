<?php

namespace App\Console\Commands;

use App\Models\VipService;
use App\Services\Vipayment\ServiceCatalogSync;
use App\Services\Vipayment\VipaymentClient;
use Illuminate\Console\Command;
use Throwable;

class VipaymentSyncServicesCommand extends Command
{
    protected $signature = 'vipayment:sync-services
        {--kind= : Batasi ke satu katalog: game, prepaid, atau social. Kosong = semua}
        {--filter= : Brand/kategori tertentu, mis. "Mobile Legends A" atau "XL"}';

    protected $description = 'Sinkronisasi katalog layanan VIP Reseller (Game & Streaming, Prepaid, Sosial Media)';

    public function handle(VipaymentClient $client, ServiceCatalogSync $sync): int
    {
        if (!config('vipayment.enabled')) {
            $this->warn('VIP Reseller dinonaktifkan (VIPAYMENT_ENABLED=false). Digiflazz adalah provider operasional; tidak ada yang dijalankan.');

            return self::SUCCESS;
        }

        @set_time_limit(0);

        if (!$client->isConfigured()) {
            $this->error('Kredensial VIP Reseller belum diisi di file .env.');

            return self::FAILURE;
        }

        $kinds = $this->resolveKinds();

        if ($kinds === []) {
            $this->error('Katalog tidak dikenal. Pilihan: ' . implode(', ', array_keys(VipService::kinds())));

            return self::FAILURE;
        }

        try {
            $info = $client->ping();
            $this->info("Terhubung sebagai {$info['username']} (saldo Rp" . number_format($info['balance'], 0, ',', '.') . ')');
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $summary = [];
        $failed  = false;

        foreach ($kinds as $kind) {
            $label = VipService::kinds()[$kind]['label'];

            try {
                $result    = $sync->sync($kind, $this->option('filter'));
                $summary[] = [$label, $result['fetched'], $result['created'], $result['updated'], $result['retired'], $result['deactivated']];
            } catch (Throwable $e) {
                // Satu katalog gagal tidak boleh membatalkan katalog lainnya.
                $failed = true;
                $this->error("{$label}: {$e->getMessage()}");
            }
        }

        if ($summary !== []) {
            $this->table(['Katalog', 'Ditarik', 'Baru', 'Diperbarui', 'Ditandai Habis', 'Dinonaktifkan Otomatis'], $summary);
        }

        if ($summary !== [] && config('vipayment.deactivate_empty_on_sync')) {
            $total = array_sum(array_column($summary, 5));
            $this->info("{$total} produk berstatus empty dinonaktifkan otomatis (VIPAYMENT_DEACTIVATE_EMPTY_ON_SYNC aktif).");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** @return array<int, string> */
    private function resolveKinds(): array
    {
        $kind = $this->option('kind');

        if ($kind === null || $kind === '') {
            return array_keys(VipService::kinds());
        }

        return VipService::isValidKind($kind) ? [$kind] : [];
    }
}
