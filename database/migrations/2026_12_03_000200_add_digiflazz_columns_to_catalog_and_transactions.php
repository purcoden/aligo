<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ekstensi kolom additive untuk kesiapan provider DIGIFLAZZ pada:
 *  - service_categories (provider_brand untuk auto-mapping)
 *  - vip_services (multi-provider SKU, atribut cut-off, stock, status buyer/seller)
 *  - vip_transactions (provider, provider_ref_id unik/idempotent, rc, sn, saldo)
 *
 * Seluruh data lama & snapshot transaksi tetap utuh tanpa perubahan destruktif.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_categories', function (Blueprint $table) {
            $table->string('provider_brand', 120)->nullable()->after('name');
            $table->index('provider_brand', 'idx_service_cat_provider_brand');
        });

        Schema::table('vip_services', function (Blueprint $table) {
            $table->string('provider', 32)->default('vipayment')->after('kind');
            $table->string('provider_category', 120)->nullable()->after('category');
            $table->string('provider_type', 64)->nullable()->after('provider_category');
            $table->string('seller_name', 120)->nullable()->after('provider_type');
            $table->boolean('multi')->default(true)->after('stock_checked_at');
            $table->boolean('unlimited_stock')->default(true)->after('multi');
            $table->boolean('buyer_product_status')->default(true)->after('unlimited_stock');
            $table->boolean('seller_product_status')->default(true)->after('buyer_product_status');
            $table->string('start_cut_off', 10)->nullable()->after('seller_product_status');
            $table->string('end_cut_off', 10)->nullable()->after('start_cut_off');

            // Ganti unique tunggal `code` menjadi composite unique (`provider`, `code`)
            // agar SKU Digiflazz & provider lain tidak pernah saling menabrak.
            $table->dropUnique('vip_services_code_unique');
            $table->unique(['provider', 'code'], 'uq_vip_services_provider_code');
            $table->index(['provider', 'is_active', 'status'], 'idx_vip_services_provider_status');
        });

        Schema::table('vip_transactions', function (Blueprint $table) {
            $table->string('provider', 32)->default('vipayment')->after('kind');
            $table->string('provider_ref_id', 64)->nullable()->after('trx_id');
            $table->string('provider_rc', 16)->nullable()->after('provider_ref_id');
            $table->text('provider_sn')->nullable()->after('provider_rc');
            $table->text('provider_message')->nullable()->after('provider_sn');
            $table->unsignedBigInteger('buyer_last_saldo')->nullable()->after('provider_message');

            $table->unique('provider_ref_id', 'uq_vip_trx_provider_ref_id');
            $table->index(['provider', 'status'], 'idx_vip_trx_provider_status');
        });
    }

    public function down(): void
    {
        Schema::table('vip_transactions', function (Blueprint $table) {
            $table->dropUnique('uq_vip_trx_provider_ref_id');
            $table->dropIndex('idx_vip_trx_provider_status');
        });
        Schema::table('vip_transactions', function (Blueprint $table) {
            $table->dropColumn([
                'provider',
                'provider_ref_id',
                'provider_rc',
                'provider_sn',
                'provider_message',
                'buyer_last_saldo',
            ]);
        });

        Schema::table('vip_services', function (Blueprint $table) {
            $table->dropUnique('uq_vip_services_provider_code');
            $table->dropIndex('idx_vip_services_provider_status');
        });
        Schema::table('vip_services', function (Blueprint $table) {
            $table->dropColumn([
                'end_cut_off',
                'start_cut_off',
                'seller_product_status',
                'buyer_product_status',
                'unlimited_stock',
                'multi',
                'seller_name',
                'provider_type',
                'provider_category',
                'provider',
            ]);
        });
        Schema::table('vip_services', function (Blueprint $table) {
            $table->unique('code', 'vip_services_code_unique');
        });

        Schema::table('service_categories', function (Blueprint $table) {
            $table->dropIndex('idx_service_cat_provider_brand');
        });
        Schema::table('service_categories', function (Blueprint $table) {
            $table->dropColumn('provider_brand');
        });
    }
};
