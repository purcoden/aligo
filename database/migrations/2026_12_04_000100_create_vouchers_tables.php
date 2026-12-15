<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sistem voucher pelanggan (aditif, tidak mengubah tabel lama).
 *
 * Batas "satu voucher = satu kali per email dan per IP" ditegakkan di DATABASE lewat dua
 * unique index pada kolom `active_*_key` (NULL saat pemakaian dilepas, sehingga NULL berganda
 * diizinkan di MySQL/MariaDB maupun SQLite). Privasi: IP tidak disimpan mentah, hanya HMAC
 * (untuk constraint) dan versi dipotong (untuk audit admin).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 120)->nullable();
            $table->string('type', 10);                                   // percent | fixed
            $table->unsignedBigInteger('value');                          // persen (1-100) atau rupiah
            $table->unsignedBigInteger('min_purchase')->default(0);
            $table->unsignedBigInteger('max_discount')->nullable();       // batas potongan (untuk persen)
            $table->unsignedInteger('quota')->nullable();                 // null = tanpa batas
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'starts_at', 'expires_at'], 'idx_vouchers_active_window');
            $table->foreign('created_by', 'fk_vouchers_creator')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('voucher_redemptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('voucher_id');
            $table->unsignedBigInteger('vip_transaction_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('email', 190);                                 // email ternormalisasi (huruf kecil)
            $table->string('active_email_key', 64)->nullable();           // sha256 email kanonik; NULL bila dilepas
            $table->string('active_ip_key', 64)->nullable();              // HMAC IP; NULL bila dilepas / IP tak dapat dipercaya
            $table->string('ip_masked', 45)->nullable();                  // IP dipotong (audit)
            $table->unsignedBigInteger('original_amount');
            $table->unsignedBigInteger('discount_amount');
            $table->unsignedBigInteger('final_amount');
            $table->dateTime('redeemed_at');
            $table->dateTime('released_at')->nullable();
            $table->string('release_reason', 30)->nullable();
            $table->timestamps();

            $table->foreign('voucher_id', 'fk_voucher_redemptions_voucher')->references('id')->on('vouchers')->restrictOnDelete();
            $table->foreign('vip_transaction_id', 'fk_voucher_redemptions_trx')->references('id')->on('vip_transactions')->nullOnDelete();
            $table->foreign('customer_id', 'fk_voucher_redemptions_customer')->references('id')->on('customers')->nullOnDelete();

            // Satu pemakaian AKTIF per voucher untuk satu email dan untuk satu IP.
            $table->unique(['voucher_id', 'active_email_key'], 'uq_voucher_active_email');
            $table->unique(['voucher_id', 'active_ip_key'], 'uq_voucher_active_ip');
            $table->index(['voucher_id', 'released_at'], 'idx_voucher_redemptions_active');
            $table->index('vip_transaction_id', 'idx_voucher_redemptions_trx');
        });

        // Modul admin "Voucher" + izin penuh untuk peran Administrator (idempoten).
        $moduleId = DB::table('modules')->where('slug', 'vouchers')->value('id');

        if (!$moduleId) {
            $moduleId = DB::table('modules')->insertGetId(['name' => 'Voucher', 'slug' => 'vouchers', 'created_at' => now(), 'updated_at' => now()]);
        }

        foreach (DB::table('roles')->where('name', 'Administrator')->pluck('id') as $roleId) {
            DB::table('role_permissions')->updateOrInsert(
                ['role_id' => $roleId, 'module_id' => $moduleId],
                ['can_view' => 1, 'can_create' => 1, 'can_edit' => 1, 'can_delete' => 1, 'created_at' => now(), 'updated_at' => now()]
            );
        }
    }

    public function down(): void
    {
        $moduleId = DB::table('modules')->where('slug', 'vouchers')->value('id');

        if ($moduleId) {
            DB::table('role_permissions')->where('module_id', $moduleId)->delete();
            DB::table('modules')->where('id', $moduleId)->delete();
        }

        Schema::dropIfExists('voucher_redemptions');
        Schema::dropIfExists('vouchers');
    }
};
