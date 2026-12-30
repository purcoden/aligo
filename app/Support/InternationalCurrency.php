<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Helper tampilan mata uang internasional, penguncian snapshot kurs saat order
 * dibuat, dan feature gating identitas jaringan QRIS Cross-Border.
 *
 * - Untuk Indonesia (null / 'ID'): selalu mengembalikan null (0 perubahan).
 * - Harga jual & tagihan ke Duitku SELALU dalam Rupiah (IDR) dari server.
 * - Snapshot kurs dikunci di VipTransaction.meta['currency_snapshot'] saat
 *   order dibuat dan tidak pernah dihitung ulang saat callback diterima.
 */
class InternationalCurrency
{
    private static ?array $memoizedLivePayload = null;
    private static bool $memoizedLiveLoaded = false;

    /**
     * Reset cache in-memory & Laravel Cache untuk live FX rates (dipakai oleh
     * command `fx:refresh-rates` dan unit test).
     */
    public static function forgetLiveRatesCache(): void
    {
        self::$memoizedLivePayload = null;
        self::$memoizedLiveLoaded = false;
        $cacheKey = (string) config('international_payment.fx_refresh.cache_key', 'aligo.fx.live_rates');
        Cache::forget($cacheKey);
        Cache::forget('aligo.fx.stale_warned');
    }

    /**
     * Muat payload kurs harian hasil `fx:refresh-rates` bila tersedia & valid.
     *
     * @return array<string, mixed>|null
     */
    public static function liveRatesPayload(): ?array
    {
        if (self::$memoizedLiveLoaded && ! app()->runningUnitTests()) {
            return self::$memoizedLivePayload;
        }

        $path = (string) config('international_payment.fx_refresh.storage_path', storage_path('app/fx_rates_live.json'));
        if ($path === '' || ! is_file($path)) {
            self::$memoizedLivePayload = null;
            self::$memoizedLiveLoaded = true;

            return null;
        }

        $cacheKey = (string) config('international_payment.fx_refresh.cache_key', 'aligo.fx.live_rates');
        $ttl = max(60, (int) config('international_payment.fx_refresh.cache_ttl_seconds', 3600));

        $loader = static function () use ($path): ?array {
            $raw = @file_get_contents($path);
            if (! is_string($raw) || $raw === '') {
                return null;
            }
            $decoded = json_decode($raw, true);
            if (! is_array($decoded) || ! is_array($decoded['rates'] ?? null)) {
                return null;
            }

            return $decoded;
        };

        $payload = app()->runningUnitTests()
            ? $loader()
            : Cache::remember($cacheKey, $ttl, $loader);

        self::$memoizedLivePayload = is_array($payload) ? $payload : null;
        self::$memoizedLiveLoaded = true;

        return self::$memoizedLivePayload;
    }

    public static function activeRateSource(): string
    {
        $live = self::liveRatesPayload();
        $source = is_array($live) ? trim((string) ($live['rate_source'] ?? '')) : '';

        return $source !== '' ? $source : (string) config('international_payment.rate_source');
    }

    public static function activeRateEffectiveAt(): string
    {
        $live = self::liveRatesPayload();
        $effective = is_array($live) ? trim((string) ($live['rate_effective_at'] ?? '')) : '';

        return $effective !== '' ? $effective : (string) config('international_payment.rate_effective_at', '');
    }

    /**
     * Metadata mata uang untuk kode negara (MY/TH/SG/JP/KR), atau null untuk ID/tidak dikenal.
     *
     * @return array<string, mixed>|null
     */
    public static function forCountry(?string $countryCode): ?array
    {
        $code = strtoupper(trim((string) ($countryCode ?? '')));
        if ($code === '' || $code === 'ID') {
            return null;
        }

        $entry = config("international_payment.currencies.{$code}");
        if (! is_array($entry) || (float) ($entry['rate_idr_per_unit'] ?? 0) <= 0) {
            return null;
        }

        $live = self::liveRatesPayload();
        if (is_array($live) && isset($live['rates'][$code]) && is_numeric($live['rates'][$code])) {
            $liveRate = (float) $live['rates'][$code];
            $bounds = config("international_payment.fx_refresh.sanity_bounds.{$code}");
            $min = is_array($bounds) ? (float) ($bounds['min'] ?? 0) : 0.0;
            $max = is_array($bounds) ? (float) ($bounds['max'] ?? PHP_FLOAT_MAX) : PHP_FLOAT_MAX;

            if ($liveRate > 0 && $liveRate >= $min && $liveRate <= $max) {
                $entry['rate_idr_per_unit'] = $liveRate;
            }
        }

        return $entry + ['country_code' => $code];
    }

