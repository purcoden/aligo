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

        $this->assertSame(3, substr_count($html, 'aligo-flag-circle--jp'));
        $this->assertSame(3, substr_count($html, 'data-country-code="JP"'));
        $this->assertSame(3, substr_count($html, 'aligo-flag-circle__svg'));
        $this->assertStringNotContainsString('<clipPath', $html, 'Circular flag badge must not rely on conflicting SVG clipPath IDs.');

        // Indonesia category must never render a flag badge
        $idCat = new ServiceCategory([
            'country_code' => null,
            'name'         => 'MOBILE LEGENDS',
            'slug'         => 'mobile-legends',
        ]);
        $idHtml = trim(View::make('store.partials.country-flag-badge', ['category' => $idCat])->render());
        $this->assertSame('', $idHtml);
    }
}
