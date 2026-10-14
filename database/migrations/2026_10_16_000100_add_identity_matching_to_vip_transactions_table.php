<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
|--------------------------------------------------------------------------
| Pencocokan identitas pembeli pada vip_transactions
|--------------------------------------------------------------------------
|
| Menambah (semua nullable, tanpa backfill, tanpa mengubah data yang ada):
|  - identity_flag       : null | 'matched_registered' | 'conflict' (CheckoutIdentityResolver)
|  - matched_customer_id : akun terdaftar yang kontaknya cocok; BUKAN customer_id (tidak ada tautan riwayat)
|  - indeks customer_email, customer_phone, customer_id: dipakai penaut riwayat tamu, pencocokan
|    checkout, dan direktori admin. Tanpa indeks semuanya membaca seluruh tabel.
|
| Tidak ada unique constraint baru: profil tamu tidak disimpan sebagai baris, jadi tidak ada yang
| bisa duplikat. Unique email/username/phone pada customers (tabel dibuat di luar migrasi) sudah
| ada di production dan tidak disentuh.
|
| ADD COLUMN/INDEX InnoDB MySQL 8 berjalan online. Rollback: php artisan migrate:rollback --step=1
| (hanya membuang kolom/indeks ini; transaksi tidak terpengaruh).
*/
return new class extends Migration
{
    private const INDEXES = [
        'vip_transactions_customer_email_index' => 'customer_email',
        'vip_transactions_customer_phone_index' => 'customer_phone',
        'vip_transactions_customer_id_index'    => 'customer_id',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('vip_transactions')) {
            return;
        }

        Schema::table('vip_transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('vip_transactions', 'identity_flag')) {
                $table->string('identity_flag', 24)->nullable();
            }
            if (! Schema::hasColumn('vip_transactions', 'matched_customer_id')) {
                $table->unsignedBigInteger('matched_customer_id')->nullable();
            }
        });

        Schema::table('vip_transactions', function (Blueprint $table) {
            foreach (self::INDEXES as $name => $column) {
                if (Schema::hasColumn('vip_transactions', $column)
                    && ! Schema::hasIndex('vip_transactions', $name)
                    && ! Schema::hasIndex('vip_transactions', [$column])) {
                    $table->index($column, $name);
                }
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('vip_transactions')) {
            return;
        }

        Schema::table('vip_transactions', function (Blueprint $table) {
            foreach (array_keys(self::INDEXES) as $name) {
                if (Schema::hasIndex('vip_transactions', $name)) {
                    $table->dropIndex($name);
                }
            }
        });

        Schema::table('vip_transactions', function (Blueprint $table) {
            foreach (['identity_flag', 'matched_customer_id'] as $column) {
                if (Schema::hasColumn('vip_transactions', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
