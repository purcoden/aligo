<?php

namespace App\Console\Commands;

use App\Services\Digiflazz\CatalogClassifier;
use Illuminate\Console\Command;

class DigiflazzClassifyCategoriesCommand extends Command
{
    protected $signature = 'digiflazz:classify-categories {--apply : Tulis ke database (default dry-run)}';

    protected $description = 'Kelompokkan kategori Digiflazz ke Filter Katalog Game / Pulsa / Lainnya';

    public function handle(CatalogClassifier $classifier): int
    {
        $plan = $classifier->plan();

        $this->line($this->option('apply') ? 'APPLY' : 'DRY-RUN');
        $this->table(['Kategori', 'Kind', 'Filter sekarang', 'Filter tujuan', 'Ubah'],
            array_map(fn ($r) => [$r['name'], $r['kind'], $r['current'] ?? '(kosong)', $r['target'], $r['changed'] ? 'ya' : '-'], $plan));

        if ($this->option('apply')) {
            $this->info('Diubah: ' . $classifier->apply());
        }

        return self::SUCCESS;
    }
}
