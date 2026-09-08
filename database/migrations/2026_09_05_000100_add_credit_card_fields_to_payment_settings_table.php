<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Kartu Kredit menyusul terpisah dari migration payment_settings awal (bukan
| digabung ke VA/cstore) karena beda karakter transaksinya: dibebankan sebagai
| PERSENTASE (mendekati biaya riil acquiring bank ke merchant, bukan flat)
| dan default 3% adalah TITIK AWAL — merchant WAJIB menyesuaikan ke angka
| sesuai perjanjian merchant discount rate (MDR) di kontrak Midtrans mereka
| sendiri sebelum go-live, lihat App\Models\PaymentSetting.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_settings', function (Blueprint $table) {
            $table->string('cc_fee_type', 10)->default('percent')->after('ewallet_min_amount'); // flat|percent
            $table->decimal('cc_fee_value', 8, 2)->default(3)->after('cc_fee_type');
            $table->unsignedInteger('cc_min_amount')->default(0)->after('cc_fee_value');
        });
    }

    public function down(): void
    {
        Schema::table('payment_settings', function (Blueprint $table) {
            $table->dropColumn(['cc_fee_type', 'cc_fee_value', 'cc_min_amount']);
        });
    }
};
