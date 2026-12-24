<?php

namespace Tests\Unit;

use App\Console\Commands\OptimizeSmallNominalsPricingCommand;
use Tests\TestCase;

class OptimizeSmallNominalsPricingCommandTest extends TestCase
{
    public function test_raises_skus_with_margin_below_80_to_at_least_80(): void
    {
        // Modal 1.575, harga lama 1.600 (margin 25 < 80) -> naik ke 1.700 (margin 125)
        $this->assertSame(1700, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(1575, 1600));
        // Modal 15.779, harga lama 15.800 (margin 21 < 80) -> naik ke 15.900 (margin 121)
        $this->assertSame(15900, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(15779, 15800));
        // Modal 4.423, harga lama 4.500 (margin 77 < 80) -> naik ke 4.600 (margin 177)
        $this->assertSame(4600, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(4423, 4500));
    }

    public function test_never_lowers_skus_with_margin_80_or_more(): void
    {
        // Margin tepat Rp80 -> tidak berubah
        $this->assertSame(3000, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(2920, 3000));
        // Margin Rp116 -> tidak diturunkan
        $this->assertSame(10200, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(10084, 10200));
        // Margin lebih tinggi (tidak ada batas maksimum baru) -> tidak diturunkan
        $this->assertSame(15000, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(14500, 15000));
    }

    public function test_protects_against_selling_at_or_below_cost(): void
    {
        // Modal naik melebihi harga existing -> naik ke minimal modal + 80 (dibulatkan ke 100)
        $this->assertSame(10400, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(10250, 10100));
    }
}
