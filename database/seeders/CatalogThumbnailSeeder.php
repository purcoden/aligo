<?php

namespace Database\Seeders;

use App\Models\ServiceCategory;
use Illuminate\Database\Seeder;

/**
 * Seeder idempotent untuk mengarahkan image_thumb seluruh kategori aktif
 * ke thumbnail katalog optimal 320x430 WebP (public/assets/images/catalog/thumbs/),
 * sambil mempertahankan image_path resolusi penuh 1005x1350 untuk halaman detail.
 */
class CatalogThumbnailSeeder extends Seeder
{
    public function run(): void
    {
        $categories = ServiceCategory::where('is_active', true)->get();

        foreach ($categories as $category) {
            $path = (string) ($category->image_path ?? '');
            if (!str_starts_with($path, '/assets/images/catalog/')) {
                continue;
            }

            $base = basename($path);
            if ($base === '' || !str_ends_with($base, '.webp')) {
                continue;
            }

            $thumbRel = "/assets/images/catalog/thumbs/{$base}";
            if (is_file(public_path(ltrim($thumbRel, '/')))) {
                $category->image_thumb = $thumbRel;
                $category->save();
            }
        }
    }
}
