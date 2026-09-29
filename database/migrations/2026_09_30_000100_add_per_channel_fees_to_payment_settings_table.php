<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Audit 2026-09-30 (merchant Tripay T52862): va_cstore_fee dipakai sebagai
| SATU angka untuk SEMUA bank VA (BCA, BNI, BRI, dst) padahal Tripay sendiri
| membebankan fee merchant yang berbeda per bank (mis. BCA VA Rp5.500 vs
| bank lain Rp4.250) — lihat tabel channel di admin/pengaturan-pembayaran.
| ewallet_fee_type/ewallet_fee_value punya masalah yang sama untuk grup
| E-Wallet (OVO/DANA/ShopeePay dianggap satu tarif).
|
| Migration ini murni MENAMBAH kolom per-channel, mengikuti pola persis
| yang sudah dipakai migration 2026_09_22_000200 untuk memisahkan
| alfamart_fee/indomaret_fee dari va_cstore_fee: kolom lama TIDAK dihapus
| (tetap jadi fallback default + acuan minimal/toggle grup), dan setiap
| kolom baru di-backfill dari nilai grup yang berlaku SAAT INI — jadi total
| checkout tidak berubah sedikit pun sampai admin sengaja mengubah salah
| satu fee per-channel dari halaman pengaturan.
|
| Alfamidi ikut dapat kolom sendiri (bukan diminta eksplisit, tapi
| mengikuti pola Alfamart/Indomaret yang sudah ada — kalau tidak, Alfamidi
| jadi satu-satunya metode Gerai Retail yang diam-diam masih berbagi
| va_cstore_fee, tidak konsisten dengan saudaranya).
*/
return new class extends Migration
{
    private const VA_BANK_FEE_COLUMNS = [
        'bca_fee', 'bni_fee', 'bri_fee', 'mandiri_fee', 'permata_fee',
        'cimb_fee', 'muamalat_fee', 'bsi_fee', 'ocbc_fee', 'danamon_fee',
        'otherbank_fee',
    ];

    private const EWALLET_CHANNELS = ['ovo', 'dana', 'shopeepay'];

    public function up(): void
    {
        Schema::table('payment_settings', function (Blueprint $table) {
            foreach (self::VA_BANK_FEE_COLUMNS as $column) {
                $table->unsignedInteger($column)->default(0)->after('va_cstore_fee');
            }

            $table->unsignedInteger('alfamidi_fee')->default(0)->after('indomaret_fee');

            foreach (self::EWALLET_CHANNELS as $channel) {
                $table->string("{$channel}_fee_type", 10)->default('percent')->after('ewallet_active');
                $table->decimal("{$channel}_fee_value", 8, 2)->default(0)->after("{$channel}_fee_type");
            }
        });

        // Backfill: setiap bank VA & Alfamidi mewarisi va_cstore_fee yang
        // berlaku sekarang; setiap channel e-wallet mewarisi ewallet_fee_type
        // + ewallet_fee_value yang berlaku sekarang. Nilai LAMA (va_cstore_fee,
        // ewallet_fee_type/value) tetap tersimpan apa adanya, tidak diam-diam
        // diubah — kolom baru cuma salinan awal untuk dipecah admin nanti.
        $update = array_merge(
            array_fill_keys(self::VA_BANK_FEE_COLUMNS, DB::raw('va_cstore_fee')),
            ['alfamidi_fee' => DB::raw('va_cstore_fee')],
        );

        foreach (self::EWALLET_CHANNELS as $channel) {
            $update["{$channel}_fee_type"]  = DB::raw('ewallet_fee_type');
            $update["{$channel}_fee_value"] = DB::raw('ewallet_fee_value');
        }

        DB::table('payment_settings')->update($update);
    }

    public function down(): void
    {
        Schema::table('payment_settings', function (Blueprint $table) {
            $columns = array_merge(
                self::VA_BANK_FEE_COLUMNS,
                ['alfamidi_fee'],
            );

            foreach (self::EWALLET_CHANNELS as $channel) {
                $columns[] = "{$channel}_fee_type";
                $columns[] = "{$channel}_fee_value";
            }

            $table->dropColumn($columns);
        });
    }
};
