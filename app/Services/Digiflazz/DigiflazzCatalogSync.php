<?php

namespace App\Services\Digiflazz;

use App\Http\Controllers\Store\StorefrontController;
use App\Models\ServiceCategory;
use App\Models\ServicePriceHistory;
use App\Models\VipService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sinkronisasi katalog prepaid Digiflazz ke vip_services (provider = 'digiflazz').
 *
 * - plan() murni baca: validasi + ringkasan perubahan, tanpa menulis apa pun.
 * - apply() menulis dalam satu transaksi DB. Tidak pernah menghapus baris.
 * - Harga modal (price_basic) disimpan terpisah dari harga jual (sell_price),
 *   yang dihitung model dari margin FAVOR (default config('vipayment.default_margin')).
 * - Kurasi admin dipertahankan: is_active, margin, input_type, nominal_group,
 *   service_category_id tidak pernah ditimpa; name/note/category hanya diperbarui
 *   bila admin belum mengubahnya dari nilai provider sebelumnya.
 * - Visibilitas katalog TERPISAH dari izin pembelian: kategori yang baru dibuat otomatis tampil
 *   bila punya minimal satu SKU Digiflazz aktif dan tersedia (aturan yang sama dengan
 *   `digiflazz:categories activate`). Tidak bergantung pada DIGIFLAZZ_FULFILLMENT_ENABLED; bisa
 *   tidaknya dipesan tetap dijaga VipService::fulfillableProviders() / OrderService.
 */
class DigiflazzCatalogSync
{
    public const REQUIRED_FIELDS = [
        'product_name', 'category', 'brand', 'type', 'seller_name', 'price',
        'buyer_sku_code', 'buyer_product_status', 'seller_product_status',
        'unlimited_stock', 'stock', 'multi', 'start_cut_off', 'end_cut_off', 'desc',
    ];

    /** Kategori Digiflazz yang dipetakan ke katalog "Game & Streaming". */
    public const GAME_CATEGORY = 'Games';

    /** Kategori Digiflazz untuk produk Paket SMS & Telpon (dipisah dari Pulsa & Data). */
    public const TELPON_SMS_CATEGORY = 'Paket SMS & Telpon';

    /**
     * Nilai `provider_type` Digiflazz yang menandakan SKU Game non-Indonesia / internasional.
     * SKU baru dengan tipe ini WAJIB diisolasi (country_scope = INTL, is_active = false,
     * tidak otomatis ditautkan ke kategori Indonesia) hingga lolos proses whitelist resmi.
     *
     * @var array<int, string>
     */
    public const INTERNATIONAL_PROVIDER_TYPES = [
        'global',
        'malaysia',
        'singapore',
        'singapura',
        'thailand',
        'japan',
        'jepang',
        'korea',
        'korea selatan',
        'south korea',
        'china',
        'tiongkok',
        'philippines',
        'filipina',
        'vietnam',
        'brazil',
        'russia',
        'usa',
        'turkey',
        'myanmar',
        'cambodia',
        'laos',
        'hong kong',
        'taiwan',
    ];

    /** Deteksi apakah SKU Digiflazz termasuk region internasional/non-Indonesia (termasuk tipe majemuk seperti "Membership Malaysia"). */
    public static function isInternationalType(string $kind, string $providerType): bool
    {
        if ($kind !== VipService::KIND_GAME) {
            return false;
        }

        $norm = mb_strtolower(trim($providerType));
        if ($norm === '') {
            return false;
        }

        if (in_array($norm, self::INTERNATIONAL_PROVIDER_TYPES, true)) {
            return true;
        }

        $escaped = array_map(
            static fn (string $token): string => str_replace('\ ', '\s+', preg_quote($token, '/')),
            self::INTERNATIONAL_PROVIDER_TYPES
        );

        return preg_match('/\b(?:' . implode('|', $escaped) . ')\b/u', $norm) === 1;
    }

    /** Label kategori terpisah per operator untuk Paket SMS & Telpon. */
    public static function telponSmsCategoryName(string $brand): string
    {
        $label = match (mb_strtolower(trim($brand))) {
            'telkomsel' => 'Telkomsel',
            'xl'        => 'XL',
            'indosat'   => 'Indosat',
            'tri', '3'  => 'Tri',
            'by.u', 'byu' => 'by.U',
            'axis'      => 'AXIS',
            'smartfren' => 'Smartfren',
            default     => trim($brand),
        };

        return $label . ' Telpon & SMS';
    }

