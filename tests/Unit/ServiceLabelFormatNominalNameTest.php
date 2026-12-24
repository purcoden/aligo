<?php

namespace Tests\Unit;

use App\Models\VipService;
use App\Support\ServiceLabel;
use Tests\TestCase;

class ServiceLabelFormatNominalNameTest extends TestCase
{
    public function test_cleans_redundant_game_prefix_and_indonesia_on_game_categories(): void
    {
        $game = VipService::KIND_GAME;

        $this->assertSame(
            'Weekly Diamond Pass',
            ServiceLabel::formatNominalName('Mobile Legends Weekly Diamond Pass (Indonesia)', 'MOBILE LEGENDS', $game)
        );
        $this->assertSame(
            'Weekly Diamond Pass',
            ServiceLabel::formatNominalName('MOBILE LEGENDS Weekly Diamond Pass', 'MOBILE LEGENDS', $game)
        );
        $this->assertSame(
            '5 Diamond',
            ServiceLabel::formatNominalName('MOBILE LEGENDS 5 Diamond', 'MOBILE LEGENDS', $game)
        );
        $this->assertSame(
            '70 Diamonds',
            ServiceLabel::formatNominalName('Free Fire Max 70 Diamonds', 'Free Fire Max', $game)
        );
        $this->assertSame('40 Vouchers', ServiceLabel::formatNominalName('AOV 40 Vouchers', 'ARENA OF VALOR', $game));
        $this->assertSame('5 Diamonds', ServiceLabel::formatNominalName('Magic Chess Go Go 5 Diamonds', 'Magic Chess', $game));
        $this->assertSame('575 RP', ServiceLabel::formatNominalName('League of Legends 575 RP', 'League of Legends PC', $game));
        $this->assertSame('99 Frost Star', ServiceLabel::formatNominalName('Whiteout Survival 99 Frost Star', 'Whiteout Survival Frost Star', $game));
        $this->assertSame('1.200 PB Cash', ServiceLabel::formatNominalName('1.200 PB Cash', 'POINT BLANK', $game));
    }

    public function test_preserves_full_first_top_up_details_and_non_indonesia_regions(): void
    {
        $game = VipService::KIND_GAME;

        $this->assertSame(
            '100 (50+50) Diamonds - First Top Up',
            ServiceLabel::formatNominalName('MOBILE LEGENDS 100 (50+50) Diamonds - First Top Up', 'MOBILE LEGENDS', $game)
        );
        $this->assertSame(
            '300 (150+150) Diamonds - First Top Up',
            ServiceLabel::formatNominalName('MOBILE LEGENDS 300 (150+150) Diamonds - First Top Up', 'MOBILE LEGENDS', $game)
        );
        $this->assertSame(
            '500 (250+250) Diamonds - First Top Up',
            ServiceLabel::formatNominalName('MOBILE LEGENDS 500 (250+250) Diamonds - First Top Up', 'MOBILE LEGENDS', $game)
        );
        $this->assertSame(
            '1000 (500+500) Diamonds - First Top Up',
            ServiceLabel::formatNominalName('MOBILE LEGENDS 1000 (500+500) Diamonds - First Top Up', 'MOBILE LEGENDS', $game)
        );
        $this->assertSame(
            '100 (50+50) Diamonds - First Top Up',
            ServiceLabel::formatNominalName('100 (50+50) Diamonds - First Top Up', 'MOBILE LEGENDS', $game)
        );
        // Format mentah dari sinkronisasi Digiflazz production: "Mobile Legends First Top Up 50+Bonus Diamonds (Indonesia)"
        $this->assertSame(
            '100 (50+50) Diamonds - First Top Up',
            ServiceLabel::formatNominalName('Mobile Legends First Top Up 50+Bonus Diamonds (Indonesia)', 'MOBILE LEGENDS', $game)
        );
        $this->assertSame(
            '300 (150+150) Diamonds - First Top Up',
            ServiceLabel::formatNominalName('Mobile Legends First Top Up 150+Bonus Diamonds (Indonesia)', 'MOBILE LEGENDS', $game)
        );
        $this->assertSame(
            '500 (250+250) Diamonds - First Top Up',
            ServiceLabel::formatNominalName('Mobile Legends First Top Up 250+Bonus Diamonds (Indonesia)', 'MOBILE LEGENDS', $game)
        );
        $this->assertSame(
            '1000 (500+500) Diamonds - First Top Up',
            ServiceLabel::formatNominalName('Mobile Legends First Top Up 500+Bonus Diamonds (Indonesia)', 'MOBILE LEGENDS', $game)
        );
        $this->assertSame(
            '28 (25+3) Diamonds',
            ServiceLabel::formatNominalName('MOBILE LEGENDS 28 Diamonds (25 + 3 Bonus)', 'MOBILE LEGENDS', $game)
        );
        $this->assertSame(
            'Weekly Diamond Pass (Brazil)',
            ServiceLabel::formatNominalName('Mobile Legends Weekly Diamond Pass (Brazil)', 'MOBILE LEGENDS', $game)
        );
    }

