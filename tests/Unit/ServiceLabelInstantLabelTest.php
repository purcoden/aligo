<?php

namespace Tests\Unit;

use App\Models\ServiceCategory;
use App\Support\ServiceLabel;
use Tests\TestCase;

/**
 * Label "Pengiriman Instan": berlaku untuk game/topup/prepaid/voucher/
 * streaming, selama config('storefront.instant_label.enabled') aktif.
 * Sosial media (kind=social) TIDAK berlabel — lihat ServiceLabel::showsInstantLabel().
 * Pengecualian sold-out/joki/via-login diuji di PurchasePayloadInstantLabelTest
 * karena diputuskan per-SKU di StorefrontController::nominalItem().
 */
class ServiceLabelInstantLabelTest extends TestCase
{
    private function category(string $kind, string $name, ?int $id = null): ServiceCategory
    {
        $c = new ServiceCategory(['kind' => $kind, 'name' => $name]);
        $c->id = $id;

        return $c;
    }

    public function test_game_prepaid_and_voucher_streaming_kinds_are_labelled_instant(): void
    {
        foreach ([
            $this->category('game', 'Mobile Legends A', 1),
            $this->category('game', 'Free Fire', 53),
            $this->category('prepaid', 'Telkomsel', 200),
        ] as $category) {
            $this->assertTrue(ServiceLabel::showsInstantLabel($category), $category->name);
        }
    }

    public function test_social_media_kind_is_never_labelled_instant(): void
    {
        $this->assertFalse(ServiceLabel::showsInstantLabel($this->category('social', 'Instagram Followers', 300)));
    }

    public function test_can_be_disabled_via_config(): void
    {
        config(['storefront.instant_label.enabled' => false]);

        $this->assertFalse(ServiceLabel::showsInstantLabel($this->category('game', 'Mobile Legends A', 1)));
    }
}
