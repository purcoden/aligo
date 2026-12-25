<?php

namespace Tests\Unit;

use App\Support\ProgressivePricing;
use Tests\TestCase;

class ProgressivePricingTest extends TestCase
{
    public function test_resolves_category_priority_correctly(): void
    {
        $this->assertSame(ProgressivePricing::GROUP_PLN, ProgressivePricing::resolveGroup('pln'));
        $this->assertSame(ProgressivePricing::GROUP_EWALLET, ProgressivePricing::resolveGroup('dana'));
        $this->assertSame(ProgressivePricing::GROUP_EWALLET, ProgressivePricing::resolveGroup('ovo'));
        $this->assertSame(ProgressivePricing::GROUP_EWALLET, ProgressivePricing::resolveGroup('go-pay'));
        $this->assertSame(ProgressivePricing::GROUP_EWALLET, ProgressivePricing::resolveGroup('shopee-pay'));
        $this->assertSame(ProgressivePricing::GROUP_EWALLET, ProgressivePricing::resolveGroup('linkaja'));
        $this->assertSame(ProgressivePricing::GROUP_GLOBAL, ProgressivePricing::resolveGroup('mobile-legends'));
        $this->assertSame(ProgressivePricing::GROUP_GLOBAL, ProgressivePricing::resolveGroup('telkomsel'));
    }

    public function test_ewallet_small_nominal_exception_uses_existing_scheme(): void
    {
        // E-Wallet <= Rp25.000 tetap pakai skema existing, BUKAN min Rp2.000
        $this->assertSame(10500, ProgressivePricing::calculateSellPrice(10065, 'dana'));
        $this->assertSame(20800, ProgressivePricing::calculateSellPrice(20070, 'dana'));
        $this->assertSame(22200, ProgressivePricing::calculateSellPrice(21410, 'ovo'));
    }

    public function test_ewallet_gt_25k_enforces_2000_to_10000_margin_tiers(): void
    {
        $this->assertSame(27100, ProgressivePricing::calculateSellPrice(25070, 'dana'));      // margin 2030
        $this->assertSame(52600, ProgressivePricing::calculateSellPrice(50085, 'dana'));      // margin 2515
        $this->assertSame(103100, ProgressivePricing::calculateSellPrice(100085, 'dana'));    // margin 3015
        $this->assertSame(204100, ProgressivePricing::calculateSellPrice(200085, 'dana'));    // margin 4015
        $this->assertSame(305100, ProgressivePricing::calculateSellPrice(300085, 'dana'));    // margin 5015
        $this->assertSame(507600, ProgressivePricing::calculateSellPrice(500085, 'dana'));    // margin 7515
        $this->assertSame(1010000, ProgressivePricing::calculateSellPrice(1000085, 'dana'));  // margin 9915 (<= 10.000)

        foreach ([25001, 50000, 50001, 100000, 100001, 200000, 200001, 300000, 300001, 500000, 500001, 1000000, 1000001, 1500050] as $c) {
            $sell = ProgressivePricing::calculateSellPrice($c, 'dana');
            $margin = $sell - $c;
            $this->assertSame(0, $sell % 100);
            $this->assertGreaterThanOrEqual(2000, $margin, "E-Wallet margin < 2000 for cost={$c}");
            $this->assertLessThanOrEqual(10000, $margin, "E-Wallet margin > 10000 for cost={$c}");
        }
    }

    public function test_pln_tiers_and_priority(): void
    {
        $this->assertSame(6300, ProgressivePricing::calculateSellPrice(6055, 'pln'));         // <= 25k existing
        $this->assertSame(27200, ProgressivePricing::calculateSellPrice(26185, 'pln'));       // 25k-50k: +1000
        $this->assertSame(50400, ProgressivePricing::calculateSellPrice(49325, 'pln'));       // 25k-50k: +1000
        $this->assertSame(103400, ProgressivePricing::calculateSellPrice(101350, 'pln'));     // 100k-200k: +2000
        $this->assertSame(202800, ProgressivePricing::calculateSellPrice(200225, 'pln'));     // 200k-500k: +2500
        $this->assertSame(502000, ProgressivePricing::calculateSellPrice(499500, 'pln'));     // 200k-500k: +2500
        $this->assertSame(1003000, ProgressivePricing::calculateSellPrice(1000000, 'pln'));   // >500k: +3000
    }

    public function test_global_gt_25k_tiers_and_monotonicity(): void
    {
        $boundaries = [25000, 50000, 100000, 200000, 500000, 1000000];
        foreach ($boundaries as $b) {
            foreach (['mobile-legends', 'dana', 'pln'] as $slug) {
                $s1 = ProgressivePricing::calculateSellPrice($b, $slug);
                $s2 = ProgressivePricing::calculateSellPrice($b + 1, $slug);
                $this->assertGreaterThanOrEqual($s1, $s2, "Non-monotonic at {$b}->{$b}+1 for {$slug}");
            }
        }

        // Global cap <= 20.000
        $sellHigh = ProgressivePricing::calculateSellPrice(2500050, 'mobile-legends');
        $this->assertLessThanOrEqual(20000, $sellHigh - 2500050);
        $this->assertSame(0, $sellHigh % 100);
    }
}
