<?php

namespace App\Console\Commands;

use App\Models\Article;
use App\Models\Banner;
use App\Models\ImageDerivative;
use App\Models\ServiceCategory;
use App\Services\ImageOptimization\DerivativeResolver;
use App\Services\ImageUploadService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Buat ulang thumbnail (WebP, lebar sesuai config/media.php) untuk gambar yang sudah ada di R2.
 * Wajib dijalankan setelah thumb_width diubah. Idempoten: aman diulang; thumbnail lama dihapus
 * setelah yang baru tersimpan. Berkas ORIGINAL tidak pernah diubah.
 *
 *   php artisan media:rebuild-thumbs banner --dry-run   # hanya laporan: lebar nyata vs target per thumbnail
 *   php artisan media:rebuild-thumbs banner --stale     # bangun ulang HANYA thumbnail yang ukurannya tidak sesuai
 *
 * "Sesuai" = lebar nyata thumbnail == min(thumb_width, lebar original) (thumbnail tidak pernah diperbesar).
 * Thumbnail usang (mis. 480px padahal thumb_width 960) membuat descriptor srcset tidak akurat.
 */
class RebuildImageThumbsCommand extends Command
{
    protected $signature = 'media:rebuild-thumbs
        {type=all : banner | service_category | article | all}
        {--dry-run : Tampilkan yang akan diproses (lebar nyata vs target) tanpa menulis apa pun}
        {--stale : Hanya bangun ulang thumbnail yang lebar nyatanya tidak sesuai target}
        {--disk= : Disk media (default config media.disk)}';

    protected $description = 'Regenerasi thumbnail WebP gambar R2 sesuai config/media.php';

    private const TARGETS = [
        'banner'           => Banner::class,
        'service_category' => ServiceCategory::class,
        'article'          => Article::class,
    ];

    public function handle(ImageUploadService $images): int
    {
        $type = $this->argument('type');
        $targets = $type === 'all' ? self::TARGETS : array_intersect_key(self::TARGETS, [$type => true]);

        if (!$targets) {
            $this->error("Tipe tidak dikenal: {$type}");
            return self::INVALID;
        }

        $diskName = (string) ($this->option('disk') ?: config('media.disk', 'public'));
        $disk     = Storage::disk($diskName);
        $failed   = 0;

        foreach ($targets as $key => $model) {
            $width  = (int) config("media.{$key}.thumb_width");
            $folder = trim((string) config("media.{$key}.thumb_folder"), '/');
            $query  = $model::query()->whereNotNull('image_path')->where('image_path', '!=', '');

            $this->info("{$key}: {$query->count()} gambar -> {$width}px WebP ({$folder})" . ($this->option('stale') ? ' [hanya yang usang]' : ''));

            $query->select(['id', 'image_path', 'image_thumb'])->chunkById(50, function ($rows) use ($images, $disk, $diskName, $width, $folder, &$failed) {
                foreach ($rows as $row) {
                    $target = $folder . '/' . pathinfo($row->image_path, PATHINFO_FILENAME);

                    $actual = $this->actualWidth($disk, $row->image_thumb);
                    $want   = $this->targetWidth($disk, $row->image_path, $actual, $width);
                    $stale  = $actual === null || $actual !== $want;

                    if ($this->option('dry-run')) {
                        $this->line(sprintf('  #%d %s: nyata %s px, target %d px => %s -> %s.webp',
                            $row->id, $row->image_thumb ?: '(tanpa thumbnail)', $actual ?? '?', $want, $stale ? 'USANG' : 'sesuai', $target));
                        continue;
                    }

                    if ($this->option('stale') && !$stale) {
                        continue;
                    }

                    try {
                        $thumb = $images->makeThumb((string) $disk->get($row->image_path), $target, $width, $diskName);
                    } catch (Throwable $e) {
                        $thumb = null;
                        $this->warn("  #{$row->id} {$e->getMessage()}");
                    }

                    if (!$thumb) {
                        $failed++;
                        $this->warn("  #{$row->id} gagal: {$row->image_path}");
                        continue;
                    }

                    $old = $row->image_thumb;
                    $row->newQuery()->whereKey($row->id)->toBase()->update(['image_thumb' => $thumb]);

                    if ($old && $old !== $thumb && $old !== $row->image_path) {
                        $images->deleteFromDisk($diskName, $old);
                    }

                    // Catatan ledger lama (mis. "480px, already-webp") tidak berlaku lagi untuk berkas ini.
                    $this->invalidateLedger($diskName, [$old, $thumb]);
                    $this->line("  #{$row->id} dibangun ulang: {$thumb}");
                }
            });
        }

        $failed
            ? $this->warn("Selesai dengan {$failed} kegagalan.")
            : $this->info('Selesai.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** Lebar nyata berkas (dari header gambar), null bila tidak ada/tidak terbaca. */
    private function actualWidth($disk, ?string $path): ?int
    {
        if (!$path) {
            return null;
        }

        try {
            if (!$disk->exists($path)) {
                return null;
            }
            $info = @getimagesizefromstring((string) $disk->get($path));

            return $info ? (int) $info[0] : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Lebar yang seharusnya: min(thumb_width, lebar original). Original hanya dibaca bila thumbnail
     * tidak persis sebesar thumb_width (kasus original lebih sempit dari thumb_width).
     */
    private function targetWidth($disk, string $originalPath, ?int $actual, int $configured): int
    {
        if ($actual === $configured) {
            return $configured;
        }

        $original = $this->actualWidth($disk, $originalPath);

        return $original ? min($configured, $original) : $configured;
    }

    /** @param array<int, string|null> $paths */
    private function invalidateLedger(string $diskName, array $paths): void
    {
        try {
            $paths = array_values(array_filter(array_unique($paths)));
            if ($paths && Schema::hasTable('image_derivatives')) {
                ImageDerivative::query()->where('disk', $diskName)->whereIn('source_path', $paths)->delete();
                (new DerivativeResolver())->forget($diskName);
            }
        } catch (Throwable) {
            // ledger hanya penunjang; thumbnail tetap valid
        }
    }
}
