<?php

namespace App\Support;

/**
 * Single source of truth untuk skema Progressive Pricing ALIGO (integer arithmetic,
 * kelipatan Rp100, tanpa floating-point error):
 *
 * 1. Modal <= Rp25.000 (SEMUA kategori, termasuk pengecualian E-Wallet & PLN):
 *    - 0–2.000: Rp50 | 2.001–5.000: Rp100 | 5.001–10.000: Rp200
 *    - 10.001–15.000: Rp350 | 15.001–20.000: Rp500 | 20.001–25.000: Rp800
 *    - Min Rp50, max Rp800.
 *
 * 2. Khusus E-Wallet (slug: dana, ovo, go-pay, shopeepay/shopee-pay, linkaja), modal > Rp25.000:
 *    - 25.001–50.000: Rp2.000 | 50.001–100.000: Rp2.500 | 100.001–200.000: Rp3.000
 *    - 200.001–300.000: Rp4.000 | 300.001–500.000: Rp5.000 | 500.001–1.000.000: Rp7.500
 *    - > 1.000.000: Rp10.000 (min Rp2.000, max Rp10.000).
 *
 * 3. Khusus Token PLN (slug: pln), modal > Rp25.000:
 *    - 25.001–50.000: Rp1.000 | 50.001–100.000: Rp1.500 | 100.001–200.000: Rp2.000
 *    - 200.001–500.000: Rp2.500 | > 500.000: Rp3.000.
 *
 * 4. Global (Game, Pulsa, Paket Data, TV, dll.), modal > Rp25.000:
 *    - 25.001–50.000: 3% (800–1.500) | 50.001–100.000: 2.5% (1.500–2.500)
 *    - 100.001–200.000: 2% (2.500–4.000) | 200.001–500.000: 1.5% (4.000–7.500)
 *    - 500.001–1.000.000: 1.2% (7.500–12.000) | > 1.000.000: 1% (12.000–20.000).
 */
class ProgressivePricing
{
    public const GROUP_GLOBAL  = 'global';
    public const GROUP_EWALLET = 'ewallet';
    public const GROUP_PLN     = 'pln';

    public const SMALL_MAX_COST   = 25000;
    public const SMALL_MIN_MARGIN = 50;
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
    ];

    public static function resolveGroup(?string $categorySlug): string
    {
        $slug = strtolower(trim((string) $categorySlug));

        if ($slug === 'pln') {
            return self::GROUP_PLN;
        }

        if ($slug !== '' && in_array($slug, self::EWALLET_SLUGS, true)) {
            return self::GROUP_EWALLET;
        }

        return self::GROUP_GLOBAL;
    }

    public static function calculateSellPrice(int $cost, ?string $categorySlug = null): int
    {
        if ($cost <= 0) {
            return 0;
        }

        // Modal <= Rp25.000: skema progresif existing untuk semua kelompok
        // (termasuk pengecualian E-Wallet <= Rp25.000 dan PLN <= Rp25.000).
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
            $cost <= 2000  => 50,
            $cost <= 5000  => 100,
            $cost <= 10000 => 200,
            $cost <= 15000 => 350,
            $cost <= 20000 => 500,
            default        => 800,
        };

        $sell = self::ceilHundred($cost + $target);

        if (($sell - $cost) > self::SMALL_MAX_MARGIN) {
            $sell = self::floorHundred($cost + self::SMALL_MAX_MARGIN);
        }

        if (($sell - $cost) < self::SMALL_MIN_MARGIN) {
            $sell = $cost + self::SMALL_MIN_MARGIN;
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

        $sell = self::ceilHundred($cost + $target);

        if (($sell - $cost) > self::EWALLET_MAX_MARGIN) {
            $sell = self::floorHundred($cost + self::EWALLET_MAX_MARGIN);
        }

        if (($sell - $cost) < self::EWALLET_MIN_MARGIN) {
            $sell = self::ceilHundred($cost + self::EWALLET_MIN_MARGIN);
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

        return self::ceilHundred($cost + $target);
    }

    public static function calculateGlobalGt25k(int $cost): int
    {
        // Basis points (bps): 300 = 3.0%, 250 = 2.5%, 200 = 2.0%, 150 = 1.5%, 120 = 1.2%, 100 = 1.0%
        [$bps, $minM, $maxM] = match (true) {
            $cost <= 50000   => [300,   800,  1500],
            $cost <= 100000  => [250,  1500,  2500],
            $cost <= 200000  => [200,  2500,  4000],
            $cost <= 500000  => [150,  4000,  7500],
            $cost <= 1000000 => [120,  7500, 12000],
            default          => [100, 12000, 20000],
        };

        // Integer arithmetic: ceil(cost * bps / 10000) tanpa floating-point error.
        $rawMargin = intdiv($cost * $bps + 9999, 10000);
        $clamped = max($minM, min($maxM, $rawMargin));

        $sell = self::ceilHundred($cost + $clamped);

        if (($sell - $cost) > $maxM) {
            $sell = self::floorHundred($cost + $maxM);
        }

        if (($sell - $cost) < $minM) {
            $sell = self::ceilHundred($cost + $minM);
        }

        return $sell;
    }

    private static function ceilHundred(int $value): int
    {
        return intdiv($value + 99, 100) * 100;
    }

    private static function floorHundred(int $value): int
    {
        return intdiv($value, 100) * 100;
    }
}