    /**
     * ID kategori yang dibuat oleh proses yang sedang berjalan (apply() / reviewCatalog()).
     * Hanya kategori ini yang boleh dibuka otomatis; kategori lama tidak pernah disentuh.
     *
     * @var array<int, int>
     */
    private array $newCategoryIds = [];

    public function __construct(private readonly DigiflazzClient $client) {}

    /** @return array{items: array<int, array<string, mixed>>, cached: bool} */
    public function fetch(bool $fresh = false): array
    {
        return $this->client->priceList([], $fresh);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    public function plan(array $items): array
    {
        $existing = VipService::with('serviceCategory:id,slug')
            ->where('provider', VipService::PROVIDER_DIGIFLAZZ)
            ->get()
            ->keyBy('code');
        $legacyCodes = VipService::where('provider', '!=', VipService::PROVIDER_DIGIFLAZZ)->pluck('code')->flip();

        $valid = [];
        $invalid = [];
        $duplicates = [];

        foreach ($items as $i => $row) {
            $errors = $this->validate($row);
            $sku = trim((string) ($row['buyer_sku_code'] ?? ''));

            if ($errors !== []) {
                $invalid[] = ['index' => $i, 'sku' => $sku, 'errors' => $errors];

                continue;
            }

            if (isset($valid[$sku])) {
                $duplicates[] = $sku;

                continue;
            }

            $valid[$sku] = $this->map($row);
        }

        $create = $update = $unchanged = $becameAvailable = $becameUnavailable = $reactivate = 0;
        $priceChanges = [];
        $newCategories = [];
        $byKind = ['game' => 0, 'prepaid' => 0];
        $statusCount = ['available' => 0, 'empty' => 0];

        foreach ($valid as $sku => $m) {
            $byKind[$m['kind']]++;
            $statusCount[$m['status']]++;
            $current = $existing->get($sku);

            if (!$current) {
                $create++;
                $excluded = self::isExcludedProduct($m['name'], (string) ($m['meta']['provider_brand'] ?? $m['category']), $sku);
                $isIntl = self::isInternationalType($m['kind'], (string) ($m['provider_type'] ?? ''));
                if (!$excluded && !$isIntl) {
                    $name = ServiceCategory::normalizeCategoryName($m['category'], $m['kind']);
                    if (!ServiceCategory::where('kind', $m['kind'])->where('name', $name)->exists()) {
                        $newCategories[$m['kind'] . '|' . $name] = true;
                    }
                }

                continue;
            }

            if ((int) $current->price_basic !== $m['price_basic']) {
                $priceChanges[] = ['sku' => $sku, 'old' => (int) $current->price_basic, 'new' => $m['price_basic']];
            }

            if ($current->status !== 'available' && $m['status'] === 'available') {
                $becameAvailable++;
                $excluded = self::isExcludedProduct($m['name'], (string) ($m['meta']['provider_brand'] ?? $m['category']), $sku);
                $manualDeactivated = isset(((array) $current->meta)['manual_deactivated']);
                $reactivate += (!$excluded && !$manualDeactivated && !$current->is_active && $this->wasAutoInactive($current) && !self::isInquirySku($m['name'], $sku, $m['price_basic'])) ? 1 : 0;
            } elseif ($current->status === 'available' && $m['status'] !== 'available') {
                $becameUnavailable++;
            }

            $this->changed($current, $m) ? $update++ : $unchanged++;
        }

        $retire = $existing->keys()->diff(array_keys($valid))->values()->all();

        return [
            'fetched' => count($items),
            'valid' => $valid,
            'valid_count' => count($valid),
            'invalid' => $invalid,
            'duplicates' => $duplicates,
            'create' => $create,
            'update' => $update,
            'unchanged' => $unchanged,
            'became_available' => $becameAvailable,
            'became_unavailable' => $becameUnavailable,
            'reactivate' => $reactivate,
            'failed_rows' => count($invalid) + count($duplicates),
            'existing_total' => $existing->count(),
            'price_changes' => $priceChanges,
            'retire' => $retire,
            'new_categories' => array_keys($newCategories),
            'by_kind' => $byKind,
            'by_status' => $statusCount,
            'sku_collisions_with_other_providers' => collect(array_keys($valid))->filter(fn ($s) => isset($legacyCodes[$s]))->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $plan  hasil plan()
     * @param  bool  $allowPartial  true = baris tidak valid/duplikat dilewati (dilaporkan sebagai gagal), baris valid tetap diterapkan
     * @return array{created: int, updated: int, retired: int, categories: int, categories_activated: int, linked: int, price_history: int, reactivated: int}
     */
    public function apply(array $plan, bool $allowPartial = false): array
    {
        if (!$allowPartial && ($plan['invalid'] !== [] || $plan['duplicates'] !== [])) {
            throw new DigiflazzException('Sinkronisasi dibatalkan: ada baris tidak valid atau duplikat.');
        }

        $this->assertCatalogLooksComplete($plan);

        $now = Carbon::now();
        $defaultMargin = config('digiflazz.default_margin');
        $stats = [
            'created' => 0,
            'updated' => 0,
            'retired' => 0,
            'categories' => 0,
            'categories_activated' => 0,
            'linked' => 0,
            'price_history' => 0,
            'reactivated' => 0,
            'price_up' => 0,
            'price_down' => 0,
            'sell_changed' => 0,
            'sell_unchanged_rounding' => 0,
        ];
        $this->newCategoryIds = [];

        VipService::$suppressCacheFlush = true;

        try {
            DB::transaction(function () use ($plan, $now, $defaultMargin, &$stats) {
                $existing = VipService::with('serviceCategory:id,slug')
                    ->where('provider', VipService::PROVIDER_DIGIFLAZZ)
                    ->get()
                    ->keyBy('code');

                foreach ($plan['valid'] as $sku => $m) {
                    $svc = $existing->get($sku);
                    $oldCost = $svc ? (int) $svc->price_basic : 0;
                    $oldSell = $svc ? (int) $svc->sell_price : 0;
                    $excluded = self::isExcludedProduct($m['name'], (string) ($m['meta']['provider_brand'] ?? $m['category']), $sku);

                    if (!$svc) {
                        if ($excluded) {
                            continue;
                        }
                        $autoActivateNew = (bool) config('digiflazz.auto_activate_new_skus', false);
                        $isInquiry = self::isInquirySku($m['name'], $sku, $m['price_basic']);
                        $isIntl = self::isInternationalType($m['kind'], (string) ($m['provider_type'] ?? ''));
                        $svc = new VipService([
                            'provider' => VipService::PROVIDER_DIGIFLAZZ,
                            'code' => $sku,
                            'country_scope' => $isIntl ? VipService::SCOPE_INTL : VipService::SCOPE_ID,
                            // SKU baru dari Digiflazz default nonaktif (staging/pending_approval).
                            // SKU internasional baru SELALU nonaktif meski auto_activate_new_skus=true
                            // agar tidak pernah otomatis masuk whitelist tanpa audit.
                            'is_active' => !$isIntl && $autoActivateNew && !$excluded && $m['status'] === 'available' && !$isInquiry,
                            'margin_type' => $defaultMargin['type'],
                            'margin_value' => $defaultMargin['value'],
                        ]);
                        $svc->kind = $m['kind'];
                        $svc->fill($this->attributesFor(null, $m));
                        $isNew = true;

                        if ($excluded) {
                            $svc->meta = array_merge((array) $svc->meta, ['manual_deactivated' => 'excluded_product']);
                        } elseif ($isIntl) {
                            $svc->meta = array_merge((array) $svc->meta, ['manual_deactivated' => 'intl_whitelist_required']);
                        } elseif (!$autoActivateNew) {
                            $svc->meta = array_merge((array) $svc->meta, ['manual_deactivated' => 'pending_approval']);
                        } elseif ($m['status'] !== 'available' && !$isInquiry) {
                            // Dinonaktifkan OTOMATIS karena kosong di provider: boleh diaktifkan kembali otomatis
                            // saat tersedia lagi (berbeda dari SKU yang dinonaktifkan manual oleh admin).
                            $svc->meta = array_merge((array) $svc->meta, ['auto_inactive' => 'provider_unavailable']);
                        }
                    } else {
                        $svc->fill($this->attributesFor($svc, $m));
                        $isNew = false;

                        if ($excluded) {
                            $meta = (array) $svc->meta;
                            unset($meta['auto_inactive']);
                            $meta['manual_deactivated'] = 'excluded_product';
                            $svc->meta = $meta;
                            $svc->is_active = false;
                        } elseif (!$svc->is_active && $m['status'] === 'available' && !isset(((array) $svc->meta)['manual_deactivated']) && $this->wasAutoInactive($svc) && !self::isInquirySku($m['name'], $sku, $m['price_basic'])) {
                            $meta = (array) $svc->meta;
                            unset($meta['auto_inactive'], $meta['review']);
                            $svc->meta = $meta;
                            $svc->is_active = true;
                            $stats['reactivated']++;
                        }
                    }

                    // Terapkan sistem AUTO Progressive Pricing terpusat (Global, E-Wallet, Token PLN,
                    // Indonesia & Internasional) untuk SETIAP perubahan modal (NAIK maupun TURUN).
                    if ((int) $svc->price_basic > 0) {
                        $progressiveSell = $svc->calculateProgressiveSellPrice();
                        if ($progressiveSell < (int) $svc->price_basic) {
                            throw new \RuntimeException(
                                "ProgressivePricing invariant violation pada SKU [{$sku}]: sell ({$progressiveSell}) < cost ({$svc->price_basic})."
                            );
                        }
                        $progressiveMargin = $progressiveSell - (int) $svc->price_basic;

                        if ($svc->margin_type !== 'flat') {
                            $svc->margin_type = 'flat';
                        }
                        if ((int) round((float) $svc->margin_value) !== $progressiveMargin) {
                            $svc->margin_value = $progressiveMargin;
                        }
                        if ((int) $svc->sell_price !== $progressiveSell) {
                            $svc->sell_price = $progressiveSell;
                        }
                    }

                    // Hindari UPDATE database berulang untuk SKU yang benar-benar tidak berubah.
                    $dirty = $svc->isDirty();
                    if ($isNew || $dirty) {
                        $svc->last_synced_at = $now;
                        $svc->save();
                    }

                    $newCost = (int) $svc->price_basic;
                    $newSell = (int) $svc->sell_price;

                    if ($isNew) {
                        $stats['created']++;
                    } elseif ($dirty || $oldSell !== $newSell) {
                        $stats['updated']++;
                    }

                    if (!$isNew && $oldCost > 0 && $oldCost !== $newCost) {
                        if ($newCost > $oldCost) {
                            $stats['price_up']++;
                        } else {
                            $stats['price_down']++;
                        }

                        if ($oldSell !== $newSell) {
                            $stats['sell_changed']++;
                        } else {
                            $stats['sell_unchanged_rounding']++;
                        }
                    }

                    if ($isNew || $oldCost !== $newCost || $oldSell !== $newSell) {
                        ServicePriceHistory::create([
                            'vip_service_id' => $svc->id,
                            'provider' => VipService::PROVIDER_DIGIFLAZZ,
                            'old_cost' => $oldCost,
                            'new_cost' => $newCost,
                            'old_sell' => $oldSell,
                            'new_sell' => $newSell,
                            'synced_at' => $now,
                        ]);
                        $stats['price_history']++;
                    }

                    // Tautkan ke kategori hanya bila belum ada tautan (kurasi admin dihormati).
                    // SKU internasional (country_scope = INTL) TIDAK pernah ditautkan otomatis
                    // ke kategori Indonesia; pemetaan negara dikelola lewat whitelist resmi.
                    if (!$svc->service_category_id && !in_array($svc->country_scope, [VipService::SCOPE_INTL, VipService::SCOPE_GLOBAL], true) && $this->linkCategory($svc, (string) ($m['meta']['provider_brand'] ?? ''), $stats)) {
                        $stats['linked']++;
                    }
                }

                // SKU yang hilang dari katalog dianggap habis (tidak dihapus, is_active tidak disentuh).
                if ($plan['retire'] !== []) {
                    $stats['retired'] = VipService::where('provider', VipService::PROVIDER_DIGIFLAZZ)
                        ->whereIn('code', $plan['retire'])
                        ->where('status', '!=', 'empty')
                        ->update(['status' => 'empty', 'updated_at' => $now]);
                }

                // Setelah semua SKU tersimpan (urutan SKU dalam katalog tidak boleh memengaruhi hasil).
                $stats['categories_activated'] = $this->activateReadyNewCategories();
            });
        } finally {
            VipService::$suppressCacheFlush = false;
        }

        // Hanya invalidasi cache storefront bila memang ada perubahan data nyata.
        $hasCatalogChange = ($stats['created'] + $stats['updated'] + $stats['retired'] + $stats['linked'] + $stats['categories_activated']) > 0;
        if ($hasCatalogChange) {
            StorefrontController::forgetSearchIndexCache();
        }

        return $stats;
    }

    /** SKU yang dinonaktifkan oleh sistem (bukan admin) karena kosong di provider. */
    private function wasAutoInactive(VipService $svc): bool
    {
        $meta = (array) $svc->meta;

        return isset($meta['auto_inactive']) || str_starts_with((string) ($meta['review'] ?? ''), 'nonaktif: stok/status provider kosong');
    }

    /**
     * Pengaman: respons katalog yang kosong/jauh lebih kecil dari yang sudah kita kenal hampir pasti
     * gangguan provider; menerapkannya akan menandai hampir semua SKU habis. Ditolak.
     *
     * @param  array<string, mixed>  $plan
     */
    private function assertCatalogLooksComplete(array $plan): void
    {
        $existing = (int) ($plan['existing_total'] ?? 0);
        $valid = (int) $plan['valid_count'];
        $ratio = (float) config('digiflazz.sync_min_ratio', 0.5);

        if ($valid === 0 || ($existing >= 20 && $valid < $existing * $ratio)) {
            throw new DigiflazzException("Katalog dari Digiflazz tampak tidak lengkap ({$valid} produk valid dari {$existing} yang dikenal). Sinkronisasi ditolak agar produk tidak ditandai habis massal; coba lagi nanti.");
        }
    }

    /**
     * Cari/buat kategori untuk SKU dan tautkan. Kategori BARU dibuat nonaktif dulu lalu dibuka oleh
     * activateReadyNewCategories() bila punya SKU yang siap tampil; status tidak lagi mengikuti
     * fulfillment (tampil != boleh dibeli). Kategori lama tidak diubah statusnya.
     *
     * @param  array<string, int>  $stats
     */
    private function linkCategory(VipService $svc, string $brand, array &$stats): bool
    {
        $name = ServiceCategory::normalizeCategoryName((string) $svc->category, $svc->kind);

        if ($name === '' || $name === '-') {
            return false;
        }

        $cat = ServiceCategory::where('kind', $svc->kind)->where('name', $name)->first();

        if (!$cat) {
            $providerCats = array_values(array_filter([(string) $svc->provider_category]));
            $inheritedImage = null;
            $inheritedThumb = null;
            if (mb_strtolower((string) $svc->provider_category) === mb_strtolower(self::TELPON_SMS_CATEGORY) && $brand !== '') {
                $baseCat = ServiceCategory::where('kind', VipService::KIND_PREPAID)
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($brand))])
                    ->first(['image_path', 'image_thumb']);
                $inheritedImage = $baseCat?->image_path;
                $inheritedThumb = $baseCat?->image_thumb;
            }
            $cat = ServiceCategory::create([
                'kind' => $svc->kind,
                'name' => $name,
                'label' => $name,
                'provider_brand' => $brand !== '' ? $brand : $name,
                'input_type' => CustomerNoFormatter::inputTypeFor($svc->kind, $name, $providerCats),
                'image_path' => $inheritedImage,
                'image_thumb' => $inheritedThumb,
                'sort_order' => (int) ServiceCategory::where('kind', $svc->kind)->max('sort_order') + 1,
                'is_active' => false,
                // Filter katalog langsung ditentukan (Game / Pulsa / Telpon & SMS / Lainnya).
                'catalog_filter_id' => ($c = new CatalogClassifier())->filterId($c->filterKeyFor($svc->kind, $name, $providerCats)),
            ]);
            $stats['categories'] = ($stats['categories'] ?? 0) + 1;
            $this->newCategoryIds[] = (int) $cat->id;
        }

        $svc->service_category_id = $cat->id;
        $svc->save();

        return true;
    }

