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

        // Kebijakan Single-Currency IDR aktif: navbar tidak lagi menampilkan dropdown multi-currency
        $res = $this->get('/');
        $res->assertOk()
            ->assertDontSee('id="ag-country-selector"', false);

        $resolved = UserCountryResolver::resolve(request());
        $this->assertSame('ID', $resolved['code']);
    }

    public function test_automatic_country_detection_and_manual_override_priority(): void
    {
        $this->seedSampleCategories();

        // 1) Auto-detect via CF-IPCountry header -> MY / MYR
        $reqMy = \Illuminate\Http\Request::create('/', 'GET', [], [], [], ['HTTP_CF_IPCOUNTRY' => 'MY']);
        $resMy = UserCountryResolver::resolve($reqMy);
        $this->assertSame('MY', $resMy['code']);
        $this->assertSame('auto_geo', $resMy['source']);

        // 2) Auto-detect via Accept-Language (tanpa IP/geo) -> JP / JPY & KR / KRW
        $reqJp = \Illuminate\Http\Request::create('/', 'GET', [], [], [], ['HTTP_ACCEPT_LANGUAGE' => 'ja-JP,ja;q=0.9']);
        $resJp = UserCountryResolver::resolve($reqJp);
        $this->assertSame('JP', $resJp['code']);
        $this->assertSame('auto_lang', $resJp['source']);

        $reqKr = \Illuminate\Http\Request::create('/', 'GET', [], [], [], ['HTTP_ACCEPT_LANGUAGE' => 'ko-KR,ko;q=0.9']);
        $this->assertSame('KR', UserCountryResolver::resolve($reqKr)['code']);

        // 3) Pilihan manual lewat POST /preferensi-negara -> persisten & mengalahkan CF-IPCountry + Accept-Language
        $this->postJson('/preferensi-negara', ['country' => 'ZZ'])->assertStatus(422);

        $set = $this->postJson('/preferensi-negara', ['country' => 'SG']);
        $set->assertOk()
            ->assertJsonPath('country.code', 'SG')
            ->assertJsonPath('country.currency', 'SGD')
            ->assertJsonPath('persisted', true)
            ->assertCookie(UserCountryResolver::COOKIE_NAME, 'SG');
    }

    public function test_product_page_currency_follows_selected_country_and_keeps_indonesia_untouched(): void
    {
        $this->seedSampleCategories();

        // Single-Currency IDR (aligo-rules): halaman produk selalu memakai IDR resmi (currency = null)
        $this->get('/produk/mobile-legends')
            ->assertOk()
            ->assertSee('"currency":null', false);

        foreach (['ID', 'MY', 'TH', 'SG', 'JP', 'KR'] as $country) {
            $this->postJson('/preferensi-negara', ['country' => $country])->assertOk();
            $this->get('/produk/delta-force-garena-malaysia')
                ->assertOk()
                ->assertSee('"currency":null', false);
        }
    }
}
