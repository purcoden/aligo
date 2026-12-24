<?php

namespace Database\Seeders;

use App\Console\Commands\OptimizeSmallNominalsPricingCommand;
use App\Models\VipService;
use Illuminate\Database\Seeder;

/**
 * Idempotent seeder untuk memastikan persistensi hasil audit & pemulihan seller
 * Digiflazz berdasarkan kompatibilitas region Indonesia:
 * - 15 SKU dipulihkan ke seller lama yang mendukung Indonesia.
 * - 2 SKU (mlweek, pre34881389) dipertahankan di seller baru valid Indonesia.
 * - 4 SKU (pre34881377, pre34881573, pre34881570, pre37097134) dipertahankan
 *   di seller sekarang karena seller lama sudah tidak tersedia di Digiflazz.
 * - pre34881385 (100 DM 50+50 Promo) dinonaktifkan agar tidak bercampur dengan
 *   diamond reguler (digantikan mlftu50 di grup First Top Up).
 */
class DigiflazzSellerRecoverySeeder extends Seeder
{
    /**
     * @return array<string, array{seller: string, cost: int}>
     */
    public static function targets(): array
    {
        return [
            // 15 SKU dipulihkan ke seller lama (valid Indonesia)
            'ml5'               => ['seller' => 'Sa***', 'cost' => 1575],
            'pas10'             => ['seller' => 'MA***', 'cost' => 3010],
            'happy1'            => ['seller' => 'TW***', 'cost' => 3300],
            't5'                => ['seller' => 'TW***', 'cost' => 4500],
            'ml10'              => ['seller' => 'Sa***', 'cost' => 3145],
            'pre34881993'       => ['seller' => 'JA***', 'cost' => 8700],
            'pre34882003'       => ['seller' => 'Ra***', 'cost' => 2885],
            'pre34881634'       => ['seller' => 'Ra***', 'cost' => 4155],
            'pre34881650'       => ['seller' => 'Ra***', 'cost' => 8305],
            'pre34881635'       => ['seller' => 'Ra***', 'cost' => 8305],
            'ffm_720diamonds'   => ['seller' => 'Ku***', 'cost' => 81099],
            'sm_1280candies'    => ['seller' => 'Ku***', 'cost' => 244756],
            'ab_battlepasslanj' => ['seller' => 'Ag***', 'cost' => 15700],
            'pre37097135'       => ['seller' => 'GL***', 'cost' => 6975],
            'pre34882062'       => ['seller' => 'ON***', 'cost' => 5191],
            // 2 SKU dipertahankan di seller baru valid Indonesia (seller lama blokir ID)
            'mlweek'            => ['seller' => 'Ae***', 'cost' => 29824],
            'pre34881389'       => ['seller' => 'PT***', 'cost' => 44530],
            // 4 SKU dipertahankan di seller sekarang (seller lama tidak ada di Digiflazz)
            'pre34881377'       => ['seller' => 'Fi***', 'cost' => 8248],
            'pre34881573'       => ['seller' => 'BI***', 'cost' => 3684],
            'pre34881570'       => ['seller' => 'DI***', 'cost' => 690],
            'pre37097134'       => ['seller' => 'Bl***', 'cost' => 4005],
        ];
    }

    public function run(): void
    {
        foreach (self::targets() as $code => $cfg) {
            $sku = VipService::query()->where('code', $code)->first();
            if (! $sku) {
                continue;
            }

            $sku->seller_name = $cfg['seller'];
            $sku->price_basic = $cfg['cost'];
            $sku->price_premium = $cfg['cost'];
            $sku->price_special = $cfg['cost'];

            if ((int) $sku->sell_price <= 25000) {
                $newSell = OptimizeSmallNominalsPricingCommand::calculateTargetPrice($cfg['cost'], (int) $sku->sell_price);
                $sku->sell_price = $newSell;
                $sku->margin_type = 'flat';
                $sku->margin_value = $newSell - $cfg['cost'];
            } else {
                if ((int) $sku->sell_price <= $cfg['cost']) {
                    $pricing = DigiflazzTenNewGamesSeeder::calculateCompetitiveSellPrice($cfg['cost']);
                    $sku->sell_price = $pricing['sell_price'];
                }
                $sku->margin_type = 'flat';
                $sku->margin_value = (int) $sku->sell_price - $cfg['cost'];
            }

            $sku->save();
        }

        VipService::query()
            ->where('code', 'pre34881385')
            ->update([
                'is_active' => false,
                'note'      => 'Nonaktif - produk 50+50 First Top Up Promo (digantikan mlftu50)',
            ]);
    }
}
