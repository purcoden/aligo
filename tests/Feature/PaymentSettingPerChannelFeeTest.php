<?php

namespace Tests\Feature;

use App\Models\PaymentSetting;
use App\Support\PaymentChannelCatalog;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Audit 2026-09-30 (merchant Tripay T52862): va_cstore_fee/ewallet_fee_*
 * dulu satu angka untuk SEMUA bank VA / SEMUA channel e-wallet. Test ini
 * menegaskan setiap bank VA dan setiap channel e-wallet sekarang benar-benar
 * punya fee sendiri (App\Models\PaymentSetting::feeRuleFor), dan bahwa
 * PaymentChannelCatalog meneruskan perbedaan itu ke payload storefront
 * (bukan diam-diam jatuh balik ke fee grup untuk semua channel).
 *
 * TIDAK memakai RefreshDatabase: jalur migrate:fresh penuh di repo ini sudah
 * gagal duluan di migration lama tanpa berkaitan dengan perubahan ini (lihat
 * tests/Feature/ExampleTest.php / PaymentUniqueCodeTest.php — pola yang sama:
 * tabel yang relevan saja dibuat manual di sqlite :memory:). Di sini kelima
 * migration payment_settings SUNGGUHAN dijalankan langsung secara berurutan
 * (bukan skema tulis ulang) supaya migration baru
 * (2026_09_30_000100_add_per_channel_fees_to_payment_settings_table) benar²
 * teruji, bukan cuma ditiru bentuknya.
 */
class PaymentSettingPerChannelFeeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('payment_settings');

        // create_payment_settings_table punya FK nullable ke users.id
        // (updated_by) — sqlite tetap perlu tabelnya ada walau nilainya null.
        if (!Schema::hasTable('users')) {
            Schema::create('users', function ($table) {
                $table->id();
            });
        }

        // PaymentChannelCatalog::forStorefront() juga menyusun grup
        // manual_transfer dari tabel ini — tidak dipakai/diuji di sini, tapi
        // query-nya tetap jalan (hasil kosong = grup itu tidak muncul).
        if (!Schema::hasTable('manual_transfer_accounts')) {
            Schema::create('manual_transfer_accounts', function ($table) {
                $table->id();
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('priority')->default(0);
                $table->string('bank_name')->nullable();
                $table->string('account_number')->nullable();
                $table->string('account_holder')->nullable();
                $table->string('bank_code')->nullable();
                $table->string('note')->nullable();
                $table->timestamps();
            });
        }

        foreach ([
            '2026_09_04_000200_create_payment_settings_table.php',
            '2026_09_05_000100_add_credit_card_fields_to_payment_settings_table.php',
            '2026_09_08_000100_add_active_flags_to_payment_settings_table.php',
            '2026_09_19_000100_add_qris_manual_to_payment_settings_table.php',
            '2026_09_22_000200_split_tripay_fees_in_payment_settings.php',
            '2026_09_30_000100_add_per_channel_fees_to_payment_settings_table.php',
            '2026_09_30_000200_add_per_channel_visibility_to_payment_settings_table.php',
        ] as $file) {
            (require database_path("migrations/{$file}"))->up();
        }
    }

    public function test_fresh_unsaved_setting_has_sane_defaults_for_every_new_channel(): void
    {
        // current() sengaja TIDAK menyimpan baris (lihat docblok model) —
        // instalasi baru harus tetap bisa hitung fee tanpa admin membuka
        // halaman pengaturan dulu sama sekali.
        $setting = PaymentSetting::current();

        foreach (['bca', 'bni', 'bri', 'mandiri', 'permata', 'cimb', 'muamalat', 'bsi', 'ocbc', 'danamon', 'otherbank'] as $bank) {
            $rule = $setting->feeRuleFor('va_cstore', $bank);
            $this->assertIsInt($rule['flat']);
            $this->assertGreaterThanOrEqual(0, $rule['flat']);
        }

        foreach (['ovo', 'dana', 'shopeepay'] as $wallet) {
            $rule = $setting->feeRuleFor('ewallet', $wallet);
            $this->assertIsFloat($rule['percent']);
        }
    }

    public function test_each_va_bank_uses_its_own_fee_column_not_the_shared_va_cstore_fee(): void
    {
        $setting = PaymentSetting::create([
            'va_cstore_fee' => 9999, // fallback lama -- TIDAK boleh dipakai bank yang sudah dipetakan di bawah
            'bca_fee'       => 5500,
            'bni_fee'       => 4250,
            'bri_fee'       => 4250,
            'mandiri_fee'   => 4250,
            'permata_fee'   => 4250,
            'cimb_fee'      => 4250,
            'muamalat_fee'  => 4250,
            'bsi_fee'       => 4250,
            'ocbc_fee'      => 4250,
            'danamon_fee'   => 4250,
            'otherbank_fee' => 4250,
            'alfamart_fee'  => 3500,
            'indomaret_fee' => 3500,
            'alfamidi_fee'  => 3500,
        ]);

        $this->assertSame(5500, $setting->feeRuleFor('va_cstore', 'bca')['flat']);
        $this->assertSame(4250, $setting->feeRuleFor('va_cstore', 'bni')['flat']);
        $this->assertSame(4250, $setting->feeRuleFor('va_cstore', 'otherbank')['flat']);
        $this->assertSame(3500, $setting->feeRuleFor('va_cstore', 'alfamidi')['flat']);

        // Method code yang tidak dikenal (belum dipetakan sama sekali) tetap
        // jatuh ke va_cstore_fee sebagai fallback -- bukan 0 atau error.
        $this->assertSame(9999, $setting->feeRuleFor('va_cstore', 'unknown-future-bank')['flat']);
    }

    public function test_each_ewallet_channel_uses_its_own_fee_not_the_shared_ewallet_fee(): void
    {
        $setting = PaymentSetting::create([
            'ewallet_fee_type' => 'percent',
            'ewallet_fee_value' => 99, // fallback lama -- TIDAK boleh dipakai channel yang sudah dipetakan
            'ovo_fee_type'       => 'percent',
            'ovo_fee_value'      => 3,
            'dana_fee_type'      => 'percent',
            'dana_fee_value'     => 2.5,
            'shopeepay_fee_type' => 'flat',
            'shopeepay_fee_value' => 1500,
        ]);

        $this->assertSame(['flat' => 0, 'percent' => 3.0], $setting->feeRuleFor('ewallet', 'ovo'));
        $this->assertSame(['flat' => 0, 'percent' => 2.5], $setting->feeRuleFor('ewallet', 'dana'));
        $this->assertSame(['flat' => 1500, 'percent' => 0.0], $setting->feeRuleFor('ewallet', 'shopeepay'));

        // Channel e-wallet yang belum dikenal jatuh ke ewallet_fee_type/value.
        $this->assertSame(['flat' => 0, 'percent' => 99.0], $setting->feeRuleFor('ewallet', 'future-wallet'));
    }

    public function test_catalog_surfaces_distinct_fee_per_va_method_to_storefront(): void
    {
        PaymentSetting::create([
            'va_cstore_active' => true,
            'va_cstore_fee'    => 4250,
            'bca_fee'          => 5500, // BEDA dari bank lain (sesuai data Tripay asli)
            'bni_fee'          => 4250,
            'bri_fee'          => 4250,
            'mandiri_fee'      => 4250,
            'permata_fee'      => 4250,
            'cimb_fee'         => 4250,
            'muamalat_fee'     => 4250,
            'bsi_fee'          => 4250,
            'ocbc_fee'         => 4250,
            'danamon_fee'      => 4250,
            'otherbank_fee'    => 4250,
        ]);

        $groups = PaymentChannelCatalog::forStorefront();
        $this->assertArrayHasKey('virtual_account', $groups);

        $methods = collect($groups['virtual_account']['methods'])->keyBy('code');

        // BCA fee beda dari grup -> harus dikirim eksplisit ke frontend.
        $this->assertNotNull($methods['bca']['fee'] ?? null);
        $this->assertSame(5500, $methods['bca']['fee']['flat']);

        // Bank lain fee-nya SAMA dengan grup -> tidak perlu dikirim ulang
        // (payload lebih ringan), tapi kalau dikirim pun harus tetap 4250,
        // TIDAK PERNAH ikut naik ke 5500 milik BCA.
        foreach (['bni', 'bri', 'mandiri', 'permata', 'cimb', 'muamalat'] as $code) {
            $method = $methods[$code] ?? null;
            $this->assertNotNull($method, "method {$code} hilang dari katalog storefront");
            $fee = $method['fee']['flat'] ?? 4250; // null = pakai fee grup (4250)
            $this->assertSame(4250, $fee, "fee {$code} tercampur dengan fee BCA");
        }

        // Channel baru (BSI/OCBC/Danamon/Other Bank) harus benar-benar ada
        // di katalog, bukan hilang karena belum dipetakan config.
        foreach (['bsi', 'ocbc', 'danamon', 'otherbank'] as $code) {
            $this->assertTrue($methods->has($code), "channel baru {$code} tidak muncul di katalog storefront");
        }
    }

    public function test_catalog_surfaces_distinct_fee_per_ewallet_channel(): void
    {
        PaymentSetting::create([
            'ewallet_active'   => true,
            'ewallet_fee_type' => 'percent',
            'ewallet_fee_value' => 2,
            'ovo_fee_type'        => 'percent',
            'ovo_fee_value'       => 3,   // beda dari DANA/ShopeePay
            'dana_fee_type'       => 'percent',
            'dana_fee_value'      => 2,
            'shopeepay_fee_type'  => 'percent',
            'shopeepay_fee_value' => 2,
        ]);

        $groups = PaymentChannelCatalog::forStorefront();
        $this->assertArrayHasKey('ewallet', $groups);

        $methods = collect($groups['ewallet']['methods'])->keyBy('code');

        $this->assertNotNull($methods['ovo']['fee'] ?? null);
        $this->assertSame(3.0, $methods['ovo']['fee']['percent']);

        // DANA & ShopeePay sama dengan grup -> boleh null (pakai fee grup),
        // tapi fee grup itu sendiri harus 2%, bukan ikut naik ke 3% OVO.
        foreach (['dana', 'shopeepay'] as $code) {
            $fee = $methods[$code]['fee']['percent'] ?? 2.0;
            $this->assertSame(2.0, $fee, "fee {$code} tercampur dengan fee OVO");
        }
    }
}
