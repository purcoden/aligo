<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel audit & monitoring baru untuk kesiapan Digiflazz & operasi production:
 *  1. provider_webhook_logs  — audit trail & idempotency callback Digiflazz
 *  2. provider_balance_logs  — riwayat saldo deposit provider
 *  3. service_price_histories — audit perubahan harga modal & jual tiap sync
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_webhook_logs', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32)->default('digiflazz');
            $table->foreignId('vip_transaction_id')
                ->nullable()
                ->constrained('vip_transactions')
                ->nullOnDelete();
            $table->string('ref_id', 64)->nullable();
            $table->string('trx_id', 64)->nullable();
            $table->string('buyer_sku_code', 64)->nullable();
            $table->string('customer_no', 120)->nullable();
            $table->string('status', 32)->nullable();
            $table->string('rc', 16)->nullable();
            $table->text('sn')->nullable();
            $table->unsignedBigInteger('buyer_last_saldo')->nullable();
            $table->string('signature_header', 128)->nullable();
            $table->boolean('signature_valid')->default(false);
            $table->boolean('applied')->default(false);
            $table->string('note', 255)->nullable();
            $table->json('payload');
            $table->string('ip', 45)->nullable();
            $table->timestamps();

            $table->index(['provider', 'ref_id'], 'idx_prov_wh_provider_ref');
            $table->index(['applied', 'created_at'], 'idx_prov_wh_applied_created');
            $table->index('trx_id', 'idx_prov_wh_trx_id');
        });

        Schema::create('provider_balance_logs', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32)->default('digiflazz');
            $table->string('source', 32); // deposit_check | transaction_response | webhook
            $table->unsignedBigInteger('balance_before')->nullable();
            $table->unsignedBigInteger('balance_after');
            $table->foreignId('vip_transaction_id')
                ->nullable()
                ->constrained('vip_transactions')
                ->nullOnDelete();
            $table->dateTime('checked_at');
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['provider', 'checked_at'], 'idx_prov_bal_provider_checked');
        });

        Schema::create('service_price_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vip_service_id')
                ->constrained('vip_services')
                ->cascadeOnDelete();
            $table->string('provider', 32)->default('digiflazz');
            $table->unsignedInteger('old_cost')->default(0);
            $table->unsignedInteger('new_cost')->default(0);
            $table->unsignedInteger('old_sell')->default(0);
            $table->unsignedInteger('new_sell')->default(0);
            $table->dateTime('synced_at');
            $table->timestamps();

            $table->index(['vip_service_id', 'synced_at'], 'idx_price_hist_service_synced');
            $table->index(['provider', 'synced_at'], 'idx_price_hist_provider_synced');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_price_histories');
        Schema::dropIfExists('provider_balance_logs');
        Schema::dropIfExists('provider_webhook_logs');
    }
};
