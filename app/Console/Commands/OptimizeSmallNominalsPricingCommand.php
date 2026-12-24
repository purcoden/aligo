<?php

namespace App\Console\Commands;

use App\Models\VipService;
use Illuminate\Console\Command;

/**
 * Optimasi harga jual ultra-kompetitif secara idempotent untuk seluruh SKU
 * nominal kecil (sell_price <= Rp25.000) berdasarkan modal aktual Digiflazz.
 *
 * Formula: ceil((modal + 20) / 100) * 100
 * - Tidak menaikkan harga jual existing selama masih di atas modal.
 * - Menyimpan margin_type = 'flat' dan margin_value = margin baru agar
 *   terlindungi saat sinkronisasi Digiflazz berikutnya.
 * - Tidak mengubah seller, stok, status, maupun SKU > Rp25.000.
 */
class OptimizeSmallNominalsPricingCommand extends Command
{
    protected $signature = 'pricing:optimize-small-nominals
                            {--dry-run : Simulasi tanpa menyimpan perubahan ke database}
                            {--max-price=25000 : Batas atas harga jual target (default Rp25.000)}';

    protected $description = 'Optimalkan harga jual SKU nominal kecil (<= Rp25.000) secara idempotent menggunakan modal aktual Digiflazz';

    public static function calculateTargetPrice(int $cost, int $currentSell): int
    {
        $target = (int) (ceil(($cost + 20) / 100) * 100);

        // Jangan menaikkan harga jual existing kecuali harga saat ini <= modal.
        if ($target > $currentSell && $currentSell > $cost) {
            $target = $currentSell;
        }

        if ($target <= $cost) {
            $target = $cost + 20;
        }

        return $target;
    }

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $maxPrice = max(100, (int) $this->option('max-price'));

        $skus = VipService::query()
            ->where('sell_price', '<=', $maxPrice)
            ->where('price_basic', '>', 0)
            ->orderBy('sell_price')
            ->get();

        $changed = 0;
        $totalMargin = 0;
        $minMargin = PHP_INT_MAX;
        $maxMargin = 0;
        $previewRows = [];

        foreach ($skus as $sku) {
            $cost = (int) $sku->price_basic;
            $oldSell = (int) $sku->sell_price;
            $newSell = self::calculateTargetPrice($cost, $oldSell);
            $margin = $newSell - $cost;

            $totalMargin += $margin;
            $minMargin = min($minMargin, $margin);
            $maxMargin = max($maxMargin, $margin);

            $needsUpdate = $oldSell !== $newSell
                || $sku->margin_type !== 'flat'
                || (int) $sku->margin_value !== $margin;

            if ($needsUpdate) {
                $changed++;
                if (count($previewRows) < 10) {
                    $previewRows[] = [
                        $sku->code,
                        $sku->name,
                        'Rp' . number_format($cost, 0, ',', '.'),
                        'Rp' . number_format($oldSell, 0, ',', '.'),
                        'Rp' . number_format($newSell, 0, ',', '.'),
                        'Rp' . number_format($margin, 0, ',', '.'),
                    ];
                }

                if (! $dryRun) {
                    $sku->sell_price = $newSell;
                    $sku->margin_type = 'flat';
                    $sku->margin_value = $margin;
                    $sku->save();
                }
            }
        }

        $count = $skus->count();
        $minDisplay = $count > 0 ? $minMargin : 0;
        $modeLabel = $dryRun ? 'DRY-RUN (tidak ada perubahan ditulis)' : 'APPLY';

        $this->info("[{$modeLabel}] Target <= Rp" . number_format($maxPrice, 0, ',', '.'));
        $this->line("Total SKU target : {$count}");
        $this->line("SKU berubah      : {$changed}");
        $this->line('Total margin     : Rp' . number_format($totalMargin, 0, ',', '.') . ' (potensial 1 unit/SKU)');
        $this->line('Min / Max margin : Rp' . number_format($minDisplay, 0, ',', '.') . ' / Rp' . number_format($maxMargin, 0, ',', '.'));

        if ($previewRows !== []) {
            $this->table(['Code', 'Nama', 'Modal', 'Harga Lama', 'Harga Baru', 'Margin'], $previewRows);
        } else {
            $this->info('Seluruh SKU nominal kecil sudah optimal (0 perubahan).');
        }

        return self::SUCCESS;
    }
}
