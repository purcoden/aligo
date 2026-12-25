<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontFirstTopUpTitleTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_legends_storefront_renders_exact_first_top_up_titles(): void
    {
        $category = ServiceCategory::create([
            'name'      => 'MOBILE LEGENDS',
            'label'     => 'MOBILE LEGENDS',
            'slug'      => 'mobile-legends',
            'kind'      => VipService::KIND_GAME,
            'is_active' => true,
        ]);

        $rawServices = [
            ['code' => 'mlftu50',  'name' => 'Mobile Legends First Top Up 50+Bonus Diamonds (Indonesia)',  'cost' => 15779,  'sell' => 15900],
            ['code' => 'mlftu150', 'name' => 'Mobile Legends First Top Up 150+Bonus Diamonds (Indonesia)', 'cost' => 46978,  'sell' => 48000],
            ['code' => 'mlftu250', 'name' => 'Mobile Legends First Top Up 250+Bonus Diamonds (Indonesia)', 'cost' => 76351,  'sell' => 77600],
            ['code' => 'mlftu500', 'name' => 'Mobile Legends First Top Up 500+Bonus Diamonds (Indonesia)', 'cost' => 156564, 'sell' => 158600],
        ];

        foreach ($rawServices as $item) {
            VipService::create([
                'service_category_id' => $category->id,
                'category'            => 'MOBILE LEGENDS',
                'provider'            => VipService::PROVIDER_DIGIFLAZZ,
                'kind'                => VipService::KIND_GAME,
                'code'                => $item['code'],
                'name'                => $item['name'],
                'price_basic'         => $item['cost'],
                'sell_price'          => $item['sell'],
                'margin_type'         => 'flat',
                'margin_value'        => $item['sell'] - $item['cost'],
                'is_active'           => true,
                'unlimited_stock'     => true,
            ]);
        }

        $response = $this->get('/produk/mobile-legends');
        $response->assertOk();

        $html = $response->getContent();
        $this->assertIsString($html);

        $expectedTitles = [
            '100 (50+50) Diamonds - First Top Up',
            '300 (150+150) Diamonds - First Top Up',
            '500 (250+250) Diamonds - First Top Up',
            '1000 (500+500) Diamonds - First Top Up',
        ];

        foreach ($expectedTitles as $title) {
            $this->assertStringContainsString('"name":"' . $title . '"', $html);
        }

        $this->assertStringNotContainsString('First Top Up 50+Bonus Diamonds', $html);
        $this->assertStringNotContainsString('First Top Up 150+Bonus Diamonds', $html);
        $this->assertStringNotContainsString('First Top Up 250+Bonus Diamonds', $html);
        $this->assertStringNotContainsString('First Top Up 500+Bonus Diamonds', $html);

        // Pastikan blok artikel panjang, FAQ, dan FAQPage JSON-LD tidak dirender di halaman produk,
        // sementara BreadcrumbList dan Product/AggregateOffer tetap dipertahankan.
        $this->assertStringNotContainsString('Kenapa top up di ALIGO', $html);
        $this->assertStringNotContainsString('Layanan &amp; Panduan Terkait', $html);
        $this->assertStringNotContainsString('Pertanyaan yang sering diajukan', $html);
        $this->assertStringNotContainsString('class="product-about"', $html);
        $this->assertStringNotContainsString('"@type":"FAQPage"', $html);
        $this->assertStringContainsString('"@type":"BreadcrumbList"', $html);
    }
}
