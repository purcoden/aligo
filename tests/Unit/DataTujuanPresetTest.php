<?php

namespace Tests\Unit;

use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Support\DataTujuanField;
use Tests\TestCase;

/**
 * Regression untuk sistem "Data Tujuan": label/placeholder/helper/validation
 * selalu mengikuti JENIS TARGET produk (input_type), tanpa menyentuh database.
 */
class DataTujuanPresetTest extends TestCase
{
    /** Semua input_type yang boleh dipopulate + resolver. */
    private const KNOWN = [
        'game_id', 'game_id_zone', 'game_id_server', 'game_id_server_text', 'device_type',
        'email', 'email_profile', 'phone', 'pln', 'customer_id',
        'payment_link', 'voucher_no_target',
        'social_profile', 'social_content', 'social_live',
    ];

    public function test_every_known_input_type_has_a_complete_preset(): void
    {
        $presets = config('vipayment.account_fields.presets');

        foreach (self::KNOWN as $key) {
            $this->assertArrayHasKey($key, $presets, "preset {$key} hilang");
            $this->assertArrayHasKey('heading', $presets[$key]);
            $this->assertArrayHasKey('hint', $presets[$key]);
            $this->assertNotEmpty($presets[$key]['hint'], "preset {$key} helper kosong");
        }

        $this->assertArrayHasKey('generic', $presets, 'fallback netral `generic` wajib ada');
    }

    public function test_second_field_only_where_the_target_needs_it(): void
    {
        $withZone = ['game_id_zone', 'game_id_server', 'game_id_server_text', 'email_profile', 'device_type'];
        $noZone   = ['game_id', 'email', 'phone', 'pln', 'customer_id', 'payment_link', 'voucher_no_target',
                     'social_profile', 'social_content', 'social_live', 'generic'];

        foreach ($withZone as $key) {
            $this->assertTrue(DataTujuanField::spec($key)['hasZone'], "{$key} harus punya field kedua");
        }
        foreach ($noZone as $key) {
            $this->assertFalse(DataTujuanField::spec($key)['hasZone'], "{$key} tidak boleh punya field kedua");
        }
    }

    public function test_zone_is_required_only_for_game_id_zone_server_and_server_text(): void
    {
        // 'device_type' ikut wajib: provider memproses beda per Tipe Device
        // (lihat komentar preset di config/vipayment.php).
        foreach (['game_id_zone', 'game_id_server', 'game_id_server_text', 'device_type'] as $key) {
            $this->assertTrue(DataTujuanField::spec($key)['zoneRequired'], "{$key} wajib zone");
            $this->assertContains('required', DataTujuanField::rules($key)['zone']);
        }
        foreach (['game_id', 'email_profile', 'phone', 'pln', 'customer_id', 'social_content'] as $key) {
            $this->assertFalse(DataTujuanField::spec($key)['zoneRequired'], "{$key} tidak wajib zone");
            $this->assertContains('nullable', DataTujuanField::rules($key)['zone']);
        }
    }

    public function test_non_game_products_never_get_game_wording(): void
    {
        $gameWords = ['/\bgame\b/i', '/akun game/i', '/di dalam game/i', '/user id/i'];

        foreach (['email', 'email_profile', 'phone', 'pln', 'customer_id', 'payment_link',
                  'voucher_no_target', 'social_profile', 'social_content', 'social_live', 'generic', 'device_type'] as $key) {
            $spec = DataTujuanField::spec($key);
            $blob = strtolower(($spec['heading'] ?? '') . ' ' . ($spec['label'] ?? '') . ' '
                . ($spec['placeholder'] ?? '') . ' ' . ($spec['hint'] ?? ''));

            foreach ($gameWords as $re) {
                $this->assertSame(0, preg_match($re, $blob), "preset {$key} tidak boleh menyebut game/user id: {$blob}");
            }
        }
    }

