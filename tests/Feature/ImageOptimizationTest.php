<?php

namespace Tests\Feature;

use App\Jobs\OptimizeImageJob;
use App\Models\ImageDerivative;
use App\Services\ImageOptimization\DerivativeResolver;
use App\Services\ImageOptimization\ImageOptimizer;
use App\Services\ImageUploadService;
use App\Support\Media;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Pipeline optimasi gambar Admin (JPEG/PNG -> WebP): derivatif dibuat sekali, diverifikasi,
 * dicatat, idempoten, tidak pernah menghapus berkas asli, dan gagal-aman ke berkas asli.
 * Semua disk di-fake: tidak ada koneksi ke R2/produksi.
 *
 * Tes yang mengencode WebP butuh GD+WebP (di Windows/XAMPP: `php -d extension=gd artisan test`);
 * tanpa itu tes tersebut di-skip, sedangkan jalur "GD tidak ada" tetap diuji.
 */
class ImageOptimizationTest extends TestCase
{
    private const SRC = 'banners/original/aaaa.jpg';
    private const OUT = 'banners/original/optimized/aaaa.webp';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('r2_public');
        Cache::flush();
        ImageOptimizer::resetLedgerCheck();
        DerivativeResolver::flushMemo();

        config([
            'media.optimize.enabled'          => true,
            'media.optimize.mode'             => 'inline',   // test unggahan memeriksa hasil langsung; jalur antrean diuji terpisah
            'media.optimize.serve'            => true,
            'media.optimize.min_source_bytes' => 100,
            'media.optimize.min_gain'         => 0.05,
            'media.optimize.quality'          => 88,
            'media.optimize.max_edge'         => 2560,
        ]);

