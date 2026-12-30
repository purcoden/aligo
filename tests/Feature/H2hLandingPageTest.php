<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\ServiceCountryMapping;
use App\Models\VipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class H2hLandingPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['vipayment.enabled' => false, 'vipayment.not_sellable' => []]);
    }

    public function test_h2h_route_matches_reference_structure_without_extra_sections(): void
    {
        $cat = ServiceCategory::create([
            'kind' => VipService::KIND_GAME,
            'name' => 'MOBILE LEGENDS',
            'label' => 'MOBILE LEGENDS',
            'slug' => 'mobile-legends',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        VipService::create([
            'kind' => VipService::KIND_GAME,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $cat->id,
            'code' => 'ml_86',
            'category' => 'MOBILE LEGENDS',
            'provider_category' => 'Games',
            'name' => 'Mobile Legends 86 Diamonds',
            'price_basic' => 22000,
            'margin_type' => 'flat',
            'margin_value' => 800,
            'sell_price' => 22800,
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
        ]);

        $response = $this->get('/h2h');
        $response->assertOk();

        // 7 elemen wajib sesuai referensi
        $response->assertSee('Mitra H2H ALIGO');
        $response->assertSee('Daftar H2H');
        $response->assertSee('Bergabung Sekarang!');
        $response->assertSee('Hubungi Kami');
        $response->assertSee('Daftar Harga');
        $response->assertSee('Proses Pendaftaran');
        $response->assertSee('Deposit Saldo Mitra');
        $response->assertSee('Daftar Produk ALIGO');
        $response->assertSee('Daftar Produk dan Harga Setiap Item');
        $response->assertSee('Daftar Sekarang dan Nikmati Harga Terbaik!');
        $response->assertSee('Harga Kompetitif');
        $response->assertSee('Legal &amp; Terpercaya', false);
        $response->assertSee('ALIGO H2H. All rights reserved.');

        // Tombol Masuk dihapus dari halaman publik H2H
        $response->assertDontSee('>Masuk<', false);
        $response->assertDontSee(route('storefront.login'), false);

        // Modal pendaftaran H2H belum dibuka
        $response->assertSee('id="h2h-reg-modal"', false);
        $response->assertSee('Pendaftaran H2H Belum Dibuka');
        $response->assertSee('tahap pengembangan');
        $response->assertDontSee('Tidak Tersedia');

        // Tombol Download CSV dihapus, Refresh manual + auto-refresh 600 detik aktif
        $response->assertDontSee('h2h-download-btn', false);
        $response->assertDontSee('text/csv', false);
        $response->assertSee('id="h2h-refresh-btn"', false);
        $response->assertSee('data-refresh-interval="600"', false);
        $response->assertSee('AUTO_REFRESH_INTERVAL_MS = 600000', false);
        $response->assertSee('visibilitychange', false);

        // Pastikan tidak ada section tambahan di luar referensi
        $response->assertDontSee('Preview Konseptual');
        $response->assertDontSee('FAQ Kemitraan H2H');
        $response->assertDontSee('Program Referral');

        // SEO Sitelinks: canonical unik, Open Graph, valid JSON-LD WebPage + BreadcrumbList, tanpa unused font preload
        $html = $response->getContent();
        $this->assertSame(1, substr_count($html, 'rel="canonical"'));
        $response->assertSee('property="og:title"', false);
        $response->assertSee('property="og:url"', false);
        $response->assertSee('application/ld+json', false);
        $response->assertSee('"@type":"BreadcrumbList"', false);
        $response->assertSee('"@type":"WebPage"', false);
        $response->assertSee('scope="col"', false);
        $response->assertDontSee('barlow-latin-400-normal.woff2', false);
        $response->assertDontSee('ALIGO Digital', false);
    }

    public function test_navigation_and_footer_link_to_h2h_without_breaking_home(): void
    {
        $cat = ServiceCategory::create([
            'kind' => VipService::KIND_PREPAID,
            'name' => 'PLN',
            'label' => 'PLN',
            'slug' => 'pln',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        VipService::create([
            'kind' => VipService::KIND_PREPAID,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $cat->id,
            'code' => 'pln_20',
            'category' => 'PLN',
            'provider_category' => 'PLN',
            'name' => 'Token Listrik PLN 20.000',
            'price_basic' => 20200,
            'margin_type' => 'flat',
            'margin_value' => 800,
            'sell_price' => 21000,
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
        ]);

        $home = $this->get('/')->assertOk();
        $home->assertSee(route('storefront.h2h'), false);
        // Menu H2H hanya di menu grid & footer, TIDAK di navbar utama (.tgz-navbar__sub)
        $home->assertDontSee('<span>H2H / API</span>', false);
        $home->assertSee('Mitra H2H &amp; API', false);

        // SEO Beranda: Organization + WebSite JSON-LD hanya memakai identitas resmi ALIGO (tanpa "ALIGO Digital")
        $homeHtml = $home->getContent();
        $this->assertSame(1, substr_count($homeHtml, 'rel="canonical"'));
        $home->assertSee('"@type":"Organization"', false);
        $home->assertSee('"@type":"WebSite"', false);
        $home->assertSee('"name":"ALIGO"', false);
        $home->assertDontSee('"alternateName"', false);
        $home->assertDontSee('ALIGO Digital', false);
    }

    public function test_h2h_seller_registration_and_docs_routes_are_not_exposed(): void
    {
        $blockedPaths = [
            '/h2h/register',
            '/h2h/daftar',
            '/h2h/docs',
            '/h2h/dokumentasi',
            '/docs/h2h',
            '/api/h2h/register',
            '/api/docs',
            '/swagger',
        ];

        foreach ($blockedPaths as $path) {
            $this->get($path)->assertNotFound();
        }

        $this->post('/h2h/register')->assertNotFound();
        $this->post('/api/h2h/register')->assertNotFound();
    }

    public function test_llms_txt_only_lists_available_public_pages_without_unreleased_h2h_claims(): void
    {
        $llmsPath = public_path('llms.txt');
        $this->assertFileExists($llmsPath);

        $content = file_get_contents($llmsPath);
        $this->assertIsString($content);
        $this->assertStringContainsString('https://aligo.id/', $content);
        $this->assertStringContainsString('https://aligo.id/h2h', $content);
        $this->assertStringContainsString('belum dibuka', $content);

        // Tidak boleh mengklaim fitur yang belum tersedia
        $this->assertStringNotContainsStringIgnoringCase('dokumentasi h2h', $content);
        $this->assertStringNotContainsStringIgnoringCase('dashboard seller', $content);
        $this->assertStringNotContainsStringIgnoringCase('deposit h2h', $content);
        $this->assertStringNotContainsStringIgnoringCase('registrasi seller', $content);
        $this->assertStringNotContainsStringIgnoringCase('/h2h/docs', $content);
        $this->assertStringNotContainsStringIgnoringCase('/h2h/register', $content);
    }

    public function test_h2h_page_embeds_accurate_country_metadata_without_hardcoded_indonesia_label(): void
    {
        $catId = ServiceCategory::create([
            'kind' => VipService::KIND_GAME,
            'country_code' => null,
            'name' => 'Mobile Legends',
            'label' => 'Mobile Legends',
            'slug' => 'mobile-legends',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        VipService::create([
            'kind' => VipService::KIND_GAME,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $catId->id,
            'country_scope' => VipService::SCOPE_ID,
            'code' => 'ml_id_86',
            'category' => 'Mobile Legends',
            'provider_category' => 'Games',
            'name' => 'Mobile Legends 86 Diamonds',
            'price_basic' => 22000,
            'margin_type' => 'flat',
            'margin_value' => 800,
            'sell_price' => 22800,
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
        ]);

        $catMy = ServiceCategory::create([
            'kind' => VipService::KIND_GAME,
            'country_code' => 'MY',
            'name' => 'Delta Force Garena (Malaysia)',
            'label' => 'Delta Force Garena (Malaysia)',
            'slug' => 'delta-force-garena-malaysia',
            'is_active' => true,
            'sort_order' => 2,
        ]);
        $svcMy = VipService::create([
            'kind' => VipService::KIND_GAME,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $catMy->id,
            'country_scope' => VipService::SCOPE_INTL,
            'code' => 'df_my_19',
            'category' => 'Delta Force Garena (Malaysia)',
            'provider_category' => 'Games',
            'name' => 'Delta Force 19 Coins (MY)',
            'price_basic' => 4500,
            'margin_type' => 'flat',
            'margin_value' => 530,
            'sell_price' => 5030,
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
        ]);
        ServiceCountryMapping::create([
            'service_category_id' => $catMy->id,
            'vip_service_id' => $svcMy->id,
            'country_code' => 'MY',
            'region_badge' => 'MY',
            'region_note' => 'Malaysia',
            'is_active' => true,
        ]);

        $response = $this->get('/h2h')->assertOk();
        $html = $response->getContent();

        // Tidak boleh ada hardcode label Indonesia di renderer tabel JS
        $this->assertStringNotContainsString("· Indonesia</div>", $html);
        $this->assertStringNotContainsString("<span>Indonesia</span></span>", $html);
        $this->assertStringContainsString('resolveItemRegion', $html);
        $this->assertStringContainsString('regionCellHtml', $html);

        // Metadata negara untuk produk ID dan MY tersemat akurat di payload JSON halaman
        $this->assertStringContainsString('"country_code":"ID","country_label":"Indonesia","region_valid":true', $html);
        $this->assertStringContainsString('"country_code":"MY","country_label":"Malaysia","region_valid":true', $html);
    }

    public function test_h2h_page_renders_sorted_filters_and_cleaned_nominals(): void
    {
        $catTh = ServiceCategory::create([
            'kind' => VipService::KIND_GAME,
            'country_code' => 'TH',
            'name' => 'Valorant (Thailand)',
            'label' => 'Valorant (Thailand)',
            'slug' => 'valorant-thailand',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $svcTh = VipService::create([
            'kind' => VipService::KIND_GAME,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $catTh->id,
            'country_scope' => VipService::SCOPE_INTL,
            'code' => 'val_th_475',
            'category' => 'Valorant (Thailand)',
            'provider_category' => 'Games',
            'name' => 'Valorant 475 VP (Thailand)',
            'price_basic' => 60000,
            'margin_type' => 'flat',
            'margin_value' => 1500,
            'sell_price' => 61500,
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
        ]);
        ServiceCountryMapping::create([
            'service_category_id' => $catTh->id,
            'vip_service_id' => $svcTh->id,
            'country_code' => 'TH',
            'region_badge' => 'TH',
            'region_note' => 'Thailand',
            'is_active' => true,
        ]);

        $catId = ServiceCategory::create([
            'kind' => VipService::KIND_GAME,
            'country_code' => null,
            'name' => 'free fire',
            'label' => 'free fire',
            'slug' => 'free-fire',
            'is_active' => true,
            'sort_order' => 99,
        ]);
        VipService::create([
            'kind' => VipService::KIND_GAME,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $catId->id,
            'country_scope' => VipService::SCOPE_ID,
            'code' => 'ff_global_70',
            'category' => 'free fire',
            'provider_category' => 'Games',
            'name' => 'Free Fire 70 Diamonds (Global)',
            'price_basic' => 9000,
            'margin_type' => 'flat',
            'margin_value' => 300,
            'sell_price' => 9300,
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
        ]);

        $response = $this->get('/h2h')->assertOk();
        $html = $response->getContent();

        $response->assertSee('id="h2h-region-filter"', false);
        $response->assertSee('id="h2h-group-filter"', false);
        $response->assertSee('id="h2h-brand-select"', false);

        // Urutan option di SSR HTML harus A-Z case-insensitive: "free fire" sebelum "Valorant (Thailand)"
        $posFf = strpos($html, '<option value="free-fire">free fire</option>');
        $posVal = strpos($html, '<option value="valorant-thailand">Valorant (Thailand)</option>');
        $this->assertNotFalse($posFf);
        $this->assertNotFalse($posVal);
        $this->assertLessThan($posVal, $posFf);

        // Urutan wilayah A-Z: Indonesia sebelum Thailand
        $posId = strpos($html, '<option value="ID">Indonesia</option>');
        $posTh = strpos($html, '<option value="TH">Thailand</option>');
        $this->assertNotFalse($posId);
        $this->assertNotFalse($posTh);
        $this->assertLessThan($posTh, $posId);

        // Nominal di payload JSON bersih dari (Global) dan (Thailand)
        $this->assertStringContainsString('"code":"ff_global_70","name":"Free Fire 70 Diamonds"', $html);
        $this->assertStringContainsString('"code":"val_th_475","name":"Valorant 475 VP"', $html);
        $this->assertStringNotContainsString('Free Fire 70 Diamonds (Global)', $html);
        $this->assertStringNotContainsString('Valorant 475 VP (Thailand)', $html);
    }
}
