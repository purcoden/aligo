<?php

namespace Tests\Unit;

use App\Support\SearchKeywords;
use PHPUnit\Framework\TestCase;

/** Alias pencarian (config/search_keywords.php) — tanpa DB, tanpa framework. */
class SearchKeywordsTest extends TestCase
{
    private function rules(): array
    {
        return require __DIR__ . '/../../config/search_keywords.php';
    }

    private function keywords(string ...$names): array
    {
        return SearchKeywords::for($names, $this->rules());
    }

    public function test_normalize_strips_punctuation_and_case(): void
    {
        $this->assertSame('by u', SearchKeywords::normalize('By.U'));
        $this->assertSame('free fire max', SearchKeywords::normalize('  Free-Fire   MAX '));
    }

    public function test_each_game_gets_its_own_aliases(): void
    {
        $ml = $this->keywords('Mobile Legends A');
        $this->assertContains('mlbb', $ml);
        $this->assertContains('diamond ml', $ml);
        $this->assertNotContains('diamond ff', $ml);

        $ff = $this->keywords('Free Fire');
        $this->assertContains('ff', $ff);
        $this->assertContains('freefire', $ff);
        $this->assertNotContains('ff max', $ff);

        $this->assertContains('ff max', $this->keywords('Free Fire Max'));
        $this->assertContains('pubgm', $this->keywords('PUBG Mobile ID'));
        $this->assertContains('vp', $this->keywords('Voucher Valorant'));
        $this->assertContains('codm', $this->keywords('Call of Duty Mobile'));
        $this->assertContains('hsr', $this->keywords('Honkai: Star Rail'));
    }

    public function test_aliases_do_not_leak_between_related_products(): void
    {
        // Audit produksi: PUBG: New State memakai NC, bukan UC; Riot Points milik LoL, bukan Valorant.
        $newState = $this->keywords('PUBG : New State Mobile');
        $this->assertContains('nc', $newState);
        $this->assertNotContains('uc pubg', $newState);
        $this->assertNotContains('riot points', $this->keywords('Valorant'));
        $this->assertContains('riot points', $this->keywords('League of Legends'));
        $this->assertNotContains('abi', $this->keywords('Arena Breakout'));
        $this->assertContains('abi', $this->keywords('Arena Breakout: Infinite (PC)'));
    }

    public function test_ppob_services_are_mapped_by_intent(): void
    {
        $this->assertContains('token listrik', $this->keywords('Token PLN'));
        $this->assertContains('saldo dana', $this->keywords('DANA'));
        $this->assertContains('go pay', $this->keywords('GoPay'));
        $this->assertContains('tsel', $this->keywords('Telkomsel'));
        $this->assertContains('kuota telkomsel', $this->keywords('Telkomsel Data'));
        $this->assertContains('byu', $this->keywords('By.U'));
        $this->assertContains('isi pulsa', $this->keywords('Pulsa Reguler'));
    }

    public function test_matching_is_whole_word_not_substring(): void
    {
        // "tri" tidak boleh cocok ke "Tricky", "xl" tidak ke "Axle", "pln" tidak ke "Plnx".
        $this->assertSame([], $this->keywords('Tricky Towers'));
        $this->assertNotContains('xl axiata', $this->keywords('Axle Game'));
        $this->assertSame([], $this->keywords('Plnx'));
    }

    public function test_unknown_or_empty_category_has_no_aliases(): void
    {
        $this->assertSame([], $this->keywords('Game Tidak Dikenal'));
        $this->assertSame([], SearchKeywords::for([null, ''], $this->rules()));
    }

    public function test_aliases_already_in_the_name_are_not_repeated_and_are_capped(): void
    {
        $this->assertNotContains('valorant points', $this->keywords('Valorant Points'));
        foreach (['Mobile Legends A', 'Telkomsel', 'Token PLN', 'Free Fire Max'] as $name) {
            $keywords = $this->keywords($name);
            $this->assertLessThanOrEqual(40, count($keywords));
            $this->assertSame($keywords, array_values(array_unique($keywords)));
        }
    }

    public function test_config_quality_no_blank_or_duplicate_aliases_per_rule(): void
    {
        foreach ($this->rules() as $i => $rule) {
            $this->assertNotEmpty($rule['match'] ?? [], "rule #{$i} tanpa match");
            $this->assertNotEmpty($rule['keywords'] ?? [], "rule #{$i} tanpa keywords");

            $normalized = array_map([SearchKeywords::class, 'normalize'], $rule['keywords']);
            $this->assertNotContains('', $normalized, "rule #{$i} punya alias kosong");
            $this->assertSame(
                $normalized,
                array_values(array_unique($normalized)),
                'rule #' . $i . ' (' . $rule['match'][0] . ') punya alias duplikat'
            );
        }
    }
}
