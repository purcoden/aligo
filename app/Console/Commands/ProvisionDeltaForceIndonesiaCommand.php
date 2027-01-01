<?php

namespace App\Console\Commands;

use App\Http\Controllers\Store\StorefrontController;
use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Provision & aktivasi kategori + 12 SKU Delta Force Garena Indonesia (`/produk/delta-force-indonesia`)
 * secara terisolasi dari Delta Force Global (`/produk/delta-force`) dan Delta Force Garena Malaysia
 * (`/produk/delta-force-garena-malaysia`).
 */
class ProvisionDeltaForceIndonesiaCommand extends Command
{
    protected $signature = 'catalog:provision-delta-force-indonesia
        {--apply : Terapkan perubahan ke database (default: dry-run)}
        {--activate-skus : Aktifkan SKU Delta Force Garena Indonesia yang sudah tersinkron dan lulus validasi}';

    protected $description = 'Provision kategori /produk/delta-force-indonesia dan aktifkan 12 SKU Garena Indonesia yang terverifikasi';

    /** @var array<int, string> */
    public const VERIFIED_GARENA_ID_SKUS = [
        'pre37734186', // 18 Delta Coins
        'pre37734189', // 30 Delta Coins
        'pre37734191', // 60 Delta Coins
        'pre37734192', // 300 Delta Coins
        'pre37734193', // 420 Delta Coins
        'pre37734194', // 680 Delta Coins
        'pre37734195', // 1.280 Delta Coins
        'pre37734196', // 1.680 Delta Coins
        'pre37734197', // 3.280 Delta Coins
        'pre37734198', // 6.480 Delta Coins
        'pre37734199', // 12.960 Delta Coins
        'pre37734201', // 19.440 Delta Coins
    ];

    public const CATEGORY_SLUG = 'delta-force-indonesia';
    public const CATEGORY_NAME = 'Delta Force Indonesia';
    public const CATEGORY_LABEL = 'Delta Force';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $activateSkus = (bool) $this->option('activate-skus');

        $gameFilterId = CatalogFilter::where('key', 'game')->value('id') ?? 1;
        $existingCategory = ServiceCategory::where('slug', self::CATEGORY_SLUG)->first();

        $categoryPayload = [
            'kind' => VipService::KIND_GAME,
            'country_code' => null,
            'name' => self::CATEGORY_NAME,
            'provider_brand' => 'Delta Force',
            'label' => self::CATEGORY_LABEL,
            'publisher' => 'Garena',
            'server_options' => null,
            'input_type' => 'game_id',
            'catalog_filter_id' => $gameFilterId,
            'slug' => self::CATEGORY_SLUG,
            'image_path' => 'assets/images/catalog/delta-force-indonesia.webp',
            'image_thumb' => 'assets/images/catalog/thumbs/delta-force-indonesia.webp',
            'sort_order' => 19,
            'is_active' => true,
        ];

        $this->info(($apply ? '[APPLY]' : '[DRY-RUN]') . ' Provision kategori /produk/' . self::CATEGORY_SLUG);
        $this->line('  - category_exists: ' . ($existingCategory ? "yes (#{$existingCategory->id})" : 'no (akan dibuat)'));
        $this->line('  - label: ' . self::CATEGORY_LABEL . ' (country_code=NULL, tanpa globe/bendera)');

        if ($apply) {
            $category = DB::transaction(function () use ($existingCategory, $categoryPayload) {
                if ($existingCategory) {
                    $existingCategory->fill($categoryPayload);
                    $existingCategory->save();

                    return $existingCategory;
                }

                return ServiceCategory::create($categoryPayload);
            });
            $this->line("  - category_saved: #{$category->id} ({$category->slug})");
        } else {
            $category = $existingCategory;
        }

        if ($activateSkus) {
            $services = VipService::where('provider', VipService::PROVIDER_DIGIFLAZZ)
                ->whereIn('code', self::VERIFIED_GARENA_ID_SKUS)
                ->orderBy('price_basic')
                ->get();

            $this->line('  - matched_skus_in_db: ' . $services->count() . ' / ' . count(self::VERIFIED_GARENA_ID_SKUS));

            $activated = 0;
            $skipped = [];

            foreach ($services as $svc) {
                $sell = (int) $svc->sell_price;
                $cost = (int) $svc->price_basic;
                $margin = $sell - $cost;
                $type = mb_strtolower(trim((string) $svc->provider_type));

                $reasons = [];
                if ($svc->status !== 'available') {
                    $reasons[] = "status={$svc->status}";
                }
                if ($type !== 'garena') {
                    $reasons[] = "provider_type={$svc->provider_type}";
                }
                if (!$svc->unlimited_stock) {
                    $reasons[] = 'unlimited_stock=false';
                }
                if (!$svc->multi) {
                    $reasons[] = 'multi=false';
                }
                if ($cost <= 0 || $sell < $cost || $margin < 50) {
                    $reasons[] = "margin={$margin} (<50)";
                }

                if ($reasons !== []) {
                    $skipped[] = "{$svc->code}: " . implode(', ', $reasons);

                    continue;
                }

                if ($apply && $category) {
                    DB::transaction(function () use ($svc, $category) {
                        $meta = (array) ($svc->meta ?? []);
                        unset($meta['manual_deactivated'], $meta['auto_inactive'], $meta['review']);
                        $meta['region_group'] = 'indonesia';

                        $svc->category = self::CATEGORY_NAME;
                        $svc->country_scope = VipService::SCOPE_ID;
                        $svc->service_category_id = $category->id;
                        $svc->is_active = true;
                        $svc->meta = $meta;
                        $svc->save();
                    });
                }

                $activated++;
            }

            $this->line("  - qualified_skus: {$activated}");
            if ($skipped !== []) {
                foreach ($skipped as $reason) {
                    $this->warn("  - SKIPPED {$reason}");
                }
            }
        }

        if ($apply) {
            StorefrontController::forgetSearchIndexCache();
        }

        return self::SUCCESS;
    }
}
