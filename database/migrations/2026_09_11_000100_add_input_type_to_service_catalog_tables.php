<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Fondasi sistem "Data Tujuan": menandai kebutuhan input customer per
| kategori/SKU tanpa menebak dari nama produk atau note provider.
|
|   service_categories.input_type  -> default / source of truth per kategori
|   vip_services.input_type        -> override opsional untuk SKU yang butuh
|                                     input berbeda di dalam kategori yang sama
|                                     (mis. satu kategori berisi produk topup
|                                     via User ID sekaligus produk kode voucher)
|
| Migration ini HANYA menambah kolom. Semua nilai dibiarkan NULL — klasifikasi
| diisi terpisah, bukan di sini. server_options yang sudah ada tidak disentuh.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_categories', function (Blueprint $table) {
            $table->string('input_type', 64)
                ->nullable()
                ->after('server_options');
        });

        Schema::table('vip_services', function (Blueprint $table) {
            $table->string('input_type', 64)
                ->nullable()
                ->after('meta');
        });
    }

    public function down(): void
    {
        Schema::table('service_categories', function (Blueprint $table) {
            $table->dropColumn('input_type');
        });

        Schema::table('vip_services', function (Blueprint $table) {
            $table->dropColumn('input_type');
        });
    }
};
