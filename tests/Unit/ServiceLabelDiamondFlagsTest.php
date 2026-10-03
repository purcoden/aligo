<?php

namespace Tests\Unit;

use App\Support\ServiceLabel;
use PHPUnit\Framework\TestCase;

class ServiceLabelDiamondFlagsTest extends TestCase
{
    public function test_mentions_diamond_by_word_typo_or_emoji(): void
    {
        $this->assertTrue(ServiceLabel::mentionsDiamond('86 Diamonds'));
        $this->assertTrue(ServiceLabel::mentionsDiamond('14 Diamondss'));
        $this->assertTrue(ServiceLabel::mentionsDiamond('Weekly Diamond Pass'));
        $this->assertTrue(ServiceLabel::mentionsDiamond("Bundle \u{1F48E}"));
        $this->assertFalse(ServiceLabel::mentionsDiamond('60 UC'));
        $this->assertFalse(ServiceLabel::mentionsDiamond(null));
    }

    public function test_non_diamond_items_are_never_flagged_by_their_siblings(): void
    {
        // Kategori mayoritas diamond: item non-diamond tidak boleh ikut.
        $names = ['86 Diamonds', '172 Diamonds', '257 Diamonds', 'Twilight Pass', 'Kafra Card', 'Starter Pack'];

        $this->assertSame(
            [true, true, true, false, false, false],
            array_map([ServiceLabel::class, 'mentionsDiamond'], $names)
        );
    }

    public function test_catalog_icon_assets_exist_and_are_wired(): void
    {
        $root = dirname(__DIR__, 2);
        $js = file_get_contents($root.'/public/assets/js/purchase-panel.js');

        foreach ([
            ServiceLabel::MLBB_WEEKLY_PASS_ICON,
            ServiceLabel::MLBB_TWILIGHT_PASS_ICON,
            ServiceLabel::MLBB_WEEKLY_ELITE_ICON,
            ServiceLabel::MLBB_MONTHLY_EPIC_ICON,
            'aligo-diamond-icon.webp',
        ] as $file) {
            $this->assertFileExists($root.'/public/assets/images/general/'.$file);
        }

        // Ikon Pass datang dari server (item.passIcon), tidak dicocokkan dari nama di JS.
        $this->assertStringContainsString('item.passIcon', $js);
        $this->assertStringNotContainsString('mlbb-', $js);
        $this->assertStringContainsString('aligo-diamond-icon.webp', $js);
    }

    public function test_mobile_legends_twilight_pass_gets_twilight_icon(): void
    {
        foreach (['Mobile Legends', 'Mobile Legends A', 'Mobile Legends (Malaysia)'] as $category) {
            $this->assertSame(ServiceLabel::MLBB_TWILIGHT_PASS_ICON, ServiceLabel::mlbbPassIcon($category, 'Twilight Pass'));
        }
    }

    public function test_mobile_legends_weekly_diamond_pass_gets_weekly_icon(): void
    {
        $this->assertSame(ServiceLabel::MLBB_WEEKLY_PASS_ICON, ServiceLabel::mlbbPassIcon('Mobile Legends B', 'Weekly Diamond Pass'));
        $this->assertSame(ServiceLabel::MLBB_WEEKLY_PASS_ICON, ServiceLabel::mlbbPassIcon('Mobile Legends', '2x Weekly Diamond Pass'));
    }

    public function test_weekly_pass_naming_variants_from_catalog_get_weekly_icon(): void
    {
        foreach ([
            'Weekly Diamonds Pass',
            'Weekly Diamonds Pass 3X',
            'Weekly Diamonds Pass (Singapore)',
            'Weekly Diamonds Pass + 165 Diamonds',
            'Weekly Pass',
            'Mobile Legends - Weekly Pass (#4690783)',
        ] as $name) {
            $this->assertSame(ServiceLabel::MLBB_WEEKLY_PASS_ICON, ServiceLabel::mlbbPassIcon('Mobile Legends', $name), $name);
        }
    }

    public function test_mobile_legends_products_without_an_aligo_asset_get_no_pass_icon(): void
    {
        foreach ([
            'Monthly Elite Bundle Plus', 'Weekly Elite Bundle Plus', 'Monthly Epic Bundle Plus',
            'Weekly Tested Services', 'Super Value Pass', 'Coupon Pass (Event Topup + 250)',
            'Starlight Member', 'Limited Time Value Pack', 'Mobile Legends - Super Value Pass (#16402235)',
        ] as $name) {
            $this->assertNull(ServiceLabel::mlbbPassIcon('Mobile Legends', $name), $name);
        }
    }

