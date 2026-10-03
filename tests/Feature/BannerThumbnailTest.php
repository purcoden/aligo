<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\ImageDerivative;
use App\Services\ImageOptimization\DerivativeResolver;
use App\Services\ImageOptimization\ImageOptimizer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Thumbnail banner: descriptor srcset harus mengikuti lebar FILE sebenarnya, dan thumbnail usang
 * (mis. 480px padahal thumb_width 960) bisa terdeteksi + dibangun ulang tanpa menyentuh original.
 * Semua disk di-fake: tidak ada koneksi ke R2/produksi.
 */
class BannerThumbnailTest extends TestCase
{
    private const ORIG = 'banners/original/cccc.webp';
    private const OLD_THUMB = 'banners/thumbs/cccc.webp';   // di R2 produksi: thumbnail lama dimigrasi apa adanya ke path ini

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

    private function webp(int $w, int $h): string
    {
        $im = imagecreatetruecolor($w, $h);
        for ($y = 0; $y < $h; $y++) {
            imageline($im, 0, $y, $w, $y, imagecolorallocate($im, 30, (int) (40 + 150 * $y / $h), 220 - (int) (120 * $y / $h)));
        }
        for ($i = 0; $i < 40; $i++) {
            imagefilledellipse($im, ($i * 53) % $w, ($i * 37) % $h, 70 + $i, 40 + $i, imagecolorallocate($im, ($i * 11) % 255, ($i * 29) % 255, ($i * 7) % 255));
        }
        ob_start();
        imagewebp($im, null, 80);

        return (string) ob_get_clean();
    }

    private function putFile(string $path, string $bytes): void
    {
        Storage::disk('r2_public')->put($path, $bytes);
    }

    private function widthOf(string $path): int
    {
        return (int) getimagesizefromstring(Storage::disk('r2_public')->get($path))[0];
    }

    private function bannersTable(array $rows): void
    {
        Schema::create('banners', function (Blueprint $t) {
            $t->id();
            $t->string('image_path')->nullable();
            $t->string('image_thumb')->nullable();
        });
        foreach ($rows as $r) {
            DB::table('banners')->insert($r);
        }
    }

    // ---------------- srcset ----------------

    public function test_srcset_falls_back_to_the_configured_width_when_the_real_width_is_unknown(): void
    {
        $banner = new Banner(['image_path' => self::ORIG, 'image_thumb' => self::OLD_THUMB]);

        $this->assertMatchesRegularExpression('#cccc\.webp 960w, \S+cccc\.webp 1974w$#', $banner->srcset);
    }

    public function test_srcset_uses_the_real_thumbnail_width_once_the_ledger_knows_it(): void
    {
        ImageDerivative::query()->create([
            'disk' => 'r2_public', 'source_path' => self::OLD_THUMB, 'variant' => 'optimized', 'source_size' => 26190,
            'source_width' => 480, 'source_height' => 194, 'status' => 'skipped', 'reason' => 'already-webp',
        ]);
        DerivativeResolver::flushMemo();

        $srcset = (new Banner(['image_path' => self::ORIG, 'image_thumb' => self::OLD_THUMB]))->srcset;

        $this->assertStringContainsString('cccc.webp 480w', $srcset, 'descriptor mengikuti file 480px');
        $this->assertStringNotContainsString('960w', $srcset, 'tidak ada label 960w untuk file 480px');
    }

    // ---------------- rebuild ----------------

    public function test_dry_run_reports_the_stale_thumbnail_and_writes_nothing(): void
    {
        $this->needGd();
        $this->putFile(self::ORIG, $this->webp(1974, 797));
        $this->putFile(self::OLD_THUMB, $this->webp(480, 194));
        $this->bannersTable([['image_path' => self::ORIG, 'image_thumb' => self::OLD_THUMB]]);
        $beforeThumb = Storage::disk('r2_public')->get(self::OLD_THUMB);

        $this->artisan('media:rebuild-thumbs', ['type' => 'banner', '--dry-run' => true, '--disk' => 'r2_public'])
            ->expectsOutputToContain('nyata 480 px, target 960 px => USANG')
            ->assertExitCode(0);

        $this->assertSame($beforeThumb, Storage::disk('r2_public')->get(self::OLD_THUMB));
        $this->assertSame(self::OLD_THUMB, DB::table('banners')->value('image_thumb'));
    }

