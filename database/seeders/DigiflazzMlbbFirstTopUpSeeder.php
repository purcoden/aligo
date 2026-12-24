<?php

namespace Database\Seeders;

use App\Console\Commands\OptimizeSmallNominalsPricingCommand;
use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Database\Seeder;

/**
 * Idempotent seeder untuk 4 SKU Mobile Legends First Top Up (Double Diamonds)
 * resmi Digiflazz (Tipe: Indonesia) dengan seller termurah aktif.
 */
class DigiflazzMlbbFirstTopUpSeeder extends Seeder
{
    /**
     * @return array<int, array{code: string, name: string, seller: string, price: int}>
     */
    public static function skus(): array
    {
        return [
            [
                'code'   => 'mlftu50',
                'name'   => '100 (50+50) Diamonds - First Top Up',
                'seller' => 'Ga***',
                'price'  => 15779,
            ],
            [
                'code'   => 'mlftu150',
                'name'   => '300 (150+150) Diamonds - First Top Up',
                'seller' => 'Di***',
                'price'  => 46978,
            ],
            [
                'code'   => 'mlftu250',
                'name'   => '500 (250+250) Diamonds - First Top Up',
                'seller' => 'PT***',
                'price'  => 76351,
            ],
            [
                'code'   => 'mlftu500',
                'name'   => '1000 (500+500) Diamonds - First Top Up',
                'seller' => 'PT***',
                'price'  => 156564,
            ],
        ];
    }

    public function run(): void
    {
        $category = ServiceCategory::query()
            ->where('slug', 'mobile-legends')
            ->firstOrFail();

        $now = now();

        foreach (self::skus() as $sku) {
            if ($sku['price'] <= 25000) {
                $sellPrice = OptimizeSmallNominalsPricingCommand::calculateTargetPrice($sku['price'], 999999);
                $pricing = ['sell_price' => $sellPrice, 'margin_value' => $sellPrice - $sku['price']];
            } else {
                $pricing = DigiflazzTenNewGamesSeeder::calculateCompetitiveSellPrice($sku['price']);
            }

            VipService::updateOrCreate(
                ['code' => $sku['code']],
                [
                    'kind'                  => VipService::KIND_GAME,
                    'service_category_id'   => $category->id,
                    'category'              => $category->name,
                    'name'                  => $sku['name'],
                    'nominal_group'         => 'first-top-up',
                    'input_type'            => 'game_id_zone',
                    'note'                  => 'Khusus akun Mobile Legends Indonesia yang belum pernah top up pada nominal ini (bonus 2x berlaku 1x per nominal).',
                    'meta'                  => [
                        'type'           => 'Indonesia',
                        'group'          => 'Games',
                        'provider_brand' => 'MOBILE LEGENDS',
                        'provider_name'  => $sku['name'],
                        'joki'           => false,
                    ],
                    'price_basic'           => $sku['price'],
                    'price_premium'         => $sku['price'],
                    'price_special'         => $sku['price'],
                    'sell_price'            => $pricing['sell_price'],
                    'status'                => 'available',
                    'is_active'             => true,
                    'margin_type'           => 'flat',
                    'margin_value'          => $pricing['margin_value'],
                    'last_synced_at'        => $now,
                    'provider'              => VipService::PROVIDER_DIGIFLAZZ,
                    'provider_category'     => 'Games',
                    'provider_type'         => 'Indonesia',
                    'seller_name'           => $sku['seller'],
                    'multi'                 => true,
                    'unlimited_stock'       => true,
                    'buyer_product_status'  => true,
                    'seller_product_status' => true,
                ]
            );
        }
    }
}
