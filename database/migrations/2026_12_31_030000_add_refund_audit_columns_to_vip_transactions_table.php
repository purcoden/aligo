<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vip_transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('vip_transactions', 'refund_status')) {
                $table->string('refund_status', 24)->default('none')->after('payment_status')->index();
            }
            if (! Schema::hasColumn('vip_transactions', 'refund_mode')) {
                $table->string('refund_mode', 16)->nullable()->after('refund_status');
            }
            if (! Schema::hasColumn('vip_transactions', 'refund_amount')) {
                $table->unsignedBigInteger('refund_amount')->nullable()->after('refund_mode');
            }
            if (! Schema::hasColumn('vip_transactions', 'refunded_at')) {
                $table->timestamp('refunded_at')->nullable()->after('refund_amount');
            }
            if (! Schema::hasColumn('vip_transactions', 'refund_method')) {
                $table->string('refund_method', 64)->nullable()->after('refunded_at');
            }
            if (! Schema::hasColumn('vip_transactions', 'refund_reference')) {
                $table->string('refund_reference', 120)->nullable()->after('refund_method');
            }
            if (! Schema::hasColumn('vip_transactions', 'refunded_by')) {
                $table->unsignedBigInteger('refunded_by')->nullable()->after('refund_reference');
            }
            if (! Schema::hasColumn('vip_transactions', 'refund_actor_name')) {
                $table->string('refund_actor_name', 120)->nullable()->after('refunded_by');
            }
            if (! Schema::hasColumn('vip_transactions', 'refund_reason')) {
                $table->string('refund_reason', 500)->nullable()->after('refund_actor_name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('vip_transactions', function (Blueprint $table) {
            $cols = array_values(array_filter([
                'refund_status',
                'refund_mode',
                'refund_amount',
                'refunded_at',
                'refund_method',
                'refund_reference',
                'refunded_by',
                'refund_actor_name',
                'refund_reason',
            ], fn (string $c) => Schema::hasColumn('vip_transactions', $c)));

            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
