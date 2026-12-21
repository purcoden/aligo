<?php

namespace Tests\Feature;

use App\Models\PaymentSetting;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DuitkuFeeGrossUpAndPricingTest extends TestCase
{
    use RefreshDatabase;

    private function seedProject25083Settings(): PaymentSetting
    {
        PaymentSetting::query()->delete();

        return PaymentSetting::create([
            'va_cstore_active' => true,
            'va_cstore_min_amount' => 10000,
            'va_cstore_fee' => 3000,
            'bni_fee' => 3000,
            'bri_fee' => 3000,
            'mandiri_fee' => 4000,
            'permata_fee' => 3000,
            'cimb_fee' => 3000,
            'bsi_fee' => 3000,
            'danamon_fee' => 3000,
            'alfamart_fee' => 2500,
            'qris_active' => true,
            'qris_min_amount' => 0,
            'qris_fee_flat' => 0,
            'qris_fee_percent' => 0.70,
            'ewallet_active' => true,
            'ewallet_min_amount' => 0,
            'ewallet_fee_type' => 'percent',
            'ewallet_fee_value' => 1.67,
            'dana_fee_type' => 'percent',
            'dana_fee_value' => 1.67,
            'ovo_fee_type' => 'percent',
            'ovo_fee_value' => 3.03,
            'shopeepay_fee_type' => 'percent',
            'shopeepay_fee_value' => 4.00,
        ]);
    }

    public function test_duitku_percentage_gross_up_preserves_full_product_price_without_profit_erosion(): void
    {
        $this->seedProject25083Settings();
        $service = app(PaymentService::class);

        $cases = [
            // [group, method, rate, flat]
            ['qris', 'qris', 0.007, 0],
            ['ewallet', 'dana', 0.0167, 0],
            ['ewallet', 'ovo', 0.0303, 0],
            ['ewallet', 'shopeepay', 0.04, 0],
            ['cstore', 'alfamart', 0.0, 2500],
            ['virtual_account', 'bni', 0.0, 3000],
            ['virtual_account', 'mandiri', 0.0, 4000],
        ];

        $amounts = [1800, 3000, 6300, 10000, 20300, 50400, 102900, 1002000];

        foreach ($cases as [$group, $method, $rate, $flat]) {
            foreach ($amounts as $base) {
                $quote = $service->quote($group, $base, $method);

                $this->assertSame($base + $quote['fee'], $quote['total']);

                // Simulasi potongan Duitku (Pembebanan Biaya = Merchant: dipotong dari gross total)
                $duitkuDeduction = $flat + (int) floor($quote['total'] * $rate);
                $netReceived = $quote['total'] - $duitkuDeduction;

                $this->assertGreaterThanOrEqual(
                    $base,
                    $netReceived,
                    "Net received Rp{$netReceived} < product price Rp{$base} for {$group}.{$method}"
                );
            }
        }

        // Spot-check exact Rupiah values
        $this->assertSame(4167, $service->quote('ewallet', 100000, 'shopeepay')['fee']);
        $this->assertSame(104167, $service->quote('ewallet', 100000, 'shopeepay')['total']);
        $this->assertSame(45, $service->quote('qris', 6300, 'qris')['fee']);
        $this->assertSame(3000, $service->quote('virtual_account', 20300, 'bni')['fee']);
        $this->assertSame(4000, $service->quote('virtual_account', 20300, 'mandiri')['fee']);
        $this->assertSame(2500, $service->quote('cstore', 20300, 'alfamart')['fee']);
    }
}
