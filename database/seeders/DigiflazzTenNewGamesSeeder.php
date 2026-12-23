<?php

namespace Database\Seeders;

use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Idempotent seeder untuk 10 game populer baru (55 SKU resmi Digiflazz)
 * hasil audit & pemilihan seller termurah-stabil pada akun buyer ALIGO.
 */
class DigiflazzTenNewGamesSeeder extends Seeder
{
    /**
     * @return array<string, array{slug: string, input_type: string, skus: array<int, array{code: string, name: string, seller: string, price: int, type?: string}>}>
     */
    public static function catalog(): array
    {
        return [
            'Wuthering Waves' => [
                'slug' => 'wuthering-waves',
                'input_type' => 'game_id_server',
                'skus' => [
                    ['code' => 'ww60', 'name' => 'Wuthering Waves 60 Lunites', 'seller' => 'Fu***', 'price' => 13800],
                    ['code' => 'ww_300lunites30bo', 'name' => 'Wuthering Waves 300 Lunites + 30 Bonus', 'seller' => 'Yo***', 'price' => 72440],
                    ['code' => 'ww_lunitesubscrip', 'name' => 'Wuthering Waves Lunite Subscription', 'seller' => 'Yo***', 'price' => 72440, 'type' => 'Membership'],
                    ['code' => 'ww_980lunites110b', 'name' => 'Wuthering Waves 980 Lunites + 110 Bonus', 'seller' => 'In***', 'price' => 217827],
                    ['code' => 'ww_1980lunites260', 'name' => 'Wuthering Waves 1980 Lunites + 260 Bonus', 'seller' => 'In***', 'price' => 435633],
                    ['code' => 'ww_3280lunites600', 'name' => 'Wuthering Waves 3280 Lunites + 600 Bonus', 'seller' => 'In***', 'price' => 718587],
                ],
            ],
            'Arena Breakout' => [
                'slug' => 'arena-breakout',
                'input_type' => 'game_id',
                'skus' => [
                    ['code' => 'ab_pilihanpemula', 'name' => 'Arena Breakout Pilihan Pemula', 'seller' => 'PT***', 'price' => 12735],
                    ['code' => 'ab_60bonds', 'name' => 'Arena Breakout 60 Bonds', 'seller' => 'PT***', 'price' => 14403],
                    ['code' => 'ab_battlepasslanj', 'name' => 'Arena Breakout Battle Pass Lanjutan', 'seller' => 'In***', 'price' => 15947, 'sell_price' => 16400],
                    ['code' => 'ab_battlepassprem', 'name' => 'Arena Breakout Battle Pass Premium', 'seller' => 'Ag***', 'price' => 63200],
                    ['code' => 'ab_310bonds', 'name' => 'Arena Breakout 310 Bonds', 'seller' => 'PT***', 'price' => 71620],
                    ['code' => 'ab_630bonds', 'name' => 'Arena Breakout 630 Bonds', 'seller' => 'PT***', 'price' => 143109],
                ],
            ],
            'Honkai Impact 3' => [
                'slug' => 'honkai-impact-3',
                'input_type' => 'game_id',
                'skus' => [
                    ['code' => 'hi3_65crystalsid', 'name' => 'Honkai Impact 3 65 Crystals (ID)', 'seller' => 'Yi***', 'price' => 13293, 'type' => 'Indonesia'],
                    ['code' => 'hi3_monthlycard', 'name' => 'Honkai Impact 3 Monthly Card', 'seller' => 'Yi***', 'price' => 43990],
                    ['code' => 'hi3_330bchipsid', 'name' => 'Honkai Impact 3 330 B-Chips (ID)', 'seller' => 'Yi***', 'price' => 65254, 'type' => 'Indonesia'],
                    ['code' => 'hi3_330crystalsid', 'name' => 'Honkai Impact 3 330 Crystals (ID)', 'seller' => 'Yi***', 'price' => 65254, 'type' => 'Indonesia'],
                    ['code' => 'hi3_1320crystalsid', 'name' => 'Honkai Impact 3 1320 Crystals (ID)', 'seller' => 'Yi***', 'price' => 269876, 'type' => 'Indonesia'],
                    ['code' => 'hi3_3300crystalsid', 'name' => 'Honkai Impact 3 3300 Crystals (ID)', 'seller' => 'Yi***', 'price' => 656564, 'type' => 'Indonesia'],
                ],
            ],
            'Ragnarok Origin' => [
                'slug' => 'ragnarok-origin',
                'input_type' => 'game_id_server',
                'skus' => [
                    ['code' => 'roo_40nyanberry', 'name' => 'Ragnarok Origin 40 Nyan Berry', 'seller' => 'Fl***', 'price' => 12392],
                    ['code' => 'roo_125nyanberry', 'name' => 'Ragnarok Origin 125 Nyan Berry', 'seller' => 'LU***', 'price' => 38780],
                    ['code' => 'roo_210nyanberry', 'name' => 'Ragnarok Origin 210 Nyan Berry', 'seller' => 'LU***', 'price' => 62288],
                    ['code' => 'roo_430nyanberry', 'name' => 'Ragnarok Origin 430 Nyan Berry', 'seller' => 'AR***', 'price' => 127347],
                    ['code' => 'roo_900nyanberry', 'name' => 'Ragnarok Origin 900 Nyan Berry', 'seller' => 'AR***', 'price' => 263128],
                    ['code' => 'roo_2300nyanberry', 'name' => 'Ragnarok Origin 2300 Nyan Berry', 'seller' => 'AR***', 'price' => 640110],
                ],
            ],
            'Free Fire Max' => [
                'slug' => 'free-fire-max',
                'input_type' => 'game_id',
                'skus' => [
                    ['code' => 'ffm_70diamonds', 'name' => 'Free Fire Max 70 Diamonds', 'seller' => 'Di***', 'price' => 8110],
                    ['code' => 'ffm_140diamonds', 'name' => 'Free Fire Max 140 Diamonds', 'seller' => 'Sy***', 'price' => 15830],
                    ['code' => 'ffm_membershipming', 'name' => 'Free Fire Max Membership Mingguan', 'seller' => 'JO***', 'price' => 24611, 'type' => 'Membership'],
                    ['code' => 'ffm_355diamonds', 'name' => 'Free Fire Max 355 Diamonds', 'seller' => 'Di***', 'price' => 40550],
                    ['code' => 'ffm_membershipbula', 'name' => 'Free Fire Max Membership Bulanan', 'seller' => 'JO***', 'price' => 73785, 'type' => 'Membership'],
                    ['code' => 'ffm_720diamonds', 'name' => 'Free Fire Max 720 Diamonds', 'seller' => 'TO***', 'price' => 81164, 'sell_price' => 82300],
                ],
            ],
            'Growtopia' => [
                'slug' => 'growtopia',
                'input_type' => 'game_id',
                'skus' => [
                    ['code' => 'gt_chestogems', 'name' => 'Growtopia Chest O Gems', 'seller' => 'Di***', 'price' => 24980],
                    ['code' => 'gt_bagogems', 'name' => 'Growtopia Bag O Gems', 'seller' => 'Bl***', 'price' => 25354],
                    ['code' => 'gt_royalgrowpass', 'name' => 'Growtopia Royal Grow Pass', 'seller' => 'Yi***', 'price' => 102023],
                    ['code' => 'gt_itsrainingems', 'name' => 'Growtopia Its Rainin Gems', 'seller' => 'BT***', 'price' => 124068],
                    ['code' => 'gt_gembounty', 'name' => 'Growtopia Gem Bounty', 'seller' => 'BT***', 'price' => 372975],
                ],
            ],
            'Whiteout Survival Frost Star' => [
                'slug' => 'whiteout-survival-frost-star',
                'input_type' => 'game_id',
                'skus' => [
                    ['code' => 'wos_99froststar', 'name' => 'Whiteout Survival 99 Frost Star', 'seller' => 'Fu***', 'price' => 19000],
                    ['code' => 'wos_499froststar', 'name' => 'Whiteout Survival 499 Frost Star', 'seller' => 'KA***', 'price' => 89828],
                    ['code' => 'wos_999froststar', 'name' => 'Whiteout Survival 999 Frost Star', 'seller' => 'KA***', 'price' => 170592],
                    ['code' => 'wos_1999froststar', 'name' => 'Whiteout Survival 1.999 Frost Star', 'seller' => 'KA***', 'price' => 352319],
                    ['code' => 'wos_4999froststar', 'name' => 'Whiteout Survival 4.999 Frost Star', 'seller' => 'KA***', 'price' => 806504],
                ],
            ],
            'Marvel Rivals' => [
                'slug' => 'marvel-rivals',
                'input_type' => 'game_id',
                'skus' => [
                    ['code' => 'mr_100lattices', 'name' => 'Marvel Rivals 100 Lattices', 'seller' => 'Fi***', 'price' => 14130],
                    ['code' => 'mr_500lattices', 'name' => 'Marvel Rivals 500 Lattices', 'seller' => 'Fi***', 'price' => 70578],
                    ['code' => 'mr_1000lattices', 'name' => 'Marvel Rivals 1.000 Lattices', 'seller' => 'Fi***', 'price' => 141217],
                    ['code' => 'mr_2180lattices', 'name' => 'Marvel Rivals 2.180 Lattices', 'seller' => 'Fi***', 'price' => 282364],
                    ['code' => 'mr_5680lattices', 'name' => 'Marvel Rivals 5.680 Lattices', 'seller' => 'Fi***', 'price' => 705806],
                ],
            ],
            'Sausage Man' => [
                'slug' => 'sausage-man',
                'input_type' => 'game_id',
                'skus' => [
                    ['code' => 'sm_61candies', 'name' => 'Sausage Man 61 Candies', 'seller' => 'Yi***', 'price' => 10000],
                    ['code' => 'sm_186candies', 'name' => 'Sausage Man 186 Candies', 'seller' => 'Yi***', 'price' => 32000],
                    ['code' => 'sm_318candies', 'name' => 'Sausage Man 318 Candies', 'seller' => 'Yi***', 'price' => 50000],
                    ['code' => 'sm_686candies', 'name' => 'Sausage Man 686 Candies', 'seller' => 'Yi***', 'price' => 100000],
                    ['code' => 'sm_1280candies', 'name' => 'Sausage Man 1280 Candies', 'seller' => 'FA***', 'price' => 244757, 'sell_price' => 246400],
                ],
            ],
            'League of Legends PC' => [
                'slug' => 'league-of-legends-pc',
                'input_type' => 'game_id',
                'skus' => [
                    ['code' => 'lol_575rp', 'name' => 'League of Legends 575 RP', 'seller' => 'TO***', 'price' => 53742],
                    ['code' => 'lol_1380rp', 'name' => 'League of Legends 1.380 RP', 'seller' => 'TO***', 'price' => 121227],
                    ['code' => 'lol_2800rp', 'name' => 'League of Legends 2.800 RP', 'seller' => 'TO***', 'price' => 242698],
                    ['code' => 'lol_4500rp', 'name' => 'League of Legends 4.500 RP', 'seller' => 'TO***', 'price' => 377666],
                    ['code' => 'lol_6500rp', 'name' => 'League of Legends 6.500 RP', 'seller' => 'TO***', 'price' => 539628],
                ],
            ],
        ];
    }

