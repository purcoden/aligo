<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Smoke test: partial popular-card.blade.php dipakai bersama oleh section
 * "Layanan Digital Terfavorit" dan "Paling Laris Bulan Ini" — memastikan
 * partial ini compile & render tanpa DB, memakai stub kategori minimal.
 */
class PopularCardPartialRenderTest extends TestCase
{
    public function test_popular_card_partial_renders_with_label_and_category_fields(): void
    {
        $category = (object) [
            'slug' => 'mobile-legends',
            'label' => 'Mobile Legends',
            'subtitle' => 'Moonton',
            'display_image' => 'https://example.test/img.webp',
        ];

        $html = view('store.partials.popular-card', [
            'category' => $category,
            'label' => 'Mobile Legends',
        ])->render();

        $this->assertStringContainsString('popular-card', $html);
        $this->assertStringContainsString('popular-card__media', $html);
        $this->assertStringContainsString('popular-image', $html);
        $this->assertStringContainsString('Mobile Legends', $html);
        $this->assertStringContainsString('Moonton', $html);
    }
}
