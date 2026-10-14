<?php

namespace Tests\Unit;

use App\Support\SeoTitle;
use PHPUnit\Framework\TestCase;

/** Judul SEO halaman produk (config/seo_titles.php) — lapisan tampilan, tanpa DB. */
class SeoTitleTest extends TestCase
{
    private function rules(): array
    {
        return require __DIR__ . '/../../config/seo_titles.php';
    }

    private function seo(string $provider, ?string $label, bool $game = false): string
    {
        $rules = $this->rules();
        return SeoTitle::name($provider, $label, $game, $rules['exact'], $rules['abbr']);
    }

    public function test_provider_names_map_to_intent_titles(): void
    {
        $this->assertSame('Beli Pulsa & Paket Data Telkomsel', $this->seo('TELKOMSEL', 'TELKOMSEL'));
        $this->assertSame('Beli Token Listrik PLN', $this->seo('Token Listrik', 'Token Listrik'));
        $this->assertSame('Top Up Saldo DANA', $this->seo('DANA', 'DANA'));
        $this->assertSame('Top Up Saldo GoPay', $this->seo('GO PAY', 'GO PAY'));
        $this->assertSame('Beli Pulsa & Paket Data by.U', $this->seo('BY.U', 'BY.U'));
    }

    public function test_search_abbreviation_is_appended_once_to_popular_brands(): void
    {
        $this->assertSame('Top Up Mobile Legends ID (ML)', $this->seo('Mobile Legends B', 'Mobile Legends ID', true));
        $this->assertSame('Top Up Free Fire (FF)', $this->seo('Free Fire', 'Free Fire', true));
        $this->assertSame('Top Up Free Fire Max Global (FF Max)', $this->seo('Free Fire Max Global', 'Free Fire Max Global', true));
        $this->assertSame('Top Up Free Fire Max (FF Max)', $this->seo('Free Fire Max', 'Free Fire Max', true));
        // Sudah memuat singkatan -> tidak diulang; merek lain tidak disentuh.
        $this->assertSame('Top Up Mobile Legends ML', $this->seo('x', 'Mobile Legends ML', true));
        $this->assertSame('Top Up Freefire Arena', $this->seo('x', 'Freefire Arena', true));
    }

    public function test_default_verb_follows_product_kind_and_is_not_repeated(): void
    {
        $this->assertSame('Top Up Valorant', $this->seo('Valorant', 'Valorant', true));
        $this->assertSame('Voucher Valorant', $this->seo('Voucher Valorant', 'Voucher Valorant', true));
        $this->assertSame('Beli Netflix Premium', $this->seo('Netflix Premium', 'Netflix Premium', false));
    }

    public function test_clean_fixes_all_caps_and_drops_price_claims(): void
    {
        $this->assertSame('Bakmi GM', SeoTitle::clean('BAKMI GM'));
        $this->assertSame('China Topup', SeoTitle::clean('CHINA TOPUP'));
        $this->assertSame('Garena Shell', SeoTitle::clean('Garena Shell Murah'));
        $this->assertSame('Mobile Legends A', SeoTitle::clean('  Mobile   Legends A '));
        // Label campuran huruf besar-kecil tidak diubah.
        $this->assertSame('PUBG Mobile (GLOBAL)', SeoTitle::clean('PUBG Mobile (GLOBAL)'));
    }

    public function test_limit_cuts_on_word_boundary(): void
    {
        $this->assertSame('Beli Pulsa & Paket Data', SeoTitle::limit('Beli Pulsa & Paket Data Telkomsel Indonesia', 28));
        $this->assertSame('Top Up ML', SeoTitle::limit('Top Up ML', 40));
    }

    public function test_override_titles_are_unique_and_free_of_price_claims(): void
    {
        $values = array_values($this->rules()['exact']);
        $this->assertSame($values, array_values(array_unique($values)), 'judul SEO override harus unik');

        foreach ($values as $title) {
            $this->assertDoesNotMatchRegularExpression('/murah|termurah|terbaik|nomor 1/i', $title);
            $this->assertLessThanOrEqual(40, mb_strlen($title), $title);
        }
    }
}
