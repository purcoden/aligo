<?php

namespace App\Services\Fulfillment;

use App\Enums\FulfillmentResultType;
use App\Models\VipService;

/**
 * Menentukan jenis hasil untuk sebuah SKU dari config('fulfillment_results').
 *
 * Urutan: aturan SKU -> default kategori -> meta.type prepaid -> fallback
 * STATUS_ONLY. Fungsi murni: tidak membaca note, nama produk hanya dipakai
 * bila aturan SKU memintanya secara eksplisit.
 */
class FulfillmentMapping
{
    public function resolve(?VipService $service): MappingDecision
    {
        $fallback = FulfillmentResultType::tryFromName(config('fulfillment_results.fallback')) ?? FulfillmentResultType::STATUS_ONLY;

        if ($service === null) {
            return new MappingDecision($fallback, 'FALLBACK');
        }

        // Joki dan via-login tidak pernah menjadi hasil untuk pelanggan.
        if (data_get($service->meta, 'joki') || preg_match('/VILOG/i', (string) $service->code)) {
            return new MappingDecision(FulfillmentResultType::STATUS_ONLY, 'GUARD');
        }

        $categoryId = $service->service_category_id !== null ? (int) $service->service_category_id : null;
        $code       = (string) $service->code;
        $name       = (string) $service->name;

        foreach ((array) config('fulfillment_results.sku_rules', []) as $rule) {
            if (!$this->ruleMatches($rule, $categoryId, $code, $name)) {
                continue;
            }

            $type = FulfillmentResultType::tryFromName($rule['type'] ?? null);

            if ($type === null) {
                continue;
            }

            $category = $categoryId !== null ? config("fulfillment_results.categories.{$categoryId}", []) : [];

            return new MappingDecision(
                $type,
                (string) ($rule['id'] ?? 'RULE'),
                $rule['guide'] ?? null,
                (array) ($rule['host_allow'] ?? $category['host_allow'] ?? []),
                (array) ($rule['extract'] ?? []),
            );
        }

        if ($categoryId !== null) {
            $entry = config("fulfillment_results.categories.{$categoryId}");
            $type  = is_array($entry) ? FulfillmentResultType::tryFromName($entry['type'] ?? null) : null;

            if ($type !== null) {
                return new MappingDecision($type, 'CAT-' . $categoryId, $entry['guide'] ?? null, (array) ($entry['host_allow'] ?? []), (array) ($entry['extract'] ?? []));
            }
        }

        if ($service->kind === VipService::KIND_PREPAID) {
            $metaType = (string) data_get($service->meta, 'type');
            $type     = FulfillmentResultType::tryFromName(config("fulfillment_results.prepaid_meta_types.{$metaType}"));

            if ($type !== null) {
                return new MappingDecision($type, 'META-' . $metaType);
            }
        }

        return new MappingDecision($fallback, 'FALLBACK');
    }

    /** @param array<string, mixed> $rule */
    private function ruleMatches(array $rule, ?int $categoryId, string $code, string $name): bool
    {
        if (isset($rule['category']) && (int) $rule['category'] !== $categoryId) {
            return false;
        }

        if (isset($rule['code']) && @preg_match($rule['code'], $code) !== 1) {
            return false;
        }

        if (isset($rule['name']) && @preg_match($rule['name'], $name) !== 1) {
            return false;
        }

        // Aturan tanpa satu pun syarat tidak boleh mencocokkan semuanya.
        return isset($rule['category']) || isset($rule['code']) || isset($rule['name']);
    }
}
