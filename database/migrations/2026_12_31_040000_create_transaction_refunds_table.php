<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('transaction_refunds')) {
            return;
        }

        Schema::create('transaction_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vip_transaction_id')->constrained('vip_transactions')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('idempotency_key', 120)->unique();
            $table->string('mode', 16)->default('manual'); // manual (via WhatsApp)
            $table->string('status', 24)->default('pending')->index(); // pending | processing | refunded | failed
            $table->unsignedBigInteger('amount');
            $table->string('method', 64)->nullable();
            $table->string('reference', 120)->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('actor_name', 120)->nullable();
            $table->string('reason', 500);
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();

            $table->index(['vip_transaction_id', 'status']);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('transaction_refunds') && DB::table('transaction_refunds')->exists()) {
            throw new \RuntimeException(
                'Rollback ditolak: tabel transaction_refunds sudah berisi data audit refund. Rollback kode aplikasi saja tanpa menghapus tabel.'
            );
        }

        Schema::dropIfExists('transaction_refunds');
    }
};
