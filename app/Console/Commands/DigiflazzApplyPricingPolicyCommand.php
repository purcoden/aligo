<?php

namespace App\Console\Commands;

use App\Services\Digiflazz\DigiflazzPricingPolicy;
use Illuminate\Console\Command;

class DigiflazzApplyPricingPolicyCommand extends Command
{
    protected $signature = 'digiflazz:apply-pricing-policy
        {--apply : Terapkan perubahan ke database (default dry-run)}';

    protected $description = 'Terapkan kebijakan margin kompetitif per kategori/brand dari config/digiflazz.php ke SKU Digiflazz aktif';

    public function handle(DigiflazzPricingPolicy $policy): int
    {
        $apply = (bool) $this->option('apply');
        $result = $policy->run($apply);

        $this->info(($apply ? 'APPLY' : 'DRY-RUN') . ' | Kebijakan Margin Kompetitif ALIGO (pembulatan Rp' . config('digiflazz.price_rounding') . ')');
        $this->table(['Metrik', 'Jumlah'], [
            ['SKU Digiflazz aktif+available dievaluasi', $result['evaluated']],
            ['SKU berubah harga/margin', $result['changed']],
            ['SKU tanpa perubahan', $result['unchanged']],
            ['SKU dilewati (di bawah batas laba minimum)', $result['skipped_unsafe']],
        ]);

        if ($result['unsafe'] !== []) {
            $this->warn('SKU dilewati karena di bawah batas laba minimum:');
            $this->table(['SKU', 'Kategori', 'Nama', 'Modal', 'Usulan', 'Alasan'], array_map(
                static fn (array $u) => [$u['code'], $u['category'], $u['name'], $u['cost'], $u['proposed_sell'], $u['reason']],
                $result['unsafe']
            ));
        }

        return self::SUCCESS;
    }
}
