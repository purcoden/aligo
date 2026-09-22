<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Biaya layanan mengikuti struktur biaya Tripay:
|  - QRIS: flat + persen sekaligus (Tripay: Rp750 + 0,7%), menggantikan
|    qris_fee_type/qris_fee_value yang hanya bisa salah satu;
|  - Alfamart & Indomaret: biaya flat sendiri (tarif Tripay keduanya beda
|    dari VA). Minimal transaksi & toggle tetap ikut grup VA & Gerai Retail.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_settings', function (Blueprint $table) {
            $table->unsignedInteger('alfamart_fee')->default(0)->after('va_cstore_active');
            $table->unsignedInteger('indomaret_fee')->default(0)->after('alfamart_fee');
            $table->unsignedInteger('qris_fee_flat')->default(0)->after('indomaret_fee');
            $table->decimal('qris_fee_percent', 5, 2)->default(0)->after('qris_fee_flat');
        });

        // Nilai lama dipertahankan: gerai retail mewarisi biaya VA, QRIS dipecah
        // sesuai tipenya. Admin menyesuaikan setelahnya dari halaman pengaturan.
        DB::table('payment_settings')->update([
            'alfamart_fee'     => DB::raw('va_cstore_fee'),
            'indomaret_fee'    => DB::raw('va_cstore_fee'),
            'qris_fee_flat'    => DB::raw("CASE WHEN qris_fee_type = 'flat' THEN ROUND(qris_fee_value) ELSE 0 END"),
            'qris_fee_percent' => DB::raw("CASE WHEN qris_fee_type = 'percent' THEN qris_fee_value ELSE 0 END"),
        ]);

        Schema::table('payment_settings', function (Blueprint $table) {
            $table->dropColumn(['qris_fee_type', 'qris_fee_value']);
        });
    }

    public function down(): void
    {
        Schema::table('payment_settings', function (Blueprint $table) {
            $table->string('qris_fee_type', 10)->default('percent');
            $table->decimal('qris_fee_value', 8, 2)->default(0.7);
        });

        DB::table('payment_settings')->update([
            'qris_fee_type'  => DB::raw("CASE WHEN qris_fee_percent > 0 THEN 'percent' ELSE 'flat' END"),
            'qris_fee_value' => DB::raw('CASE WHEN qris_fee_percent > 0 THEN qris_fee_percent ELSE qris_fee_flat END'),
        ]);

        Schema::table('payment_settings', function (Blueprint $table) {
            $table->dropColumn(['alfamart_fee', 'indomaret_fee', 'qris_fee_flat', 'qris_fee_percent']);
        });
    }
};
