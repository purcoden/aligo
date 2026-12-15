<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Kode OTP verifikasi email. Kode TIDAK disimpan: hanya hash HMAC-nya.
| Satu baris = satu pengiriman (riwayat kirim dipakai untuk cooldown, batas laju,
| kunci akun, dan pemantauan keterkiriman). `customer_id` sengaja tanpa foreign
| key karena tabel customers tidak dibuat oleh migrasi.
*/
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customer_email_verifications')) {
            return;
        }

        Schema::create('customer_email_verifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->string('purpose', 20);            // register | email_change
            $table->string('email', 255);             // alamat yang sedang diverifikasi
            $table->string('code_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('delivery_status', 12)->default('sent');   // sent | failed
            $table->string('delivery_error', 120)->nullable();         // nama kelas exception saja
            $table->timestamp('sent_at')->useCurrent();
            $table->dateTime('expires_at');   // dateTime: portabel (MariaDB < 10.10 menolak TIMESTAMP NOT NULL tanpa default)
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('invalidated_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('device_hash', 64)->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'purpose', 'sent_at'], 'cev_customer_purpose_sent');
            $table->index(['email', 'sent_at'], 'cev_email_sent');
            $table->index('sent_at', 'cev_sent');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_email_verifications');
    }
};