    public function test_mobile_legends_elite_and_epic_bundles_get_their_own_icons(): void
    {
        foreach (['Mobile Legends', 'Mobile Legends A', 'Mobile Legends (Malaysia)'] as $category) {
            foreach (['Weekly Elite Bundle', 'Weekly Elite Pack'] as $name) {
                $this->assertSame(ServiceLabel::MLBB_WEEKLY_ELITE_ICON, ServiceLabel::mlbbPassIcon($category, $name), $name);
            }
            foreach (['Monthly Epic Bundle', 'Monthly Epic Pack'] as $name) {
                $this->assertSame(ServiceLabel::MLBB_MONTHLY_EPIC_ICON, ServiceLabel::mlbbPassIcon($category, $name), $name);
            }
        }

        foreach (['Mobile Legends', 'Mobile Legends B'] as $category) {
            foreach (['Monthly Elite Bundle', 'Monthly Elite Pack'] as $name) {
                $this->assertSame(ServiceLabel::MLBB_MONTHLY_ELITE_ICON, ServiceLabel::mlbbPassIcon($category, $name), $name);
                $this->assertSame('mlbb-monthly-epic-bundle-icon.webp', ServiceLabel::mlbbPassIcon($category, $name), $name);
            }
        }

        foreach (['Free Fire', 'Mobile Legends: Adventure', 'Honor of Kings'] as $category) {
            $this->assertNull(ServiceLabel::mlbbPassIcon($category, 'Monthly Elite Bundle'));
            $this->assertNull(ServiceLabel::mlbbPassIcon($category, 'Weekly Elite Bundle'));
            $this->assertNull(ServiceLabel::mlbbPassIcon($category, 'Monthly Epic Bundle'));
        }
    }

    public function test_weekly_pass_variants_do_not_leak_to_other_games(): void
    {
        foreach (['Free Fire', 'Mobile Legends: Adventure', 'Honor of Kings', 'Arena Breakout'] as $category) {
            foreach (['Weekly Pass', 'Weekly Diamonds Pass', 'Mobile Legends - Weekly Pass (#4690783)'] as $name) {
                $this->assertNull(ServiceLabel::mlbbPassIcon($category, $name), $category.' / '.$name);
            }
        }
    }

    public function test_other_games_with_same_item_names_get_no_mobile_legends_icon(): void
    {
        foreach (['Free Fire', 'PUBG Mobile', 'Mobile Legends: Adventure', 'Honor of Kings', '', null] as $category) {
            $this->assertNull(ServiceLabel::mlbbPassIcon($category, 'Twilight Pass'));
            $this->assertNull(ServiceLabel::mlbbPassIcon($category, 'Weekly Diamond Pass'));
        }
    }

    public function test_mobile_legends_regular_items_get_no_pass_icon(): void
    {
        $this->assertNull(ServiceLabel::mlbbPassIcon('Mobile Legends', '86 Diamonds'));
        $this->assertNull(ServiceLabel::mlbbPassIcon('Mobile Legends', null));
    }

    public function test_instant_delivery_label_is_conservative(): void
    {
        $this->assertTrue(ServiceLabel::isInstantDelivery('86 Diamonds', null));
        $this->assertTrue(ServiceLabel::isInstantDelivery('86 Diamonds', 'Jika pesanan tertahan, hubungi admin lewat WhatsApp.'));
        $this->assertTrue(ServiceLabel::isInstantDelivery('Pengisian dapat tertunda', 'Pengisian dapat tertunda saat game sedang maintenance.'));

        $this->assertFalse(ServiceLabel::isInstantDelivery('86 Diamonds', null, true), 'joki');
        foreach (['Genesis Crystals [SLOW]', 'Weekly Diamond Pass 1X [SEMI FAST]', 'PO 278 diamonds', 'Pre Order Starlight', 'Estimasi Antrian 1-24 Jam', 'Paket 1x24 jam'] as $name) {
            $this->assertFalse(ServiceLabel::isInstantDelivery($name, null), $name);
        }
        foreach (['Pesanan diproses manual, tidak instan.', 'Jam layanan 09:00–22:00 GMT+7.'] as $notice) {
            $this->assertFalse(ServiceLabel::isInstantDelivery('86 Diamonds', $notice), $notice);
        }
    }
}