    public static function isRateStale(?Carbon $now = null): bool
    {
        $effectiveAt = trim(self::activeRateEffectiveAt());
        if ($effectiveAt === '') {
            return true;
        }

        $ttlHours = max(1, (int) config('international_payment.rate_ttl_hours', 24));
        $expiresAt = Carbon::parse($effectiveAt)->addHours($ttlHours);

        return ($now ?? Carbon::now())->greaterThan($expiresAt);
    }

    /**
     * Payload mata uang siap kirim ke storefront (`#product-data`).
     *
     * @return array<string, mixed>|null
     */
    public static function forStorefront(?string $countryCode): ?array
    {
        $meta = self::forCountry($countryCode);
        if ($meta === null) {
            return null;
        }

        $effectiveAt = self::activeRateEffectiveAt();
        $ttlHours = max(1, (int) config('international_payment.rate_ttl_hours', 24));
        $expiresAt = $effectiveAt !== ''
            ? Carbon::parse($effectiveAt)->addHours($ttlHours)->toIso8601String()
            : null;
        $isStale = self::isRateStale();

        if ($isStale && ! Cache::has('aligo.fx.stale_warned')) {
            Cache::put('aligo.fx.stale_warned', true, now()->addHour());
            Log::warning('Kurs acuan internasional melewati TTL dan perlu diperbarui.', [
                'rate_source'       => self::activeRateSource(),
                'rate_effective_at' => $effectiveAt,
                'rate_expires_at'   => $expiresAt,
                'rate_ttl_hours'    => $ttlHours,
            ]);
        }

        return [
            'countryCode'      => $meta['country_code'],
            'countryName'      => (string) $meta['country_name'],
            'code'             => (string) $meta['code'],
            'symbol'           => (string) $meta['symbol'],
            'decimals'         => (int) $meta['decimals'],
            'locale'           => (string) $meta['locale'],
            'rateIdrPerUnit'   => (float) $meta['rate_idr_per_unit'],
            'rateSource'       => self::activeRateSource(),
            'rateEffectiveAt'  => $effectiveAt,
            'rateExpiresAt'    => $expiresAt,
            'rateIsStale'      => $isStale,
            'markupPercent'    => (float) config('international_payment.conversion_markup_percent', 0.0),
            'disclaimer'       => (string) config('international_payment.idr_billing_disclaimer'),
        ];
    }

    /**
     * Format timestamp ISO kurs ke format ringkas Bahasa Indonesia WIB:
     * contoh `2026-12-31T01:04:43+07:00` -> `31 Des 2026, 01.04 WIB`.
     */
    public static function formatEffectiveAtId(?string $isoTimestamp): ?string
    {
        $raw = trim((string) ($isoTimestamp ?? ''));
        if ($raw === '') {
            return null;
        }

        try {
            $dt = Carbon::parse($raw)->timezone('Asia/Jakarta');
        } catch (\Throwable) {
            return $raw;
        }

        $months = [
            1  => 'Jan', 2  => 'Feb', 3  => 'Mar', 4  => 'Apr',
            5  => 'Mei', 6  => 'Jun', 7  => 'Jul', 8  => 'Agu',
            9  => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];

        $month = $months[(int) $dt->format('n')] ?? $dt->format('M');

        return sprintf('%s %s %s, %s WIB', $dt->format('j'), $month, $dt->format('Y'), $dt->format('H.i'));
    }

    /**
     * Format nominal estimasi lokal dengan pemisah angka Indonesia (ribuan `.`, desimal `,`):
     * contoh `฿844,61`, `RM3,83`, `S$1,87`, `¥233`, `₩1.910`.
     */
    public static function formatEstimateAmount(float $amount, string $countryCode): string
    {
        $meta = self::forCountry($countryCode);
        if ($meta === null) {
            return 'Rp ' . number_format((int) round($amount), 0, ',', '.');
        }

        $decimals = (int) $meta['decimals'];
        $formatted = number_format($amount, $decimals, ',', '.');

        return (string) $meta['symbol'] . $formatted;
    }

