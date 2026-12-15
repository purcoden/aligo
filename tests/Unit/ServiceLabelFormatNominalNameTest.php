<?php

namespace Tests\Unit;

use App\Support\ServiceLabel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * formatNominalName() dipakai HANYA di kartu nominal storefront (lihat
 * StorefrontController::nominalItem()) — merapikan pola bonus tanpa
 * menyentuh clean() yang dipakai luas di admin/email/invoice/riwayat.
 */
class ServiceLabelFormatNominalNameTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string}> */
    public static function bonusPatterns(): array
    {
        return [
            'contoh dari permintaan' => ['28 Diamonds (25 + 3 Bonus)', '28 (25+3) Diamonds'],
            'angka besar dengan pemisah ribuan' => ['1.060 Diamonds (1.000 + 60 Bonus)', '1.060 (1.000+60) Diamonds'],
            'bonus nol' => ['5 Diamonds (5 + 0 Bonus)', '5 (5+0) Diamonds'],
            'label dua kata' => ['680 Diamond Pass (600 + 80 Bonus)', '680 (600+80) Diamond Pass'],
            'spasi tidak rata di sekitar tanda plus' => ['55 Diamonds (50+5 Bonus)', '55 (50+5) Diamonds'],
        ];
    }

    #[DataProvider('bonusPatterns')]
    public function test_pola_bonus_dirapikan(string $raw, string $expected): void
    {
        $this->assertSame($expected, ServiceLabel::formatNominalName($raw));
    }

    /** @return array<string, array{0: string}> */
    public static function nonBonusPatterns(): array
    {
        return [
            'weekly pass tanpa bonus' => ['Weekly Diamond Pass'],
            'nominal polos tanpa kurung' => ['86 Diamonds'],
            'kurung tapi bukan bonus' => ['Starlight Member (30 Hari)'],
            'kosong' => [''],
            'null' => [null],
        ];
    }

    #[DataProvider('nonBonusPatterns')]
    public function test_pola_non_bonus_tidak_berubah(?string $raw): void
    {
        $this->assertSame(ServiceLabel::clean($raw), ServiceLabel::formatNominalName($raw));
    }

    public function test_emoji_marketing_tetap_dibuang_sebelum_dicek_pola_bonus(): void
    {
        $this->assertSame(
            '28 (25+3) Diamonds',
            ServiceLabel::formatNominalName('28 Diamonds (25 + 3 Bonus) ⚡')
        );
    }
}
