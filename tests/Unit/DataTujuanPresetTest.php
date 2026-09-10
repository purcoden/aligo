<?php

namespace Tests\Unit;

use App\Models\ServiceCategory;
use App\Models\VipService;
use Tests\TestCase;

/**
 * Fondasi fitur "Data Tujuan": memastikan preset input_type ada & berbentuk
 * benar, dan resolusi input_type efektif (SKU -> kategori -> null) bekerja
 * tanpa menyentuh database.
 */
class DataTujuanPresetTest extends TestCase
{
    public function test_new_presets_exist_with_expected_shape(): void
    {
        $presets = config('vipayment.account_fields.presets');

        foreach (['game_id_server', 'game_id_server_text', 'email', 'email_profile', 'payment_link', 'voucher_no_target'] as $key) {
            $this->assertArrayHasKey($key, $presets, "preset {$key} hilang");
            $this->assertArrayHasKey('heading', $presets[$key]);
            $this->assertArrayHasKey('label', $presets[$key]);
        }

        // Preset dengan field kedua (Zone/Server/Profil) harus punya zone_label.
        foreach (['game_id_zone', 'game_id_server', 'game_id_server_text', 'email_profile'] as $key) {
            $this->assertArrayHasKey('zone_label', $presets[$key], "preset {$key} harus punya zone_label");
        }

        // Preset satu-field tidak boleh punya zone_label.
        foreach (['game_id', 'email', 'phone', 'pln', 'payment_link', 'voucher_no_target'] as $key) {
            $this->assertArrayNotHasKey('zone_label', $presets[$key], "preset {$key} tidak boleh punya zone_label");
        }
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