    /**
     * Payload estimasi kurs informasional KHUSUS checkout produk internasional.
     * Mengembalikan null untuk produk Indonesia, negara tidak valid, atau saat
     * kurs stale/tidak tersedia (checkout IDR tetap berjalan normal tanpa estimasi).
     *
     * @return array<string, mixed>|null
     */
    public static function forCheckoutEstimate(?string $countryCode, ?Carbon $now = null): ?array
    {
        $meta = self::forCountry($countryCode);
        if ($meta === null) {
            return null;
        }

        if (self::isRateStale($now)) {
            if (! Cache::has('aligo.fx.stale_warned')) {
                Cache::put('aligo.fx.stale_warned', true, now()->addHour());
                Log::warning('Estimasi kurs checkout disembunyikan karena kurs acuan melewati TTL.', [
                    'country_code'      => $meta['country_code'],
                    'rate_source'       => self::activeRateSource(),
                    'rate_effective_at' => self::activeRateEffectiveAt(),
                ]);
            }

            return null;
        }

        $effectiveAt = self::activeRateEffectiveAt();
        $ttlHours = max(1, (int) config('international_payment.rate_ttl_hours', 24));
        $expiresAt = $effectiveAt !== ''
            ? Carbon::parse($effectiveAt)->addHours($ttlHours)->toIso8601String()
            : null;

        return [
            'countryCode'        => $meta['country_code'],
            'countryName'        => (string) $meta['country_name'],
            'code'               => (string) $meta['code'],
            'symbol'             => (string) $meta['symbol'],
            'decimals'           => (int) $meta['decimals'],
            'locale'             => (string) $meta['locale'],
            'rateIdrPerUnit'     => (float) $meta['rate_idr_per_unit'],
            'rateSource'         => self::activeRateSource(),
            'rateEffectiveAt'    => $effectiveAt,
            'rateEffectiveLabel' => self::formatEffectiveAtId($effectiveAt),
            'rateExpiresAt'      => $expiresAt,
            'rateIsStale'        => false,
            'disclaimer'         => 'Estimasi berdasarkan kurs referensi terakhir. Nilai aktual dapat berbeda.',
        ];
    }

    /**
     * Konversi nominal IDR ke estimasi mata uang lokal menggunakan decimal-safe
     * arithmetic (`total IDR ÷ kurs IDR per 1 unit mata uang lokal`) dengan
     * pembulatan konsisten sesuai pecahan mata uang (`decimals`).
     */
    public static function convertFromIdr(int $idrAmount, string $countryCode): float
    {
        $meta = self::forCountry($countryCode);
        if ($meta === null || $idrAmount <= 0) {
            return 0.0;
        }

        $rate = (float) $meta['rate_idr_per_unit'];
        if ($rate <= 0.0) {
            return 0.0;
        }

        $decimals = (int) $meta['decimals'];

        if (function_exists('bcdiv')) {
            $rateStr = number_format($rate, 6, '.', '');
            // Hitung dengan 6 digit presisi tambahan lalu bulatkan HALF_UP ke $decimals
            $quotient = bcdiv((string) $idrAmount, $rateStr, $decimals + 6);

            return round((float) $quotient, $decimals, PHP_ROUND_HALF_UP);
        }

        $factor = 10 ** $decimals;

        return round(($idrAmount / $rate) * $factor, 0, PHP_ROUND_HALF_UP) / $factor;
    }

    /** Format tampilan mata uang asing (contoh: "RM 1.14", "฿ 37.73", "S$ 1.06", "¥ 192", "₩ 1,453"). */
    public static function formatForeign(float $amount, string $countryCode): string
    {
        $meta = self::forCountry($countryCode);
        if ($meta === null) {
            return 'Rp ' . number_format((int) round($amount), 0, ',', '.');
        }

        $decimals = (int) $meta['decimals'];
        $formatted = number_format($amount, $decimals, '.', ',');

        return $meta['symbol'] . ' ' . $formatted;
    }

