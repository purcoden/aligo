<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
|--------------------------------------------------------------------------
| Indeks (payment_status, trx_id) pada vip_transactions
|--------------------------------------------------------------------------
|
| Reconciler::reconcilePaidUnfulfilled() (tiap 5 menit) mencari pesanan yang
| sudah lunas tetapi belum sampai ke provider:
|
|   WHERE payment_status = 'paid' AND trx_id IS NULL AND status IN (...)
|
| Indeks yang ada hanya (payment_status, created_at), sehingga MySQL membaca
| SEMUA baris 'paid' sepanjang riwayat lalu menyaring trx_id satu per satu —
| biayanya tumbuh bersama jumlah pesanan lunas padahal hasilnya hampir selalu
| kosong. Dengan (payment_status, trx_id) pencarian langsung ke rentang
| trx_id IS NULL di dalam payment_status = 'paid'.
|
| Aman untuk production: tanpa backfill; ADD INDEX InnoDB (MySQL 8) berjalan
| online tanpa mengunci tulis. Tulisan bertambah dua pembaruan indeks per
| transaksi (payment_status berubah, trx_id terisi) — kecil.
*/
return new class extends Migration
{
    private const INDEX = 'vip_transactions_payment_status_trx_id_index';

    public function up(): void
    {
        if (Schema::hasIndex('vip_transactions', self::INDEX)) {
            return;
        }

        Schema::table('vip_transactions', function (Blueprint $table) {
            $table->index(['payment_status', 'trx_id'], self::INDEX);
        });
    }

    public function down(): void
    {
        if (!Schema::hasIndex('vip_transactions', self::INDEX)) {
            return;
        }

        Schema::table('vip_transactions', function (Blueprint $table) {
            $table->dropIndex(self::INDEX);
        });
    }
};