    /**
     * Buka kategori yang BARU dibuat pada proses ini bila punya minimal satu SKU Digiflazz yang aktif
     * dan berstatus available (aturan sama dengan `digiflazz:categories activate`).
     *
     * - Kategori lama (termasuk yang sengaja dinonaktifkan admin) tidak pernah disentuh.
     * - SKU tidak diubah sama sekali: SKU nonaktif/kosong/inquiry tetap nonaktif.
     * - Tidak membaca fulfillment_enabled: pembelian dijaga terpisah oleh fulfillableProviders().
     *
     * @return int jumlah kategori yang dibuka
     */
    private function activateReadyNewCategories(): int
    {
        $ids = array_values(array_unique($this->newCategoryIds));
        $this->newCategoryIds = [];

        if ($ids === []) {
            return 0;
        }

        $ready = ServiceCategory::whereIn('id', $ids)
            ->where('is_active', false)
            ->whereHas('services', fn ($q) => $q
                ->where('provider', VipService::PROVIDER_DIGIFLAZZ)
                ->where('is_active', true)
                ->where('status', 'available'))
            ->get();

        foreach ($ready as $category) {
            $category->update(['is_active' => true]);
        }

        return $ready->count();
    }

    /** Produk yang dikeluarkan permanen (Spotify, UniPin, Pertamina Gas) tidak pernah diaktifkan sync. */
    public static function isExcludedProduct(string $name, string $brand, string $code): bool
    {
        $skuLower = strtolower(trim($code));
        $excludedSkus = array_map('strtolower', (array) config('digiflazz.excluded_skus', []));
        if ($skuLower !== '' && in_array($skuLower, $excludedSkus, true)) {
            return true;
        }

        $haystack = strtolower(trim($brand . ' ' . $name));
        foreach ((array) config('digiflazz.excluded_brands', []) as $blocked) {
            $b = strtolower(trim((string) $blocked));
            if ($b !== '' && str_contains($haystack, $b)) {
                return true;
            }
        }

        return false;
    }

