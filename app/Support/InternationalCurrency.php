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

        return $entry + ['country_code' => $code];
    }

    public static function isRateStale(?Carbon $now = null): bool
    {
        $effectiveAt = trim((string) config('international_payment.rate_effective_at', ''));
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

        $effectiveAt = (string) config('international_payment.rate_effective_at', '');
        $ttlHours = max(1, (int) config('international_payment.rate_ttl_hours', 24));
        $expiresAt = $effectiveAt !== ''
            ? Carbon::parse($effectiveAt)->addHours($ttlHours)->toIso8601String()
            : null;
        $isStale = self::isRateStale();

        if ($isStale && ! Cache::has('aligo.fx.stale_warned')) {
            Cache::put('aligo.fx.stale_warned', true, now()->addHour());
            Log::warning('Kurs acuan BI internasional melewati TTL dan perlu diperbarui.', [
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
            'rateSource'       => (string) config('international_payment.rate_source'),
            'rateEffectiveAt'  => $effectiveAt,
            'rateExpiresAt'    => $expiresAt,
            'rateIsStale'      => $isStale,
            'markupPercent'    => (float) config('international_payment.conversion_markup_percent', 0.0),
            'disclaimer'       => (string) config('international_payment.idr_billing_disclaimer'),
        ];
    }

    /**
     * Konversi nominal IDR ke estimasi mata uang negara (pembulatan standar ke atas
     * sesuai jumlah desimal mata uang agar pelanggan tidak menerima estimasi di bawah aktual).
     */
    public static function convertFromIdr(int $idrAmount, string $countryCode): float
    {
        $meta = self::forCountry($countryCode);
        if ($meta === null || $idrAmount <= 0) {
            return 0.0;
        }

        $rate = (float) $meta['rate_idr_per_unit'];
        $decimals = (int) $meta['decimals'];
        $factor = 10 ** $decimals;

        return ceil(($idrAmount / $rate) * $factor - 1e-9) / $factor;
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
        if ($meta === null) {
            return null;
        }

        $code = $meta['country_code'];
        $effectiveAt = (string) config('international_payment.rate_effective_at', '');
        $ttlHours = max(1, (int) config('international_payment.rate_ttl_hours', 24));
        $expiresAt = $effectiveAt !== ''
            ? Carbon::parse($effectiveAt)->addHours($ttlHours)->toIso8601String()
            : null;

        $displayProduct = self::convertFromIdr($idrProductAmount, $code);
        $displayFee = self::convertFromIdr($idrFeeAmount, $code);
        $displayTotal = self::convertFromIdr($idrTotalAmount, $code);

        return [
            'country_code'           => $code,
            'country_name'           => (string) $meta['country_name'],
            'currency_code'          => (string) $meta['code'],
            'currency_symbol'        => (string) $meta['symbol'],
            'decimals'               => (int) $meta['decimals'],
            'rate_idr_per_unit'      => (float) $meta['rate_idr_per_unit'],
            'rate_source'            => (string) config('international_payment.rate_source'),
            'rate_effective_at'      => $effectiveAt,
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
            'locked_at'              => Carbon::now()->toIso8601String(),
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
