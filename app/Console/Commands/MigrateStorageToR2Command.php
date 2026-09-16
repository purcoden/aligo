<?php

namespace App\Console\Commands;

use App\Support\StorageMigrator;
use App\Support\StoragePathMapper;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Salin berkas lama di VPS (disk 'public' lokal) ke Cloudflare R2 dan update
 * kolom path di database ke struktur baru — lihat config/storage_paths.php
 * untuk pemetaan per entity.
 *
 * SIFAT PENTING, semua disengaja:
 *  - TIDAK PERNAH menghapus berkas sumber di disk 'public'. Command ini
 *    murni COPY, bukan MOVE. Pembersihan VPS adalah keputusan terpisah,
 *    manual, setelah migrasi diverifikasi stabil.
 *  - Idempotent: baris yang path-nya sudah berbentuk baru DAN berkasnya
 *    sudah ada di disk tujuan dilewati begitu saja. Aman dijalankan ulang
 *    berkali-kali (mis. retry setelah koneksi R2 putus di tengah jalan).
 *  - Urutan operasi per kolom: cek target ada -> (kalau tidak) cek sumber
 *    ada -> copy isi -> baru update DB. DB HANYA diupdate setelah isi
 *    berkas terbukti ada di R2 (bukan asumsi) — supaya proses yang gagal
 *    di tengah jalan tidak pernah membuat DB menunjuk ke berkas yang
 *    sebenarnya belum tersalin.
 *  - --dry-run menjalankan seluruh pengecekan (termasuk keberadaan sumber)
 *    tanpa menulis apa pun, untuk melihat dampak sebelum commit sungguhan.
 */
class MigrateStorageToR2Command extends Command
{
    protected $signature = 'storage:migrate-r2
        {--only= : Batasi ke entity tertentu, pisah koma (mis. banner,article,payment_proof)}
        {--dry-run : Tampilkan rencana tanpa menulis apa pun ke R2 atau database}
        {--chunk=100 : Jumlah baris per batch query}';

    protected $description = 'Salin aset lama VPS ke Cloudflare R2 dan update path di database (idempotent, tidak menghapus sumber)';

    /** @var array<string, array{rows:int, copied:int, already:int, db_updated:int, missing_source:int, errors:int}> */
    private array $summary = [];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $chunk  = max(1, (int) $this->option('chunk'));
        $only   = $this->option('only')
            ? array_map('trim', explode(',', (string) $this->option('only')))
            : null;

        $entities = config('storage_paths', []);

        if ($only) {
            $unknown = array_diff($only, array_keys($entities));

            if ($unknown !== []) {
                $this->warn('Entity tidak dikenal (dilewati): ' . implode(', ', $unknown));
            }
        }

        $this->newLine();
        $this->line('<options=bold>Migrasi storage VPS -> Cloudflare R2</>' . ($dryRun ? ' <fg=yellow>[DRY RUN]</>' : ''));

        foreach ($entities as $key => $spec) {
            if ($only !== null && !in_array($key, $only, true)) {
                continue;
            }

            $this->migrateEntity($key, $spec, $dryRun, $chunk);
        }

        $this->printSummary($dryRun);

        $hadErrors = collect($this->summary)->sum(fn($s) => $s['errors'] ?? 0) > 0;

