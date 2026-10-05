<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Periksa prasyarat & progres migrasi storage Cloudflare R2 secara
 * menyeluruh — beda dari `payments:diagnose` yang hanya fokus ke prasyarat
 * SATU alur (konfirmasi transfer manual). Command ini menguji:
 *  1. Env & dependency R2 lengkap.
 *  2. Kedua disk (r2_public, r2_private) benar-benar bisa ditulis/dibaca.
 *  3. Invariant keamanan: disk r2_private TIDAK boleh punya URL publik.
 *  4. Progres migrasi per entity (berapa baris masih path lama vs baru).
 */
class DiagnoseR2StorageCommand extends Command
{
    protected $signature = 'storage:diagnose-r2';

    protected $description = 'Periksa kesiapan & progres migrasi storage ke Cloudflare R2 (env, dependency, koneksi disk, progres per entity)';

    private int $failures = 0;

    public function handle(): int
    {
        $this->newLine();
        $this->line('<options=bold>Diagnosa storage Cloudflare R2</>');
        $this->newLine();

        $this->checkDependency();
        $this->checkEnv();
        $this->checkDiskRoundTrip('r2_public', 'aset publik (banner/artikel/kategori)');
        $this->checkDiskRoundTrip('r2_private', 'bukti transfer pembayaran');
        $this->checkPrivateDiskHasNoPublicUrl();
        $this->checkPublicUrlShape();
        $this->checkMigrationProgress();

        $this->newLine();

        if ($this->failures > 0) {
            $this->error("{$this->failures} masalah ditemukan. Perbaiki yang bertanda GAGAL di atas.");

            return self::FAILURE;
        }

        $this->info('Semua prasyarat R2 terpenuhi.');

        return self::SUCCESS;
    }

    private function checkDependency(): void
    {
        if (class_exists(\League\Flysystem\AwsS3V3\AwsS3V3Adapter::class)) {
            $this->ok('Package league/flysystem-aws-s3-v3 terpasang.');

            return;
        }

        $this->bad(
            'Package league/flysystem-aws-s3-v3 belum terpasang.',
            'Jalankan: composer require league/flysystem-aws-s3-v3'
        );
    }

    /**
     * SENGAJA 8 env, bukan 9: R2_REGION TIDAK masuk daftar wajib di sini.
     * Cloudflare R2 mengabaikan nilai region pada request (bukan seperti
     * AWS S3 asli, di mana region menentukan endpoint) — satu-satunya
     * nilai yang valid dan didukung resmi adalah 'auto', dan itu sudah
     * jadi default di config/filesystems.php (env('R2_REGION', 'auto')).
     * Mewajibkan operator mengisinya secara eksplisit hanya menambah satu
     * langkah tanpa manfaat: tidak ada nilai region R2 lain yang benar
     * untuk diisi selain 'auto'. Nilai efektifnya tetap dilaporkan (bukan
     * disembunyikan) lewat checkRegion() di bawah — cuma tidak dianggap
     * kegagalan kalau env-nya kosong.
     */
    private function checkEnv(): void
    {
        // Dibaca lewat config (bukan env()): env() bernilai null bila config di-cache.
        $required = [
            'R2_PUBLIC_ACCESS_KEY_ID'      => 'filesystems.disks.r2_public.key',
            'R2_PUBLIC_SECRET_ACCESS_KEY'  => 'filesystems.disks.r2_public.secret',
            'R2_PUBLIC_BUCKET'             => 'filesystems.disks.r2_public.bucket',
            'R2_PRIVATE_ACCESS_KEY_ID'     => 'filesystems.disks.r2_private.key',
            'R2_PRIVATE_SECRET_ACCESS_KEY' => 'filesystems.disks.r2_private.secret',
            'R2_PRIVATE_BUCKET'            => 'filesystems.disks.r2_private.bucket',
            'R2_ENDPOINT'                  => 'filesystems.disks.r2_public.endpoint',
            'R2_PUBLIC_URL'                => 'filesystems.disks.r2_public.url',
        ];

        $missing = array_keys(array_filter($required, fn(string $path) => blank(config($path))));

        if ($missing !== []) {
            $this->bad(
                'Env belum diisi: ' . implode(', ', $missing),
                'Isi variabel tersebut di .env server (JANGAN commit nilai aslinya ke repo).'
            );

            return;
        }

        $this->ok('Semua env R2 wajib terisi (8 variabel; R2_REGION tidak wajib — lihat catatan di atas checkEnv()).');
        $this->checkCredentialsAreSeparate();
        $this->checkRegion();
    }

    /**
     * Informational, TIDAK PERNAH menambah $this->failures — cuma
     * melaporkan nilai region efektif yang sedang dipakai kedua disk R2,
     * supaya operator bisa lihat langsung kalau ada yang secara tidak
     * sengaja mengisi R2_REGION dengan nilai selain 'auto' (mis. menyalin
     * pola AWS_DEFAULT_REGION dari konfigurasi S3 lain).
     */
    private function checkRegion(): void
    {
        $public  = config('filesystems.disks.r2_public.region');
        $private = config('filesystems.disks.r2_private.region');

        $this->line("  INFO    Region efektif: r2_public='{$public}', r2_private='{$private}'.");

        if ($public !== 'auto' || $private !== 'auto') {
            $this->line('          <fg=yellow>CATATAN:</> Cloudflare R2 hanya mendukung region \'auto\' — nilai lain kemungkinan salah salin dari config AWS S3.');
        }
    }

