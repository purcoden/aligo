<?php

namespace App\Console\Commands;

use App\Services\Digiflazz\DigiflazzCatalogSync;
use Illuminate\Console\Command;

class DigiflazzReviewCatalogCommand extends Command
{
    protected $signature = 'digiflazz:review-catalog {--apply : Tulis ke database (default dry-run)}';

    protected $description = 'Tautkan SKU Digiflazz tanpa kategori, nonaktifkan SKU kosong-di-provider dan SKU inquiry (tanpa memanggil API)';

    public function handle(DigiflazzCatalogSync $sync): int
    {
        $r = $sync->reviewCatalog((bool) $this->option('apply'));

        $this->line($this->option('apply') ? 'APPLY' : 'DRY-RUN');
        $this->table(['Item', 'Jumlah'], [
            ['SKU belum dikategorikan', $r['uncategorized']],
            ['SKU ditautkan ke kategori', $r['linked']],
            ['Kategori baru', $r['new_categories']],
            ['Kategori baru yang dibuka (ada SKU tersedia)', $r['categories_activated']],
            ['SKU kosong di provider (aktif -> nonaktif)', $this->option('apply') ? $r['deactivated_unavailable'] : $r['would_deactivate_unavailable']],
            ['SKU inquiry "Cek ..." (aktif -> nonaktif)', $this->option('apply') ? $r['deactivated_inquiry'] : $r['would_deactivate_inquiry']],
        ]);

        return self::SUCCESS;
    }
}
