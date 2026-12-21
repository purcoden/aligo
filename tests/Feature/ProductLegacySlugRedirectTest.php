<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductLegacySlugRedirectTest extends TestCase
{
    use RefreshDatabase;

    private function createActiveCategory(string $slug, string $name): ServiceCategory
    {
        $category = ServiceCategory::create([
            'name'       => $name,
            'label'      => $name,
            'slug'       => $slug,
            'kind'       => 'game',
            'is_active'  => true,
            'sort_order' => 1,
        ]);

        VipService::create([
            'service_category_id' => $category->id,
            'provider'            => 'digiflazz',
            'code'                => strtoupper(str_replace('-', '_', $slug)) . '_1',
            'name'                => $name . ' Item 1',
            'game'                => $name,
            'category'            => 'Game',
            'price_basic'         => 10000,
            'sell_price'          => 11000,
            'status'              => 'available',
            'is_active'           => true,
        ]);

        return $category;
    }

    public function test_equivalent_legacy_slugs_redirect_301_to_active_canonical_slug(): void
    {
        $this->createActiveCategory('mobile-legends', 'Mobile Legends');
        $this->createActiveCategory('dana', 'DANA');
        $this->createActiveCategory('telkomsel-2', 'Telkomsel');

        $this->get('/produk/mobile-legends-b')
            ->assertStatus(301)
            ->assertRedirect(route('storefront.product', 'mobile-legends'));

        $this->get('/produk/prepaid-dana')
            ->assertStatus(301)
            ->assertRedirect(route('storefront.product', 'dana'));

        $this->get('/produk/telkomsel')
            ->assertStatus(301)
            ->assertRedirect(route('storefront.product', 'telkomsel-2'));
    }

    public function test_inactive_duplicate_slug_redirects_301_to_active_equivalent_and_discontinued_stays_404(): void
    {
        $this->createActiveCategory('telkomsel-2', 'Telkomsel');

        ServiceCategory::create([
            'name'       => 'Telkomsel Old',
            'label'      => 'Telkomsel Old',
            'slug'       => 'telkomsel',
            'kind'       => 'prepaid',
            'is_active'  => false,
            'sort_order' => 2,
        ]);

        ServiceCategory::create([
            'name'       => 'Netflix Premium',
            'label'      => 'Netflix Premium',
            'slug'       => 'game-netflix-premium',
            'kind'       => 'game',
            'is_active'  => false,
            'sort_order' => 3,
        ]);

        $this->get('/produk/telkomsel')
            ->assertStatus(301)
            ->assertRedirect(route('storefront.product', 'telkomsel-2'));

        $this->get('/produk/game-netflix-premium')->assertNotFound();
    }

    public function test_production_canonical_telkomsel_returns_200_and_telkomsel_2_redirects_301(): void
    {
        $this->createActiveCategory('telkomsel', 'Telkomsel');

        $this->get('/produk/telkomsel')->assertOk();
        $this->get('/produk/telkomsel-2')
            ->assertStatus(301)
            ->assertRedirect(route('storefront.product', 'telkomsel'));
    }

    public function test_discontinued_products_still_return_404(): void
    {
        $this->createActiveCategory('mobile-legends', 'Mobile Legends');

        foreach (['game-netflix-premium', 'tiktok-followers-s2', 'game-capcut-pro', 'game-canva-pro'] as $deadSlug) {
            $this->get("/produk/{$deadSlug}")->assertNotFound();
        }
    }
}
