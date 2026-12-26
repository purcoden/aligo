<?php

namespace Database\Seeders;

use App\Models\ServiceCategory;
use Illuminate\Database\Seeder;

/**
 * Seeder idempotent untuk memperbarui image_path 40 kategori katalog
 * ke artwork redesign standar baru ALIGO (1005x1350 WebP).
 * Tidak mengubah SKU, harga, seller, slug, status, atau konfigurasi bisnis.
 */
class CatalogArtworkRedesignSeeder extends Seeder
{
    /** @return array<int, string> */
    public static function slugs(): array
    {
        return [
            // Batch 1: 14 Flagship Games
            'free-fire',
            'mobile-legends',
            'pubg-mobile',
            'genshin-impact',
            'honkai-star-rail',
            'valorant',
            'call-of-duty-mobile',
            'arena-of-valor',
            'honor-of-kings',
            'super-sus',
            'magic-chess',
            'blood-strike',
            'eggy-party',
            'zenless-zone-zero',
            // Batch 2: 13 Existing Games
            'league-of-legends-wild-rift',
            'fc-mobile',
            'delta-force',
            'stumble-guys',
            'arena-breakout',
            'free-fire-max',
            'growtopia',
            'honkai-impact-3',
            'league-of-legends-pc',
            'marvel-rivals',
            'ragnarok-origin',
            'sausage-man',
            'whiteout-survival-frost-star',
            // Batch 3: 13 Non-Game (E-Wallet, Pulsa/Data, Token PLN)
            'dana',
            'go-pay',
            'ovo',
            'shopee-pay',
            'linkaja',
            'telkomsel',
            'indosat',
            'xl',
            'axis',
            'tri',
            'smartfren',
            'byu',
            'pln',
        ];
    }

    /** @return array<int, string> */
    public static function v4Slugs(): array
    {
        return [
            'whiteout-survival-frost-star',
            'wuthering-waves',
            'ragnarok-x-next-generation',
            'marvel-rivals',
            'league-of-legends-pc',
            'valorant',
            'garena',
            'delta-force',
        ];
    }

    /** @return array<int, string> */
    public static function v5Slugs(): array
    {
        return [
            'valorant',
            'garena',
            'ragnarok-x-next-generation',
            'league-of-legends-wild-rift',
        ];
    }

    public function run(): void
    {
        $v4 = array_flip(self::v4Slugs());
        $v5 = array_flip(self::v5Slugs());

        foreach (self::slugs() as $slug) {
            $path = isset($v5[$slug])
                ? "/assets/images/catalog/{$slug}-v5.webp"
                : (isset($v4[$slug])
                    ? "/assets/images/catalog/{$slug}-v4.webp"
                    : "/assets/images/catalog/{$slug}-redesign.webp");

            ServiceCategory::where('slug', $slug)->update([
                'image_path' => $path,
                'image_thumb' => $path,
            ]);
        }

        foreach (self::v4Slugs() as $slug) {
            $path = $slug === 'garena'
                ? '/assets/images/catalog/garena-v7.webp'
                : (isset($v5[$slug])
                    ? "/assets/images/catalog/{$slug}-v5.webp"
                    : "/assets/images/catalog/{$slug}-v4.webp");
            ServiceCategory::where('slug', $slug)->update([
                'image_path' => $path,
                'image_thumb' => $path,
            ]);
        }
    }
}
