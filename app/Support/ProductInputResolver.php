<?php

namespace App\Support;

use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Support\Collection;

/**
 * Menentukan JENIS isian "Data Tujuan" sebuah produk (preset) dan pilihan Server-nya.
 *
 * Satu sumber kebenaran untuk dua pemakai: halaman produk storefront (StorefrontController) dan asisten
 * ALIGO (CatalogContext::requirements). Urutan keputusan, dari yang paling pasti:
 *   1. override per-layanan (vip_services.input_type) bila SEMUA layanan sepakat pada satu nilai;
 *   2. default kategori (service_categories.input_type);
 *   3. turunan dari data provider (daftar nickname game, meta.type prepaid, kata kunci nama layanan sosmed);
 *   4. `generic` (netral) bila belum bisa dipastikan.
 * Bentuk field (label, hint, Server/Zone) diambil dari DataTujuanField::spec(), yang membaca preset resmi
 * di config('vipayment.account_fields').
 */
class ProductInputResolver
{
    /**
     * @param  Collection<int, VipService>          $services
     * @param  array{code: string, zone: bool}|null $lookup  hasil VipService::nicknameLookup()
     */
    public static function presetKey(ServiceCategory $category, Collection $services, ?array $lookup): string
    {
        return self::resolvedInputType($category, $services)
            ?? self::legacyPresetKey($category, $services, $lookup);
    }

    /**
     * Pilihan Server/Region untuk dropdown: opsi kategori (admin) lebih dulu, lalu daftar dari config.
     *
     * @param  array{code: string, zone: bool, servers?: array<int, mixed>}|null $lookup
     * @return array<int, array{label: string, value: string}>
     */
    public static function configuredServers(?array $lookup): array
    {
        return collect(data_get($lookup, 'servers', []))
            ->map(fn($server) => is_array($server)
                ? ['label' => (string) $server['label'], 'value' => (string) $server['value']]
                : ['label' => (string) $server, 'value' => (string) $server])
            ->values()
            ->all();
    }

    /** @param Collection<int, VipService> $services */
    private static function resolvedInputType(ServiceCategory $category, Collection $services): ?string
    {
        if (
            $services->isNotEmpty()
            && $services->every(fn(VipService $service): bool => $service->input_type !== null && $service->input_type !== '')
            && $services->pluck('input_type')->unique()->count() === 1
        ) {
            return (string) $services->first()->input_type;
        }

        $type = $category->input_type;

        return $type !== null && $type !== '' ? $type : null;
    }

    /**
     * Fallback bila input_type kategori belum diisi. Bukan tebakan nama: hanya memakai data yang MEMANG dari
     * provider (daftar nickname game, meta.type prepaid, nama layanan social). Tidak cocok -> `generic`.
     *
     * @param  Collection<int, VipService>          $services
     * @param  array{code: string, zone: bool}|null $lookup
     */
    private static function legacyPresetKey(ServiceCategory $category, Collection $services, ?array $lookup): string
    {
        return match ($category->kind) {
            VipService::KIND_GAME    => self::gamePresetKey($lookup),
            VipService::KIND_PREPAID => self::prepaidPresetKey($category, $services),
            VipService::KIND_SOCIAL  => self::socialPresetKey($category, $services),
            default                  => DataTujuanField::FALLBACK_KEY,
        };
    }

    /** @param array{code: string, zone: bool}|null $lookup */
    private static function gamePresetKey(?array $lookup): string
    {
        if ($lookup === null) {
            return DataTujuanField::FALLBACK_KEY;
        }

        if (!$lookup['zone']) {
            return 'game_id';
        }

        // Genshin/Honkai: server = daftar region (dropdown bila server_options terisi, teks bebas bila belum).
        // Sisanya Zone ID numerik (MLBB).
        return str_contains($lookup['code'], 'genshin') || str_contains($lookup['code'], 'honkai')
            ? 'game_id_server'
            : 'game_id_zone';
    }

    /** @param Collection<int, VipService> $services */
    private static function prepaidPresetKey(ServiceCategory $category, Collection $services): string
    {
        $bySlug = config('vipayment.account_fields.category_presets', []);

        if (isset($bySlug[$category->slug])) {
            return (string) $bySlug[$category->slug];
        }

        $type = (string) data_get($services->first()?->meta, 'type');

        return (string) config(
            "vipayment.account_fields.prepaid_types.{$type}",
            DataTujuanField::FALLBACK_KEY,
        );
    }

    /** @param Collection<int, VipService> $services */
    private static function socialPresetKey(ServiceCategory $category, Collection $services): string
    {
        $haystack = mb_strtolower($category->name . ' ' . (string) $services->first()?->category);

        foreach (config('vipayment.account_fields.social_keywords', []) as $needle => $preset) {
            if (str_contains($haystack, (string) $needle)) {
                return (string) $preset;
            }
        }

        // Semua produk sosmed butuh target; default paling aman = profil/username.
        return 'social_profile';
    }
}
