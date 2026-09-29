<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Sebelum migration ini, toggle "tampil di frontend" cuma ada per GRUP
| (va_cstore_active, ewallet_active, dst) — admin tidak bisa mematikan satu
| bank VA atau satu channel e-wallet tanpa mematikan seluruh grupnya.
| Sekarang setiap channel yang sudah dapat kolom fee sendiri (migration
| 2026_09_30_000100) juga dapat kolom enabled sendiri.
|
| QRIS TIDAK dapat kolom baru: grupnya cuma py 1 metode ('qris'), jadi
| qris_active yang sudah ada SAMA DENGAN toggle channel itu sendiri —
| kolom terpisah di sini justru duplikat tanpa guna.
|
| Semua kolom baru DEFAULT true — ADD COLUMN dengan default mengisi baris
| yang SUDAH ADA dengan nilai itu juga (perilaku standar SQL), jadi setiap
| channel yang sebelumnya tampil (lolos gatewayChannelActive() dari Tripay)
| TETAP tampil persis seperti sebelum migration ini — tidak ada yang
| mendadak hilang. Toggle grup lama (va_cstore_active dst) TETAP dipakai
| sebagai gerbang level grup; kolom baru ini adalah gerbang TAMBAHAN per
| channel (AND, bukan pengganti) — lihat App\Models\PaymentSetting::
| channelEnabled() dan App\Support\PaymentChannelCatalog.
*/
return new class extends Migration
{
    private const VA_CHANNELS = [
        'bca', 'bni', 'bri', 'mandiri', 'permata', 'cimb', 'muamalat',
        'bsi', 'ocbc', 'danamon', 'otherbank', 'alfamart', 'indomaret', 'alfamidi',
    ];

    private const EWALLET_CHANNELS = ['ovo', 'dana', 'shopeepay'];

    public function up(): void
    {
        Schema::table('payment_settings', function (Blueprint $table) {
            foreach (self::VA_CHANNELS as $code) {
                $table->boolean("{$code}_enabled")->default(true)->after("{$code}_fee");
            }

            foreach (self::EWALLET_CHANNELS as $code) {
                $table->boolean("{$code}_enabled")->default(true)->after("{$code}_fee_value");
            }
        });
    }

    public function down(): void
    {
        Schema::table('payment_settings', function (Blueprint $table) {
            $columns = [];

            foreach (self::VA_CHANNELS as $code) {
                $columns[] = "{$code}_enabled";
            }

            foreach (self::EWALLET_CHANNELS as $code) {
                $columns[] = "{$code}_enabled";
            }

            $table->dropColumn($columns);
        });
    }
};
