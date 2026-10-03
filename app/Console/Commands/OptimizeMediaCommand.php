<?php

namespace App\Console\Commands;

use App\Services\ImageOptimization\ImageOptimizer;
use App\Services\ImageOptimization\OptimizationResult;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Backfill optimasi gambar Admin yang SUDAH ada (original + thumbnail) ke WebP.
 *
 * Memakai pipeline yang sama dengan unggahan baru (ImageOptimizer): berkas asli tidak
 * dihapus, derivatif WebP baru aktif setelah dibuat + diverifikasi, idempoten.
 *
 *   php artisan media:optimize --dry-run                (aman: hanya membaca & menghitung)
 *   php artisan media:optimize --dry-run --disk=public  (uji terhadap disk lokal)
 *   php artisan media:optimize                          (MENULIS ke disk media + tabel image_derivatives)
 *
 * Dry-run tidak menulis ke disk maupun DB. Tanpa --dry-run, command meminta konfirmasi
 * (kecuali --yes) karena menulis ke disk media (R2 pada produksi).
 */
class OptimizeMediaCommand extends Command
{
    protected $signature = 'media:optimize
        {type=all : banner | service_category | article | all}
        {--dry-run : Hanya baca dan hitung; TIDAK menulis ke disk maupun database}
        {--disk= : Disk sumber/tujuan (default config media.optimize.disk = r2_public)}
        {--force : Proses ulang walau sumber tak berubah}
        {--verify : Periksa juga bahwa objek derivatif yang tercatat "ready" benar-benar ada di disk; proses ulang bila hilang}
        {--limit=0 : Batasi jumlah gambar yang diproses (0 = semua)}
        {--quality= : Timpa kualitas WebP (1-100) untuk run ini}
        {--summary : Hanya tampilkan ringkasan, tanpa tabel per gambar}
        {--yes : Lewati konfirmasi (hanya untuk run yang menulis)}';

    protected $description = 'Optimasi gambar Admin yang sudah ada ke WebP (idempoten; --dry-run tidak menulis apa pun)';

