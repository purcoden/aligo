<?php

namespace App\Support;

use App\Models\VipService;

/**
 * Fitur: Diskon Produk — satu sumber perhitungan label promo deterministik
 * per SKU berdasarkan kelompok harga jual.
 *
 * CATATAN KEAMANAN & TRANSPARANSI HARGA:
 * - TIDAK PERNAH mengubah `sell_price`, modal, margin, seller, stok, maupun
 *   nominal checkout / invoice / payment gateway.
 * - `referencePrice` adalah harga referensi promosi SIMULASI
 *   (`isSimulatedReference = true`), BUKAN riwayat harga normal sebelumnya.
 */
class PromotionalDiscountDisplay
{
    public const FINAL_PRICE_NOTE = 'Harga coret merupakan harga referensi simulasi, bukan riwayat harga normal sebelumnya. Harga jual yang ditampilkan adalah harga final yang dibayar.';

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
     *     hasValidReference: true,
     *     isSimulatedReference: true,
     *     note: string
     * }|null
     */
    public static function forService(?VipService $service): ?array
    {
        if (! $service instanceof VipService) {
            return null;
        }

        $sellPrice = (int) $service->sell_price;
        if ($sellPrice <= 0) {
            return null;
        }

        $bracket = self::resolveBracket($sellPrice);
        $percent = self::deterministicPercent((int) $service->id, $bracket['tiers']);
        $referencePrice = self::calculateReferencePrice($sellPrice, $percent);

        return [
            'label'                => $percent . '%',
            'percent'              => $percent,
            'bracket'              => $bracket['label'],
            'referencePrice'       => $referencePrice,
            'hasValidReference'    => true,
            'isSimulatedReference' => true,
            'note'                 => self::FINAL_PRICE_NOTE,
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
     * Dibulatkan ke atas ke kelipatan Rp100 agar diskon aktual tidak pernah
     * lebih rendah dari label persentase.
     */
    public static function calculateReferencePrice(int $sellPrice, int $percent): int
    {
        $divisor = 1.0 - ($percent / 100.0);
        $raw = round($sellPrice / $divisor, 6);
        $reference = (int) (ceil($raw / 100.0) * 100);

        if ($reference <= $sellPrice) {
            $reference = $sellPrice + 100;
        }

        return $reference;
    }
}