    public function test_stale_rebuild_makes_a_real_960_thumbnail_and_keeps_the_original_untouched(): void
    {
        $this->needGd();
        $original = $this->webp(1974, 797);
        $this->putFile(self::ORIG, $original);
        $this->putFile(self::OLD_THUMB, $this->webp(480, 194));
        $this->bannersTable([['image_path' => self::ORIG, 'image_thumb' => self::OLD_THUMB]]);
        // ledger lama mencatat "480px" untuk path ini: harus ikut dibuang
        ImageDerivative::query()->create([
            'disk' => 'r2_public', 'source_path' => self::OLD_THUMB, 'variant' => 'optimized', 'source_size' => 1,
            'source_width' => 480, 'status' => 'skipped', 'reason' => 'already-webp',
        ]);

        $this->artisan('media:rebuild-thumbs', ['type' => 'banner', '--stale' => true, '--disk' => 'r2_public'])
            ->expectsOutputToContain('dibangun ulang')
            ->assertExitCode(0);

        $thumb = DB::table('banners')->value('image_thumb');
        $this->assertSame(960, $this->widthOf($thumb), 'file thumbnail benar-benar 960px');
        $this->assertSame($original, Storage::disk('r2_public')->get(self::ORIG), 'original utuh, byte-per-byte');
        $this->assertSame(0, ImageDerivative::query()->where('source_path', self::OLD_THUMB)->count(), 'catatan lama dibersihkan');

        DerivativeResolver::flushMemo();
        $this->assertStringContainsString('960w', (new Banner(['image_path' => self::ORIG, 'image_thumb' => $thumb]))->srcset);
    }

    public function test_stale_rebuild_is_idempotent_and_leaves_correct_thumbnails_alone(): void
    {
        $this->needGd();
        $this->putFile(self::ORIG, $this->webp(1974, 797));
        $this->putFile(self::OLD_THUMB, $this->webp(960, 388));   // sudah benar
        $this->bannersTable([['image_path' => self::ORIG, 'image_thumb' => self::OLD_THUMB]]);
        $before = Storage::disk('r2_public')->get(self::OLD_THUMB);

        $this->artisan('media:rebuild-thumbs', ['type' => 'banner', '--stale' => true, '--disk' => 'r2_public'])
            ->doesntExpectOutputToContain('dibangun ulang')
            ->assertExitCode(0);

        $this->assertSame($before, Storage::disk('r2_public')->get(self::OLD_THUMB), 'thumbnail yang sudah sesuai tidak disentuh');
        $this->assertSame(self::OLD_THUMB, DB::table('banners')->value('image_thumb'));
    }

    public function test_a_thumbnail_as_wide_as_a_narrow_original_is_not_stale_and_never_upscaled(): void
    {
        $this->needGd();
        $this->putFile('banners/original/narrow.webp', $this->webp(700, 280));
        $this->putFile('banners/thumbs/narrow.webp', $this->webp(700, 280));   // thumbnail tidak pernah diperbesar: = lebar original
        $this->bannersTable([['image_path' => 'banners/original/narrow.webp', 'image_thumb' => 'banners/thumbs/narrow.webp']]);

        $this->artisan('media:rebuild-thumbs', ['type' => 'banner', '--dry-run' => true, '--disk' => 'r2_public'])
            ->expectsOutputToContain('nyata 700 px, target 700 px => sesuai')
            ->assertExitCode(0);

        $this->artisan('media:rebuild-thumbs', ['type' => 'banner', '--stale' => true, '--disk' => 'r2_public'])
            ->doesntExpectOutputToContain('dibangun ulang')
            ->assertExitCode(0);
    }

    public function test_a_missing_thumbnail_is_reported_stale_and_rebuilt(): void
    {
        $this->needGd();
        $this->putFile(self::ORIG, $this->webp(1974, 797));
        $this->bannersTable([['image_path' => self::ORIG, 'image_thumb' => 'banners/thumbs/hilang.webp']]);

        $this->artisan('media:rebuild-thumbs', ['type' => 'banner', '--stale' => true, '--disk' => 'r2_public'])->assertExitCode(0);

        $this->assertSame(960, $this->widthOf(DB::table('banners')->value('image_thumb')));
    }

    public function test_without_new_options_the_command_behaves_as_before_and_rebuilds_everything(): void
    {
        $this->needGd();
        $this->putFile(self::ORIG, $this->webp(1974, 797));
        $this->putFile(self::OLD_THUMB, $this->webp(960, 388));
        $this->bannersTable([['image_path' => self::ORIG, 'image_thumb' => self::OLD_THUMB]]);

        $this->artisan('media:rebuild-thumbs', ['type' => 'banner', '--disk' => 'r2_public'])
            ->expectsOutputToContain('dibangun ulang')
            ->assertExitCode(0);
    }
}