    /**
     * Aturan eksplisit: kredensial publik dan privat WAJIB dua token
     * berbeda (masing-masing scoped ke satu bucket). Kalau nilainya
     * kebetulan sama, itu tanda R2 API token belum benar-benar dipisah per
     * bucket di sisi Cloudflare — gagal di sini lebih baik daripada baru
     * ketahuan lewat insiden kebocoran akses.
     */
    private function checkCredentialsAreSeparate(): void
    {
        if (config('filesystems.disks.r2_public.key') === config('filesystems.disks.r2_private.key')) {
            $this->bad(
                'R2_PUBLIC_ACCESS_KEY_ID sama persis dengan R2_PRIVATE_ACCESS_KEY_ID.',
                'Buat dua R2 API token terpisah di Cloudflare — satu scoped ke aligo-assets, satu scoped ke aligo-private.'
            );

            return;
        }

        $this->ok('Kredensial publik dan privat adalah dua token berbeda.');
    }

    private function checkDiskRoundTrip(string $disk, string $label): void
    {
        $probe = '.diagnose-' . Str::random(8);

        try {
            Storage::disk($disk)->put($probe, 'ok');
            $ok = Storage::disk($disk)->get($probe) === 'ok';
            Storage::disk($disk)->delete($probe);
        } catch (Throwable $e) {
            $this->bad(
                "Disk '{$disk}' ({$label}) gagal ditulis/dibaca: " . $e->getMessage(),
                'Cek kredensial R2, nama bucket, dan endpoint di .env.'
            );

            return;
        }

        if (!$ok) {
            $this->bad("Disk '{$disk}' ({$label}): berkas uji tertulis tapi isinya tidak cocok saat dibaca kembali.", 'Cek region/endpoint R2.');

            return;
        }

        $this->ok("Disk '{$disk}' ({$label}) bisa ditulis dan dibaca.");
    }

    /**
     * Invariant keamanan paling penting di seluruh migrasi ini: bucket
     * privat TIDAK BOLEH kebetulan/tidak sengaja diberi config 'url' (yang
     * akan membuat Storage::disk('r2_private')->url() diam-diam
     * menghasilkan URL publik ke bukti transfer). Lihat config/filesystems.php.
     */
    private function checkPrivateDiskHasNoPublicUrl(): void
    {
        $url = config('filesystems.disks.r2_private.url');

        if (blank($url)) {
            $this->ok("Disk 'r2_private' tidak punya URL publik (benar — akses hanya lewat temporaryUrl()).");

            return;
        }

        $this->bad(
            "Disk 'r2_private' punya config 'url' terisi: {$url}",
            "HAPUS key 'url' dari disk r2_private di config/filesystems.php — bucket privat tidak boleh punya URL publik statis."
        );
    }

    private function checkPublicUrlShape(): void
    {
        $url = (string) config('filesystems.disks.r2_public.url');

        if ($url !== '' && str_starts_with($url, 'https://')) {
            $this->ok("Disk 'r2_public' URL: {$url}");

            return;
        }

        $this->bad(
            "Disk 'r2_public' URL kosong atau bukan https:// ({$url}).",
            'Isi R2_PUBLIC_URL dengan domain kustom R2 (mis. https://image.aligo.id).'
        );
    }

    /** Berapa baris per entity yang path-nya masih format LAMA (belum tersentuh storage:migrate-r2). */
    private function checkMigrationProgress(): void
    {
        $this->newLine();
        $this->line('<options=bold>Progres migrasi per entity</>');

        foreach (config('storage_paths', []) as $key => $spec) {
            if (!Schema::hasTable($spec['table'])) {
                $this->line("  {$key}: tabel '{$spec['table']}' tidak ada — dilewati.");

                continue;
            }

            /** @var class-string<\Illuminate\Database\Eloquent\Model> $model */
            $model   = $spec['model'];
            $pending = 0;
            $done    = 0;

            foreach ($spec['columns'] as $column => $map) {
                $newPrefix = trim($map['new_prefix'], '/');

                $model::query()->whereNotNull($column)->select($column)
                    ->each(function ($row) use ($column, $newPrefix, &$pending, &$done) {
                        $value = $row->{$column};
                        $isNewFormat = $value === $newPrefix || str_starts_with($value, $newPrefix . '/');

                        $isNewFormat ? $done++ : $pending++;
                    });
            }

            $flag = $pending > 0 ? '<fg=yellow>BELUM SELESAI</>' : '<fg=green>SELESAI</>';
            $this->line("  {$flag} {$key}: {$done} sudah path baru, {$pending} masih path lama.");
        }
    }

    /* ok()/bad(): lihat catatan yang sama di DiagnoseManualTransferCommand —
       fail() sudah dipakai Illuminate\Console\Command bawaan, jangan dipakai ulang. */
    private function ok(string $message): void
    {
        $this->line("  <fg=green>OK</>    {$message}");
    }

    private function bad(string $message, string $fix): void
    {
        $this->failures++;
        $this->line("  <fg=red>GAGAL</> {$message}");
        $this->line("        <fg=yellow>Perbaikan:</> {$fix}");
    }
}
