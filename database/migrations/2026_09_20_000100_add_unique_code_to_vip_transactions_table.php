<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Kode unik nominal untuk Transfer Manual & QRIS Manual (App\Services\
| Midtrans\PaymentService::chargeManualWithUniqueCode()) — angka kecil
| (1-999, lihat config('midtrans.manual_unique_code_max')) yang
| DITAMBAHKAN ke payment_amount supaya dua transaksi manual yang sedang
| aktif tidak pernah punya nominal persis sama, memudahkan admin
| mencocokkan mutasi rekening/QRIS tanpa perlu buka detail tiap pesanan.
|
| payment_unique_scope kolom BARU terpisah, SENGAJA BUKAN menumpangi
| manual_transfer_account_id — kolom itu sudah punya FK constraint ke
| manual_transfer_accounts (lihat migration
| 2026_09_04_000400_add_payment_channel_fields_to_vip_transactions_table),
| jadi tidak bisa diisi sentinel apa pun untuk QRIS Manual (yang memang
| tidak py rekening). payment_unique_scope tidak berelasi ke tabel
| manapun, cuma kunci pengelompokan pool kode unik:
|   - QRIS Manual  -> konstanta tetap 0 (satu QR statis, satu pool global)
|   - Transfer Manual -> salinan manual_transfer_account_id (satu pool
|     per rekening tujuan, karena admin mencocokkan mutasi per rekening)
|
| UNIQUE index-nya sengaja pakai payment_unique_scope, BUKAN
| manual_transfer_account_id langsung: kalau dipasang di kolom asli yang
| nullable itu, constraint-nya diam-diam tidak pernah menyala untuk
| baris QRIS Manual — MySQL menilai NULL tidak pernah "sama" dengan NULL
| lain, dan manual_transfer_account_id SELALU NULL di baris QRIS Manual.
| Gagal persis di skenario yang paling butuh (QRIS Manual, scope global).
|
| Kode dilepas (di-null-kan) begitu transaksi keluar dari status aktif —
| lunas/ditolak/kedaluwarsa (lihat PaymentService::approveManualTransfer(),
| rejectManualTransfer(), ExpireUnpaidPaymentsCommand) — payment_amount
| historisnya TIDAK ikut diubah, cuma slot kode unik yang dibebaskan
| supaya bisa dipakai transaksi aktif berikutnya.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vip_transactions', function (Blueprint $table) {
            $table->unsignedSmallInteger('payment_unique_code')->nullable()->after('payment_amount');
            $table->unsignedBigInteger('payment_unique_scope')->nullable()->after('payment_unique_code');

            $table->unique(
                ['payment_group', 'payment_unique_scope', 'payment_unique_code'],
                'vip_transactions_unique_code_scope_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('vip_transactions', function (Blueprint $table) {
            $table->dropUnique('vip_transactions_unique_code_scope_unique');
            $table->dropColumn(['payment_unique_code', 'payment_unique_scope']);
        });
    }
};
