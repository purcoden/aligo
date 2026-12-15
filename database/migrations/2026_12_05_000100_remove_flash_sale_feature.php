<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menghapus struktur database khusus fitur Flash Sale (fitur sudah dihapus dari kode).
 *
 * YANG DIHAPUS
 *  - kolom vip_transactions.flash_sale_item_id (+ FK dan indeks kuota)
 *  - tabel flash_sale_ip_claims, flash_sale_items, flash_sales
 *  - baris modul admin 'flash-sales' di tabel `modules` beserta turunannya di `role_permissions`
 *
 * YANG TIDAK DISENTUH
 *  - baris vip_transactions (riwayat pelanggan). Harga promo yang dibayar sudah tersimpan di
 *    sell_price, dan snapshot promonya tetap ada di kolom JSON meta.flash_sale — hanya
 *    kolom penunjuk ke item promo yang hilang.
 *
 * ROLLBACK (down) membuat ulang STRUKTUR yang sama (kosong). Data promo (jadwal, item, klaim IP)
 * dan penunjuk flash_sale_item_id TIDAK dapat dipulihkan — cadangkan database sebelum migrate di
 * lingkungan yang datanya penting. Migration ini tidak dijalankan otomatis terhadap production.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('vip_transactions', 'flash_sale_item_id')) {
            Schema::table('vip_transactions', function (Blueprint $table) {
                // Urutan wajib (MariaDB error 1553): FK, lalu indeks, lalu kolom.
                $table->dropForeign(['flash_sale_item_id']);
                $table->dropIndex('vip_transactions_flash_quota_index');
                $table->dropColumn('flash_sale_item_id');
            });
        }

        Schema::dropIfExists('flash_sale_ip_claims');
        Schema::dropIfExists('flash_sale_items');
        Schema::dropIfExists('flash_sales');

        if (Schema::hasTable('modules')) {
            $ids = DB::table('modules')->where('slug', 'flash-sales')->pluck('id');

            if ($ids->isNotEmpty()) {
                if (Schema::hasTable('role_permissions')) {
                    DB::table('role_permissions')->whereIn('module_id', $ids)->delete();
                }

                DB::table('modules')->whereIn('id', $ids)->delete();
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('flash_sales')) {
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
        }

        if (! Schema::hasTable('flash_sale_items')) {
            Schema::create('flash_sale_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('flash_sale_id')->constrained('flash_sales')->cascadeOnDelete();
                $table->foreignId('vip_service_id')->constrained('vip_services')->cascadeOnDelete();
                $table->unsignedInteger('promo_price');
                $table->unsignedInteger('compare_at_price');
                $table->unsignedInteger('quota');
                $table->unsignedInteger('sold_offset')->default(0);
                $table->unsignedInteger('sort_order')->default(1);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['flash_sale_id', 'vip_service_id']);
                $table->index('vip_service_id');
            });
        }

        if (! Schema::hasTable('flash_sale_ip_claims')) {
            Schema::create('flash_sale_ip_claims', function (Blueprint $table) {
                $table->id();
                $table->foreignId('flash_sale_id')->constrained('flash_sales')->cascadeOnDelete();
                $table->char('ip_hash', 64);
                $table->foreignId('vip_transaction_id')->nullable()->constrained('vip_transactions')->nullOnDelete();
                $table->timestamps();

                $table->unique(['flash_sale_id', 'ip_hash']);
            });
        }

        if (! Schema::hasColumn('vip_transactions', 'flash_sale_item_id')) {
            Schema::table('vip_transactions', function (Blueprint $table) {
                $table->foreignId('flash_sale_item_id')->nullable()->after('vip_service_id')
                    ->constrained('flash_sale_items')->nullOnDelete();

                $table->index(['flash_sale_item_id', 'payment_status', 'status'], 'vip_transactions_flash_quota_index');
            });
        }

        if (Schema::hasTable('modules') && ! DB::table('modules')->where('slug', 'flash-sales')->exists()) {
            DB::table('modules')->insert(['name' => 'Flash Sales', 'slug' => 'flash-sales', 'created_at' => now(), 'updated_at' => now()]);
        }
    }
};
