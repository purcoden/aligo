<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Services\Digiflazz\DigiflazzCatalogSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DigiflazzExcludedProductsTest extends TestCase
{
    use RefreshDatabase;

    public function test_excluded_products_are_never_activated_or_reactivated_by_sync(): void
    {
        $sync = app(DigiflazzCatalogSync::class);

        $items = [
            [
                'buyer_sku_code' => 'pertagas20',
                'product_name' => 'Pertagas 20.000',
                'category' => 'Gas',
                'brand' => 'Pertamina Gas',
                'type' => 'Umum',
                'seller_name' => 'MU***',
                'price' => 21935,
                'buyer_product_status' => true,
                'seller_product_status' => true,
                'unlimited_stock' => true,
                'stock' => 0,
                'multi' => true,
                'start_cut_off' => '0:0',
                'end_cut_off' => '0:0',
                'desc' => 'Pertagas',
            ],
            [
                'buyer_sku_code' => 'vidio30',
                'product_name' => 'Voucher Vidio Platinum 30 Hari',
                'category' => 'Streaming',
                'brand' => 'Vidio',
                'type' => 'Umum',
                'seller_name' => 'VI***',
                'price' => 37000,
                'buyer_product_status' => true,
                'seller_product_status' => true,
                'unlimited_stock' => true,
                'stock' => 0,
                'multi' => true,
                'start_cut_off' => '0:0',
                'end_cut_off' => '0:0',
                'desc' => 'Vidio',
            ],
            [
                'buyer_sku_code' => 'spotify1m',
                'product_name' => 'Spotify Premium 1 Bulan',
                'category' => 'Streaming',
                'brand' => 'SPOTIFY',
                'type' => 'Umum',
                'seller_name' => 'SP***',
                'price' => 56000,
                'buyer_product_status' => true,
                'seller_product_status' => true,
                'unlimited_stock' => true,
                'stock' => 0,
                'multi' => true,
                'start_cut_off' => '0:0',
                'end_cut_off' => '0:0',
                'desc' => 'Spotify',
            ],
            [
                'buyer_sku_code' => 'unipin10',
                'product_name' => 'Voucher Unipin 10.000',
                'category' => 'Voucher',
                'brand' => 'Unipin Voucher',
                'type' => 'Umum',
                'seller_name' => 'UN***',
                'price' => 9200,
                'buyer_product_status' => true,
                'seller_product_status' => true,
                'unlimited_stock' => true,
                'stock' => 0,
                'multi' => true,
                'start_cut_off' => '0:0',
                'end_cut_off' => '0:0',
                'desc' => 'Unipin',
            ],
            [
                'buyer_sku_code' => 'pln20',
                'product_name' => 'PLN 20.000',
                'category' => 'PLN',
                'brand' => 'PLN',
                'type' => 'Umum',
                'seller_name' => 'BC***',
                'price' => 21640,
                'buyer_product_status' => true,
                'seller_product_status' => true,
                'unlimited_stock' => true,
                'stock' => 0,
                'multi' => true,
                'start_cut_off' => '0:0',
                'end_cut_off' => '0:0',
                'desc' => 'Token PLN',
            ],
        ];

        $plan = $sync->plan($items);
        $sync->apply($plan);

        foreach (['pertagas20', 'vidio30', 'spotify1m', 'unipin10'] as $sku) {
            $svc = VipService::where('code', $sku)->firstOrFail();
            $this->assertFalse((bool) $svc->is_active, "Excluded SKU {$sku} must stay inactive");
            $cat = ServiceCategory::find($svc->service_category_id);
            $this->assertNotNull($cat);
            $this->assertFalse((bool) $cat->is_active, "Excluded category for {$sku} must stay inactive");
        }

        // Non-excluded healthy SKU is active
        $pln = VipService::where('code', 'pln20')->firstOrFail();
        $this->assertTrue((bool) $pln->is_active);
        $this->assertTrue((bool) ServiceCategory::find($pln->service_category_id)->is_active);

        // Even if an excluded SKU previously had auto_inactive, sync must NEVER reactivate it
        $pertagas = VipService::where('code', 'pertagas20')->firstOrFail();
        $pertagas->status = 'empty';
        $pertagas->meta = ['auto_inactive' => 'provider_unavailable'];
        $pertagas->save();

        $plan2 = $sync->plan($items);
        $this->assertSame(0, $plan2['reactivate']);
        $sync->apply($plan2);

        $pertagas->refresh();
        $this->assertFalse((bool) $pertagas->is_active);
    }
}
