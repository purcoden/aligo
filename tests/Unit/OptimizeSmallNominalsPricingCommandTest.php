<?php

namespace Tests\Unit;

use App\Console\Commands\OptimizeSmallNominalsPricingCommand;
use App\Models\PaymentSetting;
use Tests\TestCase;

class OptimizeSmallNominalsPricingCommandTest extends TestCase
{
    public function test_progressive_tiers_match_all_boundaries_and_examples(): void
    {
        // Tier 0-2.000 -> target Rp50
        $this->assertSame(1500, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(1395)); // margin 105
        $this->assertSame(2100, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(2000)); // margin 100

        // Tier 2.001-5.000 -> target Rp100
        $this->assertSame(2200, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(2001)); // margin 199
        $this->assertSame(5000, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(4840)); // margin 160
        $this->assertSame(5100, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(5000)); // margin 100

        // Tier 5.001-10.000 -> target Rp200
        $this->assertSame(10100, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(9850)); // margin 250
        $this->assertSame(10200, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(10000)); // margin 200

        // Tier 10.001-15.000 -> target Rp350
        $this->assertSame(10400, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(10001)); // margin 399
        $this->assertSame(15400, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(15000)); // margin 400

        // Tier 15.001-20.000 -> target Rp500
        $this->assertSame(20400, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(19850)); // margin 550
        $this->assertSame(20500, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(20000)); // margin 500

        // Tier 20.001-25.000 -> target Rp800 (capped at max Rp800)
        $this->assertSame(25600, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(24800)); // margin 800
    }

    public function test_rounding_never_exceeds_max_800_or_drops_below_min_50(): void
    {
        // Modal 20.070 + 800 = 20.870 -> ceil=20.900 (margin 830 > 800) -> floor=20.800 (margin 730)
        $this->assertSame(20800, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(20070));
        // Modal 20.910 + 800 = 21.710 -> ceil=21.800 (margin 890 > 800) -> floor=21.700 (margin 790)
        $this->assertSame(21700, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(20910));
        // Modal 24.850 + 800 = 25.650 -> ceil=25.700 (margin 850 > 800) -> floor=25.600 (margin 750)
        $this->assertSame(25600, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(24850));

        foreach ([690, 1395, 2001, 4840, 5001, 9850, 10001, 14950, 15001, 19850, 20001, 20070, 24800, 24999, 25000] as $cost) {
            $sell = OptimizeSmallNominalsPricingCommand::calculateTargetPrice($cost);
            $margin = $sell - $cost;
            $this->assertGreaterThanOrEqual(50, $margin, "Margin < 50 untuk cost={$cost}");
            $this->assertLessThanOrEqual(800, $margin, "Margin > 800 untuk cost={$cost}");
        }
    }

    public function test_cost_increase_crossing_tier_updates_sell_price_safely(): void
    {
        // Modal naik dari Rp4.950 (tier Rp100 -> Rp5.100) ke Rp5.050 (tier Rp200 -> Rp5.300)
        $this->assertSame(5100, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(4950));
        $this->assertSame(5300, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(5050));
    }

    public function test_payment_gross_up_preserves_full_net_profit_across_all_duitku_channels(): void
    {
        $settings = new PaymentSetting([
            'qris_fee_flat'        => 0,
            'qris_fee_percent'     => 0.7,
            'ovo_fee_type'         => 'percent',
            'ovo_fee_value'        => 3.03,
            'dana_fee_type'        => 'percent',
            'dana_fee_value'       => 1.67,
            'shopeepay_fee_type'   => 'percent',
            'shopeepay_fee_value'  => 4.0,
            'linkaja_fee_type'     => 'percent',
            'linkaja_fee_value'    => 1.67,
            'linkaja_fee_flat'     => 1,
            'bni_fee'              => 3000,
            'alfamart_fee'         => 2500,
        ]);

        $cases = [
            ['qris', null, 0, 0.7],
            ['ewallet', 'ovo', 0, 3.03],
            ['ewallet', 'dana', 0, 1.67],
            ['ewallet', 'shopeepay', 0, 4.0],
            ['ewallet', 'linkaja', 1, 1.67],
            ['va_cstore', 'bni', 3000, 0.0],
            ['va_cstore', 'alfamart', 2500, 0.0],
        ];

        foreach ([1395, 4840, 9850, 14500, 19850, 24800] as $cost) {
            $sellPrice = OptimizeSmallNominalsPricingCommand::calculateTargetPrice($cost);
            foreach ($cases as [$group, $method, $duitkuFlat, $duitkuPct]) {
                $customerFee = $settings->feeFor($group, $sellPrice, $method);
                $grossPaid = $sellPrice + $customerFee;
                $duitkuCut = $duitkuFlat + (int) round($grossPaid * ($duitkuPct / 100.0));
                $netReceived = $grossPaid - $duitkuCut;
                $netProfit = $netReceived - $cost;

                $this->assertGreaterThanOrEqual(
                    50,
                    $netProfit,
                    "Net profit turun di bawah Rp50 pada {$group}/{$method} untuk cost={$cost}, sell={$sellPrice}"
                );
            }
        }
    }
}
