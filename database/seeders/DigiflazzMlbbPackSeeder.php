<?php

namespace Database\Seeders;

use App\Console\Commands\OptimizeSmallNominalsPricingCommand;
use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Database\Seeder;

/**
 * Idempotent seeder untuk 2 SKU Mobile Legends Weekly/Monthly Pack resmi Digiflazz
 * (Tipe: Membership) dengan seller termurah aktif yang mendukung Region Indonesia.
 */
class DigiflazzMlbbPackSeeder extends Seeder
{
    /**
     * @return array<int, array{code: string, name: string, seller: string, price: int, small_nominal: bool}>
     */
    public static function skus(): array
    {
        return [
            [
                'code'          => 'mlweb',
                'name'          => 'Weekly Elite Pack',
                'seller'        => 'Di***',
                'price'         => 15766,
                'small_nominal' => true,
            ],
            [
                'code'          => 'mlmeb',
                'name'          => 'Monthly Epic Pack',
                'seller'        => 'Ga***',
                'price'         => 78172,
                'small_nominal' => false,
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
            if ($sku['small_nominal']) {
                $sellPrice = OptimizeSmallNominalsPricingCommand::calculateTargetPrice($sku['price'], 999999);
                $marginValue = $sellPrice - $sku['price'];
            } else {
                $pricing = DigiflazzTenNewGamesSeeder::calculateCompetitiveSellPrice($sku['price']);
                $sellPrice = $pricing['sell_price'];
                $marginValue = $pricing['margin_value'];
            }

            VipService::updateOrCreate(
                ['code' => $sku['code']],
                [
                    'kind'                  => VipService::KIND_GAME,
                    'service_category_id'   => $category->id,
                    'category'              => $category->name,
                    'name'                  => $sku['name'],
                    'nominal_group'         => 'weekly-monthly-pack',
                    'input_type'            => 'game_id_zone',
                    'note'                  => 'Membership',
                    'meta'                  => [
                        'type'           => 'Membership',
                        'group'          => 'Games',
                        'provider_brand' => 'MOBILE LEGENDS',
                        'provider_name'  => $sku['name'],
                        'joki'           => false,
                    ],
                    'price_basic'           => $sku['price'],
                    'price_premium'         => $sku['price'],
                    'price_special'         => $sku['price'],
                    'sell_price'            => $sellPrice,
                    'status'                => 'available',
                    'is_active'             => true,
                    'margin_type'           => 'flat',
                    'margin_value'          => $marginValue,
                    'last_synced_at'        => $now,
                    'provider'              => VipService::PROVIDER_DIGIFLAZZ,
                    'provider_category'     => 'Games',
                    'provider_type'         => 'Membership',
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
