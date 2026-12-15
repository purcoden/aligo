<?php

namespace Tests\Unit;

use App\Models\ServiceCategory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Sejak pemisahan katalog Mobile Legends: setiap nama game/region provider
 * (Mobile Legends A, Mobile Legends (Malaysia), dst) HARUS jadi kategorinya
 * sendiri — sama seperti PUBG/Free Fire. Test ini menjaga supaya penggabungan
 * lama ("semua Mobile Legend* -> satu nama Mobile Legends") tidak diam-diam
 * kembali, dan supaya heuristik "Vilog" untuk via-login tetap konsisten.
 */
class ServiceCategoryNormalizationTest extends TestCase
{
    #[DataProvider('mobileLegendsVariants')]
    public function test_normalize_category_name_keeps_each_provider_variant_distinct(string $variant): void
    {
        $this->assertSame($variant, ServiceCategory::normalizeCategoryName($variant, 'game'));
    }

    public static function mobileLegendsVariants(): array
    {
        return [
            ['Mobile Legends'],
            ['Mobile Legends A'],
            ['Mobile Legends B'],
            ['Mobile Legends Gift'],
            ['Mobile Legends (Global)'],
            ['Mobile Legends (Malaysia)'],
            ['Mobile Legends (Philippines)'],
            ['Mobile Legends (Brazil)'],
            ['Mobile Legends (Russia)'],
            ['Mobile Legends (Singapore)'],
            ['Mobile Legends (Turkey)'],
            ['Mobile Legends Vilog'],
        ];
    }

    public function test_normalize_category_name_only_trims_whitespace(): void
    {
        $this->assertSame('Mobile Legends A', ServiceCategory::normalizeCategoryName('  Mobile Legends A  ', 'game'));
        $this->assertSame('-', ServiceCategory::normalizeCategoryName('', 'game'));
        $this->assertSame('-', ServiceCategory::normalizeCategoryName('   ', 'game'));
    }

    public function test_pubg_and_free_fire_variants_stay_distinct_too(): void
    {
        $this->assertSame('PUBG Mobile (GLOBAL)', ServiceCategory::normalizeCategoryName('PUBG Mobile (GLOBAL)', 'game'));
        $this->assertSame('PUBG Mobile (ID)', ServiceCategory::normalizeCategoryName('PUBG Mobile (ID)', 'game'));
        $this->assertSame('Free Fire Max', ServiceCategory::normalizeCategoryName('Free Fire Max', 'game'));
        $this->assertSame('Free Fire Max Global', ServiceCategory::normalizeCategoryName('Free Fire Max Global', 'game'));
    }

    #[DataProvider('viaLoginNames')]
    public function test_looks_like_via_login_matches_provider_vilog_convention(string $name, bool $expected): void
    {
        $this->assertSame($expected, ServiceCategory::looksLikeViaLogin($name));
    }

    public static function viaLoginNames(): array
    {
        return [
            ['Mobile Legends Vilog', true],
            ['Free Fire Vilog', true],
            ['Genshin Impact Vilog', true],
            ['eFootball 2023 Vilog', true],
            ['mobile legends vilog', true],
            ['Mobile Legends', false],
            ['Mobile Legends A', false],
            ['PUBG Mobile (GLOBAL)', false],
        ];
    }

    public function test_is_blocked_from_sale_combines_id_list_and_vilog_name(): void
    {
        config(['vipayment.not_sellable' => [999]]);

        $byId = new ServiceCategory(['kind' => 'game', 'name' => 'Kategori Uji Internal']);
        $byId->id = 999;
        $this->assertTrue($byId->is_blocked_from_sale);

        $byName = new ServiceCategory(['kind' => 'game', 'name' => 'Mobile Legends Vilog']);
        $byName->id = 123456;
        $this->assertTrue($byName->is_blocked_from_sale, 'kategori "Vilog" harus otomatis terblokir walau id-nya tidak ada di not_sellable');

        $normal = new ServiceCategory(['kind' => 'game', 'name' => 'Mobile Legends A']);
        $normal->id = 123457;
        $this->assertFalse($normal->is_blocked_from_sale);
    }
}
