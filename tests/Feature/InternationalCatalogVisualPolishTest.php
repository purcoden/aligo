<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Support\ServiceLabel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InternationalCatalogVisualPolishTest extends TestCase
{
    use RefreshDatabase;

    public function test_international_display_name_cleaner_removes_country_and_global_labels_while_preserving_brand_and_edition(): void
    {
        $cases = [
            'Mobile Legends (Malaysia)'             => 'Mobile Legends',
            'Mobile Legends (Japan)'                => 'Mobile Legends',
            'Mobile Legends (Singapore)'            => 'Mobile Legends',
            'Mobile Legends (Thailand)'             => 'Mobile Legends',
            'Free Fire (Singapore)'                 => 'Free Fire',
            'Free Fire (Thailand)'                  => 'Free Fire',
            'PUBG Mobile (Thailand)'                => 'PUBG Mobile',
            'PUBG Mobile Global'                    => 'PUBG Mobile',
            'Delta Force Garena (Malaysia)'         => 'Delta Force Garena',
            'League of Legends Wild Rift (Malaysia)'=> 'League of Legends Wild Rift',
            'Magic Chess (Malaysia)'                => 'Magic Chess',
            'Valorant (Singapore)'                  => 'Valorant',
        ];

        foreach ($cases as $input => $expected) {
            $this->assertSame($expected, ServiceLabel::cleanInternationalDisplayName($input, true), "Failed for: {$input}");
        }

        // Indonesia catalog names must remain 100% untouched
        $this->assertSame('Free Fire Max', ServiceLabel::cleanInternationalDisplayName('Free Fire Max', false));
        $this->assertSame('Mobile Legends', ServiceLabel::cleanInternationalDisplayName('Mobile Legends', false));
    }

    public function test_international_category_name_appends_official_two_letter_iso_code_without_duplication(): void
    {
        $cases = [
            ['Mobile Legends (Malaysia)', 'MY', 'Mobile Legends MY'],
            ['Free Fire (Singapore)', 'SG', 'Free Fire SG'],
            ['PUBG Mobile (Thailand)', 'TH', 'PUBG Mobile TH'],
            ['Mobile Legends (Japan)', 'JP', 'Mobile Legends JP'],
            ['Delta Force Garena (Malaysia)', 'MY', 'Delta Force Garena MY'],
            ['PUBG Mobile Global', 'SG', 'PUBG Mobile SG'],
            ['Valorant (South Korea)', 'KR', 'Valorant KR'],
            // Anti-duplikasi bila sudah memiliki suffix kode yang sama
            ['Mobile Legends MY', 'MY', 'Mobile Legends MY'],
            ['Free Fire sg', 'SG', 'Free Fire SG'],
        ];

        foreach ($cases as [$raw, $code, $expected]) {
            $this->assertSame($expected, ServiceLabel::formatInternationalCategoryName($raw, $code));
        }

        // Indonesia tetap tanpa kode negara
        $this->assertSame('Mobile Legends', ServiceLabel::formatInternationalCategoryName('Mobile Legends', 'ID'));
        $this->assertSame('Free Fire Max', ServiceLabel::formatInternationalCategoryName('Free Fire Max', null));
    }

    public function test_international_nominal_formatter_cleans_country_and_global_but_preserves_denominations_bonuses_and_editions(): void
    {
        $cases = [
            ['Mobile Legends Weekly Diamond Pass (Global)', 'Mobile Legends (Japan)', 'JP', 'Weekly Diamond Pass'],
            ['Mobile Legends 5 Diamonds (Global)', 'Mobile Legends (Thailand)', 'TH', '5 Diamonds'],
            ['Delta Force - 19 (18+1) Delta Coins - Garena (MY)', 'Delta Force Garena (Malaysia)', 'MY', '19 (18+1) Delta Coins - Garena'],
            ['Free Fire 110 Diamonds (Global)', 'Free Fire (Singapore)', 'SG', '110 Diamonds'],
            ['Free Fire Thailand 33 Diamond', 'Free Fire (Thailand)', 'TH', '33 Diamond'],
            ['Free Fire Thailand Weekly Membership', 'Free Fire (Thailand)', 'TH', 'Weekly Membership'],
            ['PUBG Mobile Global Prime Plus 1 Bulan', 'PUBG Mobile (Malaysia)', 'MY', 'Prime Plus 1 Bulan'],
            ['PUBG Mobile Global 60 UC', 'PUBG Mobile (Singapore)', 'SG', '60 UC'],
            ['Valorant 475 VP (Malaysia)', 'Valorant (Malaysia)', 'MY', '475 VP'],
            ['Magic Chess 14 (13+1) Diamonds (Malaysia)', 'Magic Chess (Malaysia)', 'MY', '14 (13+1) Diamonds'],
            ['League of Legends Wild Rift 425 Wild Cores (Malaysia)', 'League of Legends Wild Rift (Malaysia)', 'MY', '425 Wild Cores'],
        ];

        foreach ($cases as [$raw, $catName, $cc, $expected]) {
            $this->assertSame(
                $expected,
                ServiceLabel::formatNominalName($raw, $catName, VipService::KIND_GAME, $cc),
                "Failed nominal formatting for: {$raw} ({$cc})"
            );
        }

        // Indonesia nominals stay unchanged
        $this->assertSame(
            '86 Diamonds',
            ServiceLabel::formatNominalName('Mobile Legends 86 Diamonds (Indonesia)', 'Mobile Legends', VipService::KIND_GAME, 'ID')
        );
    }

    public function test_circular_flag_badge_renders_for_all_active_international_countries_and_never_for_indonesia(): void
    {
        config([
            'international_catalog.countries.MY.enabled' => true,
            'international_catalog.countries.SG.enabled' => true,
            'international_catalog.countries.TH.enabled' => true,
            'international_catalog.countries.JP.enabled' => true,
            'international_catalog.countries.KR.enabled' => true,
        ]);

        foreach (['MY', 'SG', 'TH', 'JP', 'KR'] as $code) {
            $cat = new ServiceCategory([
                'name'         => "Mobile Legends ({$code})",
                'label'        => "Mobile Legends ({$code})",
                'country_code' => $code,
            ]);

            $html = view('store.partials.country-flag-badge', ['category' => $cat])->render();

            $this->assertStringContainsString('aligo-flag-circle', $html, "Circular flag missing for {$code}");
            $this->assertStringContainsString('data-country-code="' . $code . '"', $html);
            $this->assertStringNotContainsString('aligo-flag-ribbon', $html);
            $this->assertSame("Mobile Legends {$code}", $cat->display_label);
        }

        // Indonesia category renders NO flag overlay and keeps original label
        foreach ([null, '', 'ID'] as $idCode) {
            $idCat = new ServiceCategory([
                'name'         => 'Mobile Legends',
                'label'        => 'Mobile Legends',
                'country_code' => $idCode,
            ]);

            $html = trim(view('store.partials.country-flag-badge', ['category' => $idCat])->render());
            $this->assertSame('', $html);
            $this->assertSame('Mobile Legends', $idCat->display_label);
        }
    }
}
