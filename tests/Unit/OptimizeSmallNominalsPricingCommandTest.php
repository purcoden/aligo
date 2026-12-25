<?php

namespace Tests\Unit;

use App\Console\Commands\OptimizeSmallNominalsPricingCommand;
use App\Models\PaymentSetting;
use Tests\TestCase;

class OptimizeSmallNominalsPricingCommandTest extends TestCase
{
    public function test_lowers_skus_previously_raised_for_80_back_to_min_50(): void
    {
        // Modal 4.423, harga lama 4.600 (margin 177 dari aturan Rp80) -> turun ke 4.500 (margin 77 >= 50)
        $this->assertSame(4500, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(4423, 4600));
        // Modal 4.840, harga lama 5.000 (margin 160) -> turun ke 4.900 (margin 60 >= 50)
        $this->assertSame(4900, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(4840, 5000));
        // Modal 8.950, harga lama 9.100 (margin 150) -> turun ke 9.000 (margin 50 >= 50)
        $this->assertSame(9000, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(8950, 9100));
    }

    public function test_preserves_skus_already_at_50_to_149_and_high_default_margins(): void
    {
        // Modal 1.575, harga 1.700 (margin 125, target Rp50 tetap 1.700) -> tidak berubah
        $this->assertSame(1700, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(1575, 1700));
        // Margin bawaan tinggi (> 179) -> tidak otomatis diturunkan
        $this->assertSame(15000, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(14500, 15000));
    }

    public function test_raises_skus_below_min_50_or_below_cost(): void
    {
        // Modal naik melebihi harga existing -> naik ke minimal modal + 50 (dibulatkan ke 100)
        $this->assertSame(10300, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(10250, 10100));
        // Margin 30 (< 50) -> naik ke minimal modal + 50
        $this->assertSame(5100, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(5020, 5050));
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

        foreach ([1500, 5000, 10000, 25000, 158600] as $sellPrice) {
            $cost = $sellPrice - 50; // skenario margin minimum Rp50
            foreach ($cases as [$group, $method, $duitkuFlat, $duitkuPct]) {
                $customerFee = $settings->feeFor($group, $sellPrice, $method);
                $grossPaid = $sellPrice + $customerFee;
                $duitkuCut = $duitkuFlat + (int) round($grossPaid * ($duitkuPct / 100.0));
                $netReceived = $grossPaid - $duitkuCut;
                $netProfit = $netReceived - $cost;

                $this->assertGreaterThanOrEqual(
                    50,
                    $netProfit,
                    "Net profit turun di bawah Rp50 pada {$group}/{$method} untuk sellPrice={$sellPrice}"
                );
            }
        }
    }
}
