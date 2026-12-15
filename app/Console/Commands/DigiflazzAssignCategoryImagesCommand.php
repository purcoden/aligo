<?php

namespace App\Console\Commands;

use App\Models\ServiceCategory;
use Illuminate\Console\Command;

/**
 * Memasang gambar LOKAL ke kategori Digiflazz (kolom image_path/image_thumb yang sudah ada).
 * Aturan: hanya file yang benar-benar ada di public/assets; kategori yang sudah punya gambar
 * tidak ditimpa; tidak mengunduh apa pun; tidak menyentuh harga/margin/SKU/stok/provider/status.
 */
class DigiflazzAssignCategoryImagesCommand extends Command
{
    protected $signature = 'digiflazz:assign-category-images {--apply : Tulis ke database (default dry-run)}';

    protected $description = 'Pasang gambar lokal ke kategori Digiflazz (tanpa unduhan, tanpa menimpa gambar yang sudah ada)';

    public function handle(): int
    {
        $map = (array) config('digiflazz.category_images', []) + (array) config('digiflazz.category_images_pending', []);
        $pending = array_keys((array) config('digiflazz.category_images_pending', []));
        $rows = [];
        $set = 0;

        foreach ($map as $name => $path) {
            $cat = ServiceCategory::where('name', $name)->first();
            $exists = is_file(public_path($path));

            $status = match (true) {
                $cat === null => 'kategori tidak ada',
                !$exists => in_array($name, $pending, true) ? 'menunggu file' : 'FILE TIDAK ADA',
                filled($cat->image_path) => 'sudah punya gambar (dilewati)',
                default => $this->option('apply') ? 'dipasang' : 'akan dipasang',
            };

            if ($cat && $exists && blank($cat->image_path) && $this->option('apply')) {
                $cat->update(['image_path' => '/' . $path, 'image_thumb' => '/' . $path]);
                $set++;
            }

            $rows[] = [$name, $path, $status];
        }

        $this->line($this->option('apply') ? 'APPLY' : 'DRY-RUN');
        $this->table(['Kategori', 'Gambar lokal', 'Status'], $rows);

        $without = ServiceCategory::whereNotNull('provider_brand')->where(fn ($q) => $q->whereNull('image_path')->orWhere('image_path', ''))->pluck('name')->all();
        $this->warn('Belum punya gambar lokal: ' . ($without === [] ? '(tidak ada)' : implode(', ', $without)));

        if ($this->option('apply')) {
            $this->info("Dipasang: {$set}");
        }

        return self::SUCCESS;
    }
}
