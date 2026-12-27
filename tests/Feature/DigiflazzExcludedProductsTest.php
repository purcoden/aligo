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

        config(['digiflazz.auto_activate_new_skus' => true]);

        $plan = $sync->plan($items);
        $sync->apply($plan);

        // Excluded brands/SKUs baru tidak pernah dibuat atau diaktifkan oleh sync.
        foreach (['pertagas20', 'spotify1m', 'unipin10'] as $sku) {
            $this->assertNull(VipService::where('code', $sku)->first(), "Excluded SKU {$sku} must not be created by sync");
        }

        // Non-excluded healthy SKUs (PLN & Vidio) are active
        $pln = VipService::where('code', 'pln20')->firstOrFail();
        $this->assertTrue((bool) $pln->is_active);
        $this->assertTrue((bool) ServiceCategory::find($pln->service_category_id)->is_active);

        // Even if an excluded SKU already exists in DB with auto_inactive, sync must force it inactive and NEVER reactivate it
        $pertagas = VipService::create([
            'kind' => VipService::KIND_PREPAID,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => 'pertagas20',
            'category' => 'Pertamina Gas',
            'provider_category' => 'Gas',
            'name' => 'Pertagas 20.000',
            'price_basic' => 21935,
            'sell_price' => 23000,
            'status' => 'empty',
            'is_active' => false,
            'meta' => ['auto_inactive' => 'provider_unavailable'],
        ]);

        $plan2 = $sync->plan($items);
        $this->assertSame(0, $plan2['reactivate']);
        $sync->apply($plan2);

        $pertagas->refresh();
        $this->assertFalse((bool) $pertagas->is_active);
    }
}
