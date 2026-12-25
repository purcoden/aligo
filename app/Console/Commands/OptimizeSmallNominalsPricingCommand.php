<?php

namespace App\Console\Commands;

use App\Models\VipService;
use Illuminate\Console\Command;

/**
 * Optimasi harga jual progresif bertingkat secara idempotent untuk seluruh SKU
 * nominal kecil aktif berdasarkan harga modal Digiflazz (`price_basic <= Rp25.000`).
 *
 * Skema margin progresif:
 * - Rp0–2.000      : target Rp50
 * - Rp2.001–5.000  : target Rp100
 * - Rp5.001–10.000 : target Rp200
 * - Rp10.001–15.000: target Rp350
 * - Rp15.001–20.000: target Rp500
 * - Rp20.001–25.000: target Rp800
 * - > Rp25.000     : tidak disentuh (pertahankan aturan sebelumnya)
 *
 * Pembulatan ratusan rupiah:
 * - Minimum margin aktual Rp50, maksimum margin aktual Rp800.
 * - Jika `ceil((modal + target) / 100) * 100` menghasilkan margin > Rp800,
 *   turunkan ke `floor((modal + 800) / 100) * 100` agar tetap <= Rp800 dan >= Rp50.
 * - Menyimpan `margin_type = 'flat'` dan `margin_value = margin baru`.
 */
class OptimizeSmallNominalsPricingCommand extends Command
{
    public const MIN_MARGIN = 50;
    public const MAX_MARGIN = 800;
    public const MAX_COST = 25000;

    protected $signature = 'pricing:optimize-small-nominals
                            {--dry-run : Simulasi tanpa menyimpan perubahan ke database}
                            {--max-cost=25000 : Batas atas harga modal target (default Rp25.000)}';

    protected $description = 'Terapkan margin progresif bertingkat (Rp50–Rp800) secara idempotent untuk SKU aktif dengan modal <= Rp25.000';

    public static function targetMarginForCost(int $cost): int
    {
        return match (true) {
            $cost <= 2000  => 50,
            $cost <= 5000  => 100,
            $cost <= 10000 => 200,
            $cost <= 15000 => 350,
            $cost <= 20000 => 500,
            default        => 800,
        };
    }

    public static function tierLabelForCost(int $cost): string
    {
        return match (true) {
            $cost <= 2000  => 'Rp0–2.000',
            $cost <= 5000  => 'Rp2.001–5.000',
            $cost <= 10000 => 'Rp5.001–10.000',
            $cost <= 15000 => 'Rp10.001–15.000',
            $cost <= 20000 => 'Rp15.001–20.000',
            default        => 'Rp20.001–25.000',
        };
    }

    public static function calculateTargetPrice(int $cost, int $currentSell = 0): int
    {
        $targetMargin = self::targetMarginForCost($cost);
        $sell = (int) (ceil(($cost + $targetMargin) / 100) * 100);

        // Jika pembulatan ratusan membuat margin > Rp800, pilih ratusan terdekat <= Rp800.
        if (($sell - $cost) > self::MAX_MARGIN) {
            $sell = (int) (floor(($cost + self::MAX_MARGIN) / 100) * 100);
        }

        // Jaga agar margin aktual tidak pernah < Rp50.
        if (($sell - $cost) < self::MIN_MARGIN) {
            $sell = $cost + self::MIN_MARGIN;
        }

        return $sell;
    }

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $maxCost = max(100, (int) $this->option('max-cost'));

        $skus = VipService::query()
            ->where('is_active', 1)
            ->where('price_basic', '>', 0)
            ->where('price_basic', '<=', $maxCost)
            ->orderBy('price_basic')
            ->get();

        $raised = 0;
        $lowered = 0;
        $unchanged = 0;
        $oldTotalMargin = 0;
        $newTotalMargin = 0;
        $oldMinMargin = PHP_INT_MAX;
        $oldMaxMargin = 0;
        $newMinMargin = PHP_INT_MAX;
        $newMaxMargin = 0;
        $tierCounts = [];
        $previewRows = [];

        foreach ($skus as $sku) {
            $cost = (int) $sku->price_basic;
            $oldSell = (int) $sku->sell_price;
            $oldMargin = $oldSell - $cost;
            $newSell = self::calculateTargetPrice($cost, $oldSell);
            $newMargin = $newSell - $cost;

            $tier = self::tierLabelForCost($cost);
            $tierCounts[$tier] = ($tierCounts[$tier] ?? 0) + 1;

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

            if ($newSell > $oldSell) {
                $raised++;
            } elseif ($newSell < $oldSell) {
                $lowered++;
            } else {
                $unchanged++;
            }

            if ($priceChanged && count($previewRows) < 12) {
                $previewRows[] = [
                    $sku->code,
                    $sku->name,
                    'Rp' . number_format($cost, 0, ',', '.'),
                    'Rp' . number_format($oldSell, 0, ',', '.'),
                    'Rp' . number_format($newSell, 0, ',', '.'),
                    'Rp' . number_format($oldMargin, 0, ',', '.') . ' -> Rp' . number_format($newMargin, 0, ',', '.'),
                ];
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

        $this->info("[{$modeLabel}] Modal <= Rp" . number_format($maxCost, 0, ',', '.') . ' | Margin progresif Rp50–Rp800');
        $this->line("Total SKU aktif   : {$count}");
        $this->line("Naik / Turun / Tetap : {$raised} / {$lowered} / {$unchanged}");
        $this->line('Margin sebelum    : total Rp' . number_format($oldTotalMargin, 0, ',', '.') . " | min Rp{$oldMinDisplay} | max Rp{$oldMaxMargin} | avg Rp{$oldAvg}");
        $this->line('Margin sesudah    : total Rp' . number_format($newTotalMargin, 0, ',', '.') . " | min Rp{$newMinDisplay} | max Rp{$newMaxMargin} | avg Rp{$newAvg}");

        if ($previewRows !== []) {
            $this->table(['Code', 'Nama', 'Modal', 'Harga Lama', 'Harga Baru', 'Margin'], $previewRows);
        } else {
            $this->info('Seluruh SKU nominal kecil sudah sesuai margin progresif Rp50–Rp800 (0 perubahan).');
        }

        return self::SUCCESS;
    }
}
