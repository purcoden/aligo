<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| QRIS Manual — QR statis milik merchant sendiri, BUKAN QRIS dinamis
| Midtrans. Tidak ada charge ke gateway sama sekali: pelanggan memindai QR
| yang sama untuk semua transaksi, lalu mengunggah bukti bayar seperti
| transfer manual (lihat App\Services\Midtrans\PaymentService::
| beginQrisManual()). Karena itu kolomnya menyimpan berkas QR-nya sendiri,
| bukan sekadar aturan biaya.
|
| Default nonaktif: tanpa berkas QR yang diunggah admin, kanal ini tidak
| punya apa pun untuk ditampilkan ke pelanggan — menyalakannya adalah
| keputusan sadar setelah QR terpasang, bukan efek samping migrasi.
|
| Biaya default flat 0: QRIS statis merchant tidak punya potongan gateway
| yang perlu ditutup seperti QRIS Midtrans (0,7%). Admin tetap bisa
| mengenakan biaya bila mau.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_settings', function (Blueprint $table) {
            $table->string('qris_manual_fee_type', 10)->default('flat')->after('cc_active'); // flat|percent
            $table->decimal('qris_manual_fee_value', 8, 2)->default(0)->after('qris_manual_fee_type');
            $table->unsignedInteger('qris_manual_min_amount')->default(0)->after('qris_manual_fee_value');
            $table->boolean('qris_manual_active')->default(false)->after('qris_manual_min_amount');

            $table->string('qris_manual_image_path')->nullable()->after('qris_manual_active');
            $table->string('qris_manual_merchant_name', 120)->nullable()->after('qris_manual_image_path');
            $table->string('qris_manual_nmid', 40)->nullable()->after('qris_manual_merchant_name');
            $table->string('qris_manual_note', 190)->nullable()->after('qris_manual_nmid');
        });
    }

    public function down(): void
    {
        Schema::table('payment_settings', function (Blueprint $table) {
            $table->dropColumn([
                'qris_manual_fee_type',
                'qris_manual_fee_value',
                'qris_manual_min_amount',
                'qris_manual_active',
                'qris_manual_image_path',
                'qris_manual_merchant_name',
                'qris_manual_nmid',
                'qris_manual_note',
            ]);
        });
    }
};