    public function handle(ImageOptimizer $optimizer): int
    {
        $targets = (array) config('media.optimize.targets', []);
        $type    = (string) $this->argument('type');
        if ($type !== 'all') {
            $targets = array_intersect_key($targets, [$type => true]);
        }
        if (!$targets) {
            $this->error("Tipe tidak dikenal: {$type}");

            return self::INVALID;
        }

        $dry  = (bool) $this->option('dry-run');
        $disk = (string) ($this->option('disk') ?: config('media.optimize.disk', 'r2_public'));

        if ($this->option('quality') !== null && $this->option('quality') !== '') {
            config(['media.optimize.quality' => max(1, min(100, (int) $this->option('quality')))]);
        }

        if (!$optimizer->supported()) {
            $this->warn('GD dengan dukungan WebP tidak tersedia di PHP ini: tidak ada yang bisa dikonversi (jalankan dengan GD aktif).');
        }

        $this->line(sprintf('Mode: %s | disk: %s | kualitas WebP: %d | sisi terpanjang maks: %dpx',
            $dry ? 'DRY-RUN (tanpa write)' : 'TULIS', $disk, (int) config('media.optimize.quality'), (int) config('media.optimize.max_edge')));

        if (!$dry) {
            if (!Schema::hasTable('image_derivatives')) {
                $this->error('Tabel image_derivatives belum ada. Jalankan migrasi terlebih dahulu.');

                return self::FAILURE;
            }
            if (!$this->option('yes') && !$this->confirm("Ini akan MENULIS derivatif WebP ke disk '{$disk}' dan mencatatnya di database. Lanjut?")) {
                $this->warn('Dibatalkan.');

                return self::SUCCESS;
            }
        } elseif (!Schema::hasTable('image_derivatives')) {
            $this->line('(Catatan: tabel image_derivatives belum ada di database ini; semua sumber dianggap belum diproses.)');
        }

        $rows = [];
        $seen = [];
        $limit = (int) $this->option('limit');

        foreach ($targets as $key => $target) {
            if (!Schema::hasTable($target['table'])) {
                $this->line("[{$key}] tabel {$target['table']} tidak ada, dilewati.");
                continue;
            }

            foreach ($target['columns'] as $column) {
                if (!Schema::hasColumn($target['table'], $column)) {
                    continue;
                }

                $paths = DB::table($target['table'])
                    ->whereNotNull($column)->where($column, '!=', '')
                    ->distinct()->orderBy($column)->pluck($column);

                foreach ($paths as $path) {
                    $path = (string) $path;
                    if (isset($seen[$path])) {
                        continue;
                    }
                    if ($limit > 0 && count($seen) >= $limit) {
                        break 3;
                    }
                    $seen[$path] = true;

                    try {
                        $result = $dry
                            ? $optimizer->plan($disk, $path, (bool) $this->option('force'), (bool) $this->option('verify'))
                            : $optimizer->optimize($disk, $path, (bool) $this->option('force'), (bool) $this->option('verify'));
                    } catch (Throwable $e) {
                        $result = new OptimizationResult('failed', $path, class_basename($e), dryRun: $dry);
                    }

                    $rows[] = ['entity' => "{$key}.{$column}", 'result' => $result];

                    // Varian responsif (mis. banner 1280w) selain derivatif utama; hanya untuk kolom yang dikonfigurasi.
                    foreach ((array) ($target['variants'][$column] ?? []) as $width) {
                        $width = (int) $width;
                        try {
                            $variant = $dry
                                ? $optimizer->planVariant($disk, $path, $width, (bool) $this->option('force'), (bool) $this->option('verify'))
                                : $optimizer->optimizeVariant($disk, $path, $width, (bool) $this->option('force'), (bool) $this->option('verify'));
                        } catch (Throwable $e) {
                            $variant = (new OptimizationResult('failed', $path, class_basename($e), dryRun: $dry))->withVariant('w' . $width);
                        }

                        $rows[] = ['entity' => "{$key}.{$column} @{$width}w", 'result' => $variant];
                    }
                }
            }
        }

        $this->report($rows, $dry);

        $failed = collect($rows)->filter(fn($r) => $r['result']->status === 'failed')->count();

        return $failed > 0 && !$dry ? self::FAILURE : self::SUCCESS;
    }