        $this->createLedger();
    }

    private function createLedger(): void
    {
        // Skema produksi = migrasi awal + migrasi susulan kolom `variant`.
        (require base_path('database/migrations/2026_10_05_000100_create_image_derivatives_table.php'))->up();
        (require base_path('database/migrations/2026_10_06_000100_add_variant_to_image_derivatives_table.php'))->up();
        ImageOptimizer::resetLedgerCheck();
    }

    private function needGd(): void
    {
        if (!function_exists('imagewebp')) {
            $this->markTestSkipped('GD dengan WebP tidak aktif (jalankan: php -d extension=gd artisan test).');
        }
    }

    /** JPEG "foto" sintetis (gradasi + bentuk) berkualitas tinggi, cukup besar agar WebP lebih kecil. */
    private function jpeg(int $w = 640, int $h = 400, int $quality = 97): string
    {
        $im = imagecreatetruecolor($w, $h);
        for ($y = 0; $y < $h; $y++) {
            imageline($im, 0, $y, $w, $y, imagecolorallocate($im, (int) (255 * $y / $h), 90, 255 - (int) (255 * $y / $h)));
        }
        for ($i = 0; $i < 40; $i++) {
            imagefilledellipse($im, ($i * 37) % $w, ($i * 53) % $h, 60 + $i, 40 + $i, imagecolorallocate($im, ($i * 9) % 255, ($i * 31) % 255, ($i * 17) % 255));
        }
        ob_start();
        imagejpeg($im, null, $quality);

        return (string) ob_get_clean();
    }

    private function png(int $w = 300, int $h = 300): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagealphablending($im, false);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        imagealphablending($im, true);
        imagefilledellipse($im, (int) ($w / 2), (int) ($h / 2), (int) ($w * 0.8), (int) ($h * 0.8), imagecolorallocatealpha($im, 200, 40, 40, 20));
        ob_start();
        imagepng($im, null, 1);

        return (string) ob_get_clean();
    }

    /** Sisipkan EXIF Orientation ke JPEG hasil GD. */
    private function withOrientation(string $jpeg, int $orientation): string
    {
        $tiff = 'II' . pack('v', 42) . pack('V', 8) . pack('v', 1) . pack('vvV', 0x0112, 3, 1) . pack('vv', $orientation, 0) . pack('V', 0);
        $app1 = "Exif\0\0" . $tiff;

        return substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($jpeg, 2);
    }

    private function seedFile(string $path, string $binary): void
    {
        Storage::disk('r2_public')->put($path, $binary);
    }

    private function optimizer(): ImageOptimizer
    {
        return new ImageOptimizer();
    }

    // ---------------- konversi + keselamatan ----------------

    public function test_jpeg_is_converted_to_a_verified_webp_and_the_original_is_kept(): void
    {
        $this->needGd();
        $this->seedFile(self::SRC, $this->jpeg());

        $r = $this->optimizer()->optimize('r2_public', self::SRC);

        $this->assertSame('converted', $r->status);
        $this->assertSame(self::OUT, $r->derivativePath);
        Storage::disk('r2_public')->assertExists(self::SRC);   // original TIDAK dihapus/diubah
        Storage::disk('r2_public')->assertExists(self::OUT);
        $this->assertSame('image/webp', getimagesizefromstring(Storage::disk('r2_public')->get(self::OUT))['mime']);
        $this->assertLessThan($r->sourceSize, $r->derivativeSize);

        $row = ImageDerivative::query()->firstOrFail();
        $this->assertSame('ready', $row->status);
        $this->assertSame(self::OUT, $row->derivative_path);
        $this->assertNotNull($row->verified_at);
        $this->assertSame([640, 400], [$row->derivative_width, $row->derivative_height]);
    }

    public function test_frontend_url_uses_the_webp_only_after_it_is_ready_and_falls_back_otherwise(): void
    {
        $this->needGd();
        $this->seedFile(self::SRC, $this->jpeg());

        $this->assertStringEndsWith(self::SRC, (string) Media::publicUrl(self::SRC));   // sebelum optimasi: asli

        $this->optimizer()->optimize('r2_public', self::SRC);
        $this->assertStringEndsWith(self::OUT, (string) Media::publicUrl(self::SRC));   // sesudah 'ready': WebP

        config(['media.optimize.serve' => false]);                                      // tombol darurat
        DerivativeResolver::flushMemo();
        $this->assertStringEndsWith(self::SRC, (string) Media::publicUrl(self::SRC));
    }

    public function test_it_is_idempotent_and_does_not_regenerate_an_unchanged_source(): void
    {
        $this->needGd();
        $this->seedFile(self::SRC, $this->jpeg());
        $this->optimizer()->optimize('r2_public', self::SRC);

        Storage::disk('r2_public')->put(self::OUT, 'SENTINEL-TIDAK-BOLEH-DITIMPA');
        $again = $this->optimizer()->optimize('r2_public', self::SRC);

        $this->assertSame('up-to-date', $again->status);
        $this->assertSame('SENTINEL-TIDAK-BOLEH-DITIMPA', Storage::disk('r2_public')->get(self::OUT));
        $this->assertSame(1, ImageDerivative::query()->count());
    }

    public function test_a_changed_source_is_regenerated_and_force_reprocesses(): void
    {
        $this->needGd();
        $this->seedFile(self::SRC, $this->jpeg(640, 400));
        $this->optimizer()->optimize('r2_public', self::SRC);

        $this->seedFile(self::SRC, $this->jpeg(800, 500, 95));
        $r = $this->optimizer()->optimize('r2_public', self::SRC);

        $this->assertSame('converted', $r->status);
        $this->assertSame([800, 500], [ImageDerivative::query()->first()->derivative_width, ImageDerivative::query()->first()->derivative_height]);

        Storage::disk('r2_public')->put(self::OUT, 'x');
        $this->assertSame('converted', $this->optimizer()->optimize('r2_public', self::SRC, true)->status);
    }

    public function test_png_transparency_is_preserved(): void
    {
        $this->needGd();
        $this->seedFile('banners/original/logo.png', $this->png());

        $r = $this->optimizer()->optimize('r2_public', 'banners/original/logo.png');

        $this->assertSame('converted', $r->status);
        $im = imagecreatefromstring(Storage::disk('r2_public')->get('banners/original/optimized/logo.webp'));
        $this->assertSame(127, (imagecolorat($im, 2, 2) >> 24) & 0x7F, 'sudut harus tetap transparan');
        $this->assertLessThan(60, (imagecolorat($im, 150, 150) >> 24) & 0x7F, 'tengah harus buram');
    }

    public function test_exif_orientation_is_applied_so_the_webp_is_not_rotated_wrongly(): void
    {
        $this->needGd();
        if (!function_exists('exif_read_data')) {
            $this->markTestSkipped('ext-exif tidak aktif.');
        }
        $this->seedFile(self::SRC, $this->withOrientation($this->jpeg(600, 400), 6));

        $r = $this->optimizer()->optimize('r2_public', self::SRC);

        $this->assertSame('converted', $r->status);
        $row = ImageDerivative::query()->first();
        $this->assertSame([600, 400], [$row->source_width, $row->source_height]);
        $this->assertSame([400, 600], [$row->derivative_width, $row->derivative_height], 'portrait setelah rotasi EXIF');
    }

    public function test_oversized_images_are_capped_but_never_upscaled(): void
    {
        $this->needGd();
        config(['media.optimize.max_edge' => 500]);
        $this->seedFile(self::SRC, $this->jpeg(1000, 600));
        $this->optimizer()->optimize('r2_public', self::SRC);
        $row = ImageDerivative::query()->first();
        $this->assertSame([500, 300], [$row->derivative_width, $row->derivative_height]);

        config(['media.optimize.max_edge' => 4000]);
        $this->seedFile('banners/original/small.jpg', $this->jpeg(320, 200));
        $this->optimizer()->optimize('r2_public', 'banners/original/small.jpg');
        $small = ImageDerivative::query()->where('source_path', 'banners/original/small.jpg')->first();
        $this->assertSame([320, 200], [$small->derivative_width, $small->derivative_height]);
    }

    // ---------------- dilewati / gagal-aman ----------------

    public function test_webp_sources_are_left_alone(): void
    {
        $this->needGd();
        $im = imagecreatetruecolor(300, 200);
        ob_start();
        imagewebp($im, null, 80);
        $this->seedFile('banners/thumbs/t.webp', (string) ob_get_clean());

        $r = $this->optimizer()->optimize('r2_public', 'banners/thumbs/t.webp');

        $this->assertSame('skipped', $r->status);
        $this->assertSame('already-webp', $r->reason);
        Storage::disk('r2_public')->assertMissing('banners/thumbs/optimized/t.webp');
        $this->assertStringEndsWith('banners/thumbs/t.webp', (string) Media::publicUrl('banners/thumbs/t.webp'));
    }

    public function test_no_gain_keeps_the_original(): void
    {
        $this->needGd();
        config(['media.optimize.min_gain' => 0.99]);
        $this->seedFile(self::SRC, $this->jpeg());

        $r = $this->optimizer()->optimize('r2_public', self::SRC);

        $this->assertSame('skipped', $r->status);
        $this->assertSame('no-gain', $r->reason);
        Storage::disk('r2_public')->assertMissing(self::OUT);
        $this->assertStringEndsWith(self::SRC, (string) Media::publicUrl(self::SRC));
    }

    public function test_corrupt_and_missing_sources_fail_safely(): void
    {
        $this->needGd();
        $this->seedFile('banners/original/bad.jpg', str_repeat('bukan gambar', 50));

        $bad = $this->optimizer()->optimize('r2_public', 'banners/original/bad.jpg');
        $this->assertSame('failed', $bad->status);
        $this->assertSame('failed', ImageDerivative::query()->first()->status);
        $this->assertStringEndsWith('banners/original/bad.jpg', (string) Media::publicUrl('banners/original/bad.jpg'));

        $this->assertSame('missing', $this->optimizer()->optimize('r2_public', 'banners/original/tidak-ada.jpg')->status);
    }

    public function test_a_derivative_that_fails_verification_is_never_activated(): void
    {
        $this->needGd();
        $this->seedFile(self::SRC, $this->jpeg());

        $real = Storage::disk('r2_public');
        $mock = \Mockery::mock($real)->makePartial();
        $mock->shouldReceive('get')->andReturnUsing(fn($p) => $p === self::OUT ? 'RUSAK' : $real->get($p));
        Storage::set('r2_public', $mock);

        $r = $this->optimizer()->optimize('r2_public', self::SRC);

        $this->assertSame('failed', $r->status);
        $this->assertSame('verify-failed', $r->reason);
        $this->assertFalse($real->exists(self::OUT), 'derivatif yang gagal verifikasi dibersihkan');
        $this->assertTrue($real->exists(self::SRC));
        $this->assertSame('failed', ImageDerivative::query()->first()->status);
        DerivativeResolver::flushMemo();
        $this->assertStringEndsWith(self::SRC, (string) Media::publicUrl(self::SRC), 'frontend tetap memakai asli');
    }

    public function test_without_gd_webp_nothing_is_written_and_the_original_is_used(): void
    {
        $this->seedFile(self::SRC, 'isi-asli');
        $optimizer = new class extends ImageOptimizer {
            public function supported(): bool
            {
                return false;
            }
        };

        $r = $optimizer->optimize('r2_public', self::SRC);

        $this->assertSame('skipped', $r->status);
        $this->assertSame('gd-webp-unavailable', $r->reason);
        $this->assertSame(0, ImageDerivative::query()->count());
        Storage::disk('r2_public')->assertMissing(self::OUT);
        $this->assertStringEndsWith(self::SRC, (string) Media::publicUrl(self::SRC));
    }

    public function test_qris_and_og_folders_are_excluded(): void
    {
        $this->needGd();
        $this->seedFile('qris-manual/q.png', $this->png());
        $this->seedFile('articles/og/o.jpg', $this->jpeg());

        $this->assertSame('excluded', $this->optimizer()->optimize('r2_public', 'qris-manual/q.png')->reason);
        $this->assertSame('excluded', $this->optimizer()->optimize('r2_public', 'articles/og/o.jpg')->reason);
        $this->assertSame(0, ImageDerivative::query()->count());
    }

    public function test_media_url_never_breaks_when_the_ledger_table_is_missing(): void
    {
        Schema::drop('image_derivatives');
        Cache::flush();
        DerivativeResolver::flushMemo();

        $this->assertStringEndsWith(self::SRC, (string) Media::publicUrl(self::SRC));
        $this->assertNull(Media::publicUrl(null));
    }

    // ---------------- dry-run ----------------

    public function test_dry_run_computes_the_result_without_writing_anything(): void
    {
        $this->needGd();
        $this->seedFile(self::SRC, $this->jpeg());

        $r = $this->optimizer()->plan('r2_public', self::SRC);

        $this->assertSame('converted', $r->status);
        $this->assertTrue($r->dryRun);
        $this->assertGreaterThan(0, $r->derivativeSize);
        Storage::disk('r2_public')->assertMissing(self::OUT);
        $this->assertSame(0, ImageDerivative::query()->count());
        $this->assertStringEndsWith(self::SRC, (string) Media::publicUrl(self::SRC));
    }

    // ---------------- unggahan Admin ----------------

    private function uploaded(string $name = 'cover.jpg'): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($tmp, $this->jpeg(900, 560));

        return new UploadedFile($tmp, $name, 'image/jpeg', null, true);
    }

    public function test_admin_upload_generates_the_derivative_once_and_keeps_the_original(): void
    {
        $this->needGd();

        $stored = (new ImageUploadService())->store($this->uploaded(), 'banners/original', 480, 'banners/thumbs');

        Storage::disk('r2_public')->assertExists($stored['path']);                 // asli tersimpan
        Storage::disk('r2_public')->assertExists($stored['thumb']);                // thumbnail seperti sebelumnya
        $row = ImageDerivative::query()->where('source_path', $stored['path'])->firstOrFail();
        $this->assertSame('ready', $row->status);
        Storage::disk('r2_public')->assertExists($row->derivative_path);
        $this->assertStringEndsWith($row->derivative_path, (string) Media::publicUrl($stored['path']));
    }

    public function test_deleting_an_admin_image_removes_its_derivative_and_record(): void
    {
        $this->needGd();
        $service = new ImageUploadService();
        $stored  = $service->store($this->uploaded(), 'banners/original', 480, 'banners/thumbs');
        $derivative = ImageDerivative::query()->firstOrFail()->derivative_path;

        $service->delete($stored['path'], $stored['thumb']);

        Storage::disk('r2_public')->assertMissing($stored['path']);
        Storage::disk('r2_public')->assertMissing($derivative);
        $this->assertSame(0, ImageDerivative::query()->count());
    }

    public function test_an_optimizer_failure_never_fails_the_upload(): void
    {
        $this->needGd();
        $exploding = new class extends ImageOptimizer {
            public function optimize(string $disk, string $path, bool $force = false, bool $verifyExisting = false): \App\Services\ImageOptimization\OptimizationResult
            {
                throw new \RuntimeException('boom');
            }
        };

        $stored = (new ImageUploadService($exploding))->store($this->uploaded(), 'banners/original', null, null);

        Storage::disk('r2_public')->assertExists($stored['path']);
    }

    public function test_qris_uploads_are_not_optimized(): void
    {
        $this->needGd();

        $stored = (new ImageUploadService())->store($this->uploaded('qris.jpg'), 'qris-manual');

        Storage::disk('r2_public')->assertExists($stored['path']);
        $this->assertSame(0, ImageDerivative::query()->count());
    }

    // ---------------- antrean (default untuk unggahan Admin) ----------------

    public function test_admin_upload_in_queue_mode_only_dispatches_a_job_and_serves_the_original_until_ready(): void
    {
        $this->needGd();
        config(['media.optimize.mode' => 'queue']);
        Bus::fake();

        $stored = (new ImageUploadService())->store($this->uploaded(), 'banners/original', 480, 'banners/thumbs');

        Storage::disk('r2_public')->assertExists($stored['path']);                       // upload tetap sukses, original+thumb ada
        Storage::disk('r2_public')->assertExists($stored['thumb']);
        Bus::assertDispatched(OptimizeImageJob::class, fn($j) => $j->disk === 'r2_public' && $j->path === $stored['path']);
        $this->assertSame(0, ImageDerivative::query()->count());                         // belum ada derivatif: tidak ada kerja berat di request
        $this->assertStringEndsWith($stored['path'], (string) Media::publicUrl($stored['path']));

        (new OptimizeImageJob('r2_public', $stored['path']))->handle(new ImageOptimizer());   // worker memprosesnya

        $this->assertStringEndsWith($this->optimizer()->derivativePath($stored['path']), (string) Media::publicUrl($stored['path']));
        Storage::disk('r2_public')->assertExists($stored['path']);                       // original tetap
    }

    public function test_queue_mode_does_not_dispatch_for_excluded_folders_and_off_mode_does_nothing(): void
    {
        $this->needGd();
        config(['media.optimize.mode' => 'queue']);
        Bus::fake();

        (new ImageUploadService())->store($this->uploaded('q.jpg'), 'qris-manual');
        (new ImageUploadService())->store($this->uploaded('o.jpg'), 'articles/og');
        Bus::assertNotDispatched(OptimizeImageJob::class);

        config(['media.optimize.mode' => 'off']);
        (new ImageUploadService())->store($this->uploaded(), 'banners/original');
        Bus::assertNotDispatched(OptimizeImageJob::class);
    }

    public function test_a_dispatch_failure_never_fails_the_upload(): void
    {
        $this->needGd();
        config(['media.optimize.mode' => 'queue', 'queue.default' => 'database']);
        $broken = \Mockery::mock(\Illuminate\Contracts\Bus\Dispatcher::class);
        $broken->shouldReceive('dispatch')->andThrow(new \RuntimeException('queue down'));
        $this->app->instance(\Illuminate\Contracts\Bus\Dispatcher::class, $broken);

        $stored = (new ImageUploadService())->store($this->uploaded(), 'banners/original', null, null);

        Storage::disk('r2_public')->assertExists($stored['path']);
    }

    public function test_the_job_is_idempotent_and_retry_safe(): void
    {
        $this->needGd();
        $this->seedFile(self::SRC, $this->jpeg());
        $job = new OptimizeImageJob('r2_public', self::SRC);

        $job->handle(new ImageOptimizer());
        Storage::disk('r2_public')->put(self::OUT, 'SENTINEL');
        $job->handle(new ImageOptimizer());                  // retry/duplikat job
        (new OptimizeImageJob('r2_public', self::SRC))->handle(new ImageOptimizer());

        $this->assertSame(1, ImageDerivative::query()->count());
        $this->assertSame('SENTINEL', Storage::disk('r2_public')->get(self::OUT), 'tidak digenerate ulang');
        $this->assertSame([30, 120], $job->backoff());
        $this->assertSame(3, $job->tries);
    }

    public function test_the_job_retries_transient_failures_but_not_permanent_ones_and_failed_is_silent(): void
    {
        $this->needGd();
        $this->seedFile('banners/original/bad.jpg', str_repeat('bukan gambar', 50));
        (new OptimizeImageJob('r2_public', 'banners/original/bad.jpg'))->handle(new ImageOptimizer());   // permanen: tidak dilempar
        $this->assertSame('failed', ImageDerivative::query()->first()->status);

        $flaky = new class extends ImageOptimizer {
            public function optimize(string $disk, string $path, bool $force = false, bool $verifyExisting = false): \App\Services\ImageOptimization\OptimizationResult
            {
                return new \App\Services\ImageOptimization\OptimizationResult('failed', $path, 'write-failed');
            }
        };
        $job    = new OptimizeImageJob('r2_public', self::SRC);
        $thrown = null;
        try {
            $job->handle($flaky);
        } catch (\RuntimeException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown, 'kegagalan sementara harus dilempar agar di-retry');
        $this->assertStringContainsString('write-failed', $thrown->getMessage());
        $job->failed($thrown);   // habis percobaan: hanya log, tidak melempar
    }

    public function test_a_job_for_an_image_the_admin_already_deleted_is_a_no_op(): void
    {
        $this->needGd();
        $service = new ImageUploadService();
        $stored  = $service->store($this->uploaded(), 'banners/original', null, null);   // mode inline membuat derivatif
        $service->delete($stored['path']);

        (new OptimizeImageJob('r2_public', $stored['path']))->handle(new ImageOptimizer());

        Storage::disk('r2_public')->assertMissing($stored['path']);
        Storage::disk('r2_public')->assertMissing($this->optimizer()->derivativePath($stored['path']));
        $this->assertSame(0, ImageDerivative::query()->count());
    }

    public function test_a_derivative_is_cleaned_up_if_the_original_is_deleted_while_it_is_being_generated(): void
    {
        $this->needGd();
        $this->seedFile(self::SRC, $this->jpeg());

        $real = Storage::disk('r2_public');
        $mock = \Mockery::mock($real)->makePartial();
        $mock->shouldReceive('put')->andReturnUsing(function ($path, $contents, $options = []) use ($real) {
            $real->put($path, $contents, $options);
            if (str_contains($path, '/optimized/')) {
                $real->delete(self::SRC);   // Admin menghapus original tepat saat derivatif ditulis
            }

            return true;
        });
        Storage::set('r2_public', $mock);

        $r = $this->optimizer()->optimize('r2_public', self::SRC);

        $this->assertSame('skipped', $r->status);
        $this->assertSame('source-removed', $r->reason);
        $this->assertFalse($real->exists(self::OUT), 'tidak ada derivatif yatim');
        $this->assertSame(0, ImageDerivative::query()->count());
    }

    // ---------------- guard keamanan ----------------

    public function test_private_bucket_images_are_never_optimized_or_touched(): void
    {
        Storage::fake('r2_private');
        Storage::disk('r2_private')->put('payment-proofs/bukti.jpg', 'rahasia');

        $r = $this->optimizer()->optimize('r2_private', 'payment-proofs/bukti.jpg');

        $this->assertSame('private-disk', $r->reason);
        $this->assertSame(0, ImageDerivative::query()->count());
        (new ImageUploadService())->deleteFromDisk('r2_private', 'payment-proofs/bukti.jpg');   // hapus biasa tetap jalan
        Storage::disk('r2_private')->assertMissing('payment-proofs/bukti.jpg');
    }

    public function test_the_og_exclusion_follows_the_configured_og_folder(): void
    {
        config(['media.article_og.folder' => 'sosial/og', 'media.optimize.exclude_folders' => ['qris-manual']]);

        $this->assertTrue($this->optimizer()->isExcluded('sosial/og/x.jpg'));
        $this->assertTrue($this->optimizer()->isExcluded('qris-manual/x.png'));
        $this->assertFalse($this->optimizer()->isExcluded('banners/original/x.jpg'));
    }

    public function test_an_image_that_does_not_fit_in_memory_is_skipped_before_decoding(): void
    {
        $this->needGd();
        config(['media.optimize.min_source_bytes' => 0]);
        $previous = ini_get('memory_limit');
        ini_set('memory_limit', '256M');

        try {
            // PNG berisi header 6000x6600 saja (di bawah max_pixels) (tanpa data piksel): getimagesize membacanya tanpa mengalokasikan memori.
            $header = "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . pack('NNCCCCC', 6000, 6600, 8, 2, 0, 0, 0) . pack('N', 0);
            $this->seedFile('banners/original/besar.png', $header);

            $r = $this->optimizer()->plan('r2_public', 'banners/original/besar.png');

            $this->assertSame('skipped', $r->status);
            $this->assertSame('insufficient-memory', $r->reason);
        } finally {
            ini_set('memory_limit', (string) $previous);
        }
    }

    public function test_verify_flag_reprocesses_a_ready_record_whose_derivative_object_is_gone(): void
    {
        $this->needGd();
        $this->seedFile(self::SRC, $this->jpeg());
        $this->optimizer()->optimize('r2_public', self::SRC);
        Storage::disk('r2_public')->delete(self::OUT);                       // objek derivatif hilang di disk

        $this->assertSame('up-to-date', $this->optimizer()->optimize('r2_public', self::SRC)->status);   // tanpa --verify: dianggap beres
        $this->assertSame('converted', $this->optimizer()->optimize('r2_public', self::SRC, false, true)->status);
        Storage::disk('r2_public')->assertExists(self::OUT);
    }

    // ---------------- varian responsif (banner 1280w) ----------------

    private const BANNER = 'banners/original/bbbb.webp';
    private const BANNER_THUMB = 'banners/thumbs/bbbb.webp';
    private const BANNER_1280 = 'banners/original/optimized/bbbb-1280w.webp';

    /** WebP "banner" 1974x797 sintetis (sumber lossy WebP, seperti banner Admin sungguhan). */
    private function webpBanner(int $w = 1974, int $h = 797): string
    {
        $im = imagecreatetruecolor($w, $h);
        for ($y = 0; $y < $h; $y++) {
            imageline($im, 0, $y, $w, $y, imagecolorallocate($im, 20, (int) (60 + 120 * $y / $h), 200 - (int) (100 * $y / $h)));
        }
        for ($i = 0; $i < 60; $i++) {
            imagefilledellipse($im, ($i * 61) % $w, ($i * 47) % $h, 90 + $i, 50 + $i, imagecolorallocate($im, ($i * 9) % 255, ($i * 31) % 255, ($i * 17) % 255));
        }
        ob_start();
        imagewebp($im, null, 80);

        return (string) ob_get_clean();
    }

    private function banner(): \App\Models\Banner
    {
        return new \App\Models\Banner(['image_path' => self::BANNER, 'image_thumb' => self::BANNER_THUMB]);
    }

    public function test_a_1280w_variant_is_created_from_the_webp_original_without_touching_it(): void
    {
        $this->needGd();
        $bytes = $this->webpBanner();
        $this->seedFile(self::BANNER, $bytes);

        $r = $this->optimizer()->optimizeVariant('r2_public', self::BANNER, 1280);

        $this->assertSame('converted', $r->status);
        $this->assertSame('w1280', $r->variant);
        $this->assertSame(self::BANNER_1280, $r->derivativePath);
        $this->assertSame($bytes, Storage::disk('r2_public')->get(self::BANNER), 'original utuh, byte-per-byte');
        $info = getimagesizefromstring(Storage::disk('r2_public')->get(self::BANNER_1280));
        $this->assertSame([1280, 517], [$info[0], $info[1]], 'rasio terjaga (1974x797 -> 1280x517)');
        $this->assertSame('image/webp', $info['mime']);
        $this->assertLessThan(strlen($bytes), strlen(Storage::disk('r2_public')->get(self::BANNER_1280)));

        $row = ImageDerivative::query()->firstOrFail();
        $this->assertSame(['w1280', 'ready', 1280], [$row->variant, $row->status, $row->derivative_width]);
        $this->assertSame(1, ImageDerivative::query()->count(), 'varian tidak membuat baris derivatif utama');
    }

    public function test_the_banner_srcset_only_lists_the_variant_once_it_is_ready(): void
    {
        $this->needGd();
        $this->seedFile(self::BANNER, $this->webpBanner());

        $before = $this->banner()->srcset;
        $this->assertSame(2, substr_count($before, 'w,') + 1, 'tanpa varian: hanya thumbnail + original');
        $this->assertStringNotContainsString('1280w', $before);

        $this->optimizer()->optimizeVariant('r2_public', self::BANNER, 1280);
        DerivativeResolver::flushMemo();
        $after = $this->banner()->srcset;

        $this->assertMatchesRegularExpression('#bbbb\.webp 960w, \S+bbbb-1280w\.webp 1280w, \S+bbbb\.webp 1974w$#', $after);
        $this->assertStringContainsString(self::BANNER_THUMB, $after, 'thumbnail 960w tetap ada');
        $this->assertStringContainsString(self::BANNER, $after, 'original tetap kandidat');

        config(['media.optimize.serve' => false]);   // tombol darurat: kembali ke dua kandidat
        DerivativeResolver::flushMemo();
        $this->assertStringNotContainsString('1280w', $this->banner()->srcset);
    }

    public function test_the_banner_srcset_offers_720w_alongside_960w_1280w_and_original_in_ascending_order(): void
    {
        $this->needGd();
        $this->seedFile(self::BANNER, $this->webpBanner());

        $this->optimizer()->optimizeVariant('r2_public', self::BANNER, 720);
        $this->optimizer()->optimizeVariant('r2_public', self::BANNER, 1280);
        DerivativeResolver::flushMemo();

        $this->assertMatchesRegularExpression(
            '#bbbb-720w\.webp 720w, \S+bbbb\.webp 960w, \S+bbbb-1280w\.webp 1280w, \S+bbbb\.webp 1974w$#',
            $this->banner()->srcset,
            'browser tetap bisa memilih 960/1280/original untuk DPR tinggi'
        );

        // 720w gagal/belum ready => tidak muncul, kandidat lain utuh.
        ImageDerivative::query()->where('variant', 'w720')->update(['status' => 'failed']);
        (new DerivativeResolver())->forget('r2_public');   // buang cache ledger, bukan hanya memo proses
        $this->assertStringNotContainsString('720w', $this->banner()->srcset);
        $this->assertStringContainsString('1280w', $this->banner()->srcset);
    }

    public function test_a_failed_or_missing_variant_never_reaches_the_srcset(): void
    {
        $this->needGd();
        $this->seedFile(self::BANNER, $this->webpBanner());
        ImageDerivative::query()->create([
            'disk' => 'r2_public', 'source_path' => self::BANNER, 'variant' => 'w1280', 'source_size' => 1,
            'derivative_path' => self::BANNER_1280, 'derivative_width' => 1280, 'status' => 'failed',
        ]);
        DerivativeResolver::flushMemo();

        $this->assertStringNotContainsString('1280w', $this->banner()->srcset);
        $this->assertSame([], (new DerivativeResolver())->variants('r2_public', self::BANNER));
    }

    public function test_variant_creation_is_idempotent_and_follows_source_changes(): void
    {
        $this->needGd();
        $this->seedFile(self::BANNER, $this->webpBanner());
        $this->optimizer()->optimizeVariant('r2_public', self::BANNER, 1280);

        Storage::disk('r2_public')->put(self::BANNER_1280, 'SENTINEL');
        $again = $this->optimizer()->optimizeVariant('r2_public', self::BANNER, 1280);
        $this->assertSame('up-to-date', $again->status);
        $this->assertSame('SENTINEL', Storage::disk('r2_public')->get(self::BANNER_1280), 'tidak digenerate ulang');

        $this->seedFile(self::BANNER, $this->webpBanner(1974, 800));   // sumber berubah
        $this->assertSame('converted', $this->optimizer()->optimizeVariant('r2_public', self::BANNER, 1280)->status);
        $this->assertSame(1, ImageDerivative::query()->where('variant', 'w1280')->count(), 'tidak duplikat');
    }

    public function test_a_source_not_wider_than_the_variant_gets_no_variant(): void
    {
        $this->needGd();
        $this->seedFile(self::BANNER, $this->webpBanner(1200, 484));

        $r = $this->optimizer()->optimizeVariant('r2_public', self::BANNER, 1280);

        $this->assertSame('source-not-larger', $r->reason);
        Storage::disk('r2_public')->assertMissing(self::BANNER_1280);
    }

    public function test_a_variant_that_fails_verification_is_not_activated(): void
    {
        $this->needGd();
        $this->seedFile(self::BANNER, $this->webpBanner());
        $real = Storage::disk('r2_public');
        $mock = \Mockery::mock($real)->makePartial();
        $mock->shouldReceive('get')->andReturnUsing(fn($p) => $p === self::BANNER_1280 ? 'RUSAK' : $real->get($p));
        Storage::set('r2_public', $mock);

        $r = $this->optimizer()->optimizeVariant('r2_public', self::BANNER, 1280);

        $this->assertSame('verify-failed', $r->reason);
        $this->assertFalse($real->exists(self::BANNER_1280));
        DerivativeResolver::flushMemo();
        $this->assertStringNotContainsString('1280w', $this->banner()->srcset);
    }

    public function test_banner_and_service_category_uploads_queue_their_own_variants(): void
    {
        $this->needGd();
        config(['media.optimize.mode' => 'queue']);
        Bus::fake();

        $banner = (new ImageUploadService())->store($this->uploaded(), 'banners/original', 480, 'banners/thumbs');
        $cover  = (new ImageUploadService())->store($this->uploaded(), 'service-categories/original', 256, 'service-categories/thumbs');

        Bus::assertDispatched(OptimizeImageJob::class, fn($j) => $j->path === $banner['path'] && $j->variants === [720, 1280]);
        Bus::assertDispatched(OptimizeImageJob::class, fn($j) => $j->path === $cover['path'] && $j->variants === [128, 192, 224, 384]);
        $this->assertSame(0, ImageDerivative::query()->count(), 'upload tidak melakukan kerja berat');
    }

    public function test_the_job_creates_the_main_derivative_and_the_variant_and_retries_transient_variant_failures(): void
    {
        $this->needGd();
        $tmp = tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($tmp, $this->jpeg(1974, 797, 97));
        $stored = (new ImageUploadService())->store(new UploadedFile($tmp, 'b.jpg', 'image/jpeg', null, true), 'banners/original', null, null);
        // mode inline pada setUp sudah membuat keduanya; hapus catatan lalu uji job secara terpisah
        ImageDerivative::query()->delete();
        DerivativeResolver::flushMemo();

        (new OptimizeImageJob('r2_public', $stored['path'], [720, 1280]))->handle(new ImageOptimizer());

        $this->assertSame(['optimized', 'w1280', 'w720'], ImageDerivative::query()->orderBy('variant')->pluck('variant')->sort()->values()->all());
        $this->assertSame(['ready', 'ready', 'ready'], ImageDerivative::query()->pluck('status')->all());
        Storage::disk('r2_public')->assertExists($stored['path']);

        $flaky = new class extends ImageOptimizer {
            public function optimizeVariant(string $disk, string $path, int $width, bool $force = false, bool $verifyExisting = false): \App\Services\ImageOptimization\OptimizationResult
            {
                return (new \App\Services\ImageOptimization\OptimizationResult('failed', $path, 'write-failed'))->withVariant('w' . $width);
            }
        };
        $this->expectException(\RuntimeException::class);
        (new OptimizeImageJob('r2_public', $stored['path'], [720, 1280]))->handle($flaky);
    }

    public function test_deleting_a_banner_image_removes_its_variants_too_but_nothing_else(): void
    {
        $this->needGd();
        $service = new ImageUploadService();
        $this->seedFile(self::BANNER, $this->webpBanner());
        $this->seedFile(self::BANNER_THUMB, $this->webpBanner(960, 388));
        $this->optimizer()->optimizeVariant('r2_public', self::BANNER, 1280);
        Storage::disk('r2_public')->assertExists(self::BANNER_1280);

        $service->delete(self::BANNER, self::BANNER_THUMB);

        Storage::disk('r2_public')->assertMissing(self::BANNER);
        Storage::disk('r2_public')->assertMissing(self::BANNER_THUMB);
        Storage::disk('r2_public')->assertMissing(self::BANNER_1280);
        $this->assertSame(0, ImageDerivative::query()->count());
    }

    public function test_variant_config_stays_in_sync_with_the_banner_folder(): void
    {
        $folders = config('media.optimize.variant_folders');

        $this->assertSame([trim(config('media.banner.folder'), '/'), trim(config('media.service_category.folder'), '/')], array_keys($folders));
        $this->assertSame([720, 1280], $folders[trim(config('media.banner.folder'), '/')]);
        $this->assertLessThan((int) config('media.banner.width'), 1280);
        $this->assertLessThan((int) config('media.banner.thumb_width'), 720);   // 720w di bawah thumbnail 960w
        $this->assertGreaterThan((int) config('media.banner.thumb_width'), 1280);
    }

    public function test_command_reports_and_creates_banner_variants_idempotently(): void
    {
        $this->needGd();
        $this->seedFile(self::BANNER, $this->webpBanner());
        $this->bannerTable([self::BANNER]);
        config(['media.optimize.targets.banner.variants' => ['image_path' => [1280]]]);

        $this->artisan('media:optimize', ['--dry-run' => true, '--disk' => 'r2_public'])
            ->expectsOutputToContain('VARIAN RESPONSIF')
            ->expectsOutputToContain('Estimasi hemat per unduhan layar lebar')
            ->assertExitCode(0);
        Storage::disk('r2_public')->assertMissing(self::BANNER_1280);
        $this->assertSame(0, ImageDerivative::query()->count());

        $this->artisan('media:optimize', ['--yes' => true, '--disk' => 'r2_public'])->assertExitCode(0);
        Storage::disk('r2_public')->assertExists(self::BANNER_1280);
        Storage::disk('r2_public')->assertExists(self::BANNER);

        $this->artisan('media:optimize', ['--yes' => true, '--disk' => 'r2_public'])->expectsOutputToContain('sudah ada')->assertExitCode(0);
        $this->assertSame(1, ImageDerivative::query()->where('variant', 'w1280')->count());
    }

    // ---------------- artisan media:optimize ----------------

    private function bannerTable(array $paths): void
    {
        Schema::create('banners', function (Blueprint $t) {
            $t->id();
            $t->string('image_path')->nullable();
            $t->string('image_thumb')->nullable();
        });
        foreach ($paths as $p) {
            DB::table('banners')->insert(['image_path' => $p, 'image_thumb' => null]);
        }
        config(['media.optimize.targets' => ['banner' => ['table' => 'banners', 'columns' => ['image_path', 'image_thumb']]]]);
    }

    public function test_command_dry_run_reports_estimates_and_writes_nothing(): void
    {
        $this->needGd();
        $this->seedFile(self::SRC, $this->jpeg());
        $this->bannerTable([self::SRC, 'banners/original/hilang.jpg']);

        $this->artisan('media:optimize', ['--dry-run' => true, '--disk' => 'r2_public'])
            ->expectsOutputToContain('DRY-RUN')
            ->expectsOutputToContain('akan dikonversi')
            ->expectsOutputToContain('Estimasi hemat')
            ->assertExitCode(0);

        Storage::disk('r2_public')->assertMissing(self::OUT);
        $this->assertSame(0, ImageDerivative::query()->count());
    }

    public function test_command_writes_idempotently_when_run_for_real(): void
    {
        $this->needGd();
        $this->seedFile(self::SRC, $this->jpeg());
        $this->bannerTable([self::SRC]);

        $this->artisan('media:optimize', ['--yes' => true, '--disk' => 'r2_public'])->expectsOutputToContain('dikonversi')->assertExitCode(0);
        Storage::disk('r2_public')->assertExists(self::OUT);
        Storage::disk('r2_public')->assertExists(self::SRC);

        $this->artisan('media:optimize', ['--yes' => true, '--disk' => 'r2_public'])->expectsOutputToContain('sudah teroptimasi')->assertExitCode(0);
        $this->assertSame(1, ImageDerivative::query()->count());
    }

    public function test_command_refuses_to_write_without_the_ledger_table(): void
    {
        Schema::drop('image_derivatives');
        ImageOptimizer::resetLedgerCheck();
        $this->bannerTable([]);

        $this->artisan('media:optimize', ['--yes' => true, '--disk' => 'r2_public'])->assertExitCode(1);
    }
}
