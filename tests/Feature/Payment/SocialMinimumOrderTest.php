<?php

namespace Tests\Feature\Payment;

use App\Models\VipService;
use App\Services\Vipayment\OrderService;
use RuntimeException;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/** Minimum nilai pesanan Sosial Media (config vipayment.social_min_order). */
class SocialMinimumOrderTest extends TestCase
{
    use BuildsPaymentFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();
        config(['vipayment.social_min_order' => 10000]);
    }

    private function service(string $kind = 'social', int $sellPrice = 20000): VipService
    {
        return VipService::create([
            'kind'         => $kind,
            'code'         => 'SM1',
            'name'         => 'Followers',
            'price_basic'  => $sellPrice,
            'margin_type'  => 'flat',
            'margin_value' => 0,
            'status'       => 'available',
            'is_active'    => true,
        ]);
    }

    private function draft(VipService $s, int $qty)
    {
        return app(OrderService::class)->draft($s, ['target' => 'aligo', 'quantity' => $qty]);
    }

    public function test_order_below_minimum_is_rejected_with_min_quantity(): void
    {
        // 20.000 per 1000 -> 400 unit = Rp8.000 (< 10.000); jumlah minimal 500.
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Total pesanan minimal Rp10.000. Jumlah minimal untuk layanan ini adalah 500.');

        $this->draft($this->service(), 400);
    }

    public function test_order_at_exact_minimum_is_accepted(): void
    {
        $t = $this->draft($this->service(), 500);

        $this->assertSame(10000, $t->sell_price);
    }

    public function test_minimum_can_be_changed_via_config_or_disabled(): void
    {
        config(['vipayment.social_min_order' => 0]);

        $this->assertSame(200, $this->draft($this->service(), 10)->sell_price);
    }

    public function test_minimum_does_not_apply_to_non_social_kinds(): void
    {
        config(['vipayment.social_min_order' => 100000]);

        $this->assertSame(5000, $this->draft($this->service('game', 5000), 1)->sell_price);
    }

    public function test_min_quantity_rounds_up(): void
    {
        $this->assertSame(500, $this->service()->minQuantityForMinOrder());
        $this->assertSame(1, $this->service('game')->minQuantityForMinOrder());
    }
}
