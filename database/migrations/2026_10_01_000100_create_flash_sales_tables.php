<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Flash Sale: satu periode (flash_sales) berisi banyak item (flash_sale_items).
 *
 * Item TIDAK menyentuh vip_services: kolom sell_price di sana diturunkan dari
 * modal + margin (hook saving + ServiceCatalogSync::recalculateSellPrices),
 * jadi apa pun yang ditulis ke sana akan ditimpa sinkronisasi berikutnya.
 * Harga promo hidup di tabel ini dan baru "berlaku" saat OrderService::draft()
 * membekukannya ke vip_transactions.sell_price.
 *
 * sold_offset bukan penghitung: jumlah terjual yang SEBENARNYA dihitung dari
 * vip_transactions (lihat FlashSaleItem::soldCount()). Kolom ini hanya angka
 * awal/penyesuaian manual admin, ditambahkan ke hitungan nyata.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flash_sales', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'starts_at', 'ends_at']);
        });

        Schema::create('flash_sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flash_sale_id')->constrained('flash_sales')->cascadeOnDelete();
            $table->foreignId('vip_service_id')->constrained('vip_services')->cascadeOnDelete();
            $table->unsignedInteger('promo_price');
            $table->unsignedInteger('original_price');
            $table->unsignedInteger('quota');
            $table->unsignedInteger('sold_offset')->default(0);
            $table->unsignedInteger('sort_order')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['flash_sale_id', 'vip_service_id']);
            $table->index('vip_service_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flash_sale_items');
        Schema::dropIfExists('flash_sales');
    }
};
