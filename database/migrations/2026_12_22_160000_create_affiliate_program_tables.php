<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliate_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_enabled')->default(true);
            $table->decimal('commission_percent', 5, 2)->default(20.00);
            $table->unsignedBigInteger('min_margin_rupiah')->default(200);
            $table->unsignedInteger('clearance_hours')->default(24);
            $table->unsignedBigInteger('min_withdrawal_rupiah')->default(25000);
            $table->unsignedInteger('attribution_days')->default(30);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('affiliate_settings')->insert([
            'is_enabled'            => true,
            'commission_percent'    => 20.00,
            'min_margin_rupiah'     => 200,
            'clearance_hours'       => 24,
            'min_withdrawal_rupiah' => 25000,
            'attribution_days'      => 30,
            'created_at'            => now(),
            'updated_at'            => now(),
        ]);

        Schema::create('affiliates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->unique()->constrained('customers')->cascadeOnDelete();
            $table->string('referral_code', 24)->unique();
            $table->string('status', 20)->default('active')->index(); // active, suspended, disabled
            $table->timestamp('terms_accepted_at');
            $table->unsignedBigInteger('clicks_count')->default(0);
            $table->string('payout_channel', 60)->nullable();
            $table->string('payout_account_number', 60)->nullable();
            $table->string('payout_account_name', 120)->nullable();
            $table->string('disabled_reason', 255)->nullable();
            $table->timestamp('disabled_at')->nullable();
            $table->foreignId('disabled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->foreignId('referred_by_affiliate_id')->nullable()->after('is_active')
                ->constrained('affiliates')->nullOnDelete();
            $table->string('referred_by_code', 24)->nullable()->after('referred_by_affiliate_id');
            $table->timestamp('referred_at')->nullable()->after('referred_by_code');
        });

        Schema::table('vip_transactions', function (Blueprint $table) {
            $table->foreignId('affiliate_id')->nullable()->after('customer_id')
                ->constrained('affiliates')->nullOnDelete();
            $table->string('referral_code_snapshot', 24)->nullable()->after('affiliate_id');
            $table->integer('margin_snapshot')->nullable()->after('sell_price');
        });

        Schema::create('affiliate_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_id')->constrained('affiliates')->cascadeOnDelete();
            $table->foreignId('vip_transaction_id')->constrained('vip_transactions')->cascadeOnDelete();
            $table->foreignId('referred_customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('entry_type', 20); // credit, reversal
            $table->string('status', 30)->index(); // pending_clearance, available, reversed, canceled
            $table->integer('sell_price_snapshot');
            $table->integer('cost_price_snapshot');
            $table->integer('margin_snapshot');
            $table->decimal('commission_percent_snapshot', 5, 2);
            $table->integer('amount'); // positif untuk credit, negatif untuk reversal
            $table->timestamp('available_at')->nullable()->index();
            $table->timestamp('cleared_at')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reason', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['vip_transaction_id', 'entry_type'], 'aff_comm_tx_entry_unique');
            $table->index(['affiliate_id', 'status']);
        });

        Schema::create('affiliate_payouts', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 32)->unique();
            $table->foreignId('affiliate_id')->constrained('affiliates')->cascadeOnDelete();
            $table->unsignedInteger('amount');
            $table->string('status', 20)->default('pending')->index(); // pending, approved, rejected
            $table->string('payout_channel', 60);
            $table->string('payout_account_number', 60);
            $table->string('payout_account_name', 120);
            $table->string('payment_reference', 120)->nullable();
            $table->text('admin_note')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['affiliate_id', 'status']);
        });

        Schema::create('affiliate_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_id')->nullable()->constrained('affiliates')->nullOnDelete();
            $table->string('actor_type', 20); // customer, admin, system
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action', 80)->index();
            $table->string('description', 255);
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_audit_logs');
        Schema::dropIfExists('affiliate_payouts');
        Schema::dropIfExists('affiliate_commissions');

        Schema::table('vip_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('affiliate_id');
            $table->dropColumn(['referral_code_snapshot', 'margin_snapshot']);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('referred_by_affiliate_id');
            $table->dropColumn(['referred_by_code', 'referred_at']);
        });

        Schema::dropIfExists('affiliates');
        Schema::dropIfExists('affiliate_settings');
    }
};
