<?php

namespace App\Console\Commands;

use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use App\Models\ServiceCountryMapping;
use App\Models\VipService;
use App\Support\ProgressivePricing;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sinkronisasi idempoten khusus 7 SKU terverifikasi Delta Force Garena (Malaysia)
 * ke kategori internasional `Delta Force Garena (Malaysia)` (MY) dan tabel
 * `service_country_mappings`.
 *
 * Keamanan wajib:
 * - Hanya memproses 7 `buyer_sku_code` whitelist yang sudah diaudit seller & region-nya.
 * - Tidak pernah menyentuh kategori Indonesia (`country_code` null / 'ID') atau SKU lain.
 * - Hanya mengaktifkan SKU bila `buyer_product_status=true`, `seller_product_status=true`,
 *   `price_basic > 0`, dan `ProgressivePricing::calculateSellPrice()` > `price_basic`.
 * - Default mode adalah `--dry-run`; perubahan DB hanya berjalan saat `--apply` diberikan.
 */
class SyncInternationalDeltaForceMyCommand extends Command
{
    protected $signature = 'international:sync-delta-force-my {--apply : Terapkan perubahan ke database secara transaksional}';

    protected $description = 'Sinkronisasi idempoten kategori & 7 SKU terverifikasi Delta Force Garena (Malaysia) (MY).';

    /** @var array<int, string> */
    public const WHITELIST_SKUS = [
        'pre37636779', // 19 (18+1) Delta Coins - Garena (MY)
        'pre37636782', // 62 (60+2) Delta Coins - Garena (MY)
        'pre37636785', // 474 (420+54) Delta Coins - Garena (MY)
        'pre37636787', // 772 (680+92) Delta Coins - Garena (MY)
        'pre37636790', // 2032 (1680+352) Delta Coins - Garena (MY)
        'pre37636792', // 4049 (3280+769) Delta Coins - Garena (MY)
        'pre37636794', // 8295 (6480+1815) Delta Coins - Garena (MY)
    ];

    public const CATEGORY_NAME = 'Delta Force Garena (Malaysia)';
    public const CATEGORY_SLUG = 'delta-force-garena-malaysia';
    public const IMAGE_PATH    = 'assets/images/catalog/delta-force-garena-malaysia.webp';
    public const IMAGE_THUMB   = 'assets/images/catalog/thumbs/delta-force-garena-malaysia.webp';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');

        if (! ServiceCountryMapping::tableExists()) {
            $this->error('Tabel service_country_mappings belum ada. Jalankan php artisan migrate terlebih dahulu.');

            return self::FAILURE;
        }

        $services = VipService::query()
            ->where('provider', VipService::PROVIDER_DIGIFLAZZ)
            ->whereIn('code', self::WHITELIST_SKUS)
            ->get()
            ->keyBy('code');

        $missing = array_values(array_diff(self::WHITELIST_SKUS, $services->keys()->all()));
        if ($missing !== []) {
            $this->error('SKU whitelist belum ditemukan di vip_services: ' . implode(', ', $missing));
            $this->line('Jalankan `php artisan digiflazz:sync-catalog --apply` terlebih dahulu setelah 7 SKU aktif di Digiflazz Buyer.');

            return self::FAILURE;
        }

        $gameFilterId = CatalogFilter::query()
            ->where('key', 'game')
            ->orWhere('label', 'Game')
            ->value('id');

        $rows = [];
        $activeCount = 0;

        foreach (self::WHITELIST_SKUS as $skuCode) {
            /** @var VipService $svc */
            $svc = $services->get($skuCode);
            $modal = (int) $svc->price_basic;
            $expectedSell = $modal > 0 ? ProgressivePricing::calculateSellPrice($modal, 'game') : 0;
            $canActivate = (bool) $svc->buyer_product_status
                && (bool) $svc->seller_product_status
                && $modal > 0
                && $expectedSell > $modal;

            if ($canActivate) {
                $activeCount++;
            }

            $rows[] = [
                'code'        => $skuCode,
                'name'        => $svc->name,
                'modal'       => $modal,
                'sell_price'  => $expectedSell,
                'margin'      => $expectedSell - $modal,
                'buyer_on'    => $svc->buyer_product_status ? 'ON' : 'OFF',
                'seller_on'   => $svc->seller_product_status ? 'ON' : 'OFF',
                'will_active' => $canActivate ? 'YES' : 'NO',
            ];
        }

        $this->table(
            ['SKU', 'Produk', 'Modal', 'Harga Jual', 'Margin', 'Buyer', 'Seller', 'Aktif'],
            $rows
        );

        if (! $apply) {
            $this->info("[DRY-RUN] {$activeCount}/7 SKU siap diaktifkan & dipetakan ke " . self::CATEGORY_NAME . '. Tambahkan --apply untuk menyimpan.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($services, $gameFilterId, $activeCount): void {
            $category = ServiceCategory::query()
                ->where('slug', self::CATEGORY_SLUG)
                ->orWhere(function ($q): void {
                    $q->where('kind', VipService::KIND_GAME)
                        ->where('name', self::CATEGORY_NAME);
                })
                ->first();

            if (! $category) {
                $category = new ServiceCategory();
            }

            $category->fill([
                'kind'              => VipService::KIND_GAME,
                'country_code'      => 'MY',
                'name'              => self::CATEGORY_NAME,
                'provider_brand'    => 'Delta Force',
                'label'             => 'Malaysia',
                'publisher'         => 'Garena',
                'input_type'        => 'game_id',
                'catalog_filter_id' => $gameFilterId ?: $category->catalog_filter_id,
                'slug'              => self::CATEGORY_SLUG,
                'image_path'        => self::IMAGE_PATH,
                'image_thumb'       => self::IMAGE_THUMB,
                'is_active'         => $activeCount > 0,
            ]);
            $category->save();

            foreach (self::WHITELIST_SKUS as $skuCode) {
                /** @var VipService $svc */
                $svc = $services->get($skuCode);
                $modal = (int) $svc->price_basic;
                $expectedSell = $modal > 0 ? ProgressivePricing::calculateSellPrice($modal, 'game') : 0;
                $canActivate = (bool) $svc->buyer_product_status
                    && (bool) $svc->seller_product_status
                    && $modal > 0
                    && $expectedSell > $modal;

                $svc->fill([
                    'kind'                => VipService::KIND_GAME,
                    'service_category_id' => $category->id,
                    'country_scope'       => VipService::SCOPE_INTL,
                    'input_type'          => 'game_id',
                    'margin_type'         => 'flat',
                    'margin_value'        => max(0, $expectedSell - $modal),
                    'is_active'           => $canActivate,
                ]);
                $svc->save();

                ServiceCountryMapping::updateOrCreate(
                    [
                        'service_category_id' => $category->id,
                        'vip_service_id'      => $svc->id,
                        'country_code'        => 'MY',
                    ],
                    [
                        'region_badge' => 'MY',
                        'region_note'  => 'Garena Malaysia (MY)',
                        'is_active'    => $canActivate,
                    ]
                );
            }
        });

        $this->info("OK: {$activeCount}/7 SKU Delta Force Garena (Malaysia) berhasil disinkronkan dan dipetakan secara idempoten.");

        return self::SUCCESS;
    }
}
