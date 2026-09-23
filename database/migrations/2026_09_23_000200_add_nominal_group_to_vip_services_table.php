<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Pengelompokan nominal di halaman /produk/{slug} untuk kind='game' (mis.
| "Diamonds" vs "Weekly Diamond Pass" vs "Monthly Bundle"). Provider tidak
| mengirim field ini untuk kind game (beda dengan meta->type pada prepaid),
| jadi diisi lewat heuristik nama saat sync (lihat ServiceCatalogSync) dan
| BUKAN bagian dari VipService::SYNCABLE — sekali admin override manual dari
| panel, nilainya tidak tertimpa oleh sinkronisasi berikutnya.
|
| NULL berarti "grup reguler" (default, tanpa heading khusus di storefront).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vip_services', function (Blueprint $table) {
            $table->string('nominal_group', 60)
                ->nullable()
                ->after('input_type');
        });
    }

    public function down(): void
    {
        Schema::table('vip_services', function (Blueprint $table) {
            $table->dropColumn('nominal_group');
        });
    }
};
