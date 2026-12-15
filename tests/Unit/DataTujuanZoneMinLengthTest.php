<?php

namespace Tests\Unit;

use App\Support\DataTujuanField;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * DataTujuanField::spec()['zoneMinLength'] — ambang digit sebelum
 * purchase-panel.js boleh menembak auto-check Zone (lihat
 * checkId()/zoneReadyForCheck() dan config/vipayment.php).
 *
 * Fokus: memastikan angka ini TIDAK diam-diam berlaku untuk preset lain di
 * luar 'game_id_zone' (satu-satunya game numeric-zone saat ini adalah
 * Mobile Legends — lihat database/data/data_tujuan_category_mappings.php),
 * dan bahwa preset numerik BARU yang belum mengatur 'zone_min_length' di
 * config/vipayment.php tetap AMAN (default longgar, bukan ikut ambang 4
 * milik Mobile Legends).
 */
class DataTujuanZoneMinLengthTest extends TestCase
{
    public function test_game_id_zone_uses_the_configured_minimum_of_four(): void
    {
        $spec = DataTujuanField::spec('game_id_zone');

        $this->assertSame(4, $spec['zoneMinLength']);
    }

    #[DataProvider('nonNumericZonePresets')]
    public function test_non_numeric_zone_presets_have_no_min_length(string $key): void
    {
        $spec = DataTujuanField::spec($key);

        $this->assertFalse($spec['zoneNumeric']);
        $this->assertNull($spec['zoneMinLength']);
    }

    public static function nonNumericZonePresets(): array
    {
        return [
            'game_id_server (dropdown/teks server)' => ['game_id_server'],
            'game_id_server_text (teks bebas)'       => ['game_id_server_text'],
            'email_profile (nama profil aplikasi)'   => ['email_profile'],
        ];
    }

    #[DataProvider('presetsWithoutZoneField')]
    public function test_presets_without_a_zone_field_have_no_min_length(string $key): void
    {
        $spec = DataTujuanField::spec($key);

        $this->assertFalse($spec['hasZone']);
        $this->assertNull($spec['zoneNumeric']);
        $this->assertNull($spec['zoneMinLength']);
    }

    public static function presetsWithoutZoneField(): array
    {
        return [
            'game_id (User ID saja, tanpa Zone)' => ['game_id'],
            'email'                              => ['email'],
            'phone'                              => ['phone'],
            'customer_id'                        => ['customer_id'],
            'generic'                            => ['generic'],
        ];
    }

    /**
     * Simulasikan preset numeric-zone BARU yang lupa/belum mengatur
     * 'zone_min_length' di config/vipayment.php — HARUS default ke 1
     * (praktis tanpa gate), TIDAK BOLEH diam-diam mewarisi 4 milik
     * Mobile Legends.
     */
    public function test_a_new_numeric_zone_preset_without_explicit_min_length_defaults_to_one(): void
    {
        config(['vipayment.account_fields.presets.future_numeric_zone_game' => [
            'heading'      => 'Data Akun Game',
            'label'        => 'User ID',
            'zone_label'   => 'Server',
            'zone_numeric' => true,
            // 'zone_min_length' sengaja TIDAK diisi.
        ]]);

        $spec = DataTujuanField::spec('future_numeric_zone_game');

        $this->assertTrue($spec['zoneNumeric']);
        $this->assertSame(1, $spec['zoneMinLength']);
    }

    /** zone_min_length <= 0 di config tidak boleh menghasilkan gate yang mustahil dilewati (mis. 0 atau negatif). */
    public function test_a_non_positive_configured_min_length_is_normalized_to_one(): void
    {
        config(['vipayment.account_fields.presets.weird_zero_min_length' => [
            'heading'         => 'Data Akun Game',
            'label'           => 'User ID',
            'zone_label'      => 'Server',
            'zone_numeric'    => true,
            'zone_min_length' => 0,
        ]]);

        $spec = DataTujuanField::spec('weird_zero_min_length');

        $this->assertSame(1, $spec['zoneMinLength']);
    }
}
