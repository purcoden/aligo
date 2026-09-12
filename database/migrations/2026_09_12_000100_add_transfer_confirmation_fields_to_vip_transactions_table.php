<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Konfirmasi pembayaran transfer manual.
|
| Sebelumnya pelanggan hanya mengunggah gambar bukti transfer. Itu tidak
| cukup untuk mencocokkan dengan mutasi rekening: satu rekening bisa
| menerima puluhan transfer bernominal sama di hari yang sama, dan gambar
| struk tidak bisa di-query. Empat kolom di bawah adalah data yang benar-
| benar dipakai admin saat mencocokkan — nama & bank pengirim, nominal yang
| SUNGGUHAN ditransfer (bisa beda dari payment_amount kalau pelanggan salah
| ketik), dan waktu transfer menurut pelanggan.
|
| transfer_amount sengaja TIDAK menimpa payment_amount: payment_amount adalah
| tagihan resmi kita, transfer_amount adalah klaim pelanggan. Selisih keduanya
| justru informasi yang admin butuhkan sebelum menekan Setujui.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vip_transactions', function (Blueprint $table) {
            $table->string('transfer_sender_name', 120)->nullable()->after('payment_proof_uploaded_at');
            $table->string('transfer_sender_bank', 60)->nullable()->after('transfer_sender_name');
            $table->unsignedInteger('transfer_amount')->nullable()->after('transfer_sender_bank');
            $table->date('transferred_at')->nullable()->after('transfer_amount');
            $table->text('transfer_note')->nullable()->after('transferred_at');
        });
    }

    public function down(): void
    {
        Schema::table('vip_transactions', function (Blueprint $table) {
            $table->dropColumn([
                'transfer_sender_name',
                'transfer_sender_bank',
                'transfer_amount',
                'transferred_at',
                'transfer_note',
            ]);
        });
    }
};
