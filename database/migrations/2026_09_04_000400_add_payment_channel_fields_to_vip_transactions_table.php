<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Menopang pembayaran multi-kanal (VA, cstore, QRIS, e-wallet, transfer
| manual) yang sebelumnya seluruhnya diwakili oleh satu `payment_gateway`
| = 'midtrans' generik.
|
| payment_fee TERPISAH dari sell_price dengan sengaja: sell_price tetap
| harga produk murni (dipakai utuh untuk laporan profit/cost_price yang
| sudah ada), sementara payment_fee adalah biaya kanal yang cuma lewat —
| payment_amount (kolom lama) = sell_price + payment_fee adalah jumlah
| yang sungguhan ditagihkan ke gateway/ditulis di instruksi transfer.
|
| Data VA number / QR string / payment code / actions channel-spesifik
| TIDAK dapat kolom baru masing-masing — itu semua masuk ke `meta` (json)
| yang sudah ada, mengikuti pola PaymentService::apply() yang sudah
| menyimpan midtrans_transaction_id di sana.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vip_transactions', function (Blueprint $table) {
            // virtual_account|cstore|qris|ewallet|manual_transfer
            $table->string('payment_group', 20)->nullable()->after('payment_gateway');
            // bca|bni|bri|permata|mandiri|alfamart|indomaret|gopay|shopeepay|qris|manual
            $table->string('payment_channel_code', 20)->nullable()->after('payment_group');
            $table->unsignedInteger('payment_fee')->default(0)->after('payment_amount');

            $table->foreignId('manual_transfer_account_id')->nullable()
                ->after('payment_channel_code')
                ->constrained('manual_transfer_accounts')->nullOnDelete();

            $table->string('payment_proof_path')->nullable()->after('payment_fee');
            $table->timestamp('payment_proof_uploaded_at')->nullable()->after('payment_proof_path');

            $table->foreignId('payment_verified_by')->nullable()
                ->after('payment_proof_uploaded_at')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('payment_verified_at')->nullable()->after('payment_verified_by');
            $table->text('payment_reject_reason')->nullable()->after('payment_verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('vip_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_verified_by');
            $table->dropConstrainedForeignId('manual_transfer_account_id');
            $table->dropColumn([
                'payment_group',
                'payment_channel_code',
                'payment_fee',
                'payment_proof_path',
                'payment_proof_uploaded_at',
                'payment_verified_at',
                'payment_reject_reason',
            ]);
        });
    }
};
