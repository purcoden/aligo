<?php

namespace Tests\Unit;

use App\Console\Commands\OptimizeSmallNominalsPricingCommand;
use Tests\TestCase;

class OptimizeSmallNominalsPricingCommandTest extends TestCase
{
    public function test_formula_trims_margin_and_rounds_to_nearest_hundred(): void
    {
        $this->assertSame(10100, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(10065, 10800));
        $this->assertSame(15800, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(15779, 16500));
        $this->assertSame(13900, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(13800, 14500));
    }

    public function test_never_raises_existing_sell_price_when_still_above_cost(): void
    {
        // Modal 10.090 -> formula 10.200, tapi harga existing 10.100 masih > modal -> pertahankan 10.100
        $this->assertSame(10100, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(10090, 10100));
    }

    public function test_protects_against_selling_at_or_below_cost(): void
    {
        // Jika modal naik melebihi harga existing, harga jual wajib naik di atas modal
        $this->assertSame(10300, OptimizeSmallNominalsPricingCommand::calculateTargetPrice(10250, 10100));
    }
}
