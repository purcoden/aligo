<?php

namespace Tests\Unit;

use App\Models\VipService;
use App\Support\ProgressivePricing;
use App\Support\PromotionalDiscountDisplay;
use Tests\TestCase;

class PromotionalDiscountDisplayTest extends TestCase
{
    public function test_progressive_rounding_steps_for_reference_price(): void
    {
        $cases = [
            [790, 3, 10, 820],           // <= 5.000: step Rp10
            [1680, 3, 10, 1740],         // <= 5.000: step Rp10 (ML 5 DM)
            [4940, 4, 10, 5150],         // <= 5.000: step Rp10 (FF 50 DM)
            [5750, 6, 50, 6150],         // 5.001-10.000: step Rp50
            [10500, 9, 100, 11600],      // 10.001-100.000: step Rp100
            [103500, 17, 500, 125000],   // 100.001-500.000: step Rp500
            [1212000, 19, 1000, 1497000], // > 500.000: step Rp1.000
        ];

        foreach ($cases as [$sell, $targetPct, $expectedStep, $expectedRef]) {
            $ref = PromotionalDiscountDisplay::calculateReferencePrice($sell, $targetPct);
            $this->assertSame($expectedRef, $ref, "Ref mismatch for sell={$sell}");
            $this->assertSame(0, $ref % $expectedStep, "Step mismatch for sell={$sell}");
            $this->assertGreaterThan($sell, $ref);
        }
    }

    public function test_actual_percent_matches_final_reference_price_across_all_tiers(): void
    {
        $prices = [790, 1500, 1680, 4940, 5000, 5050, 5750, 10000, 10500, 27200, 52600, 100000, 103500, 204500, 500000, 1003000, 1212000];

        foreach ($prices as $idx => $sell) {
            $svc = new VipService();
            $svc->id = $idx + 100;
            $svc->status = 'available';
            $svc->sell_price = $sell;

            $promo = PromotionalDiscountDisplay::forService($svc);
            $this->assertNotNull($promo);

            $step = ProgressivePricing::roundingStepForCost($sell);
            $this->assertGreaterThan($sell, $promo['referencePrice']);
            $this->assertSame(0, $promo['referencePrice'] % $step);

            $expectedPct = (int) round((($promo['referencePrice'] - $sell) / $promo['referencePrice']) * 100);
            $this->assertSame($expectedPct, $promo['percent']);
            $this->assertSame($expectedPct . '%', $promo['label']);
        }
    }

    public function test_cost_change_updates_sell_price_and_promo_consistently(): void
    {
        // Simulasi modal naik & turun melintasi batas tier Rp5.000 (step Rp10 <-> Rp50)
        $svc = new VipService();
        $svc->id = 42;
        $svc->status = 'available';

        $svc->sell_price = ProgressivePricing::calculateSellPrice(4840, 'free-fire'); // 4.940 (step 10)
        $promoLow = PromotionalDiscountDisplay::forService($svc);
        $this->assertSame(0, $promoLow['referencePrice'] % 10);

        $svc->sell_price = ProgressivePricing::calculateSellPrice(5090, 'free-fire'); // 5.300 (step 50)
        $promoHigh = PromotionalDiscountDisplay::forService($svc);
        $this->assertSame(0, $promoHigh['referencePrice'] % 50);
        $this->assertGreaterThan($promoLow['referencePrice'], $promoHigh['referencePrice']);
    }
}
