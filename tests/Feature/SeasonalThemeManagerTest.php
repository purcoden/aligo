<?php

namespace Tests\Feature;

use App\Models\SiteSeasonalTheme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeasonalThemeManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_seven_seasonal_theme_svg_assets_exist(): void
    {
        $themes = (array) config('seasonal_themes.themes', []);
        $this->assertCount(7, $themes);

        foreach ($themes as $key => $theme) {
            $this->assertFileExists(public_path($theme['asset']), "Missing SVG asset for theme {$key}");
        }
    }

    public function test_default_theme_is_christmas_and_switching_persists_single_active_theme(): void
    {
        $this->assertSame('christmas', SiteSeasonalTheme::resolvedThemeKey());

        SiteSeasonalTheme::create([
            'is_enabled'   => true,
            'active_theme' => 'ramadan',
        ]);

        $this->assertSame(1, SiteSeasonalTheme::count());
        $this->assertSame('ramadan', SiteSeasonalTheme::resolvedThemeKey());
        $this->assertSame('assets/images/decor/card-ramadan.svg', SiteSeasonalTheme::resolvedAssetPath());
    }

    public function test_disabling_decoration_returns_null_for_normal_card_view(): void
    {
        SiteSeasonalTheme::create([
            'is_enabled'   => false,
            'active_theme' => 'imlek',
        ]);

        $this->assertNull(SiteSeasonalTheme::resolvedThemeKey());
        $this->assertNull(SiteSeasonalTheme::resolvedAssetPath());
    }

    public function test_preview_query_overrides_display_without_mutating_saved_theme(): void
    {
        SiteSeasonalTheme::create([
            'is_enabled'   => true,
            'active_theme' => 'christmas',
        ]);

        $req = \Illuminate\Http\Request::create('/?preview_theme=halloween', 'GET');
        $this->assertSame('halloween', SiteSeasonalTheme::resolvedThemeKey($req));
        $this->assertSame('assets/images/decor/card-halloween.svg', SiteSeasonalTheme::resolvedAssetPath($req));

        // Saved theme in DB remains untouched
        $this->assertSame('christmas', SiteSeasonalTheme::current()->active_theme);
    }
}
