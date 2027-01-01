<?php

namespace App\Console\Commands;

use App\Services\Digiflazz\DigiflazzSyncRunner;
use Illuminate\Console\Command;

class DigiflazzSyncCatalogCommand extends Command
{
    protected $signature = 'digiflazz:sync-catalog
        {--apply : Tulis ke database (tanpa opsi ini = dry-run, tidak menulis apa pun)}
        {--fresh : Abaikan cache lokal price-list (tetap dibatasi 1x/5 menit oleh Digiflazz)}
        {--if-retry-due : Hanya jalankan jika ada jadwal retry otomatis akibat kegagalan/overlap sync sebelumnya}';

    protected $description = 'Sinkronisasi katalog prepaid Digiflazz ke vip_services (dry-run secara default; tercatat di log audit)';

    public function handle(DigiflazzSyncRunner $runner): int
    {
        if ($this->option('if-retry-due')) {
            $run = $runner->runIfRetryDue();
            if ($run === null) {
                return self::SUCCESS;
            }
        } else {
            $run = $runner->run(!$this->option('apply'), null, 'cli', (bool) $this->option('fresh'));
        }

        if ($run->status !== 'success') {
            $this->error('[' . strtoupper($run->status) . '] ' . $run->error);

            return self::FAILURE;
        }

        $s = (array) $run->summary;
        $this->info(($this->option('apply') ? 'APPLY' : 'DRY-RUN') . " | sumber data: {$s['source']}");
        $this->table(['Ringkasan', 'Jumlah'], [
            ['Produk dari provider', $s['fetched']],
            ['Produk baru', $s['created']],
            ['Diperbarui', $s['updated']],
            ['Tanpa perubahan', $s['unchanged']],
            ['Gagal (tidak valid / duplikat)', $s['failed_rows']],
            ['Harga modal berubah', $s['price_changes']],
            ['Jadi tersedia / tidak tersedia', $s['became_available'] . ' / ' . $s['became_unavailable']],
            ['Hilang dari katalog (ditandai habis)', $s['retired_missing']],
            ['Aktif kembali otomatis', $s['reactivated']],
            ['Tersedia / tidak tersedia di provider', $s['provider_available'] . ' / ' . $s['provider_unavailable']],
            ['Kategori baru (dibuka bila ada SKU tersedia)', count($s['new_categories'])],
        ]);

        return self::SUCCESS;
    }
}
