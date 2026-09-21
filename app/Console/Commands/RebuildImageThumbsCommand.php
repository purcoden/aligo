<?php

namespace App\Console\Commands;

use App\Models\Article;
use App\Models\Banner;
use App\Models\ServiceCategory;
use App\Services\ImageUploadService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Buat ulang thumbnail (WebP, lebar sesuai config/media.php) untuk gambar
 * yang sudah ada di R2. Wajib dijalankan setelah thumb_width diubah.
 * Idempoten: aman diulang; thumbnail lama dihapus setelah yang baru tersimpan.
 */
class RebuildImageThumbsCommand extends Command
{
    protected $signature = 'media:rebuild-thumbs
        {type=all : banner | service_category | article | all}
        {--dry-run : Tampilkan yang akan diproses tanpa menulis apa pun}';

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

        $disk = Storage::disk('r2_public');
        $failed = 0;

        foreach ($targets as $key => $model) {
            $width  = (int) config("media.{$key}.thumb_width");
            $folder = trim((string) config("media.{$key}.thumb_folder"), '/');
            $query  = $model::query()->whereNotNull('image_path')->where('image_path', '!=', '');

            $this->info("{$key}: {$query->count()} gambar -> {$width}px WebP ({$folder})");

            $query->select(['id', 'image_path', 'image_thumb'])->chunkById(50, function ($rows) use ($images, $disk, $width, $folder, &$failed) {
                foreach ($rows as $row) {
                    $target = $folder . '/' . pathinfo($row->image_path, PATHINFO_FILENAME);

                    if ($this->option('dry-run')) {
                        $this->line("  #{$row->id} {$row->image_path} -> {$target}.webp");
                        continue;
                    }

                    try {
                        $thumb = $images->makeThumb((string) $disk->get($row->image_path), $target, $width);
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
                        $images->delete($old);
                    }
                }
            });
        }

        $failed
            ? $this->warn("Selesai dengan {$failed} kegagalan.")
            : $this->info('Selesai.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
