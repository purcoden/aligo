<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Nama penerbit/brand ("Moonton", "Garena", "Tencent Games") yang tampil
| sebagai baris kedua kartu Populer di storefront.
|
| Tidak diambil dari API VIP Reseller karena katalog mereka tidak memuat
| informasi ini — kolom `category` hanya berisi nama gamenya. Jadi ini murni
| data yang diisi admin, dan dibiarkan kosong tidak merusak apa pun: kartu
| jatuh ke label katalog ("Topup Game", "Social Media", "Pulsa & Lainnya").
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_categories', function (Blueprint $table) {
            $table->string('publisher', 120)->nullable()->after('label');
        });
    }

    public function down(): void
    {
        Schema::table('service_categories', function (Blueprint $table) {
            $table->dropColumn('publisher');
        });
    }
};
