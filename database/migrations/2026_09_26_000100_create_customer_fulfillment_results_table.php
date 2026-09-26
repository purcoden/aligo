<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Hasil pesanan yang boleh dilihat pelanggan (token, kode, link, akses, ...).
|
| Terpisah dari vip_transactions.note, yang tetap menjadi catatan mentah
| provider untuk audit/admin dan TIDAK pernah dikirim ke pelanggan.
|
|   result_type    : STATUS_ONLY | TOKEN | CODE | ACCESS | LINK | ASSISTED
|                    (snapshot mapping saat pesanan selesai; perubahan katalog
|                    tidak mengubah tampilan pesanan lama)
|   state          : ready | unparsed | none
|   result_payload : JSON TERENKRIPSI (cast encrypted:array) — nilai berharga
|   rule           : id aturan mapping yang dipakai (audit, bukan rahasia)
|   notified_at    : email hasil sudah dikirim (idempotensi)
|
| Sengaja satu baris per transaksi (unique) dan ditulis sekali. Tidak ada
| foreign key karena skema dasar vip_transactions tidak dikelola migration
| repo ini.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_fulfillment_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vip_transaction_id')->unique();
            $table->string('result_type', 16);
            $table->string('state', 16);
            $table->longText('result_payload')->nullable();
            $table->string('rule', 32)->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_fulfillment_results');
    }
};
