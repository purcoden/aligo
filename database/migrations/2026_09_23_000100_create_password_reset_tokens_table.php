<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Tabel token reset password bawaan Laravel (Password facade / PasswordBroker)
| — dipakai broker 'users' MAUPUN 'customers' (lihat config/auth.php,
| keduanya menunjuk ke tabel yang sama). Tabel ini tidak pernah dibuat di
| database/aligo.sql (dump skema dasar proyek ini tidak menyertakannya),
| sehingga /lupa-password gagal dengan "Base table or view not found" saat
| PasswordResetController::sendResetLink() menyimpan token.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_tokens');
    }
};
