<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $createIfMissing = static function (string $table, \Closure $callback): void {
            if (!Schema::hasTable($table)) {
                Schema::create($table, $callback);
            }
        };

        $createIfMissing('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        $createIfMissing('modules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        $createIfMissing('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('module_id');
            $table->boolean('can_view')->default(false);
            $table->boolean('can_create')->default(false);
            $table->boolean('can_edit')->default(false);
            $table->boolean('can_delete')->default(false);
            $table->timestamps();
        });

        $createIfMissing('users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone', 16)->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        $createIfMissing('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        $createIfMissing('cache', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->integer('expiration')->index();
        });

        $createIfMissing('cache_locks', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('owner');
            $table->integer('expiration')->index();
        });

        $createIfMissing('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });

        $createIfMissing('job_batches', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->integer('total_jobs');
            $table->integer('pending_jobs');
            $table->integer('failed_jobs');
            $table->longText('failed_job_ids');
            $table->mediumText('options')->nullable();
            $table->integer('cancelled_at')->nullable();
            $table->integer('created_at');
            $table->integer('finished_at')->nullable();
        });

        $createIfMissing('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });

        $createIfMissing('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('activity');
            $table->text('description');
            $table->string('ip_address')->nullable();
            $table->timestamps();
        });

        $createIfMissing('banners', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('link', 2048)->nullable();
            $table->string('image_path');
            $table->string('image_thumb')->nullable();
            $table->unsignedInteger('priority')->default(1);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        $createIfMissing('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('username', 40)->unique();
            $table->string('email')->unique();
            $table->string('phone', 24);
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        $createIfMissing('service_categories', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16);
            $table->string('name');
            $table->string('label');
            $table->string('slug');
            $table->string('image_path')->nullable();
            $table->string('image_thumb')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $createIfMissing('vip_services', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16)->default('game');
            $table->unsignedBigInteger('service_category_id')->nullable();
            $table->string('code', 64)->unique();
            $table->string('category', 120);
            $table->string('name');
            $table->text('note')->nullable();
            $table->string('server', 32)->nullable();
            $table->json('meta')->nullable();
            $table->unsignedInteger('price_basic')->default(0);
            $table->unsignedInteger('price_premium')->default(0);
            $table->unsignedInteger('price_special')->default(0);
            $table->unsignedInteger('sell_price')->default(0);
            $table->string('status', 16)->default('empty');
            $table->boolean('is_active')->default(true);
            $table->string('margin_type', 16)->default('percent');
            $table->decimal('margin_value', 12, 2)->default(0);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        $createIfMissing('vip_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 32)->unique();
            $table->string('trx_id', 64)->nullable();
            $table->string('kind', 16);
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('customer_name', 120)->nullable();
            $table->string('customer_email')->nullable();
            $table->string('customer_phone', 24)->nullable();
            $table->string('channel', 16)->default('admin');
            $table->unsignedBigInteger('vip_service_id')->nullable();
            $table->string('service_code', 64);
            $table->string('service_name');
            $table->string('target');
            $table->string('zone', 64)->nullable();
            $table->text('additional_data')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedInteger('cost_price')->default(0);
            $table->unsignedInteger('sell_price')->default(0);
            $table->string('status', 16)->default('pending');
            $table->string('payment_status', 16)->default('manual');
            $table->string('payment_gateway', 24)->nullable();
            $table->string('payment_reference', 64)->nullable();
            $table->string('payment_method', 32)->nullable();
            $table->unsignedInteger('payment_amount')->default(0);
            $table->string('snap_token', 64)->nullable();
            $table->text('snap_redirect_url')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('payment_expired_at')->nullable();
            $table->unsignedTinyInteger('payment_attempt')->default(0);
            $table->text('note')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('last_status_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        $createIfMissing('vip_webhook_logs', function (Blueprint $table) {
            $table->id();
            $table->string('trx_id', 64)->nullable();
            $table->string('status', 16)->nullable();
            $table->json('payload');
            $table->string('ip', 45)->nullable();
            $table->boolean('signature_valid')->default(false);
            $table->boolean('matched')->default(false);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamps();
        });

        $createIfMissing('midtrans_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('order_id', 64);
            $table->string('transaction_status', 32)->nullable();
            $table->string('fraud_status', 32)->nullable();
            $table->string('payment_type', 32)->nullable();
            $table->string('gross_amount', 32)->nullable();
            $table->json('payload');
            $table->string('ip', 45)->nullable();
            $table->boolean('signature_valid')->default(false);
            $table->boolean('applied')->default(false);
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('midtrans_notifications');
        Schema::dropIfExists('vip_webhook_logs');
        Schema::dropIfExists('vip_transactions');
        Schema::dropIfExists('vip_services');
        Schema::dropIfExists('service_categories');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('banners');
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('failed_jobs');
        Schema::dropIfExists('job_batches');
        Schema::dropIfExists('jobs');
        Schema::dropIfExists('cache_locks');
        Schema::dropIfExists('cache');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('modules');
        Schema::dropIfExists('roles');
    }
};
