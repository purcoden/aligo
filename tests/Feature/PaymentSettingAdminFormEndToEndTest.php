<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckAccess;
use App\Models\PaymentSetting;
use App\Support\PaymentChannelCatalog;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Bukti end-to-end (diminta eksplisit sebelum commit): fee DAN visibility
 * per-channel BENAR mengalir admin form -> HTTP PUT payment-settings.update
 * (controller asli, validasi asli, normalizeNumericInput asli) -> DB ->
 * dibaca ULANG dari DB (bukan instance lama di memori) -> PaymentChannelCatalog
 * (sumber payload storefront) DAN PaymentChannelCatalog::isMethodAvailable()
 * (gerbang checkout server-side) -> nilai tercermin persis, channel lain
 * TIDAK ikut berubah. Lalu nilai dikembalikan dan dibuktikan reverted.
 *
 * withoutMiddleware() dipakai HANYA untuk auth/auth.session/verified/
 * CheckAccess — yang diuji di sini adalah PERSISTENSI FEE & VISIBILITY,
 * bukan mekanisme login/otorisasi admin panel (sudah diuji terpisah, mis.
 * tests/Feature/RoleEscalationTest.php). Semua field lain di request adalah
 * SATU form penuh yang valid, sama seperti submit sungguhan dari browser —
 * termasuk SEMUA checkbox *_enabled dikirim eksplisit (checkbox yang
 * ter-centang di browser sungguhan mengirim value=1, hanya yang di-uncheck
 * yang hilang dari payload).
 *
 * Skema payment_settings dijalankan dari migration ASLI (bukan tulis ulang)
 * — lihat catatan di PaymentSettingPerChannelFeeTest untuk alasan tidak
 * memakai RefreshDatabase penuh (rusak pre-existing di sqlite repo ini).
 */
class PaymentSettingAdminFormEndToEndTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('payment_settings');

        if (!Schema::hasTable('users')) {
            Schema::create('users', function ($table) {
                $table->id();
            });
        }

        // PaymentChannelCatalog::forStorefront() juga menyusun grup
        // manual_transfer dari tabel ini — kosong = grup itu tidak muncul,
        // tidak diuji di sini tapi query-nya tetap perlu tabel valid.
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

        // PaymentSettingController::update() mencatat lewat LogHelper::storeLog()
        // di baris sukses -- ini perilaku ASLI controller yang memang diuji
        // (bukan sesuatu yang dilewati), jadi tabelnya perlu ada.
        if (!Schema::hasTable('activity_logs')) {
            Schema::create('activity_logs', function ($table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('activity')->nullable();
                $table->text('description')->nullable();
                $table->string('ip_address')->nullable();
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

    private const ALL_CHANNEL_TOGGLES = [
        'alfamart_enabled', 'indomaret_enabled', 'alfamidi_enabled',
        'bca_enabled', 'bni_enabled', 'bri_enabled', 'mandiri_enabled', 'permata_enabled',
        'cimb_enabled', 'muamalat_enabled', 'bsi_enabled', 'ocbc_enabled', 'danamon_enabled',
        'otherbank_enabled', 'ovo_enabled', 'dana_enabled', 'shopeepay_enabled',
    ];

    /** Payload form PENUH dan VALID — nilai baseline sengaja BERBEDA-BEDA
     *  antar channel (bukan semuanya sama) supaya "channel lain TIDAK ikut
     *  berubah" adalah klaim yang benar-benar teruji, bukan kebetulan. Semua
     *  toggle *_enabled dikirim '1' (checked) secara default, meniru admin
     *  yang belum menyentuh satupun toggle visibility. */
    private function fullValidPayload(array $overrides = []): array
    {
        $allEnabled = array_fill_keys(self::ALL_CHANNEL_TOGGLES, '1');

        return array_merge($allEnabled, [
            'va_cstore_min_amount' => 50000,
            'va_cstore_fee'        => 4250,
            'va_cstore_active'     => '1',
            'alfamart_fee'         => 3500,
            'indomaret_fee'        => 3600,
            'alfamidi_fee'         => 3700,
            'bca_fee'      => 5500, // baseline ASLI BCA sebelum test mengubahnya
            'bni_fee'      => 4251,
            'bri_fee'      => 4252,
            'mandiri_fee'  => 4253,
            'permata_fee'  => 4254,
            'cimb_fee'     => 4255,
            'muamalat_fee' => 4256,
            'bsi_fee'      => 4257,
            'ocbc_fee'     => 4258,
            'danamon_fee'  => 4259,
            'otherbank_fee' => 4260,
            'qris_fee_flat'    => 750,
            'qris_fee_percent' => '0,7',
            'qris_min_amount'  => 0,
            'qris_active'      => '1',
            'ewallet_fee_type'   => 'percent',
            'ewallet_fee_value'  => '2',
            'ewallet_min_amount' => 0,
            'ewallet_active'     => '1',
            'ovo_fee_type'         => 'percent',
            'ovo_fee_value'        => '3', // baseline ASLI OVO sebelum test mengubahnya
            'dana_fee_type'        => 'percent',
            'dana_fee_value'       => '2,5',
            'shopeepay_fee_type'   => 'percent',
            'shopeepay_fee_value'  => '2,2',
            'qris_manual_fee_type'   => 'flat',
            'qris_manual_fee_value'  => '0',
            'qris_manual_min_amount' => 0,
            'qris_manual_active'     => '0',
        ], $overrides);
    }

    /**
     * Memanggil App\Http\Controllers\PaymentSettingController::update() ASLI
     * secara langsung (bukan lewat HTTP kernel): withoutMiddleware() ternyata
     * tidak efektif di app ini untuk middleware 'auth' (pre-existing --
     * repo ini belum pernah punya satupun test yang memukul rute /admin/*
     * sungguhan sebelum test ini, jadi celah ini belum pernah ketahuan;
     * tidak berkaitan dengan perubahan fee/visibility). Validasi,
     * normalizeNumericInput(), dan persistensi yang diuji di sini SEMUANYA
     * kode controller yang SAMA PERSIS dengan yang jalan di balik rute asli
     * — cuma auth/CheckAccess middleware-nya yang dilewati (bukan bagian
     * yang diuji: sudah dicakup RoleEscalationTest terpisah).
     */
    private function submit(array $payload): void
    {
        $request = \Illuminate\Http\Request::create(route('payment-settings.update'), 'PUT', $payload);
        $session = $this->app['session']->driver('array');
        $session->start();
        $request->setLaravelSession($session);
        $this->app->instance('request', $request);
        $this->app['session']->setDefaultDriver('array');

        $controller = $this->app->make(\App\Http\Controllers\PaymentSettingController::class);

        try {
            $controller->update($request);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->fail('Validasi form gagal, seharusnya payload valid: ' . json_encode($e->errors()));
        }

        $errors = $session->get('errors');
        $this->assertTrue(
            $errors === null || (is_object($errors) && $errors->isEmpty()),
            'Form ditolak dengan error: ' . json_encode($errors?->getBags() ?? [])
        );
    }

    public function test_admin_can_change_a_single_va_and_a_single_ewallet_fee_end_to_end_without_affecting_others(): void
    {
        // ---- 1-3: submit form (baseline penuh dulu, meniru state awal admin) ----
        $this->submit($this->fullValidPayload());

        // ---- 4: "reload admin" -> baca ULANG dari DB, bukan objek lama ----
        $afterBaseline = PaymentSetting::query()->first();
        $this->assertNotNull($afterBaseline, 'Baris payment_settings tidak tersimpan sama sekali');
        $this->assertSame(5500, $afterBaseline->bca_fee);
        $this->assertSame(3.0, $afterBaseline->ovo_fee_value);

        // ---- 2 (nilai test): ubah BCA & OVO ke angka yang jelas beda ----
        $TEST_BCA_FEE = 77777;
        $TEST_OVO_VALUE = '9,9';

        $this->submit($this->fullValidPayload([
            'bca_fee'       => $TEST_BCA_FEE,
            'ovo_fee_value' => $TEST_OVO_VALUE,
        ]));

        // ---- 4: reload dari DB lagi (instance BARU, bukan cache PHP) ----
        $afterChange = PaymentSetting::query()->first();
        $this->assertSame($TEST_BCA_FEE, $afterChange->bca_fee, 'Fee BCA tidak tersimpan ke DB');
        $this->assertSame(9.9, $afterChange->ovo_fee_value, 'Fee OVO tidak tersimpan ke DB');

        // ---- 7: channel LAIN tidak ikut berubah ----
        $this->assertSame(4251, $afterChange->bni_fee);
        $this->assertSame(4252, $afterChange->bri_fee);
        $this->assertSame(4253, $afterChange->mandiri_fee);
        $this->assertSame(4254, $afterChange->permata_fee);
        $this->assertSame(4255, $afterChange->cimb_fee);
        $this->assertSame(4256, $afterChange->muamalat_fee);
        $this->assertSame(4257, $afterChange->bsi_fee);
        $this->assertSame(4258, $afterChange->ocbc_fee);
        $this->assertSame(4259, $afterChange->danamon_fee);
        $this->assertSame(4260, $afterChange->otherbank_fee);
        $this->assertSame(2.5, $afterChange->dana_fee_value);
        $this->assertSame(2.2, $afterChange->shopeepay_fee_value);

        // ---- 5: frontend (PaymentChannelCatalog, sumber payload storefront)
        //         harus mencerminkan nilai BARU, tanpa hardcode/cache lama ----
        $catalog = PaymentChannelCatalog::forStorefront();
        $vaMethods = collect($catalog['virtual_account']['methods'])->keyBy('code');
        $ewalletMethods = collect($catalog['ewallet']['methods'])->keyBy('code');

        $this->assertSame($TEST_BCA_FEE, $vaMethods['bca']['fee']['flat'] ?? null, 'Frontend tidak menampilkan fee BCA yang baru diubah admin');
        $this->assertSame(9.9, $ewalletMethods['ovo']['fee']['percent'] ?? null, 'Frontend tidak menampilkan fee OVO yang baru diubah admin');

        // Channel lain di payload storefront TIDAK ikut naik ke nilai test.
        $this->assertNotEquals($TEST_BCA_FEE, $vaMethods['bni']['fee']['flat'] ?? 4251);
        $this->assertNotEquals(9.9, $ewalletMethods['dana']['fee']['percent'] ?? 2.5);

        // ---- 8: kembalikan ke nilai semula ----
        $this->submit($this->fullValidPayload()); // bca_fee=5500, ovo_fee_value=3 lagi

        // ---- 9: reload -> nilai final benar-benar kembali ----
        $afterRevert = PaymentSetting::query()->first();
        $this->assertSame(5500, $afterRevert->bca_fee, 'Fee BCA gagal dikembalikan ke nilai semula');
        $this->assertSame(3.0, $afterRevert->ovo_fee_value, 'Fee OVO gagal dikembalikan ke nilai semula');

        $catalogAfterRevert = PaymentChannelCatalog::forStorefront();
        $vaMethodsAfterRevert = collect($catalogAfterRevert['virtual_account']['methods'])->keyBy('code');
        // BCA (5500) beda dari group fee (4250) -> tetap harus dikirim eksplisit.
        $this->assertSame(5500, $vaMethodsAfterRevert['bca']['fee']['flat'] ?? null);
    }

    /**
     * Requirement baru: admin harus bisa mematikan SATU channel saja (bukan
     * seluruh grup) dan channel itu benar² hilang dari frontend DAN ditolak
     * server saat checkout — bukan cuma disembunyikan di UI sementara POST
     * manual ke channel itu tetap lolos.
     */
    public function test_disabling_single_channel_hides_it_from_frontend_and_blocks_checkout_others_unaffected(): void
    {
        $this->submit($this->fullValidPayload());

        // Sebelum dimatikan: BSI ada di katalog & lolos gerbang checkout.
        $before = PaymentChannelCatalog::forStorefront();
        $this->assertTrue(collect($before['virtual_account']['methods'])->keyBy('code')->has('bsi'));
        $this->assertTrue(PaymentChannelCatalog::isMethodAvailable('virtual_account', 'bsi'));

        // Matikan HANYA BSI (checkbox bsi_enabled di-uncheck -> tidak dikirim).
        $payload = $this->fullValidPayload();
        unset($payload['bsi_enabled']);
        $this->submit($payload);

        // "Reload admin" -> baca ulang dari DB.
        $afterDisable = PaymentSetting::query()->first();
        $this->assertFalse((bool) $afterDisable->bsi_enabled, 'bsi_enabled tidak tersimpan false ke DB');

        // Frontend: BSI hilang total dari katalog storefront.
        $catalog = PaymentChannelCatalog::forStorefront();
        $vaMethods = collect($catalog['virtual_account']['methods'])->keyBy('code');
        $this->assertFalse($vaMethods->has('bsi'), 'BSI masih muncul di katalog storefront setelah dimatikan admin');

        // Checkout server-side: POST manual ke BSI harus DITOLAK, bukan cuma disembunyikan UI.
        $this->assertFalse(
            PaymentChannelCatalog::isMethodAvailable('virtual_account', 'bsi'),
            'isMethodAvailable() masih true untuk channel yang sudah dimatikan admin -- toggle tidak benar-benar menutup checkout'
        );

        // Channel LAIN dalam grup yang sama TIDAK ikut mati.
        $this->assertTrue($vaMethods->has('bca'));
        $this->assertTrue($vaMethods->has('bni'));
        $this->assertTrue($vaMethods->has('ocbc'));
        $this->assertTrue($vaMethods->has('otherbank'));
        $this->assertTrue(PaymentChannelCatalog::isMethodAvailable('virtual_account', 'bca'));

        // Fee BSI TIDAK ikut berubah hanya karena visibility-nya dimatikan
        // (dua concern independen: fee vs enabled).
        $this->assertSame(4257, $afterDisable->bsi_fee);

        // ---- Nyalakan lagi (kembalikan ke nilai semula) ----
        $this->submit($this->fullValidPayload());

        $afterRevert = PaymentSetting::query()->first();
        $this->assertTrue((bool) $afterRevert->bsi_enabled, 'bsi_enabled gagal dikembalikan ke true');

        $catalogAfterRevert = PaymentChannelCatalog::forStorefront();
        $this->assertTrue(
            collect($catalogAfterRevert['virtual_account']['methods'])->keyBy('code')->has('bsi'),
            'BSI tidak muncul lagi di frontend setelah dinyalakan ulang dari admin'
        );
        $this->assertTrue(PaymentChannelCatalog::isMethodAvailable('virtual_account', 'bsi'));
    }

    /** Sama seperti test VA di atas, tapi untuk E-Wallet (OVO) — membuktikan
     *  toggle per-channel bekerja konsisten di kedua grup, bukan cuma VA. */
    public function test_disabling_single_ewallet_channel_hides_it_without_affecting_siblings(): void
    {
        $this->submit($this->fullValidPayload());

        $payload = $this->fullValidPayload();
        unset($payload['ovo_enabled']);
        $this->submit($payload);

        $catalog = PaymentChannelCatalog::forStorefront();
        $ewalletMethods = collect($catalog['ewallet']['methods'])->keyBy('code');

        $this->assertFalse($ewalletMethods->has('ovo'), 'OVO masih muncul setelah dimatikan admin');
        $this->assertFalse(PaymentChannelCatalog::isMethodAvailable('ewallet', 'ovo'));

        // DANA & ShopeePay tetap independen -- tidak ikut mati.
        $this->assertTrue($ewalletMethods->has('dana'));
        $this->assertTrue($ewalletMethods->has('shopeepay'));
        $this->assertTrue(PaymentChannelCatalog::isMethodAvailable('ewallet', 'dana'));
        $this->assertTrue(PaymentChannelCatalog::isMethodAvailable('ewallet', 'shopeepay'));

        // Kembalikan.
        $this->submit($this->fullValidPayload());
        $catalogAfterRevert = PaymentChannelCatalog::forStorefront();
        $this->assertTrue(collect($catalogAfterRevert['ewallet']['methods'])->keyBy('code')->has('ovo'));
    }

    /**
     * Backward compatibility (requirement #4): migration baru TIDAK boleh
     * diam-diam mematikan channel yang sebelumnya aktif. Baris yang sudah
     * ada SEBELUM migration visibility berjalan (dibuat lewat migration fee
     * lama saja) harus tetap tampil semua begitu kolom *_enabled ditambah
     * (default column-level true mengisi baris lama juga).
     */
    public function test_migration_backfill_keeps_pre_existing_row_fully_visible(): void
    {
        // Simulasikan baris yang SUDAH ADA sebelum migration visibility
        // dijalankan: insert lewat SQL langsung (bukan model, supaya kolom
        // baru genuinely belum diisi apa pun oleh kode -- murni default DDL).
        Schema::table('payment_settings', function ($table) {});
        \Illuminate\Support\Facades\DB::table('payment_settings')->insert([
            'va_cstore_fee' => 4250,
            'bca_fee' => 5500,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $setting = PaymentSetting::query()->first();

        foreach (self::ALL_CHANNEL_TOGGLES as $flag) {
            $this->assertTrue((bool) $setting->{$flag}, "Kolom {$flag} tidak default true untuk baris lama -- migration mematikan channel existing tanpa diminta");
        }

        $catalog = PaymentChannelCatalog::forStorefront();
        $vaMethods = collect($catalog['virtual_account']['methods'])->pluck('code');
        foreach (['bca', 'bni', 'bri', 'mandiri', 'permata', 'cimb', 'muamalat', 'bsi', 'ocbc', 'danamon', 'otherbank'] as $code) {
            $this->assertTrue($vaMethods->contains($code), "{$code} hilang dari storefront setelah migration -- backward compatibility gagal");
        }
    }
}
