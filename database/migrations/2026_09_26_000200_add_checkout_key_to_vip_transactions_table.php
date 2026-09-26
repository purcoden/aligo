<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Idempotency checkout: sha256 dari kunci acak yang dibuat browser untuk SATU
| aksi "Bayar". Unique, jadi permintaan ulang dengan kunci yang sama tidak
| pernah bisa membuat baris kedua — bahkan bila dua permintaan lolos bersamaan.
| Nullable: klien lama (API) tanpa kunci dan seluruh transaksi lama tak terpengaruh.
| Kunci dilepas (NULL) bila pesanan mati sebelum dibayar, supaya pelanggan
| boleh memesan lagi.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vip_transactions', function (Blueprint $table) {
            $table->string('checkout_key', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('vip_transactions', function (Blueprint $table) {
            $table->dropUnique(['checkout_key']);
            $table->dropColumn('checkout_key');
        });
    }
};
