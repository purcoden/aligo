<?php

namespace Database\Seeders;

use App\Models\CatalogFilter;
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

        // Pastikan filter khusus PLN tersedia tepat sebelum Voucher & Layanan:
        // Semua (1), Game (2), E-Wallet (3), Internet & Pulsa (4), PLN (5), Voucher & Layanan (6).
        $layananFilter = CatalogFilter::where('key', CatalogFilter::FALLBACK_KEY)->first();
        if ($layananFilter !== null && (int) $layananFilter->sort_order <= 5) {
            $layananFilter->sort_order = 6;
            $layananFilter->save();
        }

        $plnFilter = CatalogFilter::where('key', 'pln')->first();
        if ($plnFilter === null) {
            $plnFilter = CatalogFilter::create([
                'label' => 'PLN',
                'sort_order' => 5,
                'is_active' => true,
            ]);
        } else {
            $plnFilter->label = 'PLN';
            $plnFilter->sort_order = 5;
            $plnFilter->is_active = true;
            $plnFilter->save();
        }

        // Perjelas label Token Listrik PLN dan pindahkan ke filter khusus PLN tanpa mengubah slug /produk/pln.
        if (in_array(strtolower(trim((string) $plnCategory->label)), ['pln', 'token pln'], true)) {
            $plnCategory->label = 'Token Listrik PLN';
        }
        $plnCategory->catalog_filter_id = $plnFilter->id;
        $plnCategory->save();

        $postpaidCategory = ServiceCategory::updateOrCreate(
            ['slug' => 'pln-pascabayar'],
            [
                'name' => 'PLN Pascabayar',
                'label' => 'Tagihan Listrik PLN',
                'kind' => $plnCategory->kind ?: VipService::KIND_PREPAID,
                'catalog_filter_id' => $plnFilter->id,
                'image_path' => '/assets/images/catalog/pln-pascabayar-v2.webp',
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