    public function test_review_and_unknown_input_types_fall_back_to_neutral_generic(): void
    {
        foreach ([null, '', 'REVIEW', 'sesuatu_yang_tidak_ada'] as $it) {
            $spec = DataTujuanField::spec($it);
            $this->assertSame('generic', $spec['key']);
            $this->assertSame('Data Tujuan', $spec['heading']);
            $this->assertSame('Data Tujuan', $spec['label']);
            $this->assertFalse($spec['hasZone']);
            $this->assertFalse($spec['noTarget']);
            // helper mengarahkan ke keterangan produk, bukan "akun game"
            $this->assertStringContainsString('keterangan produk', strtolower($spec['hint']));
        }
    }

    public function test_voucher_no_target_hides_the_field_and_makes_target_nullable(): void
    {
        $spec = DataTujuanField::spec('voucher_no_target');
        $this->assertTrue($spec['noTarget']);
        $this->assertContains('nullable', DataTujuanField::rules('voucher_no_target')['target']);
    }

    public function test_payment_link_allows_a_longer_target(): void
    {
        $this->assertContains('max:255', DataTujuanField::rules('payment_link')['target']);
        $this->assertContains('max:190', DataTujuanField::rules('game_id')['target']);
    }

    public function test_social_presets_match_vipayment_target_guidance(): void
    {
        // VIP Reseller "Contoh Target": followers/subscribers -> username/link
        // profil; likes/views/comments -> link postingan/video; live -> link live.
        $profile = DataTujuanField::spec('social_profile');
        $this->assertStringContainsString('sername', $profile['label'] . $profile['placeholder']);
        $this->assertStringContainsString('tanpa', strtolower($profile['hint'])); // "tanpa tanda @"

        $content = DataTujuanField::spec('social_content');
        $this->assertStringContainsString('ink', $content['label']); // Link ...
        $this->assertStringContainsString('bukan username', strtolower($content['hint']));

        $live = DataTujuanField::spec('social_live');
        $this->assertStringContainsString('live', strtolower($live['hint']));
    }

    /**
     * Dropdown field kedua ditentukan oleh FLAG preset ('zone_options' di
     * config/vipayment.php -> 'zoneDropdown' di sini), bukan dicocokkan dari
     * nama key preset — supaya preset baru bisa dapat dropdown yang sama
     * tanpa mengubah StorefrontController/frontend.
     */
    public function test_zone_dropdown_flag_is_config_driven_not_hardcoded_by_key(): void
    {
        $this->assertTrue(DataTujuanField::spec('game_id_server')['zoneDropdown']);
        $this->assertTrue(DataTujuanField::spec('device_type')['zoneDropdown']);

        // Preset dengan zone TEKS BEBAS tidak boleh diperlakukan sebagai dropdown.
        $this->assertFalse(DataTujuanField::spec('game_id_server_text')['zoneDropdown']);
        $this->assertFalse(DataTujuanField::spec('game_id_zone')['zoneDropdown']);
        $this->assertFalse(DataTujuanField::spec('email_profile')['zoneDropdown']);

        // Preset tanpa field kedua sama sekali juga bukan dropdown.
        $this->assertFalse(DataTujuanField::spec('game_id')['zoneDropdown']);
        $this->assertFalse(DataTujuanField::spec('generic')['zoneDropdown']);
    }

    public function test_device_type_preset_asks_for_device_name_and_type(): void
    {
        $spec = DataTujuanField::spec('device_type');

        $this->assertSame('Nama Device', $spec['label']);
        $this->assertSame('Tipe Device', $spec['zoneLabel']);
        $this->assertTrue($spec['hasZone']);
        $this->assertFalse($spec['zoneNumeric']);
        $this->assertTrue($spec['zoneRequired']);
        $this->assertContains('required', DataTujuanField::rules('device_type')['zone']);
    }

    public function test_effective_input_type_prefers_sku_then_category_then_null(): void
    {
        $sku = new VipService(['input_type' => 'email']);
        $this->assertSame('email', $sku->effectiveInputType());

        $fromCategory = new VipService();
        $fromCategory->setRelation('serviceCategory', new ServiceCategory(['input_type' => 'phone']));
        $this->assertSame('phone', $fromCategory->effectiveInputType());

        $unset = new VipService();
        $unset->setRelation('serviceCategory', new ServiceCategory());
        $this->assertNull($unset->effectiveInputType());
    }
}