    /** SKU inquiry (cek nama pengguna dsb.) bukan produk yang dijual. */
    public static function isInquirySku(string $name, string $code, int $price): bool
    {
        return preg_match('/^cek/i', trim($name)) === 1 || (preg_match('/cek$/i', $code) === 1 && $price < 1000);
    }

    /**
     * Tinjauan katalog (data yang sudah ada, tanpa memanggil API):
     *  - menautkan SKU yang belum punya kategori;
     *  - menonaktifkan SKU yang kosong di provider (status empty) dan SKU inquiry ("Cek ...").
     * Tidak menyentuh provider lain, tidak menghapus apa pun, tidak mengaktifkan apa pun.
     *
     * @return array{uncategorized: int, linked: int, deactivated_unavailable: int, deactivated_inquiry: int, new_categories: int, categories_activated: int}
     */
    public function reviewCatalog(bool $write): array
    {
        $rows = VipService::where('provider', VipService::PROVIDER_DIGIFLAZZ)->get();
        $uncategorized = $rows->filter(fn (VipService $s) => $s->service_category_id === null && !in_array($s->country_scope, [VipService::SCOPE_INTL, VipService::SCOPE_GLOBAL], true));
        $unavailable = $rows->filter(fn (VipService $s) => $s->is_active && $s->status === 'empty'
            && !self::isInquirySku((string) $s->name, (string) $s->code, (int) $s->price_basic));
        $inquiry = $rows->filter(fn (VipService $s) => $s->is_active && self::isInquirySku((string) $s->name, (string) $s->code, (int) $s->price_basic));

        $stats = ['categories' => 0];
        $linked = 0;
        $activated = 0;
        $this->newCategoryIds = [];

        if ($write) {
            DB::transaction(function () use ($uncategorized, $unavailable, $inquiry, &$stats, &$linked, &$activated) {
                foreach ($uncategorized as $s) {
                    $linked += $this->linkCategory($s, (string) data_get($s->meta, 'provider_brand', ''), $stats) ? 1 : 0;
                }
                foreach ($unavailable as $s) {
                    $s->is_active = false;
                    $s->meta = array_merge((array) $s->meta, ['review' => 'nonaktif: stok/status provider kosong']);
                    $s->save();
                }
                foreach ($inquiry as $s) {
                    $s->is_active = false;
                    $s->meta = array_merge((array) $s->meta, ['review' => 'nonaktif: SKU inquiry (cek nama), bukan produk']);
                    $s->save();
                }

                // Setelah SKU kosong/inquiry dinonaktifkan: hanya kategori baru yang punya SKU siap yang dibuka.
                $activated = $this->activateReadyNewCategories();
            });

            StorefrontController::forgetSearchIndexCache();
        }

        return [
            'uncategorized' => $uncategorized->count(),
            'linked' => $linked,
            'deactivated_unavailable' => $write ? $unavailable->count() : 0,
            'deactivated_inquiry' => $write ? $inquiry->count() : 0,
            'new_categories' => (int) $stats['categories'],
            'categories_activated' => $activated,
            'would_deactivate_unavailable' => $unavailable->count(),
            'would_deactivate_inquiry' => $inquiry->count(),
        ];
    }

