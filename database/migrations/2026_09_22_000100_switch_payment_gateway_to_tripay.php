<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Ganti gateway Midtrans → Tripay:
|  - tabel log callback Tripay (pengganti midtrans_notifications);
|  - buang sisa Midtrans: log notifikasi, pengaturan kartu kredit (cc_*),
|    kolom Snap di vip_transactions.
|
| Data riwayat transaksi (payment_gateway = 'midtrans') TIDAK diubah.
| Down() hanya mengembalikan struktur, bukan isi log yang sudah dibuang.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tripay_callbacks', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 64)->nullable()->index();
            $table->string('merchant_ref', 64)->nullable()->index();
            $table->string('event', 32)->nullable();
            $table->string('status', 16)->nullable();
            $table->string('method_code', 32)->nullable();
            $table->unsignedBigInteger('total_amount')->nullable();
            $table->json('payload');
            $table->string('ip', 45)->nullable();
            $table->boolean('signature_valid')->default(false);
            $table->boolean('applied')->default(false)->index();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('midtrans_notifications');

        $ccColumns = array_values(array_filter(
            ['cc_fee_type', 'cc_fee_value', 'cc_min_amount', 'cc_active'],
            fn(string $column) => Schema::hasColumn('payment_settings', $column)
        ));

        if ($ccColumns !== []) {
            Schema::table('payment_settings', fn(Blueprint $table) => $table->dropColumn($ccColumns));
        }

        $snapColumns = array_values(array_filter(
            ['snap_token', 'snap_redirect_url'],
            fn(string $column) => Schema::hasColumn('vip_transactions', $column)
        ));

        if ($snapColumns !== []) {
            Schema::table('vip_transactions', fn(Blueprint $table) => $table->dropColumn($snapColumns));
        }
    }

    public function down(): void
    {
        Schema::table('vip_transactions', function (Blueprint $table) {
            $table->string('snap_token', 64)->nullable();
            $table->text('snap_redirect_url')->nullable();
        });

        Schema::table('payment_settings', function (Blueprint $table) {
            $table->string('cc_fee_type', 10)->default('percent');
            $table->decimal('cc_fee_value', 8, 2)->default(3);
            $table->unsignedBigInteger('cc_min_amount')->default(0);
            $table->boolean('cc_active')->default(true);
        });

        Schema::create('midtrans_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('order_id', 64)->index();
            $table->string('transaction_status', 32)->nullable();
            $table->string('fraud_status', 32)->nullable();
            $table->string('payment_type', 32)->nullable();
            $table->string('gross_amount', 32)->nullable();
            $table->json('payload');
            $table->string('ip', 45)->nullable();
            $table->boolean('signature_valid')->default(false);
            $table->boolean('applied')->default(false)->index();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('tripay_callbacks');
    }
};
