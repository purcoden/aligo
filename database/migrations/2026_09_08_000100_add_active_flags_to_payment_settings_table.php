<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Flag aktif per GRUP kanal (va_cstore, qris, ewallet, credit_card) —
| Transfer Manual sengaja tidak punya flag di sini karena selalu tersedia
| selama minimal satu ManualTransferAccount berstatus is_active (lihat
| App\Support\PaymentChannelCatalog).
|
| Default true untuk semua supaya baris payment_settings lama (sebelum
| migration ini) tetap menampilkan kanal yang sudah berjalan — nonaktif
| adalah keputusan admin yang harus diambil sadar, bukan efek samping
| upgrade.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_settings', function (Blueprint $table) {
            $table->boolean('va_cstore_active')->default(true)->after('va_cstore_fee');
            $table->boolean('qris_active')->default(true)->after('qris_min_amount');
            $table->boolean('ewallet_active')->default(true)->after('ewallet_min_amount');
            $table->boolean('cc_active')->default(true)->after('cc_min_amount');
        });
    }

    public function down(): void
    {
        Schema::table('payment_settings', function (Blueprint $table) {
            $table->dropColumn(['va_cstore_active', 'qris_active', 'ewallet_active', 'cc_active']);
        });
    }
};
