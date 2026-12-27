<?php

namespace App\Services\Digiflazz;

use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Support\Facades\DB;

/**
 * Menentukan Filter Katalog (Game / Pulsa / Lainnya) untuk kategori Digiflazz dan
 * menyimpannya di service_categories.catalog_filter_id (mekanisme admin yang sudah ada).
 * Game tidak pernah bercampur dengan pulsa atau e-wallet.
 */
class CatalogClassifier
{
    public const GAME = 'game';
    public const PULSA = 'pulsa';
    public const DATA_INTERNET = 'data-internet';
    public const INTERNET_PULSA = 'internet-pulsa';
    public const TELPON_SMS = 'telpon-sms';
    public const PLN_HIBURAN = 'pln-streaming';
    public const LAINNYA = 'lainnya';

    /** @param array<int, string> $providerCategories kategori Digiflazz dari SKU di kategori ini */
    public function filterKeyFor(string $kind, string $brand, array $providerCategories): string
    {
        $cfg = (array) config('digiflazz.catalog_filters');

        if ($kind === VipService::KIND_GAME) {
            return self::GAME;
        }

        if (in_array(mb_strtolower($brand), array_map('mb_strtolower', (array) ($cfg['game_voucher_brands'] ?? [])), true)) {
            return self::GAME;
        }

        $dataCats = array_map('mb_strtolower', (array) ($cfg['data_provider_categories'] ?? ['Data']));
        $telponSmsCats = array_map('mb_strtolower', (array) ($cfg['telpon_sms_provider_categories'] ?? ['Paket SMS & Telpon']));
        $pulsa = array_map('mb_strtolower', (array) ($cfg['pulsa_provider_categories'] ?? ['Pulsa']));
        $plnHiburanCats = array_map('mb_strtolower', (array) ($cfg['pln_hiburan_provider_categories'] ?? ['PLN', 'Streaming', 'Media Sosial']));
        $bundlingCats = array_map('mb_strtolower', (array) ($cfg['bundling_provider_categories'] ?? ['Bundling']));

        $lowerPcats = array_map(fn ($pc) => mb_strtolower((string) $pc), $providerCategories);
        if ($lowerPcats !== [] && count(array_diff($lowerPcats, $telponSmsCats)) === 0) {
            return self::TELPON_SMS;
        }

        if ($lowerPcats !== [] && count(array_diff($lowerPcats, $plnHiburanCats)) === 0) {
            return self::PLN_HIBURAN;
        }

        if ($lowerPcats !== [] && count(array_diff($lowerPcats, $bundlingCats)) === 0) {
            return self::INTERNET_PULSA;
        }

        if ($lowerPcats !== [] && count(array_diff($lowerPcats, $dataCats)) === 0) {
            return self::DATA_INTERNET;
        }

        foreach ($lowerPcats as $pc) {
            if (in_array($pc, $pulsa, true)) {
                return self::PULSA;
            }
        }

        return self::LAINNYA;
    }

    /**
     * Id filter berdasarkan key. Filter sistem (game, lainnya, ...) dibuat bila belum ada; filter
     * "pulsa" dan "telpon-sms" dibuat bila hilang dan dipastikan AKTIF.
     */
    public function filterId(string $key): ?int
    {
        CatalogFilter::ensureDefaults();

        $filter = CatalogFilter::where('key', $key)->first();

        if ($filter === null && $key === self::LAINNYA) {
            $filter = CatalogFilter::fallback();
        }

        if ($filter === null && $key === self::PULSA) {
            $filter = CatalogFilter::create(['label' => 'Pulsa', 'sort_order' => 2, 'is_active' => true]);
        }

        if ($filter === null && $key === self::TELPON_SMS) {
            $filter = new CatalogFilter(['label' => 'Telpon & SMS', 'sort_order' => 5, 'is_active' => true]);
            $filter->key = self::TELPON_SMS;
            $filter->save();
        }

        if ($filter === null && $key === self::PLN_HIBURAN) {
            $filter = new CatalogFilter(['label' => 'PLN & Hiburan', 'sort_order' => 6, 'is_active' => true]);
            $filter->key = self::PLN_HIBURAN;
            $filter->save();
        }

        if ($filter !== null && in_array($key, [self::GAME, self::PULSA, self::INTERNET_PULSA, self::TELPON_SMS, self::PLN_HIBURAN], true) && !$filter->is_active) {
            $filter->update(['is_active' => true]);
        }

        return $filter?->id;
    }

    /**
     * @return array<int, array{id: int, name: string, kind: string, current: ?string, target: string, changed: bool}>
     */
    public function plan(): array
    {
        $rows = [];
        $categories = ServiceCategory::query()
            ->whereHas('services', fn ($q) => $q->where('provider', VipService::PROVIDER_DIGIFLAZZ))
            ->with('catalogFilter')
            ->orderBy('kind')->orderBy('name')->get();

        foreach ($categories as $c) {
            $pcs = $c->services()->where('provider', VipService::PROVIDER_DIGIFLAZZ)->whereNotNull('provider_category')->distinct()->pluck('provider_category')->all();
            $target = $this->filterKeyFor($c->kind, (string) $c->name, $pcs);
            $current = $c->catalogFilter?->key;

            $rows[] = ['id' => $c->id, 'name' => $c->name, 'kind' => $c->kind, 'current' => $current, 'target' => $target, 'changed' => $current !== $target];
        }

        return $rows;
    }

    /** @return int jumlah kategori yang diubah */
    public function apply(): int
    {
        $changed = 0;

        DB::transaction(function () use (&$changed) {
            foreach ($this->plan() as $row) {
                if ($row['changed'] && ($id = $this->filterId($row['target']))) {
                    ServiceCategory::whereKey($row['id'])->update(['catalog_filter_id' => $id]);
                    $changed++;
                }
            }
        });

        return $changed;
    }
}
