<?php

namespace Tests\Unit;

use App\Support\ServiceLabel;
use Tests\TestCase;

class ServiceLabelFormatNominalNameTest extends TestCase
{
    public function test_cleans_redundant_game_and_indonesia_labels(): void
    {
        $this->assertSame(
            'Weekly Diamond Pass',
            ServiceLabel::formatNominalName('Mobile Legends Weekly Diamond Pass (Indonesia)', 'MOBILE LEGENDS')
        );
        $this->assertSame(
            'Weekly Diamond Pass',
            ServiceLabel::formatNominalName('MOBILE LEGENDS Weekly Diamond Pass', 'MOBILE LEGENDS')
        );
        $this->assertSame(
            '5 Diamond',
            ServiceLabel::formatNominalName('MOBILE LEGENDS 5 Diamond', 'MOBILE LEGENDS')
        );
        $this->assertSame(
            '70 Diamonds',
            ServiceLabel::formatNominalName('Free Fire Max 70 Diamonds', 'Free Fire Max')
        );
    }

    public function test_cleans_brand_aliases_and_vouchers_across_categories(): void
    {
        $this->assertSame('40 Vouchers', ServiceLabel::formatNominalName('AOV 40 Vouchers', 'ARENA OF VALOR'));
        $this->assertSame('5 Diamonds', ServiceLabel::formatNominalName('Magic Chess Go Go 5 Diamonds', 'Magic Chess'));
        $this->assertSame('575 RP', ServiceLabel::formatNominalName('League of Legends 575 RP', 'League of Legends PC'));
        $this->assertSame('99 Frost Star', ServiceLabel::formatNominalName('Whiteout Survival 99 Frost Star', 'Whiteout Survival Frost Star'));
        $this->assertSame('Rp 5.000', ServiceLabel::formatNominalName('Google Play Rp. 5.000 INDONESIA REGION', 'GOOGLE PLAY INDONESIA'));
        $this->assertSame('Rp 12.000', ServiceLabel::formatNominalName('Steam Wallet Code Rp 12.000', 'Steam Wallet (IDR)'));
        $this->assertSame('Rp 5.000', ServiceLabel::formatNominalName('Voucher Alfamart Rp 5.000', 'ALFAMART VOUCHER'));
        $this->assertSame('Platinum 30 Hari', ServiceLabel::formatNominalName('Voucher Vidio Platinum 30 Hari', 'Vidio'));
        $this->assertSame('5.000', ServiceLabel::formatNominalName('Three 5.000', 'TRI'));
        $this->assertSame('Paket CLING (CL01) 30 Hari', ServiceLabel::formatNominalName('K-Vision & GOL Paket CLING (CL01)  30 Hari', 'K-VISION dan GOL'));
    }

    public function test_preserves_important_differentiators_and_bonus_format(): void
    {
        $this->assertSame(
            '28 (25+3) Diamonds',
            ServiceLabel::formatNominalName('MOBILE LEGENDS 28 Diamonds (25 + 3 Bonus)', 'MOBILE LEGENDS')
        );
        $this->assertSame(
            'Weekly Diamond Pass (Brazil)',
            ServiceLabel::formatNominalName('Mobile Legends Weekly Diamond Pass (Brazil)', 'MOBILE LEGENDS')
        );
        $this->assertSame(
            'Cek Nama Pengguna DANA',
            ServiceLabel::formatNominalName('Cek Nama Pengguna DANA', 'DANA')
        );
        $this->assertSame(
            '1.200 PB Cash',
            ServiceLabel::formatNominalName('1.200 PB Cash', 'POINT BLANK')
        );
    }
}
