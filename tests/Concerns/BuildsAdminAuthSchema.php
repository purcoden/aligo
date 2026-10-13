<?php

namespace Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Skema :memory: minimal untuk tes login/reset sandi admin. Pengganti RefreshDatabase:
 * skema production berasal dari database/aligo.sql, sedangkan migrations/ hanya berisi
 * ALTER sehingga `migrate` di sqlite kosong selalu gagal.
 */
trait BuildsAdminAuthSchema
{
    protected function buildAdminAuthSchema(): void
    {
        foreach (['activity_logs', 'password_reset_tokens', 'sessions', 'users', 'roles'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('role_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone', 15)->nullable();
            $t->timestamp('email_verified_at')->nullable();
            $t->string('password');
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email')->primary();
            $t->string('token');
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('activity_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('activity');
            $t->text('description')->nullable();
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });
    }
}
