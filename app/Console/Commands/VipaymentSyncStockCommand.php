<?php

namespace App\Console\Commands;

use App\Services\Vipayment\StockSync;
use App\Services\Vipayment\VipaymentClient;
use Illuminate\Console\Command;
use Throwable;

/**
 * Penyegaran stok layanan game, dijalankan tiap menit oleh penjadwal.
 *
 * Endpoint service-stock hanya menerima satu kode layanan per request, jadi
 * perintah ini TIDAK menyapu katalog — ia mengambil potongan terlama dari
 * antrean rotasi (lihat App\Services\Vipayment\StockSync). Menaikkan --limit
 * mempercepat putaran dengan menaikkan beban ke provider secara linear.
 */
class VipaymentSyncStockCommand extends Command
{
    protected $signature = 'vipayment:sync-stock
        {--limit=60 : Maksimal layanan yang dicek dalam satu jalan}
        {--budget=50 : Batas waktu (detik) satu jalan; harus di bawah jarak antar-jadwal}
        {--code=* : Paksa kode layanan tertentu (mis. --code=ML14-S14), lewati antrean rotasi}';

    protected $description = 'Segarkan stok layanan game VIP Reseller secara rotasi';

    public function handle(VipaymentClient $client, StockSync $sync): int
    {
        if (!config('vipayment.enabled')) {
            $this->warn('VIP Reseller dinonaktifkan (VIPAYMENT_ENABLED=false). Digiflazz adalah provider operasional; tidak ada yang dijalankan.');

            return self::SUCCESS;
        }

        if (!$client->isConfigured()) {
            $this->error('Kredensial VIP Reseller belum diisi di file .env.');

            return self::FAILURE;
        }

        @set_time_limit(0);

        try {
            $result = $sync->sync(
                (int) $this->option('limit'),
                (int) $this->option('budget'),
                array_values(array_filter((array) $this->option('code')))
            );
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Stok: %d dicek, %d berstok, %d tanpa stok, %d berubah, %d gagal.%s',
            $result['checked'],
            $result['supported'],
            $result['unsupported'],
            $result['changed'],
            $result['failed'],
            $result['timed_out'] ? ' Batas waktu tercapai, sisanya di jalan berikutnya.' : ''
        ));

        return self::SUCCESS;
    }
}
