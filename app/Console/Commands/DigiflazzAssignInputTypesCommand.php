<?php

namespace App\Console\Commands;

use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Services\Digiflazz\CustomerNoFormatter;
use Illuminate\Console\Command;

/**
 * Mengisi `service_categories.input_type` untuk kategori Digiflazz yang masih NULL.
 *
 * Dry-run secara default; jalankan dengan `--apply` untuk menulis ke database.
 * Kategori yang sudah memiliki `input_type` (kurasi admin) tidak pernah ditimpa.
 */
class DigiflazzAssignInputTypesCommand extends Command
{
    protected $signature = 'digiflazz:assign-input-types {--apply : Terapkan perubahan ke database}';

    protected $description = 'Tetapkan input_type otomatis untuk kategori Digiflazz yang belum diisi (dry-run default)';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');

        $categories = ServiceCategory::whereHas('services', fn ($q) => $q->where('provider', VipService::PROVIDER_DIGIFLAZZ))
            ->orderBy('kind')
            ->orderBy('name')
            ->get();

        $updated = 0;
        $skipped = 0;

        foreach ($categories as $category) {
            if (filled($category->input_type)) {
                $skipped++;
                continue;
            }

            $providerCats = VipService::where('service_category_id', $category->id)
                ->where('provider', VipService::PROVIDER_DIGIFLAZZ)
                ->whereNotNull('provider_category')
                ->distinct()
                ->pluck('provider_category')
                ->all();

            $preset = CustomerNoFormatter::inputTypeFor($category->kind, (string) $category->name, $providerCats);

            if ($preset === 'generic') {
                $this->line("  [LEWATI] {$category->name} ({$category->kind}) -> generic");
                $skipped++;
                continue;
            }

            if ($apply) {
                $category->input_type = $preset;
                $category->save();
            }

            $updated++;
            $tag = $apply ? 'DISIMPAN' : 'DRY-RUN';
            $this->info("  [{$tag}] {$category->name} ({$category->kind}) -> {$preset}");
        }

        $this->newLine();
        $this->info(sprintf(
            'Selesai (%s): %d kategori %s, %d dilewati.',
            $apply ? 'APPLY' : 'DRY-RUN',
            $updated,
            $apply ? 'diperbarui' : 'akan diperbarui',
            $skipped
        ));

        return self::SUCCESS;
    }
}
