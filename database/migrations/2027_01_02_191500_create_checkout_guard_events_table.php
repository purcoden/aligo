<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checkout_guard_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_type', 32)->index(); // allowed, blocked, idempotent_replay, checkout_failed
            $table->string('limiter', 24)->nullable()->index(); // ip, device, target_ip
            $table->string('ip_masked', 64)->nullable();
            $table->char('ip_hash', 16)->index();
            $table->char('device_hash', 16)->nullable()->index();
            $table->string('target_masked', 64)->nullable();
            $table->char('target_hash', 16)->nullable()->index();
            $table->unsignedInteger('retry_after')->default(0);
            $table->unsignedSmallInteger('http_status')->default(200);
            $table->boolean('is_authenticated')->default(false);
            $table->string('service_code', 64)->nullable();
            $table->boolean('false_positive_suspected')->default(false)->index();
            $table->string('false_positive_note', 255)->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable()->index();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('occurred_at')->index();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['occurred_at', 'event_type'], 'cge_occurred_type_idx');
            $table->index(['event_type', 'limiter', 'occurred_at'], 'cge_type_limiter_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checkout_guard_events');
    }
};
