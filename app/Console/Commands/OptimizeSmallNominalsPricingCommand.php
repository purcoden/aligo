<?php

namespace App\Console\Commands;

use App\Models\VipService;
use App\Support\ProgressivePricing;
use Illuminate\Console\Command;

/**
 * Terapkan sistem Progressive Pricing terpusat (Global, E-Wallet, Token PLN)
 * secara idempotent menggunakan App\Support\ProgressivePricing.
 */
class OptimizeSmallNominalsPricingCommand extends Command
{
    public const MIN_MARGIN = ProgressivePricing::SMALL_MIN_MARGIN;
    public const MAX_MARGIN = ProgressivePricing::SMALL_MAX_MARGIN;
    public const MAX_COST   = ProgressivePricing::SMALL_MAX_COST;

    protected $signature = 'pricing:optimize-small-nominals
                            {--dry-run : Simulasi tanpa menyimpan perubahan ke database}
                            {--max-cost=0 : Batas atas modal (0 = seluruh SKU aktif, mis. 25000 untuk nominal kecil saja)}';

    protected $description = 'Terapkan sistem Progressive Pricing (Global, E-Wallet, Token PLN) secara idempotent berdasarkan modal aktual Digiflazz';

    public static function calculateTargetPrice(int $cost, int $currentSell = 0, ?string $categorySlug = null): int
    {
        return ProgressivePricing::calculateSellPrice($cost, $categorySlug);
    }

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $maxCost = max(0, (int) $this->option('max-cost'));

        $query = VipService::query()
            ->with('serviceCategory:id,slug,name')
            ->where('is_active', 1)
            ->where('price_basic', '>', 0)
            ->orderBy('price_basic');

        if ($maxCost > 0) {
            $query->where('price_basic', '<=', $maxCost);
        }

        $skus = $query->get();

        $raised = 0;
        $lowered = 0;
        $unchanged = 0;
        $oldTotalMargin = 0;
        $newTotalMargin = 0;
        $oldMinMargin = PHP_INT_MAX;
        $oldMaxMargin = 0;
        $newMinMargin = PHP_INT_MAX;
        $newMaxMargin = 0;
        $groupCounts = ['global' => 0, 'ewallet' => 0, 'pln' => 0];
        $previewRows = [];

        foreach ($skus as $sku) {
            $cost = (int) $sku->price_basic;
            $oldSell = (int) $sku->sell_price;
            $oldMargin = $oldSell - $cost;
            $slug = $sku->serviceCategory?->slug;
            $group = ProgressivePricing::resolveGroup($slug);
            $groupCounts[$group] = ($groupCounts[$group] ?? 0) + 1;

            $newSell = ProgressivePricing::calculateSellPrice($cost, $slug);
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
                    strtoupper($group),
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
        $scopeLabel = $maxCost > 0 ? 'Modal <= Rp' . number_format($maxCost, 0, ',', '.') : 'Seluruh SKU Aktif (Global + E-Wallet + PLN)';

        $this->info("[{$modeLabel}] {$scopeLabel}");
        $this->line("Total SKU aktif      : {$count} (Global={$groupCounts['global']}, E-Wallet={$groupCounts['ewallet']}, PLN={$groupCounts['pln']})");
        $this->line("Naik / Turun / Tetap : {$raised} / {$lowered} / {$unchanged}");
        $this->line('Margin sebelum       : total Rp' . number_format($oldTotalMargin, 0, ',', '.') . " | min Rp{$oldMinDisplay} | max Rp{$oldMaxMargin} | avg Rp{$oldAvg}");
        $this->line('Margin sesudah       : total Rp' . number_format($newTotalMargin, 0, ',', '.') . " | min Rp{$newMinDisplay} | max Rp{$newMaxMargin} | avg Rp{$newAvg}");

        if ($previewRows !== []) {
            $this->table(['Code', 'Nama', 'Group', 'Modal', 'Harga Lama', 'Harga Baru', 'Margin'], $previewRows);
        } else {
            $this->info('Seluruh SKU sudah sesuai Progressive Pricing (0 perubahan).');
        }

        return self::SUCCESS;
    }
}
