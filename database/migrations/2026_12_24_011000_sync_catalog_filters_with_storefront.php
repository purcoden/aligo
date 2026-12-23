<?php

use App\Models\ServiceCategory;
use App\Support\CatalogGroups;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $canonical = [
            ['key' => 'semua',          'label' => 'Semua',             'sort_order' => 1],
            ['key' => 'game',           'label' => 'Game',              'sort_order' => 2],
            ['key' => 'e-wallet',       'label' => 'E-Wallet',          'sort_order' => 3],
            ['key' => 'internet-pulsa', 'label' => 'Internet & Pulsa',  'sort_order' => 4],
            ['key' => 'layanan',        'label' => 'Voucher & Layanan', 'sort_order' => 5],
        ];

        $now = now();
        $filterIds = [];

        foreach ($canonical as $row) {
            $existing = DB::table('catalog_filters')->where('key', $row['key'])->first();
            if ($existing) {
                DB::table('catalog_filters')->where('id', $existing->id)->update([
                    'label'      => $row['label'],
                    'sort_order' => $row['sort_order'],
                    'is_active'  => true,
                    'is_system'  => true,
                    'updated_at' => $now,
                ]);
                $filterIds[$row['key']] = (int) $existing->id;
            } else {
                $filterIds[$row['key']] = (int) DB::table('catalog_filters')->insertGetId([
                    'key'        => $row['key'],
                    'label'      => $row['label'],
                    'sort_order' => $row['sort_order'],
                    'is_active'  => true,
                    'is_system'  => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // Petakan seluruh service_categories ke 4 filter katalog utama (tanpa "semua").
        $categories = ServiceCategory::query()->get();
        if ($categories->isNotEmpty()) {
            $assigned = app(CatalogGroups::class)->assign($categories);
            $fallbackId = $filterIds['layanan'];

            foreach ($categories as $category) {
                $keys = $assigned[$category->id] ?? ['layanan'];
                $primaryKey = $keys[0] ?? 'layanan';
                $targetId = $filterIds[$primaryKey] ?? $fallbackId;

                DB::table('service_categories')
                    ->where('id', $category->id)
                    ->update(['catalog_filter_id' => $targetId]);
            }
        }

        // Hapus filter lama yang tidak lagi digunakan (kategori sudah dipindahkan di atas).
        DB::table('catalog_filters')
            ->whereNotIn('key', array_keys($filterIds))
            ->delete();
    }

    public function down(): void
    {
        // Reversible no-op: data filter lama tidak perlu dihidupkan kembali secara destruktif.
    }
};
