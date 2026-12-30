<?php

namespace App\Support;

use App\Models\VipService;

/**
 * Fitur: Diskon Produk — satu sumber perhitungan label promo deterministik
 * per SKU berdasarkan kelompok harga jual.
 *
 * CATATAN KEAMANAN HARGA:
 * - TIDAK PERNAH mengubah `sell_price`, modal, margin, seller, stok, maupun
 *   nominal checkout / invoice / payment gateway.
 */
class PromotionalDiscountDisplay
{
    /** @var array<int, array{min: int, max: ?int, tiers: array<int, int>}> */
    public const PRICE_BRACKETS = [
        ['min' => 1,      'max' => 4999,   'tiers' => [3, 4, 5]],
        ['min' => 5000,   'max' => 10000,  'tiers' => [3, 4, 5, 6, 7]],
        ['min' => 10001,  'max' => 25000,  'tiers' => [5, 6, 7, 8, 9, 10]],
        ['min' => 25001,  'max' => 50000,  'tiers' => [5, 6, 7, 8, 9, 10, 11, 12]],
        ['min' => 50001,  'max' => 100000, 'tiers' => [7, 8, 9, 10, 11, 12, 13, 14, 15]],
        ['min' => 100001, 'max' => null,   'tiers' => [10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20]],
    ];

    /**
     * @return array{
     *     label: string,
     *     percent: int,
     *     bracket: string,
     *     referencePrice: int,
     *     hasValidReference: true
     * }|null
     */
    public static function forService(?VipService $service, bool $allowOutOfStock = false): ?array
    {
        if (! $service instanceof VipService) {
            return null;
        }

        // Sembunyikan promo pada produk habis di katalog/storefront.
        if (! $allowOutOfStock && $service->is_out_of_stock) {
            return null;
        }

        $sellPrice = (int) $service->sell_price;
        if ($sellPrice <= 0) {
            return null;
        }

        $bracket = self::resolveBracket($sellPrice);
        $targetPercent = self::deterministicPercent((int) $service->id, $bracket['tiers']);
        $referencePrice = self::calculateReferencePrice($sellPrice, $targetPercent);
        $actualPercent = self::calculateActualPercent($sellPrice, $referencePrice);

        return [
            'label'             => $actualPercent . '%',
            'percent'           => $actualPercent,
            'bracket'           => $bracket['label'],
            'referencePrice'    => $referencePrice,
            'hasValidReference' => true,
        ];
    }

    /**
     * @return array{min: int, max: ?int, tiers: array<int, int>, label: string}
     */
    public static function resolveBracket(int $sellPrice): array
    {
        if ($sellPrice < 5000) {
            return ['min' => 1, 'max' => 4999, 'tiers' => [3, 4, 5], 'label' => '< Rp5.000'];
        }
        if ($sellPrice <= 10000) {
            return ['min' => 5000, 'max' => 10000, 'tiers' => [3, 4, 5, 6, 7], 'label' => 'Rp5.000–Rp10.000'];
        }
        if ($sellPrice <= 25000) {
            return ['min' => 10001, 'max' => 25000, 'tiers' => [5, 6, 7, 8, 9, 10], 'label' => 'Rp10.001–Rp25.000'];
        }
        if ($sellPrice <= 50000) {
            return ['min' => 25001, 'max' => 50000, 'tiers' => [5, 6, 7, 8, 9, 10, 11, 12], 'label' => 'Rp25.001–Rp50.000'];
        }
        if ($sellPrice <= 100000) {
            return ['min' => 50001, 'max' => 100000, 'tiers' => [7, 8, 9, 10, 11, 12, 13, 14, 15], 'label' => 'Rp50.001–Rp100.000'];
        }

        return ['min' => 100001, 'max' => null, 'tiers' => [10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20], 'label' => '> Rp100.000'];
    }

    /**
     * @param  array<int, int>  $tiers
     */
    public static function deterministicPercent(int $skuId, array $tiers): int
    {
        $hash = (int) sprintf('%u', crc32('aligo-diskon-produk:' . $skuId));

        return $tiers[$hash % count($tiers)];
    }

    /**
     * Harga referensi = Harga jual / (1 - Diskon / 100)
     * Dibulatkan ke atas mengikuti kelipatan pembulatan progresif
     * (Rp10 / Rp50 / Rp100 / Rp500 / Rp1.000) dari ProgressivePricing.
     */
    public static function calculateReferencePrice(int $sellPrice, int $percent): int
    {
        $step = ProgressivePricing::roundingStepForCost($sellPrice);
        $divisor = 1.0 - ($percent / 100.0);
        $raw = round($sellPrice / $divisor, 6);
        $reference = (int) (ceil($raw / $step) * $step);

        if ($reference <= $sellPrice) {
            $reference = (int) (ceil(($sellPrice + 1) / $step) * $step);
        }

        return $reference;
    }

    /**
     * Persentase diskon aktual dari harga coret final dan harga jual:
     * round(((harga_coret - harga_jual) / harga_coret) * 100).
     */
    public static function calculateActualPercent(int $sellPrice, int $referencePrice): int
    {
        if ($referencePrice <= 0 || $referencePrice <= $sellPrice) {
            return 0;
        }

        return max(1, (int) round((($referencePrice - $sellPrice) / $referencePrice) * 100));
    }
}
