<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('affiliates', function (Blueprint $table) {
            if (! Schema::hasColumn('affiliates', 'payout_hold')) {
                $table->boolean('payout_hold')->default(false)->after('status')->index();
            }
            if (! Schema::hasColumn('affiliates', 'payout_hold_reason')) {
                $table->string('payout_hold_reason', 255)->nullable()->after('payout_hold');
            }
            if (! Schema::hasColumn('affiliates', 'payout_held_at')) {
                $table->timestamp('payout_held_at')->nullable()->after('payout_hold_reason');
            }
            if (! Schema::hasColumn('affiliates', 'payout_hold_resolved_at')) {
                $table->timestamp('payout_hold_resolved_at')->nullable()->after('payout_held_at');
            }
            if (! Schema::hasColumn('affiliates', 'payout_hold_resolved_by')) {
                $table->foreignId('payout_hold_resolved_by')->nullable()->after('payout_hold_resolved_at')
                    ->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('affiliates', 'payout_hold_resolution_note')) {
                $table->string('payout_hold_resolution_note', 500)->nullable()->after('payout_hold_resolved_by');
            }
        });

        if (! Schema::hasTable('affiliate_deficit_adjustments')) {
            Schema::create('affiliate_deficit_adjustments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('affiliate_id')->constrained('affiliates')->cascadeOnDelete();
                $table->foreignId('vip_transaction_id')->unique()->constrained('vip_transactions')->cascadeOnDelete();
                $table->foreignId('affiliate_commission_id')->nullable()->constrained('affiliate_commissions')->nullOnDelete();
                $table->unsignedInteger('deficit_amount');
                $table->string('reason', 255);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['affiliate_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_deficit_adjustments');

        Schema::table('affiliates', function (Blueprint $table) {
            if (Schema::hasColumn('affiliates', 'payout_hold_resolved_by')) {
                $table->dropConstrainedForeignId('payout_hold_resolved_by');
            }
            $drop = array_values(array_filter([
                'payout_hold',
                'payout_hold_reason',
                'payout_held_at',
                'payout_hold_resolved_at',
                'payout_hold_resolution_note',
            ], fn (string $col) => Schema::hasColumn('affiliates', $col)));

            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
