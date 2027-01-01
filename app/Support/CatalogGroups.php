<?php

namespace App\Support;

use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Support\Collection;

/**
 * Memetakan kategori produk ke filter katalog beranda (config/storefront_catalog.php).
 * Murni baca-saja: tidak menulis apa pun ke database.
 */
class CatalogGroups
{
    public const SEMUA = 'semua';
    public const LAYANAN = 'layanan';

    /** @return array<string, string> key => label, berurutan */
    public static function filters(): array
    {
        return (array) config('storefront_catalog.filters', []);
    }

    /**
     * @param  Collection<int, ServiceCategory>  $categories
     * @return array<int, array<int, string>>  id kategori => daftar key filter (tanpa "semua"), minimal satu
     */
    public function assign(Collection $categories): array
    {
        if ($categories->isEmpty()) {
            return [];
        }

        // Satu query: pasangan (kategori, kategori-provider) dari SKU yang tampil di katalog.
        $providerCats = VipService::query()
            ->listable()
            ->whereIn('service_category_id', $categories->pluck('id'))
            ->whereNotNull('provider_category')
            ->select('service_category_id', 'provider_category')
            ->distinct()
            ->get()
            ->groupBy('service_category_id')
            ->map(fn (Collection $rows) => $rows->pluck('provider_category')->all());

        return $categories->mapWithKeys(
            fn (ServiceCategory $c) => [$c->id => $this->groupsFor($c, $providerCats->get($c->id, []))]
        )->all();
    }

    /**
     * @param  array<int, string>  $providerCategories kategori provider dari SKU kategori ini
     * @return array<int, string>
     */
    public function groupsFor(ServiceCategory $category, array $providerCategories): array
    {
        $cfg = (array) config('storefront_catalog');

        // 1. Game: kind=game, atau voucher game (brand terdaftar). Selalu eksklusif.
        if ($category->kind === VipService::KIND_GAME || $this->in($category->name, (array) ($cfg['game_voucher_brands'] ?? []))) {
            return ['game'];
        }

        // 1b. PLN (Token Listrik PLN & Tagihan Listrik PLN): masuk filter PLN & Hiburan.
        if (in_array(strtolower(trim((string) $category->slug)), ['pln', 'pln-pascabayar'], true)) {
            return ['pln-streaming'];
        }

        // 2. Kategori provider pada SKU.
        $groups = [];
        foreach ($providerCategories as $pc) {
            $groups[] = $this->groupOfProviderCategory((string) $pc, (array) ($cfg['provider_categories'] ?? []));
        }
        $groups = array_values(array_unique($groups));

        // Game dari kategori provider bersifat eksklusif; selebihnya (mis. e-wallet) juga tidak
        // dicampur dengan operator seluler kecuali memang kedua jenis SKU-nya ada.
        if (in_array('game', $groups, true)) {
            return ['game'];
        }

        if ($groups !== []) {
            // "layanan" hanya dipakai bila tidak ada jenis yang lebih spesifik.
            $specific = array_values(array_diff($groups, [self::LAYANAN]));

            return $specific !== [] ? $specific : [self::LAYANAN];
        }

        // 3. Cadangan nama brand untuk data lama tanpa kategori provider.
        foreach ((array) ($cfg['brand_fallback'] ?? []) as $keys => $brands) {
            if ($this->in($category->name, (array) $brands)) {
                return explode('+', (string) $keys);
            }
        }

        // 4. Sisanya: PLN, TV, gas, voucher digital, streaming, dst.
        return [self::LAYANAN];
    }

    /**
     * Pisahkan daftar kategori game secara saling eksklusif menjadi katalog GLOBAL vs REGIONAL.
     *
     * @param  Collection<int, ServiceCategory>  $categories
     * @return array{global: Collection<int, ServiceCategory>, regional: Collection<int, ServiceCategory>}
     */
    public static function splitGameRegions(Collection $categories): array
    {
        $games = $categories->filter(fn (ServiceCategory $c): bool => $c->kind === VipService::KIND_GAME)->values();

        return [
            'global'   => $games->filter(fn (ServiceCategory $c): bool => $c->isGlobalCategory())->values(),
            'regional' => $games->filter(fn (ServiceCategory $c): bool => ! $c->isGlobalCategory())->values(),
        ];
    }

    /** @param array<string, array<int, string>> $map */
    private function groupOfProviderCategory(string $providerCategory, array $map): string
    {
        foreach ($map as $group => $names) {
            if ($this->in($providerCategory, $names)) {
                return (string) $group;
            }
        }

        return self::LAYANAN;
    }

    /** @param array<int, string> $list */
    private function in(string $value, array $list): bool
    {
        $needle = mb_strtolower(trim($value));

        foreach ($list as $item) {
            if (mb_strtolower(trim((string) $item)) === $needle) {
                return true;
            }
        }

        return false;
    }
}
