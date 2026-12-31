<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vip_transactions')) {
            Schema::table('vip_transactions', function (Blueprint $table) {
                if (!Schema::hasColumn('vip_transactions', 'recovery_status')) {
                    $table->string('recovery_status', 40)->nullable()->index()->after('refund_status');
                }
                if (!Schema::hasColumn('vip_transactions', 'recovery_attempts')) {
                    $table->unsignedSmallInteger('recovery_attempts')->default(0)->after('recovery_status');
                }
                if (!Schema::hasColumn('vip_transactions', 'recovery_failed_at')) {
                    $table->timestamp('recovery_failed_at')->nullable()->index()->after('recovery_attempts');
                }
                if (!Schema::hasColumn('vip_transactions', 'recovery_last_attempt_at')) {
                    $table->timestamp('recovery_last_attempt_at')->nullable()->after('recovery_failed_at');
                }
                if (!Schema::hasColumn('vip_transactions', 'recovery_last_error')) {
                    $table->string('recovery_last_error', 500)->nullable()->after('recovery_last_attempt_at');
                }
                if (!Schema::hasColumn('vip_transactions', 'recovered_at')) {
                    $table->timestamp('recovered_at')->nullable()->after('recovery_last_error');
                }
            });
        }

        if (!Schema::hasTable('digiflazz_balance_checks')) {
            Schema::create('digiflazz_balance_checks', function (Blueprint $table) {
                $table->id();
                $table->timestamp('checked_at')->index();
                $table->unsignedBigInteger('balance')->nullable();
                $table->string('status', 20)->default('ok')->index(); // ok | error
                $table->string('trigger', 40)->default('scheduler');   // scheduler | manual_refresh | manual_recovery | pre_dispatch
                $table->unsignedBigInteger('triggered_by')->nullable()->index();
                $table->unsignedInteger('waiting_count')->default(0);
                $table->unsignedInteger('recovered_count')->default(0);
                $table->unsignedInteger('review_count')->default(0);
                $table->string('error_message', 500)->nullable();
                $table->json('meta')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('digiflazz_recovery_logs')) {
            Schema::create('digiflazz_recovery_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('vip_transaction_id')->constrained('vip_transactions')->cascadeOnDelete();
                $table->string('reference', 64)->index();
                $table->string('event', 48)->index();
                $table->string('recovery_status', 40)->index();
                $table->unsignedSmallInteger('attempt_no')->default(0);
                $table->unsignedBigInteger('supplier_balance')->nullable();
                $table->unsignedBigInteger('required_cost')->nullable();
                $table->string('provider_rc', 16)->nullable();
                $table->string('message', 500);
                $table->unsignedBigInteger('actor_id')->nullable()->index();
                $table->json('meta')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('digiflazz_recovery_logs');
        Schema::dropIfExists('digiflazz_balance_checks');

        if (Schema::hasTable('vip_transactions')) {
            Schema::table('vip_transactions', function (Blueprint $table) {
                $cols = array_filter([
                    'recovery_status',
                    'recovery_attempts',
                    'recovery_failed_at',
                    'recovery_last_attempt_at',
                    'recovery_last_error',
                    'recovered_at',
                ], fn (string $col) => Schema::hasColumn('vip_transactions', $col));

                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