    /**
     * Terapkan margin default Digiflazz ke SKU Digiflazz yang marginnya masih 0
     * (belum pernah diatur admin). Tidak menyentuh provider lain maupun SKU yang
     * marginnya sudah diubah. Riwayat harga dicatat.
     *
     * @return array{candidates: int, changed: int, skipped_curated: int}
     */
    public function applyDefaultMargin(bool $write): array
    {
        $margin = config('digiflazz.default_margin');
        $rows = VipService::where('provider', VipService::PROVIDER_DIGIFLAZZ)->get();
        $candidates = $rows->filter(fn (VipService $s) => (float) $s->margin_value == 0.0);
        $skipped = $rows->count() - $candidates->count();
        $changed = 0;

        if ($write) {
            DB::transaction(function () use ($candidates, $margin, &$changed) {
                foreach ($candidates as $s) {
                    $oldSell = (int) $s->sell_price;
                    $s->margin_type = $margin['type'];
                    $s->margin_value = $margin['value'];
                    $s->save();

                    if ($oldSell !== (int) $s->sell_price) {
                        ServicePriceHistory::create([
                            'vip_service_id' => $s->id,
                            'provider' => VipService::PROVIDER_DIGIFLAZZ,
                            'old_cost' => (int) $s->price_basic,
                            'new_cost' => (int) $s->price_basic,
                            'old_sell' => $oldSell,
                            'new_sell' => (int) $s->sell_price,
                            'synced_at' => Carbon::now(),
                        ]);
                        $changed++;
                    }
                }
            });
        }

        return ['candidates' => $candidates->count(), 'changed' => $changed, 'skipped_curated' => $skipped];
    }

