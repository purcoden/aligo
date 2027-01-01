<?php

namespace Tests\Unit;

use App\Console\Commands\OptimizeSmallNominalsPricingCommand;
use App\Models\PaymentSetting;
use Tests\TestCase;

class OptimizeSmallNominalsPricingCommandTest extends TestCase
{
    public function test_progressive_tiers_and_rounding_match_spec(): void
    {
        // <= 5.000: target Rp70 (aturan aktif SMALL_MIN_MARGIN=70), step Rp10
        $this->assertSame(1470, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(1395)); // 1465 -> 1470
        $this->assertSame(1650, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(1575)); // 1645 -> 1650
        $this->assertSame(4910, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(4840)); // 4910 -> 4910

        // 5.001-10.000: target Rp200, step Rp50
        $this->assertSame(5750, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(5525));  // 5725 -> 5750
        $this->assertSame(10050, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(9850)); // 10050 -> 10050

        // 10.001-25.000: step Rp100, capped <= 800
        $this->assertSame(20400, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(19850)); // margin 550
        $this->assertSame(25600, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(24800)); // margin 800
        $this->assertSame(20800, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(20070)); // capped margin 730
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

        foreach ([1575, 4840, 9850, 14500, 19850, 24800, 50388, 200085, 1200000] as $cost) {
            $sellPrice = OptimizeSmallNominalsPricingCommand::calculateTargetPrice($cost);
            foreach ($cases as [$group, $method, $duitkuFlat, $duitkuPct]) {
                $customerFee = $settings->feeFor($group, $sellPrice, $method);
                $grossPaid = $sellPrice + $customerFee;
                $duitkuCut = $duitkuFlat + (int) round($grossPaid * ($duitkuPct / 100.0));
                $netReceived = $grossPaid - $duitkuCut;
                $netProfit = $netReceived - $cost;

                $minExpectedProfit = $cost <= 5000 ? 70 : 100;
                $this->assertGreaterThanOrEqual(
                    $minExpectedProfit,
                    $netProfit,
                    "Net profit < Rp{$minExpectedProfit} pada {$group}/{$method} untuk cost={$cost}, sell={$sellPrice}"
                );
            }
        }
    }
}
