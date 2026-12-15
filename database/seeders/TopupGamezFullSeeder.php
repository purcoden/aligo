<?php

namespace Database\Seeders;

use App\Models\Banner;
use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class TopupGamezFullSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('data/topupgamez_catalog.json');
        $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        // 1. Catalog Filters (Game, Pulsa, Data Internet)
        $filters = [
            'Game' => CatalogFilter::updateOrCreate(['key' => 'game'], ['label' => 'Game', 'sort_order' => 1, 'is_active' => true]),
            'Pulsa' => CatalogFilter::updateOrCreate(['key' => 'pulsa'], ['label' => 'Pulsa', 'sort_order' => 2, 'is_active' => true]),
            'Data Internet' => CatalogFilter::updateOrCreate(['key' => 'data-internet'], ['label' => 'Data Internet', 'sort_order' => 3, 'is_active' => true]),
        ];

        // Deactivate old non-TopupGamez sample filters so only TopupGamez tabs show
        CatalogFilter::whereNotIn('key', ['game', 'pulsa', 'data-internet'])->update(['is_active' => false]);

        // 2. Hero Banners (3 original TopupGamez banners)
        foreach ([1, 2, 3] as $idx) {
            Banner::updateOrCreate(
                ['title' => "TopupGamez Hero Banner {$idx}"],
                [
                    'image_path' => "/assets/topupgamez/banners/hero-{$idx}.webp",
                    'priority' => $idx,
                    'is_active' => true,
                ]
            );
        }

        // 3. All 64 Catalog Products
        $activeSlugs = [];
        foreach ($data['catalog_products'] as $idx => $item) {
            $slug = Str::slug($item['name']);
            $ext = str_ends_with($item['image'], '.avif') ? 'avif' : 'webp';
            $localImg = "/assets/topupgamez/products/{$slug}.{$ext}";
            $filter = $filters[$item['category']] ?? $filters['Game'];
            $kind = $item['category'] === 'Game' ? 'game' : 'prepaid';

            $category = ServiceCategory::updateOrCreate(
                ['slug' => $slug],
                [
                    'kind' => $kind,
                    'name' => $item['name'],
                    'label' => $item['name'],
                    'publisher' => $item['category'],
                    'image_path' => $localImg,
                    'image_thumb' => $localImg,
                    'catalog_filter_id' => $filter->id,
                    'sort_order' => $idx + 1,
                    'is_active' => true,
                ]
            );

            $activeSlugs[] = $slug;

            $code = strtoupper(str_replace('-', '_', $slug)) . '_STD';
            VipService::updateOrCreate(
                ['code' => $code],
                [
                    'kind' => $kind,
                    'service_category_id' => $category->id,
                    'category' => $item['name'],
                    'name' => $item['name'] . ' — Paket Populer',
                    'price_basic' => 14000,
                    'price_premium' => 14500,
                    'price_special' => 14200,
                    'sell_price' => 15000,
                    'status' => 'available',
                    'is_active' => true,
                ]
            );
        }

        // Deactivate old FAVOR sample categories so zero default FAVOR images appear on /topup
        ServiceCategory::whereNotIn('slug', $activeSlugs)->update(['is_active' => false]);
    }
}
