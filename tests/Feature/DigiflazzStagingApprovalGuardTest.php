<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Services\Digiflazz\DigiflazzCatalogSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DigiflazzStagingApprovalGuardTest extends TestCase
{
    use RefreshDatabase;

    private function row(string $sku, array $overrides = []): array
    {
        return array_merge([
            'buyer_sku_code' => $sku,
            'product_name' => 'Mobile Legends 97 Diamonds',
            'category' => 'Games',
            'brand' => 'MOBILE LEGENDS',
            'type' => 'Umum',
            'seller_name' => 'Test Seller',
            'price' => 25500,
            'buyer_product_status' => true,
            'seller_product_status' => true,
            'unlimited_stock' => true,
            'stock' => 0,
            'multi' => true,
            'start_cut_off' => '23:55',
            'end_cut_off' => '00:05',
            'desc' => 'Indonesia Only',
        ], $overrides);
    }

    public function test_new_digiflazz_skus_default_to_inactive_pending_approval_and_stay_inactive_on_resync(): void
    {
        $this->assertFalse((bool) config('digiflazz.auto_activate_new_skus'));

        $sync = app(DigiflazzCatalogSync::class);

        // Existing active SKU must remain active and keep syncing price normally.
        $category = ServiceCategory::create([
            'name' => 'Mobile Legends',
            'label' => 'Mobile Legends',
            'slug' => 'mobile-legends',
            'kind' => 'game',
            'is_active' => true,
        ]);

        $existing = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $category->id,
            'category' => 'Mobile Legends',
            'code' => 'ML_EXISTING',
            'name' => 'Mobile Legends 86 Diamonds',
            'kind' => 'game',
            'price_basic' => 20000,
            'sell_price' => 20500,
            'status' => 'available',
            'is_active' => true,
            'margin_type' => 'flat',
            'margin_value' => 500,
        ]);

        $rows = [
            $this->row('ML_EXISTING', ['product_name' => 'Mobile Legends 86 Diamonds', 'price' => 21000]),
            $this->row('ML_NEW_HOLD', ['product_name' => 'Mobile Legends 97 Diamonds', 'price' => 25500]),
        ];

        // First sync: new SKU is imported as inactive pending_approval; existing active SKU updates normally.
        $sync->apply($sync->plan($rows));

        $newSvc = VipService::where('provider', VipService::PROVIDER_DIGIFLAZZ)->where('code', 'ML_NEW_HOLD')->firstOrFail();
        $this->assertFalse((bool) $newSvc->is_active);
        $this->assertSame('pending_approval', $newSvc->meta['manual_deactivated'] ?? null);
        $this->assertArrayNotHasKey('auto_inactive', (array) $newSvc->meta);
        $this->assertSame(26300, (int) $newSvc->sell_price); // ProgressivePricing applied

        $existing->refresh();
        $this->assertTrue((bool) $existing->is_active);
        $this->assertSame(21000, (int) $existing->price_basic);

        // Repeated cron sync: pending_approval SKU must NEVER be auto-activated.
        $sync->apply($sync->plan($rows));

        $newSvc->refresh();
        $this->assertFalse((bool) $newSvc->is_active);
        $this->assertSame('pending_approval', $newSvc->meta['manual_deactivated'] ?? null);
    }
}
