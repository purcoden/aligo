<?php

namespace App\Support;

use App\Models\ServiceCategory;
use Illuminate\Support\Str;

/**
 * Resolver gambar katalog berbasis kategori dan brand.
 * Memastikan kategori tanpa image_path serta produk baru selalu mendapat kartu
 * berstandar visual ALIGO (750x1000, rasio 3:4) sesuai jenis produknya.
 */
final class CatalogImageResolver
{
    public static function resolveRelativePath(ServiceCategory $category): ?string
    {
        $config = config('catalog_images', []);
        $byBrand = (array) ($config['by_slug_or_brand'] ?? []);

        $candidates = array_filter([
            strtolower(trim((string) $category->slug)),
            strtolower(trim((string) $category->name)),
            strtolower(trim((string) ($category->provider_brand ?? ''))),
            Str::slug((string) $category->name),
        ]);

        foreach ($candidates as $key) {
            if (isset($byBrand[$key]) && is_file(public_path($byBrand[$key]))) {
                return $byBrand[$key];
            }
            // Strip numeric duplicate suffix like "-2"
            $stripped = preg_replace('/-\d+$/', '', $key);
            if ($stripped && isset($byBrand[$stripped]) && is_file(public_path($byBrand[$stripped]))) {
                return $byBrand[$stripped];
            }
        }

        $templateKey = static::detectTemplateKey($category);
        $templates = (array) ($config['templates'] ?? []);
        $path = $templates[$templateKey] ?? $templates['lainnya'] ?? null;

        return ($path && is_file(public_path($path))) ? $path : null;
    }

    public static function resolveUrl(ServiceCategory $category): ?string
    {
        $relative = static::resolveRelativePath($category);

        return $relative ? Media::publicUrl($relative) : null;
    }

    public static function detectTemplateKey(ServiceCategory $category): string
    {
        $haystack = strtolower(trim(implode(' ', array_filter([
            $category->name,
            $category->slug,
            $category->provider_brand,
            $category->catalogFilter?->key,
            $category->catalogFilter?->label,
        ]))));

        $keywords = (array) config('catalog_images.keywords', []);
        foreach (['ewallet', 'voucher', 'utilitas', 'pulsa'] as $group) {
            foreach ((array) ($keywords[$group] ?? []) as $kw) {
                if ($kw !== '' && Str::contains($haystack, $kw)) {
                    return $group;
                }
            }
        }

        if ($category->kind === 'game') {
            return 'game';
        }

        $filterKey = strtolower((string) ($category->catalogFilter?->key ?? ''));
        if (in_array($filterKey, ['pulsa', 'data-internet'], true)) {
            return 'pulsa';
        }
        if ($filterKey === 'voucher') {
            return 'voucher';
        }
        if ($filterKey === 'game') {
            return 'game';
        }

        return 'lainnya';
    }
}
