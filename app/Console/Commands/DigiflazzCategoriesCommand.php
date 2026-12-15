<?php

namespace App\Console\Commands;

use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Console\Command;

/**
 * Aktivasi kategori Digiflazz (selain tombol aktif/nonaktif di admin Kategori Layanan).
 * Aturan: kategori hanya boleh DIAKTIFKAN bila punya minimal satu SKU Digiflazz aktif dan
 * tersedia (stok provider tidak kosong). Dry-run secara default.
 */
class DigiflazzCategoriesCommand extends Command
{
    protected $signature = 'digiflazz:categories
        {action=list : list | activate | deactivate}
        {--name=* : Nama kategori (boleh berulang)}
        {--all : Semua kategori Digiflazz}
        {--include-legacy : Ikut membuka kategori historis berisi produk VIPayment yang nonaktif}
        {--apply : Tulis ke database (activate/deactivate default dry-run)}';

    protected $description = 'Lihat / aktifkan / nonaktifkan kategori yang berisi SKU Digiflazz';

    public function handle(): int
    {
        $categories = ServiceCategory::query()
            ->whereHas('services', fn ($q) => $q->where('provider', VipService::PROVIDER_DIGIFLAZZ))
            ->orderBy('kind')->orderBy('name')->get()
            ->map(function (ServiceCategory $c) {
                $svc = $c->services()->where('provider', VipService::PROVIDER_DIGIFLAZZ);

                return [
                    'model' => $c,
                    // Kategori lama berisi produk provider lain (data historis VIPayment).
                    'legacy' => $c->services()->where('provider', '!=', VipService::PROVIDER_DIGIFLAZZ)->exists(),
                    'total' => (clone $svc)->count(),
                    'ready' => (clone $svc)->where('is_active', true)->where('status', 'available')->count(),
                ];
            });

        $action = (string) $this->argument('action');

        if ($action === 'list') {
            $this->table(['Kind', 'Kategori', 'Aktif', 'SKU Digiflazz', 'Siap jual (aktif & tersedia)'],
                $categories->map(fn ($r) => [$r['model']->kind, $r['model']->name . ($r['legacy'] ? ' *' : ''), $r['model']->is_active ? 'ya' : 'tidak', $r['total'], $r['ready']])->all());

            return self::SUCCESS;
        }

        if (!in_array($action, ['activate', 'deactivate'], true)) {
            $this->error('Aksi tidak dikenal.');

            return self::FAILURE;
        }

        $names = array_map('mb_strtolower', (array) $this->option('name'));
        $target = $categories->filter(fn ($r) => $this->option('all') || in_array(mb_strtolower($r['model']->name), $names, true));

        if ($target->isEmpty()) {
            $this->warn('Tidak ada kategori yang cocok. Gunakan --name="..." atau --all.');

            return self::FAILURE;
        }

        foreach ($target as $r) {
            $c = $r['model'];

            // Kategori historis yang sengaja nonaktif (keputusan admin) tidak dibuka otomatis.
            if ($action === 'activate' && $r['legacy'] && !$c->is_active && !$this->option('include-legacy')) {
                $this->warn("{$c->name}: dilewati, kategori historis (berisi produk VIPayment) yang nonaktif; pakai --include-legacy bila memang ingin dibuka.");

                continue;
            }

            if ($action === 'activate' && $r['ready'] === 0) {
                $this->warn("{$c->name}: dilewati, tidak ada SKU Digiflazz aktif & tersedia.");

                continue;
            }

            $want = $action === 'activate';
            $this->line(($this->option('apply') ? '' : '[dry-run] ') . "{$c->name}: " . ($c->is_active ? 'aktif' : 'nonaktif') . ' -> ' . ($want ? 'aktif' : 'nonaktif'));

            if ($this->option('apply')) {
                $c->update(['is_active' => $want]);
            }
        }

        return self::SUCCESS;
    }
}
