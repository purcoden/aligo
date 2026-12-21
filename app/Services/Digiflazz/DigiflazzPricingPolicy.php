<?php

namespace App\Services\Digiflazz;

use App\Models\ServicePriceHistory;
use App\Models\VipService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Resolver & applier kebijakan margin kompetitif ALIGO berbasis config('digiflazz.pricing_policy').
 *
 * - Tidak mengubah SKU, status, is_active, transaksi, atau data non-Digiflazz.
 * - Hanya memproses SKU Digiflazz aktif & available (tidak pernah mengaktifkan produk kosong).
 * - Seluruh perubahan sell_price dicatat ke service_price_histories.
 */
final class DigiflazzPricingPolicy
{
    /**
     * @return array{type: string, value: float, tier: string}
     */
    public function resolveRule(VipService $service): array
    {
        $policy = (array) config('digiflazz.pricing_policy', []);
        $skuOverrides = (array) ($policy['sku_overrides'] ?? []);
        $brandOverrides = (array) ($policy['brand_overrides'] ?? []);
        $categoryTiers = (array) ($policy['provider_category_tiers'] ?? []);
        $categoryRules = (array) ($policy['provider_category_rules'] ?? []);
        $fallback = (array) ($policy['fallback'] ?? ['type' => 'flat', 'value' => 1500.0, 'tier' => 'default']);

        $code = (string) $service->code;
        if (isset($skuOverrides[$code])) {
            return $this->normalizeRule((array) $skuOverrides[$code], 'sku_override');
        }

        $brand = strtolower(trim((string) $service->category));
        foreach ($brandOverrides as $key => $rule) {
            if (strtolower(trim((string) $key)) === $brand) {
                return $this->normalizeRule((array) $rule, 'brand_override');
            }
        }

        $pcat = strtolower(trim((string) ($service->provider_category ?? '')));
        $cost = (int) $service->price_basic;
        foreach ($categoryTiers as $key => $tiers) {
            if (strtolower(trim((string) $key)) === $pcat && is_array($tiers)) {
                foreach ($tiers as $tierRule) {
                    $maxCost = $tierRule['max_cost'] ?? null;
                    if ($maxCost === null || $cost <= (int) $maxCost) {
                        return $this->normalizeRule((array) $tierRule, $pcat);
                    }
                }
            }
        }

        foreach ($categoryRules as $key => $rule) {
            if (strtolower(trim((string) $key)) === $pcat) {
                return $this->normalizeRule((array) $rule, $pcat);
            }
        }

        return $this->normalizeRule($fallback, 'default');
    }

    /**
     * Simulasi atau terapkan kebijakan margin ke seluruh SKU Digiflazz aktif & tersedia.
     *
     * @return array{
     *   evaluated: int,
     *   changed: int,
     *   unchanged: int,
     *   skipped_unsafe: int,
     *   changes: array<int, array<string, mixed>>,
     *   unsafe: array<int, array<string, mixed>>
     * }
     */
    public function run(bool $apply = false): array
    {
        $minProfit = max(1, (int) config('digiflazz.pricing_policy.min_profit_rp', 500));
        $smallMaxCost = (int) config('digiflazz.pricing_policy.small_nominal_max_cost_rp', 10000);
        $smallCostMinProfit = max(1, (int) config('digiflazz.pricing_policy.small_nominal_cost_min_profit_rp', 200));
        $smallMaxSell = (int) config('digiflazz.pricing_policy.small_nominal_max_sell_rp', 10000);
        $smallMinProfit = max(1, (int) config('digiflazz.pricing_policy.small_nominal_min_profit_rp', 1));

        $services = VipService::query()
            ->where('provider', VipService::PROVIDER_DIGIFLAZZ)
            ->where('is_active', true)
            ->where('status', 'available')
            ->whereNotNull('provider_category')
            ->orderBy('provider_category')
            ->orderBy('category')
            ->orderBy('price_basic')
            ->get();

        $changes = [];
        $unsafe = [];
        $unchanged = 0;

        $work = function () use ($services, $minProfit, $smallMaxCost, $smallCostMinProfit, $smallMaxSell, $smallMinProfit, $apply, &$changes, &$unsafe, &$unchanged): void {
            $now = Carbon::now();

            foreach ($services as $svc) {
                $cost = (int) $svc->price_basic;
                $oldSell = (int) $svc->sell_price;
                $rule = $this->resolveRule($svc);

                $probe = clone $svc;
                $probe->margin_type = $rule['type'];
                $probe->margin_value = $rule['value'];
                $newSell = (int) $probe->calculateSellPrice();
                $newProfit = $newSell - $cost;
                $effectiveMinProfit = ($rule['tier'] === 'reconcile_vps_small' && $newSell <= $smallMaxSell)
                    ? $smallMinProfit
                    : ($cost > 0 && $cost <= $smallMaxCost ? $smallCostMinProfit : $minProfit);

                if ($cost <= 0 || $newSell <= $cost || $newProfit < $effectiveMinProfit) {
                    $unsafe[] = [
                        'code' => $svc->code,
                        'category' => $svc->category,
                        'name' => $svc->name,
                        'cost' => $cost,
                        'old_sell' => $oldSell,
                        'proposed_sell' => $newSell,
                        'proposed_profit' => $newProfit,
                        'tier' => $rule['tier'],
                        'reason' => "Laba kotor Rp{$newProfit} < batas minimum Rp{$effectiveMinProfit}",
                    ];

                    continue;
                }

                $marginChanged = $svc->margin_type !== $rule['type']
                    || abs((float) $svc->margin_value - (float) $rule['value']) > 0.0001
                    || $oldSell !== $newSell;

                if (!$marginChanged) {
                    $unchanged++;

                    continue;
                }

                $entry = [
                    'code' => $svc->code,
                    'provider_category' => $svc->provider_category,
                    'category' => $svc->category,
                    'name' => $svc->name,
                    'tier' => $rule['tier'],
                    'rule' => $rule['type'] . ':' . $rule['value'],
                    'cost' => $cost,
                    'old_sell' => $oldSell,
                    'new_sell' => $newSell,
                    'delta_sell' => $newSell - $oldSell,
                    'gross_profit' => $newProfit,
                    'margin_pct' => round(($newProfit / $cost) * 100, 2),
                ];
                $changes[] = $entry;

                if ($apply) {
                    $svc->margin_type = $rule['type'];
                    $svc->margin_value = $rule['value'];
                    $svc->save();

                    if ($oldSell !== (int) $svc->sell_price) {
                        ServicePriceHistory::create([
                            'vip_service_id' => $svc->id,
                            'provider' => $svc->provider,
                            'old_cost' => $cost,
                            'new_cost' => $cost,
                            'old_sell' => $oldSell,
                            'new_sell' => (int) $svc->sell_price,
                            'synced_at' => $now,
                        ]);
                    }
                }
            }
        };

        if ($apply) {
            DB::transaction($work);
        } else {
            $work();
        }

        return [
            'evaluated' => $services->count(),
            'changed' => count($changes),
            'unchanged' => $unchanged,
            'skipped_unsafe' => count($unsafe),
            'changes' => $changes,
            'unsafe' => $unsafe,
        ];
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return array{type: string, value: float, tier: string}
     */
    private function normalizeRule(array $rule, string $defaultTier): array
    {
        $type = ($rule['type'] ?? 'percent') === 'flat' ? 'flat' : 'percent';
        $value = (float) ($rule['value'] ?? 10.0);
        $tier = (string) ($rule['tier'] ?? $defaultTier);

        return ['type' => $type, 'value' => $value, 'tier' => $tier];
    }
}
