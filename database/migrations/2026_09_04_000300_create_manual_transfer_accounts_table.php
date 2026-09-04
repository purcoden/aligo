<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Rekening tujuan transfer manual, dikelola admin (modul CRUD — lihat
| App\Http\Controllers\ManualTransferAccountController). Struktur mengikuti
| pola `banners` (priority, is_active) tanpa upload gambar: logo bank
| ditentukan dari `bank_code` (lihat config/payment_channels.php) yang
| memetakan ke aset ikon VA yang sudah ada di public/assets/images/payment,
| bukan file yang diunggah admin satu per satu.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manual_transfer_accounts', function (Blueprint $table) {
            $table->id();

            // Kode bank untuk pencocokan logo (lihat config/payment_channels.php
            // 'bank_logos'). 'other' dipakai bila bank tidak ada di daftar aset.
            $table->string('bank_code', 20)->default('other');
            $table->string('bank_name', 60);
            $table->string('account_number', 40);
            $table->string('account_holder', 120);
            $table->string('note', 190)->nullable();

            $table->unsignedInteger('priority')->default(1);
            $table->boolean('is_active')->default(true);

            $table->foreignId('created_by')->nullable()
                ->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index(['is_active', 'priority']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_transfer_accounts');
    }
};
