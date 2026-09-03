<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Daftar pilihan server yang tampil sebagai dropdown di halaman produk.
|
| Tidak bisa diambil dari kolom `vip_services.server` — itu indeks server
| internal VIP Reseller (Mobile Legends punya 54 nilai berbeda untuk katalog
| yang sama), bukan server tempat pemain bermain.
|
| Isinya satu baris per pilihan, dengan format:
|
|     Label|nilai      -> label ditampilkan, nilai dikirim sebagai zone
|     Asia             -> label dan nilai sama
|
| Dibiarkan kosong berarti kolom Server jadi isian teks bebas. Itu yang benar
| untuk game seperti Mobile Legends, yang zone-nya nomor unik milik tiap akun
| dan tidak mungkin didaftar sebagai pilihan.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_categories', function (Blueprint $table) {
            $table->text('server_options')->nullable()->after('publisher');
        });
    }

    public function down(): void
    {
        Schema::table('service_categories', function (Blueprint $table) {
            $table->dropColumn('server_options');
        });
    }
};