    public static function calculateCompetitiveSellPrice(int $cost): array
    {
        $tiers = (array) config('digiflazz.pricing_policy.provider_category_tiers.Games', []);
        $margin = 1000;
        foreach ($tiers as $tier) {
            $maxCost = $tier['max_cost'] ?? null;
            if ($maxCost === null || $cost <= (int) $maxCost) {
                $margin = (int) ($tier['value'] ?? 1000);
                break;
            }
        }

        $rounding = max(1, (int) config('digiflazz.price_rounding', 100));
        $raw = $cost + $margin;
        $sell = (int) (ceil($raw / $rounding) * $rounding);

        return ['sell_price' => $sell, 'margin_value' => $margin];
    }

    public function run(): void
    {
        $now = now();

        foreach (self::catalog() as $brand => $def) {
            $category = ServiceCategory::updateOrCreate(
                ['slug' => $def['slug']],
                [
                    'kind'              => VipService::KIND_GAME,
                    'name'              => $brand,
                    'label'             => $brand,
                    'catalog_filter_id' => 1, // GAME
                    'input_type'        => $def['input_type'],
                    'is_active'         => true,
                ]
            );

            foreach ($def['skus'] as $sku) {
                $type = $sku['type'] ?? 'Umum';
                $pricing = isset($sku['sell_price'])
                    ? ['sell_price' => (int) $sku['sell_price'], 'margin_value' => (int) $sku['sell_price'] - (int) $sku['price']]
                    : self::calculateCompetitiveSellPrice($sku['price']);
                VipService::updateOrCreate(
                    ['code' => $sku['code']],
                    [
                        'kind'                  => VipService::KIND_GAME,
                        'service_category_id'   => $category->id,
                        'category'              => $brand,
                        'name'                  => $sku['name'],
                        'note'                  => $type,
                        'meta'                  => [
                            'type'           => $type,
                            'group'          => 'Games',
                            'provider_brand' => $brand,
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
                        'provider_type'         => $type,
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
}
