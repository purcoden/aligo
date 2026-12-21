<?php

namespace Tests\Unit;

use App\Support\ProductCopy;
use Tests\TestCase;

class ProductCopyTest extends TestCase
{
    public function test_it_resolves_exact_local_and_production_slug_variants(): void
    {
        $slugs = [
            'mobile-legends',
            'mobile-legends-b',
            'free-fire',
            'game-free-fire',
            'game-free-fire-max',
            'pubg-mobile',
            'pubg-mobile-2',
            'valorant',
            'game-valorant',
            'honor-of-kings-2',
            'genshin-impact',
            'game-genshin-impact',
            'honkai-star-rail-2',
            'pln',
            'telkomsel',
            'telkomsel-2',
            'prepaid-telkomsel',
            'dana',
            'prepaid-dana',
            'ovo',
            'prepaid-ovo',
        ];

        foreach ($slugs as $slug) {
            $copy = ProductCopy::forSlug($slug);
            $this->assertIsArray($copy, "Slug [{$slug}] seharusnya menemukan copy di config/product_copy.php");
            $this->assertNotEmpty($copy['heading'] ?? null, "Slug [{$slug}] harus memiliki heading");
            $this->assertNotEmpty($copy['faq'] ?? null, "Slug [{$slug}] harus memiliki FAQ");
        }
    }

    public function test_it_returns_null_for_unknown_slug(): void
    {
        $this->assertNull(ProductCopy::forSlug('produk-tidak-dikenal-xyz'));
        $this->assertNull(ProductCopy::forSlug(''));
    }
}
