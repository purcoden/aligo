<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * original_price menyesatkan: kolom ini hanya harga coret marketing, BUKAN harga jual
 * normal produk (itu vip_services.sell_price). Hanya ganti nama; data tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('flash_sale_items', 'original_price')) {
            Schema::table('flash_sale_items', function (Blueprint $table) {
                $table->renameColumn('original_price', 'compare_at_price');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('flash_sale_items', 'compare_at_price')) {
            Schema::table('flash_sale_items', function (Blueprint $table) {
                $table->renameColumn('compare_at_price', 'original_price');
            });
        }
    }
};
