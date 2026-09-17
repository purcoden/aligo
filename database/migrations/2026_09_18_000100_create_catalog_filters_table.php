<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Filter katalog storefront (tab beranda), dikelola Admin — menggantikan
| config/catalog_groups.php sebagai sumber data tab (lihat App\Models\
| CatalogFilter, App\Http\Controllers\CatalogFilterController,
| StorefrontController::catalogTabs()).
|
| `key`      : slug internal stabil, dipakai storefront-home.js sebagai
|              data-tab="{key}" — bukan URL/SEO, jadi aman TIDAK diregenerasi
|              saat label diubah Admin (lihat App\Models\CatalogFilter).
| `is_system`: true untuk 3 filter default (GAME/STREAMING/VOUCHER) + fallback
|              LAINNYA — baris ini tidak boleh dihapus (lihat
|              CatalogFilterController::destroy()). Fallback LAINNYA (key
|              'lainnya') juga tidak boleh dinonaktifkan — kategori yang belum
|              di-assign Admin HARUS selalu punya tab tempat berlabuh, lihat
|              CatalogFilterController::toggle() & StorefrontController::
|              catalogTabs().
|
| 3 filter default + 1 fallback SENGAJA di-seed di migration ini (bukan
| lazy-create saat runtime) supaya "dibuat otomatis" berlaku sejak deploy,
| tanpa langkah manual tambahan. App\Models\CatalogFilter::ensureDefaults()
| tetap ada sebagai pengaman idempotent untuk skenario lain (mis. skema tes
| yang dibangun manual, bukan lewat migration ini).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_filters', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('label', 120);
            $table->unsignedInteger('sort_order')->default(1);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        $now = now();

        DB::table('catalog_filters')->insert([
            ['key' => 'game', 'label' => 'GAME', 'sort_order' => 1, 'is_active' => true, 'is_system' => true, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'streaming', 'label' => 'STREAMING', 'sort_order' => 2, 'is_active' => true, 'is_system' => true, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'voucher', 'label' => 'VOUCHER', 'sort_order' => 3, 'is_active' => true, 'is_system' => true, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'lainnya', 'label' => 'Lainnya', 'sort_order' => 9999, 'is_active' => true, 'is_system' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_filters');
    }
};
