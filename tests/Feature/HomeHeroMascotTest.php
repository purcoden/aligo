<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Hero beranda dua kolom: teks kiri, maskot kanan (logo.webp) yang menunjuk ke teks. Aset harus WebP sungguhan
 * (bukan PNG berekstensi .webp), transparan, dan ringan.
 */
class HomeHeroMascotTest extends TestCase
{
    private function webp(string $file): string
    {
        return (string) file_get_contents(public_path('assets/images/logo/' . $file));
    }

    public function test_mascot_assets_are_real_transparent_webp_and_compressed(): void
    {
        foreach (['logo.webp' => 150_000, 'logo-420.webp' => 70_000] as $file => $maxBytes) {
            $bytes = $this->webp($file);
            $this->assertSame('RIFF', substr($bytes, 0, 4), $file);
            $this->assertSame('WEBP', substr($bytes, 8, 4), $file);   // bukan PNG yang diberi ekstensi .webp
            $this->assertLessThan($maxBytes, strlen($bytes), $file);

            $info = getimagesizefromstring($bytes);
            $this->assertNotFalse($info, $file);
            $this->assertSame(IMAGETYPE_WEBP, $info[2], $file);
            $this->assertStringContainsString('VP8X', substr($bytes, 12, 4) . substr($bytes, 12, 8), $file);   // fitur alpha/ekstensi ada
        }
        [$w] = getimagesizefromstring($this->webp('logo.webp'));
        [$w2] = getimagesizefromstring($this->webp('logo-420.webp'));
        $this->assertSame(840, $w);
        $this->assertSame(420, $w2);
    }

    public function test_home_intro_is_two_columns_with_decorative_responsive_mascot_and_single_h1(): void
    {
        $this->assertFileExists(public_path('assets/images/logo/logo.webp'));
        $view = (string) file_get_contents(resource_path('views/store/home.blade.php'));

        $this->assertStringContainsString('ag-intro__grid', $view);
        $this->assertStringContainsString('ag-intro__mascot', $view);
        $this->assertStringContainsString('assets/images/logo/logo.webp', $view);
        $this->assertStringContainsString('logo-420.webp', $view);
        $this->assertMatchesRegularExpression('/<img[^>]*width="840"[^>]*height="698"[^>]*alt=""/s', $view);   // dekoratif, tanpa CLS
        $intro = substr($view, (int) strpos($view, 'class="ag-intro"'), 1800);
        $this->assertSame(1, substr_count($intro, '<h1'));
        $this->assertStringContainsString('loading="lazy"', $intro);   // disembunyikan di mobile: tidak diunduh
    }

    public function test_css_and_production_bundle_define_the_two_column_layout_without_mirroring_the_mascot(): void
    {
        $css = (string) file_get_contents(public_path('assets/css/storefront.css'));
        $this->assertStringContainsString('.ag-intro__grid', $css);
        $this->assertDoesNotMatchRegularExpression('/\.ag-intro__mascot[^{]*\{[^}]*(scaleX\(-1\)|rotateY)/s', $css);   // sudah menunjuk ke kiri
        $this->assertMatchesRegularExpression('/@media \(min-width: 768px\)\s*\{[^@]*\.ag-intro__grid\s*\{[^}]*grid-template-columns/s', $css);

        // Mobile: maskot display:none di aturan dasar; baru tampil (display:block) di >=768px.
        $this->assertMatchesRegularExpression('/\.ag-scope \.ag-intro__mascot\s*\{\s*display:\s*none;\s*\}/', $css);
        $this->assertMatchesRegularExpression('/@media \(min-width: 768px\)\s*\{[^@]*\.ag-intro__mascot\s*\{\s*display:\s*block;/s', $css);

        $bundle = (string) file_get_contents(public_path('assets/dist/storefront.min.css'));
        $this->assertStringContainsString('.ag-intro__grid{', $bundle);
        $this->assertMatchesRegularExpression('/\.ag-scope \.ag-intro__mascot\{display:none\}/', $bundle);
        $this->assertMatchesRegularExpression('/@media ?\(min-width: ?768px\)\{[^@]*?\.ag-intro__mascot\{display:block;/', $bundle);
    }
}
