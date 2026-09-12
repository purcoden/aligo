<?php

use App\Models\VipTransaction;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Lebarkan vip_transactions.payment_status dari varchar(16).
|
| Nilai PAY_AWAITING_VERIFICATION ('awaiting_verification') panjangnya 21
| karakter. Kolomnya dibuat varchar(16) jauh sebelum status itu ada, dan
| migrasi yang memperkenalkan transfer manual (2026_09_04_000400) menambah
| banyak kolom baru tetapi lupa melebarkan yang satu ini.
|
| Akibatnya submit konfirmasi SELALU gagal dengan SQLSTATE[22001] "Data too
| long", dan karena QueryException adalah turunan RuntimeException yang
| pesannya memuat SQLSTATE, App\Support\SafeMessage menyaringnya jadi
| kalimat umum "Konfirmasi gagal dikirim" — benar untuk pengguna, tapi
| menyembunyikan penyebabnya selama berjam-jam.
|
| 32, bukan 21: ruang untuk status pembayaran berikutnya tanpa perlu ALTER
| TABLE lagi pada tabel yang terus tumbuh. Index gabungan
| (payment_status, created_at) tetap utuh — MODIFY COLUMN tidak membongkarnya,
| dan 32 * 4 byte utf8mb4 masih jauh di bawah batas panjang kunci InnoDB.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vip_transactions', function (Blueprint $table) {
            // Default & nullability WAJIB ditulis ulang: change() pada
            // Laravel 11 mengganti definisi kolom seutuhnya, atribut yang
            // tidak disebut akan hilang.
            $table->string('payment_status', 32)
                ->default(VipTransaction::PAY_MANUAL)
                ->change();
        });
    }

    public function down(): void
    {
        // Turun ke 16 hanya aman bila tidak ada baris yang memakai status
        // panjang; kalau ada, MySQL akan memotongnya diam-diam (atau menolak,
        // tergantung sql_mode). Dinormalkan lebih dulu ke 'unpaid' — status
        // yang secara semantik paling dekat dan muat.
        \Illuminate\Support\Facades\DB::table('vip_transactions')
            ->where('payment_status', VipTransaction::PAY_AWAITING_VERIFICATION)
            ->update(['payment_status' => VipTransaction::PAY_UNPAID]);

        Schema::table('vip_transactions', function (Blueprint $table) {
            $table->string('payment_status', 16)
                ->default(VipTransaction::PAY_MANUAL)
                ->change();
        });
    }
};
