<?php

namespace App\Services\Catalog;

use App\Models\ServiceCategory;
use App\Models\ServiceCountryMapping;
use App\Models\VipService;
use Illuminate\Database\Eloquent\Collection;

class InternationalCatalogService
{
    /**
     * Daftar negara internasional yang aktif di storefront (terurut).
     *
     * @return array<string, array<string, mixed>>
     */
    public function activeCountries(): array
    {
        $countries = array_filter(
            (array) config('international_catalog.countries', []),
            static fn (array $c): bool => (bool) ($c['enabled'] ?? false)
        );

        uasort($countries, static fn (array $a, array $b): int => ($a['sort_order'] ?? 99) <=> ($b['sort_order'] ?? 99));

        return $countries;
    }

    /**
     * Resolusi metadata negara dari slug/kode (case-insensitive).
     * Mengembalikan null jika negara tidak terdaftar atau tidak aktif.
     *
     * @return array<string, mixed>|null
     */
    public function resolveCountry(string $codeOrSlug): ?array
    {
        $upper = strtoupper(trim($codeOrSlug));
        $countries = $this->activeCountries();

        return $countries[$upper] ?? null;
    }

    /**
     * Daftar kategori game yang memiliki minimal 1 SKU APPROVED & aktif untuk negara tersebut.
     *
     * @return Collection<int, ServiceCategory>
     */
    public function categoriesForCountry(string $countryCode): Collection
    {
        $code = strtoupper(trim($countryCode));

        return ServiceCategory::query()
            ->where('is_active', true)
            ->where('kind', VipService::KIND_GAME)
            ->where('country_code', $code)
            ->whereHas('mappedServices', fn ($q) => $q->forCountry($code))
            ->withCount(['mappedServices as regional_services_count' => fn ($q) => $q->forCountry($code)])
            ->ordered()
            ->get();
    }

    /**
     * Daftar SKU terisolasi untuk kombinasi (negara, kategori).
     * Hanya mengembalikan SKU internasional yang secara eksplisit dipetakan ke negara tersebut.
     *
     * @return Collection<int, VipService>
     */
    public function servicesForCountryCategory(string $countryCode, ServiceCategory $category): Collection
    {
        $code = strtoupper(trim($countryCode));

        return $category->mappedServices()
            ->forCountry($code)
            ->with(['countryMappings' => fn ($q) => $q->where('country_code', $code)->where('is_active', true)])
            ->orderByRaw("CASE WHEN status = 'available' THEN 0 ELSE 1 END")
            ->orderBy('sell_price')
            ->orderBy('vip_services.id')
            ->get();
    }

    /**
     * Ringkasan audit jumlah SKU unik vs jumlah pemetaan SKU-negara.
     *
     * @return array{unique_skus: int, total_mappings: int, by_country: array<string, int>}
     */
    public function mappingStats(): array
    {
        $activeCodes = array_keys($this->activeCountries());

        $base = ServiceCountryMapping::query()
            ->whereIn('country_code', $activeCodes)
            ->where('is_active', true)
            ->whereHas('service', fn ($q) => $q->where('is_active', true)->where('country_scope', VipService::SCOPE_INTL));

        $byCountry = (clone $base)
            ->selectRaw('country_code, COUNT(*) as total')
            ->groupBy('country_code')
            ->pluck('total', 'country_code')
            ->map(static fn ($v): int => (int) $v)
            ->all();

        return [
            'unique_skus'    => (int) (clone $base)->distinct('vip_service_id')->count('vip_service_id'),
            'total_mappings' => array_sum($byCountry),
            'by_country'     => $byCountry,
        ];
    }
}
