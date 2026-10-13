<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Tile kategori beranda dashboard, diturunkan dari katalog AKTIF (hasil
 * StorefrontController::catalogTabs(): satu entri per filter katalog aktif yang
 * punya minimal satu kategori yang lolos ServiceCategory::storefront()).
 *
 * Tidak ada daftar kategori yang ditulis tangan. Filter yang kosong/nonaktif
 * tidak ada di $tabs sehingga tidak punya tile; filter baru dari admin otomatis
 * muncul dengan ikon cadangan.
 *
 * Satu kategori saja di filter -> tile langsung menuju form beli (tanpa halaman
 * katalog berisi satu kartu).
 */
class DashboardCategoryTiles
{
    /**
     * @param  array<string, array{label: string, categories: Collection}>  $tabs
     * @return array<int, array{key: string, label: string, count: int, icon: string, tone: string, href: string}>
     */
    public static function make(array $tabs): array
    {
        $tiles = [];

        foreach ($tabs as $key => $tab) {
            $count = $tab['categories']->count();

            if ($count === 0) {
                continue;
            }

            [$icon, $tone] = self::iconFor((string) $key, (string) $tab['label']);

            $href = $count === 1
                ? route('storefront.dashboard.order.product', ['filterKey' => $key, 'category' => $tab['categories']->first()->slug])
                : route('storefront.dashboard.order.catalog', ['filterKey' => $key]);

            $tiles[] = [
                'key'   => (string) $key,
                'label' => (string) $tab['label'],
                'count' => $count,
                'icon'  => $icon,
                'tone'  => $tone,
                'href'  => $href,
            ];
        }

        return $tiles;
    }

    /** @return array{0: string, 1: string} */
    public static function iconFor(string $key, string $label): array
    {
        $cfg   = config('dashboard.category_icons');
        $label = Str::lower($label);

        foreach ($cfg['label_keywords'] as $rule) {
            foreach ($rule['keywords'] as $keyword) {
                if (str_contains($label, $keyword)) {
                    return [$rule['icon'], $rule['tone']];
                }
            }
        }

        if (isset($cfg['by_key'][$key])) {
            return [$cfg['by_key'][$key]['icon'], $cfg['by_key'][$key]['tone']];
        }

        return [$cfg['fallback']['icon'], $cfg['fallback']['tone']];
    }
}