    /** @param array<string, mixed> $row @return array<int, string> */
    private function validate(array $row): array
    {
        $errors = [];

        foreach (self::REQUIRED_FIELDS as $f) {
            if (!array_key_exists($f, $row)) {
                $errors[] = "field {$f} hilang";
            }
        }

        foreach (['buyer_sku_code', 'product_name', 'category', 'brand', 'type'] as $f) {
            if (array_key_exists($f, $row) && (!is_string($row[$f]) || trim($row[$f]) === '')) {
                $errors[] = "{$f} kosong/bukan string";
            }
        }

        if (array_key_exists('price', $row) && (!is_numeric($row['price']) || (int) $row['price'] < 1)) {
            $errors[] = 'harga tidak valid';
        }

        foreach (['buyer_product_status', 'seller_product_status', 'unlimited_stock', 'multi'] as $f) {
            if (array_key_exists($f, $row) && !is_bool($row[$f])) {
                $errors[] = "{$f} bukan boolean";
            }
        }

        return $errors;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function map(array $row): array
    {
        $isGame = trim((string) $row['category']) === self::GAME_CATEGORY;
        $providerCategory = trim((string) $row['category']);
        $brand = trim((string) $row['brand']);
        $providerType = trim((string) $row['type']);
        $name = trim((string) $row['product_name']);
        $categoryName = match (true) {
            mb_strtolower($providerCategory) === mb_strtolower(self::TELPON_SMS_CATEGORY) => self::telponSmsCategoryName($brand),
            mb_strtolower($providerCategory) === 'bundling' && preg_match('/\btri\b/i', $name) === 1 => 'TRI',
            mb_strtolower($providerCategory) === 'bundling' && preg_match('/\baxis\b/i', $name) === 1 => 'AXIS',
            $isGame && mb_strtolower($brand) === 'delta force' && mb_strtolower($providerType) === 'garena' => 'Delta Force Indonesia',
            default => $brand,
        };
        $note = trim((string) $row['desc']);
        $hasStock = $row['unlimited_stock'] === true || (int) $row['stock'] > 0;
        $available = $row['buyer_product_status'] === true && $row['seller_product_status'] === true && $hasStock;
        $price = (int) $row['price'];

        return [
            'kind' => $isGame ? VipService::KIND_GAME : VipService::KIND_PREPAID,
            'category' => $categoryName,
            'provider_category' => $providerCategory,
            'provider_type' => trim((string) $row['type']),
            'seller_name' => trim((string) $row['seller_name']),
            'name' => $name,
            'note' => $note === '' || $note === '-' ? null : $note,
            'price_basic' => $price,
            // Digiflazz tidak punya tier harga; ketiganya sama agar rumus tier tidak menghasilkan 0.
            'price_premium' => $price,
            'price_special' => $price,
            'status' => $available ? 'available' : 'empty',
            'stock' => $row['unlimited_stock'] ? null : (int) $row['stock'],
            'multi' => $row['multi'],
            'unlimited_stock' => $row['unlimited_stock'],
            'buyer_product_status' => $row['buyer_product_status'],
            'seller_product_status' => $row['seller_product_status'],
            'start_cut_off' => $this->nullable($row['start_cut_off']),
            'end_cut_off' => $this->nullable($row['end_cut_off']),
            'meta' => [
                'type' => trim((string) $row['type']),
                'group' => trim((string) $row['category']),
                'provider_brand' => $brand,
                'provider_name' => $name,
                'provider_note' => $note === '' || $note === '-' ? null : $note,
                'joki' => str_contains(strtolower($brand . ' ' . $name), 'joki'),
            ],
        ];
    }

    /**
     * Atribut yang akan diisi. Untuk baris yang sudah ada, name/note/category hanya
     * diganti bila admin belum mengubahnya (masih sama dengan nilai provider terakhir).
     *
     * @param  array<string, mixed>  $m
     * @return array<string, mixed>
     */
    private function attributesFor(?VipService $svc, array $m): array
    {
        $attrs = $m;
        unset($attrs['kind']);

        if (!$svc) {
            return $attrs;
        }

        $oldMeta = (array) ($svc->meta ?? []);

        // SKU internasional (country_scope = INTL) dan GLOBAL tidak boleh ditimpa kolom category-nya
        // oleh brand mentah Digiflazz (mis. "MOBILE LEGENDS"), agar isolasi katalog tetap utuh.
        $preserveCols = ['name' => 'provider_name', 'note' => 'provider_note', 'category' => 'provider_brand'];
        if (in_array($svc->country_scope, [VipService::SCOPE_INTL, VipService::SCOPE_GLOBAL], true)) {
            unset($attrs['category'], $preserveCols['category']);
        }

        foreach ($preserveCols as $col => $metaKey) {
            $uncustomized = array_key_exists($metaKey, $oldMeta) && (string) $svc->{$col} === (string) $oldMeta[$metaKey];
            if (!$uncustomized) {
                unset($attrs[$col]);
            }
        }

        // Pertahankan flag joki yang mungkin diubah admin & kunci meta lain.
        $attrs['meta'] = array_merge($oldMeta, array_diff_key($m['meta'], ['joki' => 1]), ['joki' => $oldMeta['joki'] ?? $m['meta']['joki']]);

        return $attrs;
    }

    /** @param array<string, mixed> $m */
    private function changed(VipService $svc, array $m): bool
    {
        $probe = clone $svc;
        $probe->fill($this->attributesFor($probe, $m));

        $excluded = self::isExcludedProduct($m['name'], (string) ($m['meta']['provider_brand'] ?? $m['category']), (string) $probe->code);
        if ($excluded) {
            $meta = (array) $probe->meta;
            unset($meta['auto_inactive']);
            $meta['manual_deactivated'] = 'excluded_product';
            $probe->meta = $meta;
            $probe->is_active = false;
        } elseif (!$probe->is_active && $m['status'] === 'available' && !isset(((array) $probe->meta)['manual_deactivated']) && $this->wasAutoInactive($probe) && !self::isInquirySku($m['name'], (string) $probe->code, $m['price_basic'])) {
            $meta = (array) $probe->meta;
            unset($meta['auto_inactive'], $meta['review']);
            $probe->meta = $meta;
            $probe->is_active = true;
        }

        if ((int) $probe->price_basic > 0) {
            $progressiveSell = $probe->calculateProgressiveSellPrice();
            $progressiveMargin = max(0, $progressiveSell - (int) $probe->price_basic);

            if ($probe->margin_type !== 'flat') {
                $probe->margin_type = 'flat';
            }
            if ((int) round((float) $probe->margin_value) !== $progressiveMargin) {
                $probe->margin_value = $progressiveMargin;
            }
            if ((int) $probe->sell_price !== $progressiveSell) {
                $probe->sell_price = $progressiveSell;
            }
        }

        return $probe->isDirty();
    }

    private function nullable(mixed $v): ?string
    {
        $v = is_scalar($v) ? trim((string) $v) : '';

        return $v === '' ? null : $v;
    }
}