        return $hadErrors ? self::FAILURE : self::SUCCESS;
    }

    /** @param array{model:class-string, table:string, disk:string, columns:array<string,array{old_prefix:string,new_prefix:string}>} $spec */
    private function migrateEntity(string $key, array $spec, bool $dryRun, int $chunk): void
    {
        $this->newLine();
        $this->line("<options=bold>[{$key}]</> -> disk '{$spec['disk']}'");

        if (!Schema::hasTable($spec['table'])) {
            $this->line("  <fg=yellow>DILEWATI</> tabel '{$spec['table']}' tidak ada di database ini.");
            $this->summary[$key] = $this->emptyStats();

            return;
        }

        $model   = $spec['model'];
        $columns = array_keys($spec['columns']);
        $stats   = $this->emptyStats();

        /** @var \Illuminate\Database\Eloquent\Model $model */
        $model::query()
            ->where(function (Builder $q) use ($columns) {
                foreach ($columns as $column) {
                    $q->orWhereNotNull($column);
                }
            })
            ->chunkById($chunk, function ($rows) use (&$stats, $spec, $dryRun) {
                foreach ($rows as $row) {
                    $this->migrateRow($row, $spec, $dryRun, $stats);
                }
            });

        $this->summary[$key] = $stats;

        $this->line(sprintf(
            '  baris disentuh: %d | disalin: %d | sudah ada: %d | DB diupdate: %d | sumber hilang: %d | error: %d',
            $stats['rows'],
            $stats['copied'],
            $stats['already'],
            $stats['db_updated'],
            $stats['missing_source'],
            $stats['errors']
        ));
    }

    /** @param array{disk:string, columns:array<string,array{old_prefix:string,new_prefix:string}>} $spec */
    private function migrateRow($row, array $spec, bool $dryRun, array &$stats): void
    {
        $touched = false;
        $dirty   = [];

        foreach ($spec['columns'] as $column => $map) {
            $current = $row->{$column};

            if (!$current) {
                continue;
            }

            $touched  = true;
            $newPath  = StoragePathMapper::map($current, $map['old_prefix'], $map['new_prefix']);
            $diskName = $spec['disk'];

            try {
                $result = StorageMigrator::ensureCopied('public', $current, $diskName, $newPath, $dryRun);

                match ($result) {
                    StorageMigrator::ALREADY_PRESENT => $stats['already']++,
                    StorageMigrator::COPIED => $stats['copied']++,
                    StorageMigrator::MISSING_SOURCE => $stats['missing_source']++,
                };

                if ($result === StorageMigrator::MISSING_SOURCE) {
                    $this->line("  <fg=red>HILANG</> #{$row->getKey()} [{$column}] sumber '{$current}' tidak ada di disk public.");

                    continue;
                }
            } catch (Throwable $e) {
                $stats['errors']++;
                $this->line("  <fg=red>ERROR</> #{$row->getKey()} [{$column}]: {$e->getMessage()}");

                continue;
            }

            if ($current !== $newPath) {
                $dirty[$column] = $newPath;
            }
        }

        if ($touched) {
            $stats['rows']++;
        }

        if ($dirty !== []) {
            $stats['db_updated']++;

            if (!$dryRun) {
                $row->forceFill($dirty)->saveQuietly();
            }
        }
    }

    private function printSummary(bool $dryRun): void
    {
        $this->newLine();
        $this->line('<options=bold>Ringkasan</>' . ($dryRun ? ' <fg=yellow>(DRY RUN — tidak ada yang benar-benar ditulis)</>' : ''));

        if ($this->summary === []) {
            $this->line('  Tidak ada entity yang diproses (cek --only).');

            return;
        }

        foreach ($this->summary as $key => $stats) {
            $flag = $stats['missing_source'] > 0 || $stats['errors'] > 0 ? '<fg=red>!</>' : '<fg=green>OK</>';
            $this->line("  {$flag} {$key}: {$stats['rows']} baris, {$stats['copied']} disalin, {$stats['missing_source']} sumber hilang, {$stats['errors']} error.");
        }

        $this->newLine();
        $this->line('Berkas sumber di disk "public" TIDAK dihapus oleh command ini — bersihkan VPS secara manual setelah verifikasi (lihat php artisan storage:diagnose-r2).');
    }

    /** @return array{rows:int, copied:int, already:int, db_updated:int, missing_source:int, errors:int} */
    private function emptyStats(): array
    {
        return ['rows' => 0, 'copied' => 0, 'already' => 0, 'db_updated' => 0, 'missing_source' => 0, 'errors' => 0];
    }
}
