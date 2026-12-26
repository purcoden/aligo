<?php

namespace Database\Seeders;

use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Services\Digiflazz\DigiflazzClient;
use App\Support\ProgressivePricing;
use Illuminate\Database\Seeder;

/**
 * Seeder idempotent untuk 10 game baru hasil ekspansi Digiflazz.
 * - Tidak pernah mengubah 30 game existing.
 * - Menggunakan ProgressivePricing::calculateSellPrice() secara konsisten.
 * - Anti-duplikasi berdasarkan slug kategori dan (provider, code) SKU.
 */
class NewGamesExpansionSeeder extends Seeder
{
    /**
     * @return array<string, array{name: string, label: string, brand: string, input_type: string}>
     */
    public static function definitions(): array
    {
        return [
            'ragnarok-x-next-generation' => [
                'name' => 'Ragnarok X Next Generation',
                'label' => 'Ragnarok X Next Generation',
                'brand' => 'Ragnarok X Next Generation',
                'input_type' => 'game_id_server_text',
            ],
            'ragnarok-m-eternal-love' => [
                'name' => 'Ragnarok M: Eternal Love',
                'label' => 'Ragnarok M: Eternal Love',
                'brand' => 'Ragnarok M: Eternal Love',
                'input_type' => 'game_id_server_text',
            ],
            'tower-of-fantasy' => [
                'name' => 'Tower of Fantasy',
                'label' => 'Tower of Fantasy',
                'brand' => 'Tower of Fantasy',
                'input_type' => 'game_id_server_text',
            ],
            'undawn' => [
                'name' => 'Undawn',
                'label' => 'Undawn',
                'brand' => 'Undawn',
                'input_type' => 'game_id',
            ],
            'metal-slug-awakening' => [
                'name' => 'Metal Slug Awakening',
                'label' => 'Metal Slug Awakening',
                'brand' => 'Metal Slug Awakening',
                'input_type' => 'game_id',
            ],
            'teamfight-tactics-mobile' => [
                'name' => 'Teamfight Tactics Mobile',
                'label' => 'Teamfight Tactics Mobile',
                'brand' => 'Teamfight Tactics Mobile',
                'input_type' => 'game_id',
            ],
            'punishing-gray-raven' => [
                'name' => 'Punishing Gray Raven',
                'label' => 'Punishing Gray Raven',
                'brand' => 'Punishing Gray Raven',
                'input_type' => 'game_id_server_text',
            ],
            'pokemon-unite' => [
                'name' => 'Pokemon Unite',
                'label' => 'Pokemon Unite',
                'brand' => 'Pokemon Unite',
                'input_type' => 'game_id',
            ],
            'afk-journey' => [
                'name' => 'AFK Journey',
                'label' => 'AFK Journey',
                'brand' => 'AFK Journey',
                'input_type' => 'game_id',
            ],
            'racing-master' => [
                'name' => 'Racing Master',
                'label' => 'Racing Master',
                'brand' => 'Racing Master',
                'input_type' => 'game_id',
            ],
        ];
    }

    public function run(): void
    {
        $gameFilter = CatalogFilter::where('key', 'game')->first();
        $defs = self::definitions();

        // Ambil daftar harga dari Digiflazz API (memanfaatkan cache lokal agar aman terhadap RC 83).
        $priceList = app(DigiflazzClient::class)->priceList(['category' => 'Games'], false)['items'] ?? [];
        $byBrand = [];
        foreach ($priceList as $row) {
            if (empty($row['buyer_product_status']) || empty($row['seller_product_status'])) {
                continue;
            }
            $brandKey = strtolower(trim((string) ($row['brand'] ?? '')));
            if ($brandKey === '') {
                continue;
            }
            $byBrand[$brandKey][] = $row;
        }

        $maxSort = (int) ServiceCategory::where('kind', VipService::KIND_GAME)->max('sort_order');

        foreach ($defs as $slug => $cfg) {
            $brandKey = strtolower(trim($cfg['brand']));
            $rows = $byBrand[$brandKey] ?? [];
            if ($rows === []) {
                continue;
            }

            $category = ServiceCategory::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $cfg['name'],
                    'label' => $cfg['label'],
                    'provider_brand' => $cfg['brand'],
                    'kind' => VipService::KIND_GAME,
                    'input_type' => $cfg['input_type'],
                    'catalog_filter_id' => $gameFilter?->id,
                    'image_path' => $slug === 'ragnarok-x-next-generation'
                        ? '/assets/images/catalog/ragnarok-x-next-generation-v3.webp'
                        : "/assets/images/catalog/{$slug}-v2.webp",
                    'sort_order' => ++$maxSort,
                    'is_active' => true,
                ]
            );

            foreach ($rows as $row) {
                $sku = trim((string) ($row['buyer_sku_code'] ?? ''));
                $cost = (int) ($row['price'] ?? 0);
                if ($sku === '' || $cost <= 0) {
                    continue;
                }

                $sell = ProgressivePricing::calculateSellPrice($cost, $slug);
                if ($sell < $cost) {
                    $sell = $cost;
                }
                $margin = $sell - $cost;

                VipService::updateOrCreate(
                    [
                        'provider' => VipService::PROVIDER_DIGIFLAZZ,
                        'code' => $sku,
                    ],
                    [
                        'service_category_id' => $category->id,
                        'category' => $category->name,
                        'provider_category' => 'Games',
                        'name' => trim((string) ($row['product_name'] ?? $sku)),
                        'kind' => VipService::KIND_GAME,
                        'price_basic' => $cost,
                        'margin_type' => 'flat',
                        'margin_value' => $margin,
                        'sell_price' => $sell,
                        'status' => 'available',
                        'is_active' => true,
                        'meta' => [
                            'digiflazz_brand' => $cfg['brand'],
                            'digiflazz_type' => (string) ($row['type'] ?? 'Umum'),
                            'seller_name' => (string) ($row['seller_name'] ?? ''),
                            'desc' => (string) ($row['desc'] ?? ''),
                            'unlimited_stock' => (bool) ($row['unlimited_stock'] ?? false),
                            'stock' => (int) ($row['stock'] ?? 0),
                            'multi' => (bool) ($row['multi'] ?? true),
                        ],
                    ]
                );
            }
        }
    }
}
