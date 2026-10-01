<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jatah "1 IP = 1 pembelian" per Flash Sale (periode).
 *
 * Satu baris = IP (di-hash HMAC, bukan IP mentah) yang sudah mengambil harga promo
 * di sebuah Flash Sale. UNIQUE (flash_sale_id, ip_hash) adalah penjaga atomiknya:
 * dua checkout bersamaan dari IP yang sama tidak bisa sama-sama menulis baris ini.
 *
 * Baris tidak dihapus ketika pesanannya mati. Apakah jatah masih terpakai ditentukan
 * dari pesanan yang ditunjuk (vip_transaction_id) — sama dengan himpunan pesanan
 * yang menahan kuota (VipTransaction::scopeHoldingFlashQuota) — jadi pesanan yang
 * kedaluwarsa/gagal/dibatalkan/dihapus (nullOnDelete) melepaskan jatah IP tanpa
 * hook pelepasan; baris lamanya dipakai ulang oleh pembelian berikutnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flash_sale_ip_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flash_sale_id')->constrained('flash_sales')->cascadeOnDelete();
            $table->char('ip_hash', 64);
            $table->foreignId('vip_transaction_id')->nullable()->constrained('vip_transactions')->nullOnDelete();
            $table->timestamps();

            $table->unique(['flash_sale_id', 'ip_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flash_sale_ip_claims');
    }
};
