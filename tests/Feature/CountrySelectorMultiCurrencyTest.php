<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\ServiceCountryMapping;
use App\Models\VipService;
use App\Support\UserCountryResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengujian Country Selector Navbar & Konsistensi Multi-Currency:
 * 1. 6 pilihan negara di pojok kanan atas navbar (ID/MY/TH/SG/JP/KR) + 6 SVG bendera valid.
 * 2. Automatic country detection multi-signal (Geo CDN + Accept-Language) + default ID / IDR.
 * 3. Pilihan manual via POST /preferensi-negara persisten & selalu mengalahkan auto-detect.
 * 4. Konsistensi mata uang pada halaman produk sesuai negara aktif tanpa kebocoran antarnegara.
 * 5. Katalog Indonesia bagi pengunjung ID tetap 100% IDR (identik baseline).
 */
class CountrySelectorMultiCurrencyTest extends TestCase
{
    use RefreshDatabase;

    private function seedSampleCategories(): array
    {
        config(['digiflazz.enabled' => true]);

        $mlId = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => null, 'name' => 'MOBILE LEGENDS',
            'provider_brand' => 'MOBILE LEGENDS', 'label' => 'Mobile Legends', 'slug' => 'mobile-legends',
            'input_type' => 'game_id_zone', 'is_active' => true,
        ]);
        VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $mlId->id, 'code' => 'ml-id-86', 'category' => 'MOBILE LEGENDS',
            'provider_category' => 'Games', 'country_scope' => VipService::SCOPE_ID,
            'name' => 'MLBB 86 Diamonds', 'price_basic' => 20000, 'margin_type' => 'flat',
            'margin_value' => 500, 'sell_price' => 20500, 'status' => 'available', 'is_active' => true,
        ]);

        $dfMy = ServiceCategory::create([
            'kind' => VipService::KIND_GAME, 'country_code' => 'MY', 'name' => 'Delta Force Garena (Malaysia)',
            'provider_brand' => 'Delta Force', 'label' => 'Delta Force Garena (Malaysia)', 'slug' => 'delta-force-garena-malaysia',
            'input_type' => 'game_id', 'is_active' => true,
        ]);
        $dfSku = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ, 'kind' => VipService::KIND_GAME,
            'service_category_id' => $dfMy->id, 'code' => 'pre37636779', 'category' => 'Delta Force Garena (Malaysia)',
            'provider_category' => 'Games', 'provider_type' => 'Malaysia', 'country_scope' => VipService::SCOPE_INTL,
            'name' => 'Delta Force 62 Coins MY', 'price_basic' => 16863, 'margin_type' => 'flat',
            'margin_value' => 537, 'sell_price' => 17400, 'status' => 'available', 'is_active' => true,
        ]);
        ServiceCountryMapping::create([
            'service_category_id' => $dfMy->id, 'vip_service_id' => $dfSku->id,
            'country_code' => 'MY', 'region_badge' => 'Malaysia', 'is_active' => true,
        ]);

        return [$mlId, $dfMy];
    }

    public function test_navbar_renders_all_six_country_options_with_svg_flags_and_defaults_to_indonesia(): void
    {
        $this->seedSampleCategories();

        $res = $this->get('/');
        $res->assertOk()
            ->assertSee('id="ag-country-selector"', false)
            ->assertSee('data-active-country="ID"', false)
            ->assertSee('ID / IDR')
            ->assertSee('MY / MYR')
            ->assertSee('TH / THB')
            ->assertSee('SG / SGD')
            ->assertSee('JP / JPY')
            ->assertSee('KR / KRW');

        foreach (['ID', 'MY', 'TH', 'SG', 'JP', 'KR'] as $code) {
            $res->assertSee('data-flag-code="' . $code . '"', false);
        }

        // Pastikan tombol negara berada di baris navigasi bawah (.tgz-navbar__sub-inner),
        // bukan di baris atas (.tgz-navbar__actions), agar desktop sejajar kanan dan mobile di tengah.
        $html = $res->getContent();
        $subPos = strpos($html, 'tgz-navbar__sub-inner');
        $selPos = strpos($html, 'id="ag-country-selector"');
        $this->assertNotFalse($subPos);
        $this->assertNotFalse($selPos);
        $this->assertGreaterThan($subPos, $selPos);
    }

    public function test_automatic_country_detection_and_manual_override_priority(): void
    {
        $this->seedSampleCategories();

        // 1) Auto-detect via CF-IPCountry header -> MY / MYR
        $this->get('/', ['CF-IPCountry' => 'MY'])
            ->assertOk()
            ->assertSee('data-active-country="MY"', false)
            ->assertSee('data-country-source="auto_geo"', false);

        // 2) Auto-detect via Accept-Language (tanpa IP/geo) -> JP / JPY & KR / KRW
        $this->get('/', ['Accept-Language' => 'ja-JP,ja;q=0.9'])
            ->assertOk()
            ->assertSee('data-active-country="JP"', false)
            ->assertSee('data-country-source="auto_lang"', false);

        $this->get('/', ['Accept-Language' => 'ko-KR,ko;q=0.9'])
            ->assertOk()
            ->assertSee('data-active-country="KR"', false);

        // 3) Pilihan manual lewat POST /preferensi-negara -> persisten & mengalahkan CF-IPCountry + Accept-Language
        $this->postJson('/preferensi-negara', ['country' => 'ZZ'])->assertStatus(422);

        $set = $this->postJson('/preferensi-negara', ['country' => 'SG']);
        $set->assertOk()
            ->assertJsonPath('country.code', 'SG')
            ->assertJsonPath('country.currency', 'SGD')
            ->assertJsonPath('persisted', true)
            ->assertCookie(UserCountryResolver::COOKIE_NAME, 'SG');

        // Request berikutnya dengan header geo MY & bahasa TH tetap harus memakai pilihan manual SG!
        $this->get('/', ['CF-IPCountry' => 'MY', 'Accept-Language' => 'th-TH,th;q=0.9'])
            ->assertOk()
            ->assertSee('data-active-country="SG"', false)
            ->assertSee('data-is-manual="true"', false);
    }

    public function test_product_page_currency_follows_selected_country_and_keeps_indonesia_untouched(): void
    {
        $this->seedSampleCategories();

        // Default ID pengunjung Indonesia di halaman mana pun -> Strict Isolation: currency = null (100% IDR)
        $this->get('/produk/mobile-legends')
            ->assertOk()
            ->assertSee('"currency":null', false);

        $this->get('/produk/delta-force-garena-malaysia')
            ->assertOk()
            ->assertSee('"currency":null', false);

        // Ganti manual ke setiap negara non-ID -> seluruh halaman produk mengikuti mata uang negara pilihan
        $map = ['MY' => 'MYR', 'TH' => 'THB', 'SG' => 'SGD', 'JP' => 'JPY', 'KR' => 'KRW'];
        foreach ($map as $country => $currency) {
            $this->postJson('/preferensi-negara', ['country' => $country])->assertOk();
            $this->get('/produk/delta-force-garena-malaysia')
                ->assertOk()
                ->assertSee('"code":"' . $currency . '"', false);
        }

        // Kembalikan ke ID -> halaman Indonesia kembali currency = null (100% IDR)
        $this->postJson('/preferensi-negara', ['country' => 'ID'])->assertOk();
        $this->get('/produk/mobile-legends')
            ->assertOk()
            ->assertSee('"currency":null', false);
    }
}
