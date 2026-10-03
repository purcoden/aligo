<?php

namespace Tests\Feature;

use App\Models\ImageDerivative;
use App\Models\ServiceCategory;
use App\Services\ImageOptimization\DerivativeResolver;
use App\Services\ImageOptimization\ImageOptimizer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * srcset/sizes kartu katalog: hanya varian 'ready' yang dipakai, fallback = thumbnail (src), original aman.
 * Semua disk di-fake: tidak ada koneksi ke R2/produksi.
 */
class ServiceCategorySrcsetTest extends TestCase
{
    private const ORIG  = 'service-categories/original/aaaa.png';
    private const THUMB = 'service-categories/thumbs/aaaa.webp';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('r2_public');
        Cache::flush();
        ImageOptimizer::resetLedgerCheck();
        DerivativeResolver::flushMemo();
        config(['media.optimize.enabled' => true, 'media.optimize.serve' => true, 'media.optimize.mode' => 'off']);

        (require base_path('database/migrations/2026_10_05_000100_create_image_derivatives_table.php'))->up();
        (require base_path('database/migrations/2026_10_06_000100_add_variant_to_image_derivatives_table.php'))->up();
        ImageOptimizer::resetLedgerCheck();
    }

    private function needGd(): void
    {
        if (!function_exists('imagewebp')) {
            $this->markTestSkipped('GD dengan WebP tidak aktif (jalankan: php -d extension=gd vendor/bin/phpunit).');
        }
    }

    private function png(int $w, int $h): string
    {
        $im = imagecreatetruecolor($w, $h);
        for ($y = 0; $y < $h; $y++) {
            imageline($im, 0, $y, $w, $y, imagecolorallocate($im, 30, (int) (40 + 150 * $y / $h), 220 - (int) (120 * $y / $h)));
        }
        for ($i = 0; $i < 60; $i++) {
            imagefilledellipse($im, ($i * 53) % $w, ($i * 37) % $h, 70 + $i, 40 + $i, imagecolorallocate($im, ($i * 11) % 255, ($i * 29) % 255, ($i * 7) % 255));
        }
        ob_start();
        imagepng($im);

        return (string) ob_get_clean();
    }

    private function category(): ServiceCategory
    {
        // label/subtitle model asli membaca catalog_filters (tidak relevan di sini): ditimpa agar tanpa DB.
        $category = new class(['image_path' => self::ORIG, 'image_thumb' => self::THUMB]) extends ServiceCategory {
            public function getLabelAttribute(): string
            {
                return 'Mobile Legends';
            }

            public function getSubtitleAttribute(): string
            {
                return 'Moonton';
            }
        };
        $category->setAttribute('slug', 'mobile-legends');

        return $category;
    }

    private function refreshResolver(): void
    {
        DerivativeResolver::flushMemo();
        Cache::flush();
    }

    private function readyVariant(int $width): void
    {
        ImageDerivative::query()->create([
            'disk' => 'r2_public', 'source_path' => self::ORIG, 'variant' => 'w' . $width, 'source_size' => 90000,
            'source_width' => 1080, 'source_height' => 1620, 'derivative_path' => "service-categories/original/optimized/aaaa-{$width}w.webp",
            'derivative_size' => 9000, 'derivative_width' => $width, 'derivative_height' => (int) round($width * 1.5),
            'quality' => 80, 'status' => ImageDerivative::READY, 'verified_at' => now(),
        ]);
        $this->refreshResolver();
    }

    public function test_no_ready_variant_means_no_srcset_and_the_thumbnail_stays_the_fallback(): void
    {
        $category = $this->category();

        $this->assertNull($category->display_srcset);

        $html = view('store.partials.category-card', ['category' => $category])->render();
        $this->assertStringContainsString('src="' . $category->display_image . '"', $html);
        $this->assertStringNotContainsString('srcset=', $html);
        $this->assertStringNotContainsString('sizes=', $html);
    }

    public function test_card_without_display_srcset_property_still_renders(): void
    {
        $html = view('store.partials.category-card', ['category' => (object) [
            'slug' => 'x', 'label' => 'X', 'subtitle' => 'Y', 'display_image' => 'https://example.test/i.webp',
        ]])->render();

        $this->assertStringContainsString('product-image', $html);
        $this->assertStringNotContainsString('srcset=', $html);
    }

    public function test_only_ready_variants_are_listed_together_with_the_thumbnail_and_never_the_original(): void
    {
        $this->readyVariant(224);
        ImageDerivative::query()->create([
            'disk' => 'r2_public', 'source_path' => self::ORIG, 'variant' => 'w384', 'source_size' => 90000,
            'status' => ImageDerivative::FAILED, 'reason' => 'verify-failed',
        ]);
        $this->refreshResolver();

        $srcset = $this->category()->display_srcset;

        $this->assertMatchesRegularExpression('#aaaa-224w\.webp 224w, \S+aaaa\.webp 256w$#', $srcset);
        $this->assertStringNotContainsString('384w', $srcset, 'varian gagal/belum ready tidak boleh masuk srcset');
        $this->assertStringNotContainsString('aaaa.png', $srcset, 'original tidak masuk srcset');
    }

    public function test_descriptors_are_ascending_and_the_card_gets_srcset_and_sizes(): void
    {
        $this->readyVariant(384);
        $this->readyVariant(224);

        $category = $this->category();
        $this->assertMatchesRegularExpression('#224w\.webp 224w, \S+aaaa\.webp 256w, \S+384w\.webp 384w$#', $category->display_srcset);

        $html = view('store.partials.category-card', ['category' => $category])->render();
        $this->assertStringContainsString('srcset="' . e($category->display_srcset) . '"', $html);
        $this->assertStringContainsString('sizes="' . e(config('media.service_category.card_sizes')) . '"', $html);
        $this->assertStringContainsString('src="' . $category->display_image . '"', $html);
        $this->assertStringContainsString('width="400" height="600"', $html, 'dimensi kartu tidak berubah');
    }

    public function test_the_thumbnail_descriptor_follows_the_real_width_from_the_ledger(): void
    {
        $this->readyVariant(224);
        ImageDerivative::query()->create([
            'disk' => 'r2_public', 'source_path' => self::THUMB, 'variant' => 'optimized', 'source_size' => 12000,
            'source_width' => 200, 'source_height' => 300, 'status' => 'skipped', 'reason' => 'already-webp',
        ]);
        $this->refreshResolver();

        $this->assertMatchesRegularExpression('#aaaa\.webp 200w, \S+aaaa-224w\.webp 224w$#', $this->category()->display_srcset);
    }

    public function test_sizes_matches_the_card_grid_breakpoints(): void
    {
        $sizes = config('media.service_category.card_sizes');

        foreach (['359px', '429px', '639px', '1023px', '1279px'] as $bp) {
            $this->assertStringContainsString("(max-width: {$bp})", $sizes);
        }
        $this->assertStringEndsWith(', 172px', $sizes);
        $this->assertStringContainsString('/ 4)', $sizes);
        $this->assertStringContainsString('/ 5)', $sizes);
    }

    public function test_variants_are_configured_for_upload_and_backfill(): void
    {
        $this->assertSame([128, 192, 224, 384], config('media.optimize.variant_folders')['service-categories/original']);
        $this->assertSame([128, 192, 224, 384], config('media.optimize.targets.service_category.variants')['image_path']);
    }

    public function test_optimizer_builds_exact_width_variants_at_q80_and_never_touches_the_original(): void
    {
        $this->needGd();
        $disk  = Storage::disk('r2_public');
        $bytes = $this->png(540, 810);
        $disk->put(self::ORIG, $bytes);

        $optimizer = app(ImageOptimizer::class);
        $r224      = $optimizer->optimizeVariant('r2_public', self::ORIG, 224);
        $r384      = $optimizer->optimizeVariant('r2_public', self::ORIG, 384);

        $this->assertSame('converted', $r224->status);
        $this->assertSame('converted', $r384->status);
        $this->assertSame(224, (int) getimagesizefromstring($disk->get('service-categories/original/optimized/aaaa-224w.webp'))[0]);
        $this->assertSame(384, (int) getimagesizefromstring($disk->get('service-categories/original/optimized/aaaa-384w.webp'))[0]);
        $this->assertSame(80, (int) ImageDerivative::query()->where('variant', 'w224')->value('quality'));
        $this->assertSame($bytes, $disk->get(self::ORIG), 'original tidak berubah');

        $this->refreshResolver();
        $this->assertMatchesRegularExpression('#224w\.webp 224w, \S+aaaa\.webp 256w, \S+384w\.webp 384w$#', $this->category()->display_srcset);
    }

    public function test_a_source_narrower_than_a_variant_never_gets_that_variant(): void
    {
        $this->needGd();
        Storage::disk('r2_public')->put(self::ORIG, $this->png(300, 450));

        $optimizer = app(ImageOptimizer::class);
        $this->assertSame('converted', $optimizer->optimizeVariant('r2_public', self::ORIG, 224)->status);
        $this->assertSame('skipped', $optimizer->optimizeVariant('r2_public', self::ORIG, 384)->status);

        $this->refreshResolver();
        $this->assertStringNotContainsString('384w', $this->category()->display_srcset);
    }

    public function test_other_folders_keep_the_default_variant_quality(): void
    {
        $this->needGd();
        Storage::disk('r2_public')->put('banners/original/x.png', $this->png(900, 400));

        app(ImageOptimizer::class)->optimizeVariant('r2_public', 'banners/original/x.png', 720);

        $this->assertSame((int) config('media.optimize.variant_quality'), (int) ImageDerivative::query()->where('variant', 'w720')->value('quality'));
    }

    public function test_popular_srcset_uses_small_variants_and_the_catalog_srcset_ignores_them(): void
    {
        foreach ([128, 192, 224, 384] as $w) {
            $this->readyVariant($w);
        }
        $category = $this->category();

        $this->assertMatchesRegularExpression('#128w\.webp 128w, \S+192w\.webp 192w, \S+aaaa\.webp 256w, \S+384w\.webp 384w$#', $category->popular_srcset);
        $this->assertStringNotContainsString('224w', $category->popular_srcset);
        $this->assertMatchesRegularExpression('#224w\.webp 224w, \S+aaaa\.webp 256w, \S+384w\.webp 384w$#', $category->display_srcset);
        $this->assertStringNotContainsString('128w', $category->display_srcset);
        $this->assertStringNotContainsString('aaaa.png', $category->popular_srcset);
    }

    public function test_popular_card_gets_srcset_and_sizes_only_when_a_variant_is_ready(): void
    {
        $category = $this->category();
        $this->assertNull($category->popular_srcset);

        $html = view('store.partials.popular-card', ['category' => $category])->render();
        $this->assertStringNotContainsString('srcset=', $html);
        $this->assertStringContainsString('src="' . $category->display_image . '"', $html);

        $this->readyVariant(192);
        $category = $this->category();
        $html     = view('store.partials.popular-card', ['category' => $category])->render();

        $this->assertStringContainsString('srcset="' . e($category->popular_srcset) . '"', $html);
        $this->assertStringContainsString('sizes="(min-width: 640px) 68px, 56px"', $html);
        $this->assertStringContainsString('width="80" height="80"', $html);
    }

    public function test_only_catalog_widths_ready_means_no_popular_srcset(): void
    {
        $this->readyVariant(224);

        $this->assertNull($this->category()->popular_srcset);
    }

    public function test_optimizer_builds_the_popular_variants_at_exact_widths(): void
    {
        $this->needGd();
        $disk = Storage::disk('r2_public');
        $disk->put(self::ORIG, $this->png(540, 810));

        $optimizer = app(ImageOptimizer::class);
        $this->assertSame('converted', $optimizer->optimizeVariant('r2_public', self::ORIG, 128)->status);
        $this->assertSame('converted', $optimizer->optimizeVariant('r2_public', self::ORIG, 192)->status);
        $this->assertSame(128, (int) getimagesizefromstring($disk->get('service-categories/original/optimized/aaaa-128w.webp'))[0]);

        $this->refreshResolver();
        $this->assertMatchesRegularExpression('#128w\.webp 128w, \S+192w\.webp 192w, \S+aaaa\.webp 256w$#', $this->category()->popular_srcset);
    }
}
