<?php

namespace Tests\Feature;

use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Services\Seo\SitemapGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoGeoAeoComplianceTest extends TestCase
{
    use RefreshDatabase;

    public function test_robots_txt_explicitly_allows_ai_search_crawlers_and_protects_private_paths(): void
    {
        $robots = (new SitemapGenerator('https://aligo.id'))->robots();

        foreach (['User-agent: *', 'User-agent: OAI-SearchBot', 'User-agent: ChatGPT-User', 'User-agent: PerplexityBot', 'User-agent: Claude-SearchBot'] as $agent) {
            $this->assertStringContainsString($agent, $robots);
        }

        $this->assertStringContainsString('Disallow: /admin', $robots);
        $this->assertStringContainsString('Disallow: /checkout', $robots);
        $this->assertStringContainsString('Disallow: /h2h/pricelist', $robots);
        $this->assertStringContainsString('Sitemap: https://aligo.id/sitemap.xml', $robots);
    }

    public function test_homepage_emits_rich_organization_schema_and_large_preview_robots_directive(): void
    {
        $res = $this->get('/');
        $res->assertOk();
        $res->assertSee('content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1"', false);
        $res->assertSee('"@type":"Organization"', false);
        $res->assertSee('"areaServed":{"@type":"Country","name":"Indonesia"}', false);
        $res->assertSee('"knowsAbout":[', false);
        $res->assertSee('"@type":"WebSite"', false);
    }

    public function test_product_page_emits_brand_area_served_and_matching_faq_schema(): void
    {
        $filter = CatalogFilter::firstOrCreate(
            ['key' => 'game'],
            ['label' => 'Game', 'sort_order' => 1, 'is_active' => true]
        );

        $cat = ServiceCategory::create([
            'kind' => VipService::KIND_GAME,
            'country_code' => null,
            'name' => 'Delta Force Indonesia',
            'provider_brand' => 'Delta Force',
            'label' => 'Delta Force',
            'publisher' => 'Garena',
            'input_type' => 'game_id',
            'catalog_filter_id' => $filter->id,
            'slug' => 'delta-force-indonesia',
            'is_active' => true,
        ]);

        VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'kind' => VipService::KIND_GAME,
            'country_scope' => VipService::SCOPE_ID,
            'code' => 'pre37734186',
            'name' => 'Delta Force 18 Delta Coins - Garena',
            'category' => 'Delta Force Indonesia',
            'provider_category' => 'Games',
            'provider_type' => 'Garena',
            'seller_name' => 'Omega Tronik',
            'service_category_id' => $cat->id,
            'price_basic' => 4969,
            'price_premium' => 4969,
            'price_special' => 4969,
            'margin_type' => 'flat',
            'margin_value' => 71,
            'sell_price' => 5040,
            'status' => 'available',
            'unlimited_stock' => true,
            'multi' => true,
            'buyer_product_status' => true,
            'seller_product_status' => true,
            'is_active' => true,
        ]);

        $res = $this->get('/produk/delta-force-indonesia');
        $res->assertOk();
        $res->assertSee('"@type":"Product"', false);
        $res->assertSee('"@type":"Brand","name":"Garena"', false);
        $res->assertSee('"areaServed":{"@type":"Country","name":"Indonesia"}', false);
        $res->assertSee('"@type":"FAQPage"', false);
        $res->assertSee('Apakah halaman ini cocok untuk akun Delta Force Bind Garena Indonesia?', false);
        $res->assertSee('"@type":"BreadcrumbList"', false);
    }

    public function test_faq_and_h2h_and_referral_pages_meet_seo_geo_aeo_standards(): void
    {
        $faq = $this->get('/faq');
        $faq->assertOk();
        $faq->assertSee('"@type":"FAQPage"', false);
        $faq->assertSee('Apa perbedaan katalog Global dan Indonesia atau Regional di ALIGO?', false);
        $faq->assertSee('Apakah ALIGO menyediakan layanan API H2H untuk reseller?', false);

        $h2h = $this->get('/h2h');
        $h2h->assertOk();
        $h2h->assertSee('content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1"', false);
        $h2h->assertSee('"@type":"Service"', false);
        $h2h->assertSee('API Top Up Host to Host (H2H)', false);

        $ref = $this->get('/referral');
        $ref->assertOk();
        $ref->assertSee('<title>Program Referral ALIGO — Komisi Transaksi Digital</title>', false);

        // Pastikan halaman noindex tetap menjaga noindex tanpa tertimpa default index,follow
        $login = $this->get('/masuk');
        $login->assertOk();
        $login->assertSee('content="noindex,nofollow"', false);
        $login->assertDontSee('max-image-preview:large', false);

        // Pastikan llms.txt tidak mencantumkan produk discontinued dan mencantumkan Delta Force ID & Global
        $llms = (string) file_get_contents(public_path('llms.txt'));
        $this->assertStringNotContainsString('UniPin', $llms);
        $this->assertStringNotContainsString('Spotify', $llms);
        $this->assertStringNotContainsString('Pertamina Gas', $llms);
        $this->assertStringContainsString('https://aligo.id/produk/delta-force-indonesia', $llms);
        $this->assertStringContainsString('https://aligo.id/produk/delta-force', $llms);
    }
}
