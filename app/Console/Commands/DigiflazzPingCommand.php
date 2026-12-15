<?php

namespace App\Console\Commands;

use App\Services\Digiflazz\DigiflazzClient;
use App\Services\Digiflazz\DigiflazzException;
use Illuminate\Console\Command;

/**
 * Tes koneksi Digiflazz (read-only): cek saldo + ringkasan daftar harga.
 * Tidak menulis database dan tidak membuat transaksi.
 */
class DigiflazzPingCommand extends Command
{
    protected $signature = 'digiflazz:ping
        {--skip-balance : Lewati cek saldo}
        {--skip-pricelist : Lewati daftar harga}
        {--brand= : Filter brand daftar harga, mis. "MOBILE LEGENDS"}
        {--category= : Filter kategori daftar harga, mis. "Games"}
        {--fresh : Abaikan cache lokal price-list}';

    protected $description = 'Tes koneksi Digiflazz (cek saldo & daftar harga, read-only)';

    private const REQUIRED_FIELDS = [
        'product_name', 'category', 'brand', 'type', 'seller_name', 'price',
        'buyer_sku_code', 'buyer_product_status', 'seller_product_status',
        'unlimited_stock', 'stock', 'multi', 'start_cut_off', 'end_cut_off', 'desc',
    ];

    public function handle(DigiflazzClient $client): int
    {
        $this->line("Mode: {$client->mode()} | username: " . ($client->isConfigured() ? $client->maskedUsername() : '(kosong)'));

        $failed = false;

        if (!$this->option('skip-balance')) {
            try {
                $b = $client->balance();
                $this->info('[OK] cek-saldo: deposit Rp' . number_format((float) $b['deposit'], 0, ',', '.'));
            } catch (DigiflazzException $e) {
                $failed = true;
                $this->error('[GAGAL] cek-saldo: ' . $e->getMessage());
            }
        }

        if (!$this->option('skip-pricelist')) {
            try {
                $r = $client->priceList([
                    'brand' => $this->option('brand'),
                    'category' => $this->option('category'),
                ], (bool) $this->option('fresh'));

                $items = $r['items'];
                $this->info('[OK] price-list: ' . count($items) . ' produk' . ($r['cached'] ? ' (dari cache lokal)' : ' (dari API)'));
                $this->summarize($items);
            } catch (DigiflazzException $e) {
                $failed = true;
                $this->error('[GAGAL] price-list: ' . $e->getMessage());
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** @param array<int, array<string, mixed>> $items */
    private function summarize(array $items): void
    {
        if ($items === []) {
            $this->warn('Daftar harga kosong.');

            return;
        }

        $missing = [];
        $skus = [];
        $dups = 0;
        $byCat = [];
        foreach ($items as $row) {
            foreach (self::REQUIRED_FIELDS as $f) {
                if (!array_key_exists($f, $row)) {
                    $missing[$f] = ($missing[$f] ?? 0) + 1;
                }
            }
            $sku = (string) ($row['buyer_sku_code'] ?? '');
            isset($skus[$sku]) ? $dups++ : $skus[$sku] = true;
            $cat = (string) ($row['category'] ?? '?');
            $byCat[$cat] = ($byCat[$cat] ?? 0) + 1;
        }

        arsort($byCat);
        $this->line('Struktur: ' . ($missing === [] ? 'semua field wajib ada' : 'FIELD HILANG ' . json_encode($missing)) . " | SKU duplikat: {$dups}");
        $this->table(['Kategori', 'Jumlah'], collect($byCat)->take(10)->map(fn ($n, $c) => [$c, $n])->values()->all());

        $sample = array_slice($items, 0, 3);
        $this->table(['SKU', 'Produk', 'Brand', 'Harga', 'Aktif'], array_map(fn ($r) => [
            $r['buyer_sku_code'] ?? '-', $r['product_name'] ?? '-', $r['brand'] ?? '-', $r['price'] ?? '-',
            ($r['buyer_product_status'] ?? false) && ($r['seller_product_status'] ?? false) ? 'ya' : 'tidak',
        ], $sample));
    }
}
