<?php

namespace App\Support;

/**
 * Single source of truth untuk sistem Progressive Pricing ALIGO (100% integer
 * arithmetic, tanpa floating-point error):
 *
 * 1. Modal <= Rp25.000 (SEMUA kategori, termasuk pengecualian E-Wallet & PLN):
 *    - Rp0–5.000      : target Rp100
 *    - Rp5.001–10.000 : target Rp200
 *    - Rp10.001–15.000: target Rp350
 *    - Rp15.001–20.000: target Rp500
 *    - Rp20.001–25.000: target Rp800
 *    - Min Rp100, max Rp800.
 *
 * 2. Khusus E-Wallet (dana, ovo, go-pay, shopee-pay, linkaja), modal > Rp25.000:
 *    - 25k–50k: Rp2.000 | 50k–100k: Rp2.500 | 100k–200k: Rp3.000 | 200k–300k: Rp4.000
 *    - 300k–500k: Rp5.000 | 500k–1M: Rp7.500 | >1M: Rp10.000 (min Rp2.000, max Rp10.000).
 *
 * 3. Khusus Token PLN (pln), modal > Rp25.000:
 *    - 25k–50k: Rp1.000 | 50k–100k: Rp1.500 | 100k–200k: Rp2.000
 *    - 200k–500k: Rp2.500 | >500k: Rp3.000.
 *
 * 4. Global (Game, Pulsa, Paket Data, TV, dll.), modal > Rp25.000:
 *    - 25k–50k: 3% (800–1.500) | 50k–100k: 2.5% (1.500–2.500) | 100k–200k: 2% (2.500–4.000)
 *    - 200k–500k: 1.5% (4.000–7.500) | 500k–1M: 1.2% (7.500–12.000) | >1M: 1% (12.000–20.000).
 *
 * 5. Pembulatan progresif berdasarkan modal aktual (berlaku untuk SEMUA kategori):
 *    - <= Rp5.000         : kelipatan Rp10
 *    - Rp5.001–10.000     : kelipatan Rp50
 *    - Rp10.001–100.000   : kelipatan Rp100
 *    - Rp100.001–500.000  : kelipatan Rp500
 *    - > Rp500.000        : kelipatan Rp1.000
 */
class ProgressivePricing
{
    public const GROUP_GLOBAL  = 'global';
    public const GROUP_EWALLET = 'ewallet';
    public const GROUP_PLN     = 'pln';

    public const SMALL_MAX_COST   = 25000;
    public const SMALL_MIN_MARGIN = 100;
    public const SMALL_MAX_MARGIN = 800;

    public const EWALLET_MIN_MARGIN = 2000;
    public const EWALLET_MAX_MARGIN = 10000;

    public const GLOBAL_MAX_MARGIN = 20000;

    /** @var array<int, string> */
    public const EWALLET_SLUGS = [
        'dana',
        'ovo',
        'go-pay',
        'gopay',
        'shopee-pay',
        'shopeepay',
        'linkaja',
        'tapcash-bni',
        'i-saku',
        'isaku',
    ];

    public static function resolveGroup(?string $categorySlug): string
    {
        $slug = strtolower(trim((string) $categorySlug));

        if (in_array($slug, ['pln', 'pln-pascabayar'], true)) {
            return self::GROUP_PLN;
        }

        if ($slug !== '' && in_array($slug, self::EWALLET_SLUGS, true)) {
            return self::GROUP_EWALLET;
        }

        return self::GROUP_GLOBAL;
    }

    public static function roundingStepForCost(int $cost): int
    {
        return match (true) {
            $cost <= 5000   => 10,
            $cost <= 10000  => 50,
            $cost <= 100000 => 100,
            $cost <= 500000 => 500,
            default         => 1000,
        };
    }

    public static function calculateSellPrice(int $cost, ?string $categorySlug = null): int
    {
        if ($cost <= 0) {
            return 0;
        }

        if ($cost <= self::SMALL_MAX_COST) {
            return self::calculateSmallNominal($cost);
        }

        return match (self::resolveGroup($categorySlug)) {
            self::GROUP_EWALLET => self::calculateEwalletGt25k($cost),
            self::GROUP_PLN     => self::calculatePlnGt25k($cost),
            default             => self::calculateGlobalGt25k($cost),
        };
    }

    public static function calculateSmallNominal(int $cost): int
    {
        $target = match (true) {
            $cost <= 5000  => 100,
            $cost <= 10000 => 200,
            $cost <= 15000 => 350,
            $cost <= 20000 => 500,
            default        => 800,
        };

        $step = self::roundingStepForCost($cost);
        $sell = self::ceilStep($cost + $target, $step);

        if (($sell - $cost) > self::SMALL_MAX_MARGIN) {
            $sell = self::floorStep($cost + self::SMALL_MAX_MARGIN, $step);
        }

        if (($sell - $cost) < self::SMALL_MIN_MARGIN) {
            $sell = self::ceilStep($cost + self::SMALL_MIN_MARGIN, $step);
        }

        return $sell;
    }

    public static function calculateEwalletGt25k(int $cost): int
    {
        $target = match (true) {
            $cost <= 50000   => 2000,
            $cost <= 100000  => 2500,
            $cost <= 200000  => 3000,
            $cost <= 300000  => 4000,
            $cost <= 500000  => 5000,
            $cost <= 1000000 => 7500,
            default          => 10000,
        };

        $step = self::roundingStepForCost($cost);
        $sell = self::ceilStep($cost + $target, $step);

        if (($sell - $cost) > self::EWALLET_MAX_MARGIN) {
            $sell = self::floorStep($cost + self::EWALLET_MAX_MARGIN, $step);
        }

        if (($sell - $cost) < self::EWALLET_MIN_MARGIN) {
            $sell = self::ceilStep($cost + self::EWALLET_MIN_MARGIN, $step);
        }

        return $sell;
    }

    public static function calculatePlnGt25k(int $cost): int
    {
        $target = match (true) {
            $cost <= 50000  => 1000,
            $cost <= 100000 => 1500,
            $cost <= 200000 => 2000,
            $cost <= 500000 => 2500,
            default         => 3000,
        };

        $step = self::roundingStepForCost($cost);

        return self::ceilStep($cost + $target, $step);
    }

    public static function calculateGlobalGt25k(int $cost): int
    {
        [$bps, $minM, $maxM] = match (true) {
            $cost <= 50000   => [300,   800,  1500],
            $cost <= 100000  => [250,  1500,  2500],
            $cost <= 200000  => [200,  2500,  4000],
            $cost <= 500000  => [150,  4000,  7500],
            $cost <= 1000000 => [120,  7500, 12000],
            default          => [100, 12000, 20000],
        };

        $step = self::roundingStepForCost($cost);
        $rawMargin = intdiv($cost * $bps + 9999, 10000);
        $clamped = max($minM, min($maxM, $rawMargin));

        $sell = self::ceilStep($cost + $clamped, $step);

        if (($sell - $cost) > $maxM) {
            $sell = self::floorStep($cost + $maxM, $step);
        }

        if (($sell - $cost) < $minM) {
            $sell = self::ceilStep($cost + $minM, $step);
        }

        return $sell;
    }

    private static function ceilStep(int $value, int $step): int
    {
        return intdiv($value + $step - 1, $step) * $step;
    }

    private static function floorStep(int $value, int $step): int
    {
        return intdiv($value, $step) * $step;
    }
}