    /**
     * Bangun snapshot kurs & nominal terkunci untuk disimpan di VipTransaction.meta
     * tepat saat tagihan diterbitkan. Tidak pernah dihitung ulang saat callback tiba.
     *
     * @return array<string, mixed>|null
     */
    public static function buildOrderSnapshot(
        ?string $countryCode,
        int $idrProductAmount,
        int $idrFeeAmount,
        int $idrTotalAmount
    ): ?array {
        $meta = self::forCountry($countryCode);
        if ($meta === null || self::isRateStale()) {
            return null;
        }

        $code = $meta['country_code'];
        $effectiveAt = self::activeRateEffectiveAt();
        $ttlHours = max(1, (int) config('international_payment.rate_ttl_hours', 24));
        $expiresAt = $effectiveAt !== ''
            ? Carbon::parse($effectiveAt)->addHours($ttlHours)->toIso8601String()
            : null;

        $displayProduct = self::convertFromIdr($idrProductAmount, $code);
        $displayTotal = self::convertFromIdr($idrTotalAmount, $code);
        $displayFee = $idrFeeAmount > 0
            ? round(max(0.0, $displayTotal - $displayProduct), (int) $meta['decimals'])
            : 0.0;

        return [
            'country_code'           => $code,
            'country_name'           => (string) $meta['country_name'],
            'currency_code'          => (string) $meta['code'],
            'currency_symbol'        => (string) $meta['symbol'],
            'decimals'               => (int) $meta['decimals'],
            'rate_idr_per_unit'      => (float) $meta['rate_idr_per_unit'],
            'rate_source'            => self::activeRateSource(),
            'rate_effective_at'      => $effectiveAt,
            'rate_effective_label'   => self::formatEffectiveAtId($effectiveAt),
            'rate_expires_at'        => $expiresAt,
            'rate_is_stale'          => self::isRateStale(),
            'markup_percent'         => (float) config('international_payment.conversion_markup_percent', 0.0),
            'idr_product_amount'     => $idrProductAmount,
            'idr_fee_amount'         => $idrFeeAmount,
            'idr_total_amount'       => $idrTotalAmount,
            'display_product_amount' => $displayProduct,
            'display_fee_amount'     => $displayFee,
            'display_total_amount'   => $displayTotal,
            'display_total_label'    => self::formatForeign($displayTotal, $code),
            'estimate_total_label'   => self::formatEstimateAmount($displayTotal, $code),
            'locked_at'              => Carbon::now()->toIso8601String(),
        ];
    }

