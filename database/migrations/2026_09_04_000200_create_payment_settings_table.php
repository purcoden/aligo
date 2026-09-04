<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Satu baris pengaturan biaya layanan per grup kanal pembayaran, dikelola
| dari satu halaman admin (bukan CRUD banyak baris) — lihat App\Models\
| PaymentSetting::current(), yang mengembalikan default terprogram bila
| baris ini belum pernah disimpan sama sekali.
|
| Kenapa VA & cstore (Alfamart/Indomaret) digabung: keduanya satu aturan
| bisnis yang sama persis (minimal transaksi + biaya flat), jadi satu
| pasang kolom cukup — dipisah kalau suatu saat aturannya benar-benar
| beda, bukan sebelum itu terjadi.
|
| qris/ewallet punya fee_type (flat/percent) karena keduanya realistis
| dikenakan persentase (mendekati biaya riil yang dipotong Midtrans ke
| merchant), sementara VA/cstore secara bisnis diminta flat Rp2.000.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_settings', function (Blueprint $table) {
            $table->id();

            $table->unsignedInteger('va_cstore_min_amount')->default(200000);
            $table->unsignedInteger('va_cstore_fee')->default(2000);

            $table->string('qris_fee_type', 10)->default('percent'); // flat|percent
            $table->decimal('qris_fee_value', 8, 2)->default(0.7);
            $table->unsignedInteger('qris_min_amount')->default(0);

            $table->string('ewallet_fee_type', 10)->default('percent'); // flat|percent
            $table->decimal('ewallet_fee_value', 8, 2)->default(2);
            $table->unsignedInteger('ewallet_min_amount')->default(0);

            $table->foreignId('updated_by')->nullable()
                ->constrained('users')->nullOnDelete();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_settings');
    }
};
