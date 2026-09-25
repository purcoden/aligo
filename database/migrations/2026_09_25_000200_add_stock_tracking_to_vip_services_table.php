<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stok layanan game dari endpoint game-feature type=service-stock.
 *
 * Endpoint itu hanya menerima SATU kode layanan per request, sedangkan katalog
 * game berisi ~9.700 layanan — tidak mungkin ditarik utuh tiap beberapa menit
 * seperti katalog. Karena itu stok disimpan lokal dan diperbarui secara rotasi
 * (App\Services\Vipayment\StockSync), bukan sekali sapu.
 *
 * Tiga kolom, masing-masing punya alasan:
 *
 *   stock            Sisa unit. NULL BUKAN nol — NULL berarti tidak ada angka
 *                    dari provider. Storefront tidak boleh menulis "Habis"
 *                    untuk NULL.
 *   stock_supported  Apakah provider memang melacak stok untuk layanan ini.
 *                    NULL = belum pernah dicek (antrean penemuan), false =
 *                    provider menjawab result:false, true = ada angkanya.
 *                    Tanpa kolom ini, ~9.700 layanan topup yang memang tidak
 *                    berstok akan terus dipoll selamanya tanpa hasil.
 *   stock_checked_at Penentu urutan rotasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vip_services', function (Blueprint $table) {
            $table->integer('stock')->nullable()->after('status');
            $table->boolean('stock_supported')->nullable()->after('stock');
            $table->timestamp('stock_checked_at')->nullable()->after('stock_supported');

            // Antrean rotasi StockSync: saring per kind + is_active, lalu urut
            // stock_checked_at. stock_supported ikut karena ketiga tier antrean
            // (true / NULL / false) disaring lewat kolom itu.
            $table->index(
                ['kind', 'is_active', 'stock_supported', 'stock_checked_at'],
                'vip_services_stock_rotation_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('vip_services', function (Blueprint $table) {
            $table->dropIndex('vip_services_stock_rotation_index');
            $table->dropColumn(['stock', 'stock_supported', 'stock_checked_at']);
        });
    }
};