    /** @param array<int, array{entity: string, result: OptimizationResult}> $rows */
    private function report(array $rows, bool $dry): void
    {
        $allRows = $rows;
        if (!$this->option('summary') && $allRows) {
            $this->table(
                ['Kolom', 'Path', 'Fmt', 'Dimensi', 'Sebelum', 'Sesudah', 'Hemat', 'Status'],
                array_map(function (array $r) {
                    /** @var OptimizationResult $x */
                    $x   = $r['result'];
                    $dim = $x->width ? "{$x->width}x{$x->height}" . ($x->outWidth && ($x->outWidth !== $x->width || $x->outHeight !== $x->height) ? " -> {$x->outWidth}x{$x->outHeight}" : '') : '-';
                    $has = in_array($x->status, ['converted', 'up-to-date'], true) && $x->derivativeSize !== null;

                    return [
                        $r['entity'],
                        Str::limit($x->sourcePath, 44, '...') ,
                        $x->sourceFormat ?? '-',
                        $dim,
                        $x->sourceSize !== null ? $this->kb($x->sourceSize) : '-',
                        $has ? $this->kb($x->derivativeSize) : '-',
                        $has ? '-' . $this->kb($x->savedBytes()) . ' (' . round(100 * $x->savedBytes() / max(1, $x->sourceSize)) . '%)' : '-',
                        $x->status . ($x->reason ? " ({$x->reason})" : '') . ($x->dryRun && $x->status === 'converted' ? ' [akan dibuat]' : ''),
                    ];
                }, $allRows)
            );
        }

        // Ringkasan derivatif utama dan varian responsif dipisah: varian TAMBAHAN (kandidat srcset), bukan pengganti.
        $variantRows = array_values(array_filter($rows, fn($r) => $r['result']->variant !== null));
        $rows        = array_values(array_filter($rows, fn($r) => $r['result']->variant === null));

        $by = [];
        foreach ($rows as $r) {
            $by[$r['result']->status][] = $r['result'];
        }

        $conv   = $by['converted'] ?? [];
        $before = array_sum(array_map(fn($x) => $x->sourceSize ?? 0, $conv));
        $after  = array_sum(array_map(fn($x) => $x->derivativeSize ?? 0, $conv));
        $upto   = $by['up-to-date'] ?? [];

        $this->newLine();
        $this->info($dry ? 'RINGKASAN DRY-RUN (tidak ada yang ditulis)' : 'RINGKASAN');
        $this->line('Gambar unik diperiksa : ' . count($rows));
        foreach (['converted' => $dry ? 'akan dikonversi' : 'dikonversi', 'up-to-date' => 'sudah teroptimasi (dilewati)', 'skipped' => 'dilewati', 'missing' => 'sumber tidak ada', 'failed' => 'gagal'] as $k => $label) {
            $this->line(sprintf('  %-28s: %d', $label, count($by[$k] ?? [])));
        }

        $reasons = [];
        foreach ($by['skipped'] ?? [] as $x) {
            $reasons[$x->reason ?? '?'] = ($reasons[$x->reason ?? '?'] ?? 0) + 1;
        }
        if ($reasons) {
            arsort($reasons);
            $this->line('  alasan dilewati             : ' . collect($reasons)->map(fn($n, $k) => "{$k}={$n}")->implode(', '));
        }

        $this->line(sprintf('Ukuran yang dikonversi   : %s -> %s', $this->kb($before), $this->kb($after)));
        $this->info(sprintf('%s: %s (%d%%)', $dry ? 'Estimasi hemat' : 'Hemat', $this->kb($before - $after), $before > 0 ? round(100 * ($before - $after) / $before) : 0));
        if ($upto) {
            $this->line('Sudah teroptimasi sebelumnya: ' . count($upto) . ' gambar, hemat tercatat ' . $this->kb(array_sum(array_map(fn($x) => $x->savedBytes(), $upto))));
        }
        if ($variantRows) {
            $vby = [];
            foreach ($variantRows as $r) {
                $vby[$r['result']->status][] = $r['result'];
            }
            $vconv = $vby['converted'] ?? [];
            $vsrc  = array_sum(array_map(fn($x) => $x->sourceSize ?? 0, $vconv));
            $vout  = array_sum(array_map(fn($x) => $x->derivativeSize ?? 0, $vconv));

            $this->newLine();
            $this->info('VARIAN RESPONSIF (kandidat srcset tambahan; original & thumbnail tidak berubah)');
            $this->line('Varian diperiksa          : ' . count($variantRows));
            foreach (['converted' => $dry ? 'akan dibuat' : 'dibuat', 'up-to-date' => 'sudah ada (dilewati)', 'skipped' => 'dilewati', 'missing' => 'sumber tidak ada', 'failed' => 'gagal'] as $k => $label) {
                $this->line(sprintf('  %-28s: %d', $label, count($vby[$k] ?? [])));
            }
            $this->line(sprintf('Original -> varian         : %s -> %s', $this->kb($vsrc), $this->kb($vout)));
            $this->info(sprintf('%s per unduhan layar lebar: %s (%d%%)', $dry ? 'Estimasi hemat' : 'Hemat', $this->kb($vsrc - $vout), $vsrc > 0 ? round(100 * ($vsrc - $vout) / $vsrc) : 0));
        }

        if ($dry) {
            $this->line('Untuk menjalankan sungguhan: php artisan media:optimize (tanpa --dry-run).');
        }
    }

    private function kb(int|float $bytes): string
    {
        return number_format($bytes / 1024, 1) . ' KB';
    }
}