    /**
     * Hitung rincian Order Summary / Payment Breakdown yang 100% konsisten secara
     * aritmetika pada mata uang asing (MYR/THB/SGD/JPY/KRW) maupun IDR:
     *   - ref - discount === subtotal
     *   - subtotal + fee - voucher + unique === total
     *
     * @param  array<string, mixed>|null  $snapshot
     * @return array{
     *   ref: float, discount: float, subtotal: float, fee: float, voucher: float, unique: float, total: float,
     *   ref_label: string, discount_label: string, subtotal_label: string, fee_label: string, voucher_label: string, unique_label: string, total_label: string
     * }
     */
    public static function buildBreakdown(
        int $idrRefTotal,
        int $idrSellTotal,
        int $idrAdminFee,
        int $idrTotal,
        ?array $snapshot = null,
        ?string $countryCode = null,
        int $idrVoucherDiscount = 0,
        int $idrUniqueCode = 0
    ): array {
        $idrRefTotal = max($idrSellTotal, $idrRefTotal);
        $idrDiscount = max(0, $idrRefTotal - $idrSellTotal);

        $rate = 0.0;
        $decimals = 0;
        $symbol = 'Rp';
        $isForeign = false;

        if (is_array($snapshot) && (float) ($snapshot['rate_idr_per_unit'] ?? 0) > 0) {
            $rate = (float) $snapshot['rate_idr_per_unit'];
            $decimals = (int) ($snapshot['decimals'] ?? 2);
            $symbol = (string) ($snapshot['currency_symbol'] ?? '');
            $isForeign = true;
        } elseif ($countryCode !== null) {
            $meta = self::forCountry($countryCode);
            if ($meta !== null) {
                $rate = (float) $meta['rate_idr_per_unit'];
                $decimals = (int) $meta['decimals'];
                $symbol = (string) $meta['symbol'];
                $isForeign = true;
            }
        }

        if (! $isForeign) {
            $fmt = static fn (int $v): string => 'Rp ' . number_format($v, 0, ',', '.');

            return [
                'ref'            => (float) $idrRefTotal,
                'discount'       => (float) $idrDiscount,
                'subtotal'       => (float) $idrSellTotal,
                'fee'            => (float) $idrAdminFee,
                'voucher'        => (float) $idrVoucherDiscount,
                'unique'         => (float) $idrUniqueCode,
                'total'          => (float) $idrTotal,
                'ref_label'      => $fmt($idrRefTotal),
                'discount_label' => $fmt($idrDiscount),
                'subtotal_label' => $fmt($idrSellTotal),
                'fee_label'      => $fmt($idrAdminFee),
                'voucher_label'  => $fmt($idrVoucherDiscount),
                'unique_label'   => $fmt($idrUniqueCode),
                'total_label'    => $fmt($idrTotal),
            ];
        }

        $factor = 10 ** $decimals;
        $conv = static fn (int $v): float => $v > 0 ? ceil(($v / $rate) * $factor - 1e-9) / $factor : 0.0;
        $fmt = static fn (float $v): string => $symbol . ' ' . number_format($v, $decimals, '.', ',');

        $subtotal = $conv($idrSellTotal);
        $ref = $idrDiscount > 0 ? max($subtotal, $conv($idrRefTotal)) : $subtotal;
        $discount = round(max(0.0, $ref - $subtotal), $decimals);
        $voucher = $idrVoucherDiscount > 0 ? min($subtotal, $conv($idrVoucherDiscount)) : 0.0;
        $unique = $idrUniqueCode > 0 ? $conv($idrUniqueCode) : 0.0;
        $total = $conv($idrTotal);
        $fee = $idrAdminFee > 0
            ? round(max(0.0, $total - ($subtotal - $voucher + $unique)), $decimals)
            : 0.0;

        // Bila total hasil konversi berbeda 1 unit terkecil saat tanpa fee, selaraskan total agar persis.
        if ($idrAdminFee === 0) {
            $total = round(max(0.0, $subtotal - $voucher + $unique), $decimals);
        }

        return [
            'ref'            => $ref,
            'discount'       => $discount,
            'subtotal'       => $subtotal,
            'fee'            => $fee,
            'voucher'        => $voucher,
            'unique'         => $unique,
            'total'          => $total,
            'ref_label'      => $fmt($ref),
            'discount_label' => $fmt($discount),
            'subtotal_label' => $fmt($subtotal),
            'fee_label'      => $fmt($fee),
            'voucher_label'  => $fmt($voucher),
            'unique_label'   => $fmt($unique),
            'total_label'    => $fmt($total),
        ];
    }

    /**
     * Resolver feature-gated identitas jaringan QRIS Cross-Border untuk halaman pembayaran.
     *
     * Mengembalikan null kecuali SEMUA syarat terpenuhi:
     * 1. Global flag `international_payment.cross_border_qris.enabled === true`.
     * 2. Negara tujuan terdaftar & `verified === true` (dikonfirmasi resmi Duitku).
     * 3. Aset logo resmi terverifikasi (`asset_verified === true` dan file fisik ada).
     *
     * @return array{country_code: string, network_name: string, provider: string, logos: array<int, string>}|null
     */
    public static function verifiedCrossBorderNetwork(?string $countryCode): ?array
    {
        if (! (bool) config('international_payment.cross_border_qris.enabled', false)) {
            return null;
        }

        $code = strtoupper(trim((string) ($countryCode ?? '')));
        if ($code === '' || $code === 'ID') {
            return null;
        }

        $network = config("international_payment.cross_border_qris.networks.{$code}");
        if (! is_array($network) || ! ($network['verified'] ?? false) || ! ($network['asset_verified'] ?? false)) {
            return null;
        }

        $logos = [];
        foreach (['logo_path', 'secondary_logo_path'] as $key) {
            $rel = trim((string) ($network[$key] ?? ''));
            if ($rel !== '' && is_file(public_path($rel))) {
                $logos[] = asset($rel);
            }
        }

        if ($logos === []) {
            return null;
        }

        return [
            'country_code' => $code,
            'network_name' => (string) $network['network_name'],
            'provider'     => (string) $network['provider'],
            'logos'        => $logos,
        ];
    }
}
