<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Assignment kategori -> filter katalog (satu kategori = satu filter, sama
| seperti pemetaan grup lama di config/catalog_groups.php, hanya sekarang
| disimpan sebagai data, bukan dihitung dari config setiap request).
|
| NULL = belum di-assign Admin. TIDAK diisi otomatis di sini — backfill data
| lama dilakukan terpisah lewat `php artisan catalog-filters:backfill`
| (idempotent, ada --dry-run) supaya migration ini murni skema, bisa
| di-rollback tanpa kehilangan data hasil backfill dari proses lain.
|
| nullOnDelete: menghapus sebuah catalog_filters (filter custom — filter
| default/fallback tidak bisa dihapus, lihat CatalogFilterController) tidak
| boleh menghapus/mengunci kategori manapun; kategori itu otomatis kembali
| ke status "belum di-assign" dan jatuh ke tab fallback Lainnya.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_categories', function (Blueprint $table) {
            $table->foreignId('catalog_filter_id')->nullable()->after('input_type')
                ->constrained('catalog_filters')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('service_categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('catalog_filter_id');
        });
    }
};
