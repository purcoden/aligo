<?php

namespace App\Console\Commands;

use App\Models\VipService;
use Illuminate\Console\Command;

/**
 * Optimasi harga jual secara idempotent untuk seluruh SKU nominal kecil
 * (sell_price <= Rp25.000) berdasarkan modal aktual Digiflazz.
 *
 * Aturan margin minimum:
 * - Margin minimum Rp80 per SKU (sebelum biaya payment gateway).
 * - SKU dengan margin < Rp80 dinaikkan ke ceil((modal + 80) / 100) * 100
 *   (minimal modal + 80).
 * - SKU dengan margin >= Rp80 TIDAK boleh diturunkan.
 * - Tidak ada batas maksimum margin baru.
 * - Menyimpan margin_type = 'flat' dan margin_value = margin baru agar
 *   terlindungi saat sinkronisasi Digiflazz berikutnya.
 * - Tidak mengubah seller, stok, status, maupun SKU di luar target.
 */
class OptimizeSmallNominalsPricingCommand extends Command
{
    public const MIN_MARGIN = 80;

    protected $signature = 'pricing:optimize-small-nominals
                            {--dry-run : Simulasi tanpa menyimpan perubahan ke database}
                            {--max-price=25000 : Batas atas harga jual target (default Rp25.000)}';

    protected $description = 'Terapkan margin minimum Rp80 secara idempotent untuk SKU nominal kecil (<= Rp25.000) berdasarkan modal aktual Digiflazz';

    public static function calculateTargetPrice(int $cost, int $currentSell): int
    {
        // SKU yang margin-nya sudah >= Rp80 tidak boleh diturunkan.
        if (($currentSell - $cost) >= self::MIN_MARGIN) {
            return $currentSell;
        }

        // SKU dengan margin < Rp80 dinaikkan ke kelipatan Rp100 terdekat dengan margin >= Rp80.
        $target = (int) (ceil(($cost + self::MIN_MARGIN) / 100) * 100);

        if (($target - $cost) < self::MIN_MARGIN) {
            $target = $cost + self::MIN_MARGIN;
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

        $raised = 0;
        $unchanged = 0;
        $oldTotalMargin = 0;
        $newTotalMargin = 0;
        $oldMinMargin = PHP_INT_MAX;
        $oldMaxMargin = 0;
        $newMinMargin = PHP_INT_MAX;
        $newMaxMargin = 0;
        $previewRows = [];

        foreach ($skus as $sku) {
            $cost = (int) $sku->price_basic;
            $oldSell = (int) $sku->sell_price;
            $oldMargin = $oldSell - $cost;
            $newSell = self::calculateTargetPrice($cost, $oldSell);
            $newMargin = $newSell - $cost;

            $oldTotalMargin += $oldMargin;
            $oldMinMargin = min($oldMinMargin, $oldMargin);
            $oldMaxMargin = max($oldMaxMargin, $oldMargin);

            $newTotalMargin += $newMargin;
            $newMinMargin = min($newMinMargin, $newMargin);
            $newMaxMargin = max($newMaxMargin, $newMargin);

            $priceChanged = $oldSell !== $newSell;
            $needsUpdate = $priceChanged
                || $sku->margin_type !== 'flat'
                || (int) $sku->margin_value !== $newMargin;

            if ($priceChanged) {
                $raised++;
                if (count($previewRows) < 12) {
                    $previewRows[] = [
                        $sku->code,
                        $sku->name,
                        'Rp' . number_format($cost, 0, ',', '.'),
                        'Rp' . number_format($oldSell, 0, ',', '.'),
                        'Rp' . number_format($newSell, 0, ',', '.'),
                        'Rp' . number_format($oldMargin, 0, ',', '.') . ' -> Rp' . number_format($newMargin, 0, ',', '.'),
                    ];
                }
            } else {
                $unchanged++;
            }

            if ($needsUpdate && ! $dryRun) {
                $sku->sell_price = $newSell;
                $sku->margin_type = 'flat';
                $sku->margin_value = $newMargin;
                $sku->save();
            }
        }

        $count = $skus->count();
        $oldMinDisplay = $count > 0 ? $oldMinMargin : 0;
        $newMinDisplay = $count > 0 ? $newMinMargin : 0;
        $oldAvg = $count > 0 ? round($oldTotalMargin / $count, 2) : 0;
        $newAvg = $count > 0 ? round($newTotalMargin / $count, 2) : 0;
        $modeLabel = $dryRun ? 'DRY-RUN (tidak ada perubahan ditulis)' : 'APPLY';

        $this->info("[{$modeLabel}] Target <= Rp" . number_format($maxPrice, 0, ',', '.') . ' | Margin minimum Rp' . self::MIN_MARGIN);
        $this->line("Total SKU target  : {$count}");
        $this->line("SKU dinaikkan     : {$raised}");
        $this->line("SKU tidak berubah : {$unchanged}");
        $this->line('Margin sebelum    : total Rp' . number_format($oldTotalMargin, 0, ',', '.') . " | min Rp{$oldMinDisplay} | max Rp{$oldMaxMargin} | avg Rp{$oldAvg}");
        $this->line('Margin sesudah    : total Rp' . number_format($newTotalMargin, 0, ',', '.') . " | min Rp{$newMinDisplay} | max Rp{$newMaxMargin} | avg Rp{$newAvg}");
        $this->line('Catatan           : Margin di atas adalah margin kotor (sebelum biaya payment gateway).');

        if ($previewRows !== []) {
            $this->table(['Code', 'Nama', 'Modal', 'Harga Lama', 'Harga Baru', 'Margin'], $previewRows);
        } else {
            $this->info('Seluruh SKU nominal kecil sudah memenuhi margin minimum Rp' . self::MIN_MARGIN . ' (0 perubahan).');
        }

        return self::SUCCESS;
    }
}
