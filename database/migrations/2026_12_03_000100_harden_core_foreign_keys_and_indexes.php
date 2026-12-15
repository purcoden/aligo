<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hardening integritas referensial (Foreign Key), unique constraint, dan index
 * pada 10 tabel inti hasil audit DATABASE-ARCHITECTURE-AUDIT.md.
 *
 * Dirancang additive, non-destruktif, dan kompatibel dengan MySQL 8.0,
 * MariaDB 10.11+, serta SQLite.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. vip_services: FK service_category_id + index katalog
        Schema::table('vip_services', function (Blueprint $table) {
            $table->foreign('service_category_id', 'fk_vip_services_category')
                ->references('id')->on('service_categories')
                ->nullOnDelete();
        });
        Schema::table('vip_services', function (Blueprint $table) {
            $table->index(['service_category_id', 'is_active'], 'idx_vip_services_cat_active');
        });

        // 2. vip_transactions: FK vip_service_id, customer_id, created_by + index created_at
        Schema::table('vip_transactions', function (Blueprint $table) {
            $table->foreign('vip_service_id', 'fk_vip_trx_service')
                ->references('id')->on('vip_services')
                ->nullOnDelete();
            $table->foreign('customer_id', 'fk_vip_trx_customer')
                ->references('id')->on('customers')
                ->nullOnDelete();
            $table->foreign('created_by', 'fk_vip_trx_creator')
                ->references('id')->on('users')
                ->nullOnDelete();
        });
        Schema::table('vip_transactions', function (Blueprint $table) {
            $table->index('created_at', 'idx_vip_trx_created_at');
        });

        // 3. service_categories: index urutan tampilan storefront per kind
        Schema::table('service_categories', function (Blueprint $table) {
            $table->index(['kind', 'is_active', 'sort_order'], 'idx_service_cat_kind_active_sort');
        });

        // 4. customer_fulfillment_results: FK vip_transaction_id
        Schema::table('customer_fulfillment_results', function (Blueprint $table) {
            $table->foreign('vip_transaction_id', 'fk_fulfillment_trx')
                ->references('id')->on('vip_transactions')
                ->cascadeOnDelete();
        });

        // 5. customer_email_verifications: FK customer_id
        Schema::table('customer_email_verifications', function (Blueprint $table) {
            $table->foreign('customer_id', 'fk_cust_verif_customer')
                ->references('id')->on('customers')
                ->cascadeOnDelete();
        });

        // 6. customers: index phone untuk login & rekonsiliasi tamu
        Schema::table('customers', function (Blueprint $table) {
            $table->index('phone', 'idx_customers_phone');
        });

        // 7. users: FK role_id
        Schema::table('users', function (Blueprint $table) {
            $table->foreign('role_id', 'fk_users_role')
                ->references('id')->on('roles')
                ->nullOnDelete();
        });

        // 8. role_permissions: FK role_id, module_id + unique (role_id, module_id)
        Schema::table('role_permissions', function (Blueprint $table) {
            $table->foreign('role_id', 'fk_role_perms_role')
                ->references('id')->on('roles')
                ->cascadeOnDelete();
            $table->foreign('module_id', 'fk_role_perms_module')
                ->references('id')->on('modules')
                ->cascadeOnDelete();
        });
        Schema::table('role_permissions', function (Blueprint $table) {
            $table->unique(['role_id', 'module_id'], 'uq_role_permissions_role_module');
        });

        // 9. banners: index tampilan beranda
        Schema::table('banners', function (Blueprint $table) {
            $table->index(['is_active', 'priority'], 'idx_banners_active_priority');
        });

        // 10. activity_logs: FK user_id + index (user_id, created_at)
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->foreign('user_id', 'fk_activity_logs_user')
                ->references('id')->on('users')
                ->nullOnDelete();
        });
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->index(['user_id', 'created_at'], 'idx_activity_logs_user_created');
        });
    }

    public function down(): void
    {
        $isSqlite = Schema::getConnection()->getDriverName() === 'sqlite';

        // Urutan penting di MySQL/MariaDB: FOREIGN KEY harus dihapus SEBELUM index yang
        // menopangnya (error 1553 "needed in a foreign key constraint" bila terbalik).
        // Fase 1: semua foreign key.
        Schema::table('activity_logs', fn (Blueprint $t) => $t->dropForeign($isSqlite ? ['user_id'] : 'fk_activity_logs_user'));

        Schema::table('role_permissions', function (Blueprint $t) use ($isSqlite) {
            $t->dropForeign($isSqlite ? ['role_id'] : 'fk_role_perms_role');
            $t->dropForeign($isSqlite ? ['module_id'] : 'fk_role_perms_module');
        });

        Schema::table('users', fn (Blueprint $t) => $t->dropForeign($isSqlite ? ['role_id'] : 'fk_users_role'));
        Schema::table('customer_email_verifications', fn (Blueprint $t) => $t->dropForeign($isSqlite ? ['customer_id'] : 'fk_cust_verif_customer'));
        Schema::table('customer_fulfillment_results', fn (Blueprint $t) => $t->dropForeign($isSqlite ? ['vip_transaction_id'] : 'fk_fulfillment_trx'));

        Schema::table('vip_transactions', function (Blueprint $t) use ($isSqlite) {
            $t->dropForeign($isSqlite ? ['vip_service_id'] : 'fk_vip_trx_service');
            $t->dropForeign($isSqlite ? ['customer_id'] : 'fk_vip_trx_customer');
            $t->dropForeign($isSqlite ? ['created_by'] : 'fk_vip_trx_creator');
        });

        Schema::table('vip_services', fn (Blueprint $t) => $t->dropForeign($isSqlite ? ['service_category_id'] : 'fk_vip_services_category'));

        // Fase 2: index dan unique.
        Schema::table('activity_logs', fn (Blueprint $t) => $t->dropIndex('idx_activity_logs_user_created'));
        Schema::table('banners', fn (Blueprint $t) => $t->dropIndex('idx_banners_active_priority'));
        Schema::table('role_permissions', fn (Blueprint $t) => $t->dropUnique('uq_role_permissions_role_module'));
        Schema::table('customers', fn (Blueprint $t) => $t->dropIndex('idx_customers_phone'));
        Schema::table('service_categories', fn (Blueprint $t) => $t->dropIndex('idx_service_cat_kind_active_sort'));
        Schema::table('vip_transactions', fn (Blueprint $t) => $t->dropIndex('idx_vip_trx_created_at'));
        Schema::table('vip_services', fn (Blueprint $t) => $t->dropIndex('idx_vip_services_cat_active'));
    }
};
