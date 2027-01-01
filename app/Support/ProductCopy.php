<?php

namespace App\Support;

use App\Models\ServiceCategory;

/**
 * Resolver konten SEO & FAQ produk dari config/product_copy.php serta
 * pemetaan fallback 301 redirect yang ketat untuk slug produk lama yang
 * benar-benar setara (tanpa menghidupkan produk yang sudah tidak dijual).
 */
final class ProductCopy
{
    /** @var array<string, string> */
    private const ALIASES = [
        'mobile-legends-b'    => 'mobile-legends',
        'free-fire-max'       => 'free-fire',
        'game-free-fire-max'  => 'free-fire',
    ];

    /**
     * Peta slug lama -> kandidat slug kanonis yang benar-benar setara.
     * Produk yang sudah tidak dijual (mis. netflix, capcut, canva, tiktok)
     * SENGAJA tidak dimasukkan agar tetap mengembalikan 404.
     *
     * @var array<string, list<string>>
     */
    private const EQUIVALENT_REDIRECTS = [
        'mobile-legends-b'                   => ['mobile-legends'],
        'mobile-legends-japan'               => ['mobile-legends-global'],
        'pubg-mobile-malaysia'               => ['pubg-mobile-global'],
        'pubg-mobile-singapore'              => ['pubg-mobile-global'],
        'pubg-mobile-thailand'               => ['pubg-mobile-global'],
        'game-free-fire'                     => ['free-fire'],
        'game-free-fire-max-global'          => ['free-fire-max', 'free-fire'],
        'game-pubg-mobile-global'            => ['pubg-mobile-global', 'pubg-mobile'],
        'game-super-sus'                     => ['super-sus'],
        'game-voucher-garena-shell'          => ['garena'],
        'game-valorant'                      => ['valorant'],
        'game-genshin-impact'                => ['genshin-impact'],
        'game-ea-sports-fc-mobile'           => ['fc-mobile'],
        'game-call-of-duty-mobile-indonesia' => ['call-of-duty-mobile-2', 'call-of-duty-mobile'],
        'game-steam-wallet-code'             => ['steam-wallet-idr'],
        'game-zenless-zone-zero-zzz'         => ['zenless-zone-zero'],
        'prepaid-dana'                       => ['dana'],
        'prepaid-ovo'                        => ['ovo'],
        'prepaid-go-pay'                     => ['go-pay'],
        'prepaid-shopee-pay'                 => ['shopee-pay'],
        'prepaid-telkomsel'                  => ['telkomsel', 'telkomsel-2'],
        'telkomsel'                          => ['telkomsel-2'],
        'telkomsel-2'                        => ['telkomsel'],
        'prepaid-xl'                         => ['xl'],
        'prepaid-tri'                        => ['tri'],
        'prepaid-axis'                       => ['axis', 'axis-2'],
        'prepaid-byu'                        => ['byu', 'byu-2'],
        'prepaid-smart'                      => ['smartfren', 'smartfren-2'],
        'prepaid-alfamart-voucher'           => ['alfamart-voucher'],
        'pubg-mobile'                        => ['pubg-mobile-2'],
        'honkai-star-rail'                   => ['honkai-star-rail-2'],
        'honor-of-kings'                     => ['honor-of-kings-2'],
    ];

    /**
     * @return array<string, mixed>|null
     */
    public static function forSlug(string $slug): ?array
    {
        $entries = config('product_copy', []);
        if (! is_array($entries) || $entries === []) {
            return null;
        }

        $normalized = strtolower(trim($slug));
        if ($normalized === '') {
            return null;
        }

        if (isset($entries[$normalized])) {
            return $entries[$normalized];
        }

        if (isset(self::ALIASES[$normalized]) && isset($entries[self::ALIASES[$normalized]])) {
            return $entries[self::ALIASES[$normalized]];
        }

        // Hapus prefix provider lama (game-, prepaid-) dan/atau suffix duplikasi (-2, -3, -b).
        $stripped = preg_replace('/^(?:game|prepaid)-/', '', $normalized) ?? $normalized;
        $base = preg_replace('/-(?:\d+|b)$/', '', $stripped) ?? $stripped;

        foreach ([$stripped, $base, self::ALIASES[$stripped] ?? null, self::ALIASES[$base] ?? null] as $candidate) {
            if (is_string($candidate) && $candidate !== '' && isset($entries[$candidate])) {
                return $entries[$candidate];
            }
        }

        return null;
    }

    /**
     * Cari slug aktif setara untuk fallback 301 redirect saat slug yang diminta
     * tidak ditemukan di tabel service_categories. Mengembalikan null bila
     * tidak ada pengganti yang benar-benar setara dan aktif di storefront.
     */
    public static function resolveRedirectTargetSlug(string $requestedSlug): ?string
    {
        $normalized = strtolower(trim($requestedSlug));
        $candidates = self::EQUIVALENT_REDIRECTS[$normalized] ?? null;

        if (! is_array($candidates) || $candidates === []) {
            return null;
        }

        $activeSlugs = ServiceCategory::query()
            ->storefront()
            ->whereIn('slug', $candidates)
            ->pluck('slug')
            ->all();

        foreach ($candidates as $candidate) {
            if ($candidate !== $normalized && in_array($candidate, $activeSlugs, true)) {
                return $candidate;
            }
        }

        return null;
    }
}
