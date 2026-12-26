<?php

namespace Database\Seeders;

use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Database\Seeder;

class PlnPostpaidServiceSeeder extends Seeder
{
    public function run(): void
    {
        $plnCategory = ServiceCategory::where('slug', 'pln')->first();
        if ($plnCategory === null) {
            return;
        }

        // Perjelas label Token Listrik PLN tanpa mengubah slug/URL /produk/pln.
        if (in_array(strtolower(trim((string) $plnCategory->label)), ['pln', 'token pln'], true)) {
            $plnCategory->label = 'Token Listrik PLN';
            $plnCategory->save();
        }

        $postpaidCategory = ServiceCategory::updateOrCreate(
            ['slug' => 'pln-pascabayar'],
            [
                'name' => 'PLN Pascabayar',
                'label' => 'Tagihan Listrik PLN',
                'kind' => $plnCategory->kind ?: VipService::KIND_PREPAID,
                'catalog_filter_id' => $plnCategory->catalog_filter_id,
                'image_path' => '/assets/images/catalog/pln-pascabayar.webp',
                'sort_order' => ((int) $plnCategory->sort_order) + 1,
                'is_active' => true,
            ]
        );

        $sku = (string) config('digiflazz.pln_postpaid_sku', 'post816850');

        // Pindahkan / update SKU pascabayar existing ke kategori pln-pascabayar tanpa duplikasi.
        VipService::updateOrCreate(
            [
                'provider' => VipService::PROVIDER_DIGIFLAZZ,
                'code' => $sku,
            ],
            [
                'service_category_id' => $postpaidCategory->id,
                'category' => $postpaidCategory->name,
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
