<?php

namespace Tests\Unit;

use App\Models\VipService;
use App\Support\PromotionalDiscountDisplay;
use Tests\TestCase;

class PromotionalDiscountDisplayTest extends TestCase
{
    public function test_price_brackets_match_exact_discount_ranges_and_reference_price(): void
    {
        $cases = [
            [1, 3000, 3, 5],
            [2, 5000, 3, 7],
            [3, 10000, 3, 7],
            [4, 15000, 5, 10],
            [5, 25000, 5, 10],
            [6, 35000, 5, 12],
            [7, 50000, 5, 12],
            [8, 75000, 7, 15],
            [9, 100000, 7, 15],
            [10, 150000, 10, 20],
        ];

        foreach ($cases as [$id, $price, $minPct, $maxPct]) {
            $service = new VipService(['sell_price' => $price]);
            $service->id = $id;

            $first = PromotionalDiscountDisplay::forService($service);
            $second = PromotionalDiscountDisplay::forService($service);

            $this->assertSame($first, $second);
            $this->assertNotNull($first);
            $this->assertSame($first['percent'] . '%', $first['label']);
            $this->assertGreaterThanOrEqual($minPct, $first['percent']);
            $this->assertLessThanOrEqual($maxPct, $first['percent']);
            $this->assertTrue($first['hasValidReference']);
            $this->assertArrayNotHasKey('isSimulatedReference', $first);
            $this->assertArrayNotHasKey('note', $first);
            $this->assertGreaterThan($price, $first['referencePrice']);

            $actualPct = (($first['referencePrice'] - $price) / $first['referencePrice']) * 100;
            $this->assertGreaterThanOrEqual($first['percent'], $actualPct + 0.0001);
            $this->assertSame($price, $service->sell_price);
        }
    }

    public function test_reference_price_formula_remains_mathematically_exact(): void
    {
        $this->assertSame(12500, PromotionalDiscountDisplay::calculateReferencePrice(10000, 20));
        $this->assertSame(20000, PromotionalDiscountDisplay::calculateReferencePrice(15000, 25));
        $this->assertSame(50000, PromotionalDiscountDisplay::calculateReferencePrice(30000, 40));
        $this->assertSame(100000, PromotionalDiscountDisplay::calculateReferencePrice(50000, 50));
    }

    public function test_returns_null_for_null_or_zero_price_service(): void
    {
        $this->assertNull(PromotionalDiscountDisplay::forService(null));

        $zero = new VipService(['sell_price' => 0]);
        $zero->id = 1;
        $this->assertNull(PromotionalDiscountDisplay::forService($zero));
    }
}
