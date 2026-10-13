<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Customer memakai HasApiTokens (Sanctum) dan CustomerController memanggil
| $customer->tokens()->delete() saat hapus/nonaktifkan/ganti sandi. Tabel ini
| tidak pernah dibuat di production (skema berasal dari aligo.sql), sehingga
| aksi tersebut gagal dengan SQLSTATE[42S02]. Skema mengikuti migrasi bawaan
| Sanctum 4.x. Aman dijalankan ulang: dilewati bila tabel sudah ada.
*/
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('personal_access_tokens')) {
            return;
        }

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
    }
};
