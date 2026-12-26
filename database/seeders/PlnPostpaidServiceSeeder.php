<?php

namespace Database\Seeders;

use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Database\Seeder;

class PlnPostpaidServiceSeeder extends Seeder
{
    public function run(): void
    {
        $category = ServiceCategory::where('slug', 'pln')->first();
        if ($category === null) {
            return;
        }

        $sku = (string) config('digiflazz.pln_postpaid_sku', 'post816850');

        VipService::updateOrCreate(
            [
                'provider' => VipService::PROVIDER_DIGIFLAZZ,
                'code' => $sku,
            ],
            [
                'service_category_id' => $category->id,
                'category' => $category->name,
                'name' => 'Bayar Tagihan Listrik PLN Pascabayar',
                'kind' => VipService::KIND_PREPAID,
                'price_basic' => 2000,
                'sell_price' => 2500,
                'status' => 'available',
                'is_active' => true,
                'meta' => [
                    'billing_type' => 'postpaid',
                    'digiflazz_category' => 'Pascabayar',
                    'digiflazz_brand' => 'PLN PASCABAYAR',
                ],
            ]
        );
    }
}
