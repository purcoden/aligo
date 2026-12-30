<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class CountryFlagRibbonUniqueClipPathTest extends TestCase
{
    public function test_multiple_renders_of_same_international_category_produce_unique_clippath_ids_and_css_polygon_clip(): void
    {
        $jp = new ServiceCategory([
            'country_code' => 'JP',
            'name'         => 'Mobile Legends (Japan)',
            'slug'         => 'mobile-legends-japan',
        ]);
        $jp->id = 125;

        // Simulate rendering the same category in Baru Dirilis, Semua tab, and Game tab
        $html = View::make('store.partials.country-flag-badge', ['category' => $jp])->render()
            . View::make('store.partials.country-flag-badge', ['category' => $jp])->render()
            . View::make('store.partials.country-flag-badge', ['category' => $jp])->render();

        preg_match_all('/<clipPath\s+id="([^"]+)"/', $html, $matches);
        $ids = $matches[1] ?? [];

        $this->assertCount(3, $ids);
        $this->assertCount(3, array_unique($ids), 'Every rendered ribbon must have a unique SVG clipPath ID.');
        $this->assertStringContainsString('clip-path: polygon(0 0, 100% 0, 0 100%)', $html);

        // Indonesia category must never render a flag ribbon
        $idCat = new ServiceCategory([
            'country_code' => null,
            'name'         => 'MOBILE LEGENDS',
            'slug'         => 'mobile-legends',
        ]);
        $idHtml = trim(View::make('store.partials.country-flag-badge', ['category' => $idCat])->render());
        $this->assertSame('', $idHtml);
    }
}
