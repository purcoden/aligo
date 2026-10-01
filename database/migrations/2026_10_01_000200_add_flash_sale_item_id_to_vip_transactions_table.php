<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pesanan yang memakai harga Flash Sale menyimpan item-nya. Kolom ini sekaligus
 * dasar hitungan kuota (FlashSaleItem::soldCount()): hanya pesanan "hidup"
 * yang menahan kuota, jadi pesanan kedaluwarsa/gagal/dibatalkan/dihapus
 * otomatis melepaskannya tanpa kode pelepasan terpisah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vip_transactions', function (Blueprint $table) {
            $table->foreignId('flash_sale_item_id')->nullable()->after('vip_service_id')
                ->constrained('flash_sale_items')->nullOnDelete();

            $table->index(['flash_sale_item_id', 'payment_status', 'status'], 'vip_transactions_flash_quota_index');
        });
    }

    public function down(): void
    {
        Schema::table('vip_transactions', function (Blueprint $table) {
            // Urutan wajib: FK dulu (index ini dipakai FK, MariaDB menolak dengan error 1553
            // bila index dihapus lebih dulu), lalu index, lalu kolom.
            $table->dropForeign(['flash_sale_item_id']);
            $table->dropIndex('vip_transactions_flash_quota_index');
            $table->dropColumn('flash_sale_item_id');
        });
    }
};
