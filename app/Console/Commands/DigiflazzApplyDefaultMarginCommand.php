<?php

namespace App\Console\Commands;

use App\Services\Digiflazz\DigiflazzCatalogSync;
use Illuminate\Console\Command;

class DigiflazzApplyDefaultMarginCommand extends Command
{
    protected $signature = 'digiflazz:apply-default-margin {--apply : Tulis ke database (default dry-run)}';

    protected $description = 'Terapkan margin default Digiflazz ke SKU Digiflazz yang marginnya masih 0 (tidak menyentuh VIPayment)';

    public function handle(DigiflazzCatalogSync $sync): int
    {
        $margin = config('digiflazz.default_margin');
        $r = $sync->applyDefaultMargin((bool) $this->option('apply'));

        $this->line(($this->option('apply') ? 'APPLY' : 'DRY-RUN') . " | margin {$margin['value']} ({$margin['type']}), pembulatan Rp" . config('digiflazz.price_rounding'));
        $this->table(['Item', 'Jumlah'], [
            ['SKU Digiflazz margin 0 (akan diubah)', $r['candidates']],
            ['SKU diubah harganya', $r['changed']],
            ['SKU sudah diatur admin (dilewati)', $r['skipped_curated']],
        ]);

        return self::SUCCESS;
    }
}
