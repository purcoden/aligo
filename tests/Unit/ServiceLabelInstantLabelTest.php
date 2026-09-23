<?php

namespace Tests\Unit;

use App\Models\ServiceCategory;
use App\Support\ServiceLabel;
use Tests\TestCase;

/** Label "Pengiriman Instan": semua game topup, bukan prepaid/sosmed/streaming/voucher. */
class ServiceLabelInstantLabelTest extends TestCase
{
    private function category(string $kind, string $name, ?int $id = null, ?string $inputType = null): ServiceCategory
    {
        $c = new ServiceCategory(['kind' => $kind, 'name' => $name, 'input_type' => $inputType]);
        $c->id = $id;

        return $c;
    }

    public function test_every_topup_game_is_labelled_regardless_of_game(): void
    {
        foreach (['Mobile Legends A', 'Mobile Legends (Brazil)'] as $name) {
            $this->assertTrue(ServiceLabel::showsInstantLabel($this->category('game', $name)), $name);
        }

        $this->assertTrue(ServiceLabel::showsInstantLabel($this->category('game', 'Nama Apa Saja', 1)), 'by_id topup-game');
    }

    public function test_non_game_kinds_are_not_labelled(): void
    {
        $this->assertFalse(ServiceLabel::showsInstantLabel($this->category('prepaid', 'Telkomsel')));
        $this->assertFalse(ServiceLabel::showsInstantLabel($this->category('social', 'Instagram Followers')));
    }

    public function test_voucher_and_unmapped_game_categories_are_not_labelled(): void
    {
        $this->assertFalse(ServiceLabel::showsInstantLabel($this->category('game', 'Kategori Baru', null, 'voucher_no_target')));
        $this->assertFalse(ServiceLabel::showsInstantLabel($this->category('game', 'Kategori Baru Belum Dipetakan')));
    }

    public function test_can_be_disabled_via_config(): void
    {
        config(['storefront.instant_label.enabled' => false]);

        $this->assertFalse(ServiceLabel::showsInstantLabel($this->category('game', 'Mobile Legends A')));
    }
}