    public function test_preserves_original_names_for_internet_pulsa_ewallet_and_vouchers(): void
    {
        $prepaid = VipService::KIND_PREPAID;

        // Internet & Pulsa
        $this->assertSame('Telkomsel 3.000', ServiceLabel::formatNominalName('Telkomsel 3.000', 'TELKOMSEL', $prepaid));
        $this->assertSame('Axis Data SS 2 GB 3 Hari', ServiceLabel::formatNominalName('Axis Data SS 2 GB 3 Hari', 'AXIS', $prepaid));
        $this->assertSame('Three 5.000', ServiceLabel::formatNominalName('Three 5.000', 'TRI', $prepaid));

        // E-Wallet
        $this->assertSame('DANA 10.000', ServiceLabel::formatNominalName('DANA 10.000', 'DANA', $prepaid));
        $this->assertSame('Cek Nama Pengguna DANA', ServiceLabel::formatNominalName('Cek Nama Pengguna DANA', 'DANA', $prepaid));
        $this->assertSame('OVO 20.000', ServiceLabel::formatNominalName('OVO 20.000', 'OVO', $prepaid));
        $this->assertSame('Go Pay 10.000', ServiceLabel::formatNominalName('Go Pay 10.000', 'GO PAY', $prepaid));
        $this->assertSame('SHOPEE PAY 20.000', ServiceLabel::formatNominalName('SHOPEE PAY 20.000', 'SHOPEE PAY', $prepaid));

        // Voucher & Layanan
        $this->assertSame('Google Play Rp. 5.000 INDONESIA REGION', ServiceLabel::formatNominalName('Google Play Rp. 5.000 INDONESIA REGION', 'GOOGLE PLAY INDONESIA', $prepaid));
        $this->assertSame('Steam Wallet Code Rp 12.000', ServiceLabel::formatNominalName('Steam Wallet Code Rp 12.000', 'Steam Wallet (IDR)', $prepaid));
        $this->assertSame('Voucher Alfamart Rp 5.000', ServiceLabel::formatNominalName('Voucher Alfamart Rp 5.000', 'ALFAMART VOUCHER', $prepaid));
        $this->assertSame('Voucher Vidio Platinum 30 Hari', ServiceLabel::formatNominalName('Voucher Vidio Platinum 30 Hari', 'Vidio', $prepaid));
        $this->assertSame('K-Vision & GOL Paket CLING (CL01) 30 Hari', ServiceLabel::formatNominalName('K-Vision & GOL Paket CLING (CL01)  30 Hari', 'K-VISION dan GOL', $prepaid));
        $this->assertSame('PLN 10.000', ServiceLabel::formatNominalName('PLN 10.000', 'PLN', $prepaid));
    }

    public function test_mlbb_pass_icons_match_both_short_and_digiflazz_prefixed_names(): void
    {
        $this->assertSame(
            ServiceLabel::MLBB_WEEKLY_ELITE_ICON,
            ServiceLabel::mlbbPassIcon('MOBILE LEGENDS', 'MOBILE LEGENDS Weekly Elite Bundle')
        );
        $this->assertSame(
            ServiceLabel::MLBB_WEEKLY_ELITE_ICON,
            ServiceLabel::mlbbPassIcon('MOBILE LEGENDS', 'Weekly Elite Pack')
        );
        $this->assertSame(
            ServiceLabel::MLBB_MONTHLY_EPIC_ICON,
            ServiceLabel::mlbbPassIcon('MOBILE LEGENDS', 'MOBILE LEGENDS Monthly Epic Bundle')
        );
        $this->assertSame(
            ServiceLabel::MLBB_MONTHLY_EPIC_ICON,
            ServiceLabel::mlbbPassIcon('MOBILE LEGENDS', 'Monthly Epic Pack')
        );
        $this->assertSame(
            ServiceLabel::MLBB_TWILIGHT_PASS_ICON,
            ServiceLabel::mlbbPassIcon('MOBILE LEGENDS', 'Mobile Legends Twilight Pass (Indonesia)')
        );
        $this->assertSame(
            ServiceLabel::MLBB_FIRST_TOPUP_ICON,
            ServiceLabel::mlbbPassIcon('MOBILE LEGENDS', 'Mobile Legends First Top Up 50+Bonus Diamonds (Indonesia)')
        );
    }
}
