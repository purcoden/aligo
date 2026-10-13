<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Partial banner dipakai beranda publik DAN beranda dashboard. Kontraknya
 * (0 / 1 / 3 banner) tidak boleh bergeser: markup-nya diekstrak apa adanya dari
 * store/home.blade.php dan diverifikasi identik dengan versi inline sebelumnya.
 */
class HeroBannerPartialTest extends TestCase
{
    private function banners(int $n)
    {
        return collect($n > 0 ? range(1, $n) : [])->map(fn (int $i) => (object) [
            'image_url' => "https://img.test/b{$i}.webp",
            'srcset'    => "https://img.test/b{$i}-960.webp 960w",
            'title'     => "Banner {$i}",
            'link'      => $i === 2 ? 'https://x.test/promo' : null,
        ]);
    }

    private function render(int $n, array $extra = []): string
    {
        return view('store.partials.hero-banner', ['banners' => $this->banners($n)] + $extra)->render();
    }

    public function test_zero_banners_falls_back_to_the_default_aligo_hero(): void
    {
        $html = $this->render(0);

        $this->assertSame(1, substr_count($html, 'class="ag-banner__slide"'));
        $this->assertStringContainsString('hero-banner.webp', $html);
        $this->assertStringNotContainsString('carousel-dots', $html);
        $this->assertStringNotContainsString('carousel-prev', $html);
    }

    public function test_one_banner_has_no_arrows_or_dots(): void
    {
        $html = $this->render(1);

        $this->assertSame(1, substr_count($html, 'class="ag-banner__slide"'));
        $this->assertStringContainsString('https://img.test/b1.webp', $html);
        $this->assertStringContainsString('fetchpriority="high"', $html);
        $this->assertStringNotContainsString('carousel-dots', $html);
        $this->assertStringNotContainsString('data-role="carousel-next"', $html);
    }

    public function test_three_banners_show_controls_inert_slides_and_lazy_images(): void
    {
        $html = $this->render(3);

        $this->assertSame(3, substr_count($html, 'ag-banner__slide'));
        $this->assertSame(2, substr_count($html, ' inert'));
        $this->assertSame(3, substr_count($html, 'data-role="carousel-dot"'));
        $this->assertStringContainsString('data-role="carousel-prev"', $html);
        $this->assertStringContainsString('data-role="carousel-next"', $html);
        $this->assertSame(1, substr_count($html, 'fetchpriority="high"'));
        $this->assertSame(2, substr_count($html, 'loading="lazy"'));
        $this->assertStringContainsString('href="https://x.test/promo" target="_blank" rel="noopener noreferrer"', $html);
        $this->assertStringContainsString('aria-roledescription="carousel"', $html);
    }

    public function test_sizes_attribute_can_be_overridden_for_the_dashboard(): void
    {
        $default = $this->render(1);
        $this->assertStringContainsString('(min-width: 1248px) 1200px, calc(100vw - 32px)', $default);

        $custom = $this->render(1, ['bannerSizes' => '(min-width: 1024px) 560px, 100vw']);
        $this->assertStringContainsString('sizes="(min-width: 1024px) 560px, 100vw"', $custom);
    }
}
