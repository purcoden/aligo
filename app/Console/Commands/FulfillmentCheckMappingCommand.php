<?php

namespace App\Console\Commands;

use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Console\Command;

/**
 * Cocokkan config/fulfillment_results.php dengan database: kategori yang
 * dipetakan tetapi hilang atau berganti nama (id bergeser setelah rebuild/
 * sync), serta kategori aktif berbentuk "kode/voucher" atau token yang
 * belum punya pemetaan (jatuh ke STATUS_ONLY sehingga pelanggan tidak
 * melihat hasilnya). Read-only.
 */
class FulfillmentCheckMappingCommand extends Command
{
    protected $signature = 'fulfillment:check-mapping';

    protected $description = 'Cocokkan mapping hasil pesanan (config/fulfillment_results.php) dengan kategori di database';

    public function handle(): int
    {
        $problems = 0;
        $mapped   = (array) config('fulfillment_results.categories', []);
        $found    = ServiceCategory::query()->whereIn('id', array_keys($mapped))->get()->keyBy('id');

        foreach ($mapped as $id => $entry) {
            $category = $found->get($id);

            if ($category === null) {
                $this->warn("HILANG      #{$id} {$entry['name']} ({$entry['type']}): tidak ada di database");
                $problems++;
                continue;
            }

            if (mb_strtolower(trim((string) $category->name)) !== mb_strtolower(trim((string) $entry['name']))) {
                $this->warn("BEDA NAMA   #{$id} config=\"{$entry['name']}\" database=\"{$category->name}\" ({$entry['type']})");
                $problems++;
            }
        }

        $candidates = ServiceCategory::query()
            ->where('is_active', true)
            ->whereNotIn('id', array_keys($mapped))
            ->where(fn ($q) => $q->where('input_type', 'voucher_no_target')->orWhere('input_type', 'pln'))
            ->orderBy('id')
            ->get(['id', 'name', 'input_type']);

        foreach ($candidates as $category) {
            $this->warn("BELUM DIPETAKAN #{$category->id} {$category->name} (input_type {$category->input_type}): jatuh ke STATUS_ONLY");
            $problems++;
        }

        $viLog = VipService::query()->where('is_active', true)->where('code', 'like', '%VILOG%')->count();

        if ($viLog > 0) {
            $this->warn("VIA LOGIN   {$viLog} SKU aktif berkode VILOG (tidak pernah jadi hasil; pastikan tidak dijual)");
            $problems++;
        }

        $this->info($problems === 0
            ? 'Mapping cocok dengan database.'
            : "Selesai: {$problems} hal perlu dicek.");

        return $problems === 0 ? self::SUCCESS : self::FAILURE;
    }
}
