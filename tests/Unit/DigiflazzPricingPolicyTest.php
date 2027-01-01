<?php

namespace Tests\Unit;

use App\Models\ServicePriceHistory;
use App\Models\VipService;
use App\Services\Digiflazz\DigiflazzPricingPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DigiflazzPricingPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_applies_category_policy_records_history_and_skips_empty_and_unsafe_skus(): void
    {
        $ewallet = VipService::create([
            'kind' => VipService::KIND_PREPAID,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => 'test_dana_100',
            'category' => 'DANA',
            'provider_category' => 'E-Money',
            'name' => 'DANA 100.000',
            'price_basic' => 100150,
            'price_premium' => 100150,
            'price_special' => 100150,
            'status' => 'available',
            'is_active' => true,
            'margin_type' => 'percent',
            'margin_value' => 10,
        ]);

        $valorant = VipService::create([
            'kind' => VipService::KIND_GAME,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => 'test_val_475',
            'category' => 'Valorant',
            'provider_category' => 'Games',
            'name' => 'Valorant 475 VP',
            'price_basic' => 52060,
            'price_premium' => 52060,
            'price_special' => 52060,
            'status' => 'available',
            'is_active' => true,
            'margin_type' => 'percent',
            'margin_value' => 10,
        ]);

        $emptySku = VipService::create([
            'kind' => VipService::KIND_GAME,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => 'test_empty_pb',
            'category' => 'POINT BLANK',
            'provider_category' => 'Games',
            'name' => 'PB 1200',
            'price_basic' => 8600,
            'price_premium' => 8600,
            'price_special' => 8600,
            'status' => 'empty',
            'is_active' => false,
            'margin_type' => 'percent',
            'margin_value' => 10,
        ]);

        $unsafeSku = VipService::create([
            'kind' => VipService::KIND_GAME,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => 'test_unsafe_zero_cost',
            'category' => 'FREE FIRE',
            'provider_category' => 'Games',
            'name' => 'Free Fire Zero Cost',
            'price_basic' => 0,
            'price_premium' => 0,
            'price_special' => 0,
            'status' => 'available',
            'is_active' => true,
            'margin_type' => 'percent',
            'margin_value' => 10,
        ]);

        // Simulasikan state DB legacy (margin percent & sell_price lama) sebelum policy dijalankan
        \Illuminate\Support\Facades\DB::table('vip_services')
            ->whereIn('id', [$ewallet->id, $valorant->id])
            ->update(['margin_type' => 'percent', 'margin_value' => 10, 'sell_price' => 1]);

        $policy = app(DigiflazzPricingPolicy::class);

        // Dry-run writes nothing
        $dry = $policy->run(false);
        $this->assertSame(3, $dry['evaluated']);
        $this->assertSame(2, $dry['changed']);
        $this->assertSame(1, $dry['skipped_unsafe']);
        $this->assertSame(0, ServicePriceHistory::count());

        // Apply updates eligible SKUs, records history, preserves empty & unsafe SKUs
        $applied = $policy->run(true);
        $this->assertSame(2, $applied['changed']);
        $this->assertSame(1, $applied['skipped_unsafe']);

        $ewallet->refresh();
        $valorant->refresh();
        $emptySku->refresh();
        $unsafeSku->refresh();

        $expEwallet = \App\Support\ProgressivePricing::calculateSellPrice((int) $ewallet->price_basic, 'dana');
        $expValorant = \App\Support\ProgressivePricing::calculateSellPrice((int) $valorant->price_basic, 'valorant');

        $this->assertSame('flat', $ewallet->margin_type);
        $this->assertSame((float) ($expEwallet - $ewallet->price_basic), (float) $ewallet->margin_value);
        $this->assertSame($expEwallet, $ewallet->sell_price);

        $this->assertSame('flat', $valorant->margin_type);
        $this->assertSame((float) ($expValorant - $valorant->price_basic), (float) $valorant->margin_value);
        $this->assertSame($expValorant, $valorant->sell_price);

        // Empty SKU untouched and still inactive
        $this->assertFalse($emptySku->is_active);
        $this->assertSame('empty', $emptySku->status);

        // Unsafe zero-cost SKU protected by floor check
        $this->assertSame(10.0, (float) $unsafeSku->margin_value);
        $this->assertSame(2, ServicePriceHistory::count());
    }
}
