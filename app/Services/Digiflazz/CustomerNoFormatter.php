<?php

namespace App\Services\Digiflazz;

use App\Models\VipService;
use App\Models\VipTransaction;
use App\Support\ProductInputResolver;

/**
 * Normalisasi `customer_no` dan pemetaan `input_type` untuk seluruh produk Digiflazz.
 *
 * Memastikan format target yang dikirim ke POST /v1/transaction sesuai aturan
 * masing-masing jenis produk (Pulsa/Data/E-Money -> 08..., PLN -> digit meter,
 * Mobile Legends -> UserID+ZoneID tanpa spasi/kurung, Valorant/LoL -> Riot ID,
 * Voucher -> nomor HP pelanggan), serta menyamakan validasi UI dan backend.
 */
class CustomerNoFormatter
{
    /**
     * Tentukan preset `input_type` yang tepat untuk kategori Digiflazz.
     *
     * @param  array<int, string>  $providerCategories
     */
    public static function inputTypeFor(string $kind, string $categoryName, array $providerCategories = []): string
    {
        $overrides = (array) config('digiflazz.category_input_types.brands', []);
        $needle = mb_strtolower(trim($categoryName));

        foreach ($overrides as $brand => $preset) {
            if (mb_strtolower(trim((string) $brand)) === $needle) {
                return (string) $preset;
            }
        }

        $byProviderCat = (array) config('digiflazz.category_input_types.provider_categories', []);
        $lowerMap = [];
        foreach ($byProviderCat as $cat => $preset) {
            $lowerMap[mb_strtolower(trim((string) $cat))] = (string) $preset;
        }

        foreach ($providerCategories as $pc) {
            $key = mb_strtolower(trim((string) $pc));
            if ($key !== '' && isset($lowerMap[$key])) {
                return $lowerMap[$key];
            }
        }

        return $kind === VipService::KIND_GAME ? 'game_id' : 'generic';
    }

    /**
     * Format `customer_no` untuk payload transaksi Digiflazz berdasarkan jenis input produk.
     */
    public static function format(VipTransaction $transaction): string
    {
        $inputType = self::resolveInputType($transaction);
        $target = trim((string) $transaction->target);
        $zone = trim((string) ($transaction->zone ?? ''));

        return match ($inputType) {
            'phone', 'voucher_no_target' => self::normalizeIndonesianPhone($target !== '' ? $target : (string) $transaction->customer_phone),
            'telegram_username'          => '@' . ltrim(preg_replace('/\s+/', '', $target) ?? $target, '@'),
            'pln'                        => self::digitsOnly($target),
            'customer_id'                => preg_replace('/[\s\-]+/', '', $target) ?? $target,
            'game_id_zone'               => self::stripIdNoise($target) . self::stripIdNoise($zone),
            'game_id_server', 'game_id_server_text' => $zone !== ''
                ? (trim(str_replace('|', '', $target)) . '|' . trim(str_replace('|', '', $zone)))
                : trim(str_replace('|', '', $target)),
            'game_id'                    => $zone !== '' ? ($target . $zone) : $target,
            'game_username'              => preg_replace('/\s+/', '', $target) ?? $target,
            default                      => $target . $zone,
        };
    }

    private static function resolveInputType(VipTransaction $transaction): string
    {
        $service = $transaction->service;

        if ($service === null) {
            return $transaction->kind === VipService::KIND_GAME ? 'game_id' : 'generic';
        }

        // Prioritaskan kategori konteks checkout (catalog_category_id pada meta) bila ada,
        // agar shared Global SKU lintas negara selalu mengikuti input_type kategori tujuan.
        $checkoutCatId = data_get($transaction->meta, 'catalog_category_id');
        $contextCategory = $checkoutCatId !== null
            ? \App\Models\ServiceCategory::find((int) $checkoutCatId)
            : null;
        $category = $contextCategory ?? $service->serviceCategory;

        $explicit = $service->input_type ?: ($category?->input_type ?: null);
        if ($explicit !== null && $explicit !== '') {
            return $explicit;
        }

        if ($category !== null) {
            $resolved = ProductInputResolver::presetKey($category, collect([$service]), $service->nicknameLookup());
            if ($resolved !== 'generic') {
                return $resolved;
            }

            return self::inputTypeFor($category->kind, (string) $category->name, array_filter([(string) $service->provider_category]));
        }

        return self::inputTypeFor($service->kind, (string) $service->category, array_filter([(string) $service->provider_category]));
    }

    /**
     * Normalisasi nomor HP Indonesia ke format lokal `08...` yang diterima Digiflazz.
     * Contoh: "+62 812-3456-7890" -> "081234567890", "6281234567890" -> "081234567890".
     */
    public static function normalizeIndonesianPhone(string $raw): string
    {
        $digits = self::digitsOnly($raw);

        if ($digits === '') {
            return trim($raw);
        }

        if (str_starts_with($digits, '62') && strlen($digits) >= 10) {
            return '0' . substr($digits, 2);
        }

        return $digits;
    }

    private static function digitsOnly(string $raw): string
    {
        return preg_replace('/\D+/', '', $raw) ?? '';
    }

    private static function stripIdNoise(string $raw): string
    {
        return preg_replace('/[\s()]+/', '', $raw) ?? trim($raw);
    }
}
