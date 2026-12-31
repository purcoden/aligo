<?php

namespace Tests\Unit;

use App\Support\ProgressivePricing;
use Tests\TestCase;

class ProgressivePricingTest extends TestCase
{
    public function test_progressive_rounding_steps_and_examples(): void
    {
        $this->assertSame(10, ProgressivePricing::roundingStepForCost(1575));
        $this->assertSame(10, ProgressivePricing::roundingStepForCost(5000));
        $this->assertSame(50, ProgressivePricing::roundingStepForCost(5001));
        $this->assertSame(50, ProgressivePricing::roundingStepForCost(10000));
        $this->assertSame(100, ProgressivePricing::roundingStepForCost(10001));
        $this->assertSame(100, ProgressivePricing::roundingStepForCost(100000));
        $this->assertSame(500, ProgressivePricing::roundingStepForCost(100001));
        $this->assertSame(500, ProgressivePricing::roundingStepForCost(500000));
        $this->assertSame(1000, ProgressivePricing::roundingStepForCost(500001));

        // Contoh resmi:
        $this->assertSame(1650, ProgressivePricing::calculateSellPrice(1575, 'mobile-legends'));  // 1575+70=1645 -> 1650
        $this->assertSame(4910, ProgressivePricing::calculateSellPrice(4840, 'free-fire'));       // 4840+70=4910 -> 4910
        $this->assertSame(5750, ProgressivePricing::calculateSellPrice(5525, 'mobile-legends'));  // 5525+200=5725 -> 5750
        $this->assertSame(51900, ProgressivePricing::calculateSellPrice(50388, 'valorant'));      // 50388+1500=51888 -> 51900
    }

    public function test_small_nominal_rp70_tier_and_ml5_ga_simulation(): void
    {
        // Kasus wajib: ml5 seller Ga*** (modal Rp1.616 -> Rp1.686 -> Rp1.690, margin efektif Rp74)
        $this->assertSame(1690, ProgressivePricing::calculateSellPrice(1616, 'mobile-legends'));
        // Kasus wajib: modal Rp1.600 -> Rp1.670 (margin efektif Rp70)
        $this->assertSame(1670, ProgressivePricing::calculateSellPrice(1600, 'mobile-legends'));

        // Berbagai nominal dalam tier Rp0-Rp5.000 (pembulatan ke atas kelipatan Rp10, margin >= Rp70)
        $cases = [
            [1000, 1070],
            [1361, 1440],
            [1490, 1560],
            [1575, 1650],
            [1635, 1710],
            [3149, 3220],
            [4840, 4910],
            [4995, 5070],
            [5000, 5070],
        ];

        foreach ($cases as [$cost, $expectedSell]) {
            $sell = ProgressivePricing::calculateSellPrice($cost, 'mobile-legends');
            $this->assertSame($expectedSell, $sell, "Mismatch untuk modal Rp{$cost}");
            $this->assertSame(0, $sell % 10);
            $this->assertGreaterThanOrEqual(70, $sell - $cost);
        }

        // Produk di luar tier <= Rp5.000 tetap menggunakan aturan sebelumnya (tidak terdampak)
        $this->assertSame(5250, ProgressivePricing::calculateSellPrice(5001, 'mobile-legends'));   // 5001+200=5201 -> step 50 -> 5250
        $this->assertSame(5750, ProgressivePricing::calculateSellPrice(5525, 'mobile-legends'));   // 5525+200=5725 -> step 50 -> 5750
        $this->assertSame(10500, ProgressivePricing::calculateSellPrice(10065, 'mobile-legends')); // 10065+350=10415 -> step 100 -> 10500
        $this->assertSame(15600, ProgressivePricing::calculateSellPrice(15050, 'mobile-legends')); // 15050+500=15550 -> step 100 -> 15600
        $this->assertSame(20800, ProgressivePricing::calculateSellPrice(20070, 'mobile-legends')); // 20070+800=20870 -> max margin 800 -> 20800
    }

    public function test_ewallet_small_nominal_exception_and_gt_25k_tiers(): void
    {
        // E-Wallet <= Rp25.000 tetap pakai skema nominal kecil
        $this->assertSame(10500, ProgressivePricing::calculateSellPrice(10065, 'dana'));
        $this->assertSame(20800, ProgressivePricing::calculateSellPrice(20070, 'dana'));

        // E-Wallet > Rp25.000: pembulatan progresif + batas 2.000..10.000
        $this->assertSame(27100, ProgressivePricing::calculateSellPrice(25070, 'dana'));     // step 100
        $this->assertSame(52600, ProgressivePricing::calculateSellPrice(50085, 'dana'));     // step 100
        $this->assertSame(103500, ProgressivePricing::calculateSellPrice(100085, 'dana'));   // step 500
        $this->assertSame(204500, ProgressivePricing::calculateSellPrice(200085, 'dana'));   // step 500
        $this->assertSame(1010000, ProgressivePricing::calculateSellPrice(1000085, 'dana')); // step 1000, capped <= 10.000

        foreach ([25001, 50000, 50001, 100000, 100001, 200000, 200001, 300000, 300001, 500000, 500001, 1000000, 1000001, 1500050] as $c) {
            $sell = ProgressivePricing::calculateSellPrice($c, 'dana');
            $step = ProgressivePricing::roundingStepForCost($c);
            $margin = $sell - $c;
            $this->assertSame(0, $sell % $step);
            $this->assertGreaterThanOrEqual(2000, $margin);
            $this->assertLessThanOrEqual(10000, $margin);
        }
    }

    public function test_pln_tiers_with_progressive_rounding(): void
    {
        $this->assertSame(6300, ProgressivePricing::calculateSellPrice(6055, 'pln'));       // <= 25k, step 50 -> 6255 -> 6300
        $this->assertSame(27200, ProgressivePricing::calculateSellPrice(26185, 'pln'));     // step 100
        $this->assertSame(50400, ProgressivePricing::calculateSellPrice(49325, 'pln'));     // step 100
        $this->assertSame(103500, ProgressivePricing::calculateSellPrice(101350, 'pln'));   // step 500
        $this->assertSame(203000, ProgressivePricing::calculateSellPrice(200225, 'pln'));   // step 500
        $this->assertSame(502000, ProgressivePricing::calculateSellPrice(499500, 'pln'));   // step 500
        $this->assertSame(1003000, ProgressivePricing::calculateSellPrice(1000000, 'pln')); // step 1000
    }

    public function test_monotonicity_across_all_boundaries(): void
    {
        $boundaries = [2000, 5000, 10000, 15000, 20000, 25000, 50000, 100000, 200000, 500000, 1000000];
        foreach ($boundaries as $b) {
            foreach (['mobile-legends', 'dana', 'pln'] as $slug) {
                $s1 = ProgressivePricing::calculateSellPrice($b, $slug);
                $s2 = ProgressivePricing::calculateSellPrice($b + 1, $slug);
                $this->assertGreaterThanOrEqual($s1, $s2, "Non-monotonic at {$b}->{$b}+1 for {$slug}");
            }
        }
    }
}
