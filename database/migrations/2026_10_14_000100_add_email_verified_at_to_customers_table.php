<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Verifikasi email pelanggan (OTP).
|
| Tabel `customers` TIDAK dibuat oleh migrasi mana pun (skemanya hanya ada di
| database/aligo.sql), jadi migrasi ini defensif: hanya menambah kolom bila
| tabelnya ada dan kolomnya belum ada.
|
| Semua akun yang sudah ada dibiarkan NULL = belum terverifikasi → wajib
| verifikasi pada login berikutnya (keputusan: akun lama verifikasi ulang).
| Akun yang bermasalah dibantu dengan `php artisan customers:verify <id|email>`.
*/
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('customers') || Schema::hasColumn('customers', 'email_verified_at')) {
            return;
        }

        Schema::table('customers', function (Blueprint $table) {
            $table->timestamp('email_verified_at')->nullable()->after('email');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('customers') && Schema::hasColumn('customers', 'email_verified_at')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropColumn('email_verified_at');
            });
        }
    }
};
