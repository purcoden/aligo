<?php

namespace App\Console\Commands;

use App\Models\VipTransaction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Periksa prasyarat konfirmasi transfer manual.
 *
 * Store\PaymentController::confirm() menyembunyikan pesan exception asli di
 * balik kalimat umum (lihat App\Support\SafeMessage) — benar untuk pengguna
 * akhir, tapi tidak membantu saat deploy. Perintah ini menguji satu per satu
 * apa yang dibutuhkan submit konfirmasi, dengan urutan yang sama seperti
 * kode sungguhan menyentuhnya.
 *
 * Dua penyebab yang paling sering, keduanya menghasilkan pesan umum yang
 * sama di browser:
 *   1. Migrasi belum dijalankan — kolom transfer_* tidak ada, update()
 *      melempar QueryException (turunan RuntimeException, pesannya memuat
 *      SQLSTATE sehingga disaring SafeMessage).
 *   2. Disk bukti (payment.proof_disk, lokal privat VPS) tidak bisa ditulis —
 *      direktori root tidak ada atau bukan milik user PHP-FPM.
 *
 * Sejak migrasi ke Cloudflare R2, bukti transfer TIDAK LAGI menyentuh disk
 * lokal ('public')/symlink public/storage sama sekali — lihat
 * App\Services\Payment\PaymentService::submitManualTransferProof(). Untuk
 * diagnosa storage R2 yang lebih luas (semua entity, bukan cuma bukti
 * transfer), lihat App\Console\Commands\DiagnoseR2StorageCommand
 * (`storage:diagnose-r2`).
 */
class DiagnoseManualTransferCommand extends Command
{
    protected $signature = 'payments:diagnose';

    protected $description = 'Periksa prasyarat konfirmasi transfer manual (kolom DB, disk, symlink, email)';

    private int $failures = 0;

    public function handle(): int
    {
        $this->newLine();
        $this->line('<options=bold>Diagnosa konfirmasi transfer manual</>');
        $this->newLine();

        $this->checkColumns();
        $this->checkStatusColumnWidth();
        $this->checkDiskWritable();
        $this->checkMail();
        $this->checkQueue();

        $this->newLine();

        if ($this->failures > 0) {
            $this->error("{$this->failures} masalah ditemukan. Perbaiki yang bertanda GAGAL di atas.");

            return self::FAILURE;
        }

        $this->info('Semua prasyarat terpenuhi.');
        $this->line('Kalau submit masih gagal, penyebabnya ada di storage/logs/laravel.log');
        $this->line('(Store\PaymentController::confirm memanggil report($e), jadi jejaknya lengkap di sana).');

        return self::SUCCESS;
    }

    private function checkColumns(): void
    {
        $required = [
            'transfer_sender_name',
            'transfer_sender_bank',
            'transfer_amount',
            'transferred_at',
            'transfer_note',
        ];

        $missing = array_values(array_filter(
            $required,
            fn(string $column) => !Schema::hasColumn('vip_transactions', $column)
        ));

        if ($missing === []) {
            $this->ok('Kolom konfirmasi ada di tabel vip_transactions.');

            return;
        }

        $this->bad(
            'Kolom belum ada: ' . implode(', ', $missing),
            'Jalankan: php artisan migrate --force'
        );
    }

    /**
     * Kolom terlalu sempit adalah kegagalan yang paling menyesatkan: baris
     * ditolak MySQL dengan SQLSTATE[22001], tapi pengguna hanya melihat
     * kalimat umum. Diperiksa dengan membandingkan lebar kolom terhadap
     * konstanta status TERPANJANG, bukan angka tetap — status baru yang
     * ditambahkan nanti otomatis ikut teruji.
     */
    private function checkStatusColumnWidth(): void
    {
        $longest = collect([
            VipTransaction::PAY_UNPAID,
            VipTransaction::PAY_PAID,
            VipTransaction::PAY_FAILED,
            VipTransaction::PAY_EXPIRED,
            VipTransaction::PAY_REFUND,
            VipTransaction::PAY_MANUAL,
            VipTransaction::PAY_AWAITING_VERIFICATION,
        ])->sortByDesc(fn(string $status) => strlen($status))->first();

        $column = collect(Schema::getColumns('vip_transactions'))
            ->firstWhere('name', 'payment_status');

        if ($column === null) {
            $this->bad('Kolom payment_status tidak ditemukan.', 'Periksa struktur tabel vip_transactions.');

            return;
        }

        // 'varchar(16)' -> 16. Tipe selain varchar (text, enum) tidak punya
        // batas yang relevan di sini, jadi dilewati saja.
        if (!preg_match('/varchar\((\d+)\)/i', (string) ($column['type'] ?? ''), $match)) {
            $this->ok('payment_status bertipe ' . ($column['type'] ?? '?') . ' — tidak ada batas panjang yang mengganggu.');

            return;
        }

        $width  = (int) $match[1];
        $needed = strlen($longest);

        if ($width >= $needed) {
            $this->ok("payment_status varchar({$width}) cukup untuk '{$longest}' ({$needed} karakter).");

            return;
        }

        $this->bad(
            "payment_status varchar({$width}) terlalu sempit untuk '{$longest}' ({$needed} karakter).",
            'Jalankan: php artisan migrate --force (migrasi 2026_09_12_000200 melebarkannya ke 32).'
        );
    }

    private function checkDiskWritable(): void
    {
        $name  = \App\Services\Payment\PaymentService::proofDisk();
        $probe = 'payment-proofs/.diagnose-' . Str::random(8);

        try {
            Storage::disk($name)->put($probe, 'ok');
            $written = Storage::disk($name)->get($probe) === 'ok';
            Storage::disk($name)->delete($probe);
        } catch (Throwable $e) {
            $this->bad(
                "Disk bukti \"{$name}\" tidak bisa ditulis: " . $e->getMessage(),
                'Pastikan direktori root disk (PAYMENT_PROOF_ROOT, default storage/app/private) ada dan dimiliki user PHP-FPM.'
            );

            return;
        }

        if (!$written) {
            $this->bad('Berkas uji tertulis tapi tidak terbaca kembali.', 'Periksa disk "' . $name . '" di config/filesystems.php.');

            return;
        }

        $this->ok("Disk bukti \"{$name}\" bisa ditulis dan dibaca.");

        // Invariant keamanan: root bukti tidak boleh berada di bawah public/ dan disk tidak boleh punya URL.
        $root   = (string) config("filesystems.disks.{$name}.root");
        $public = realpath(public_path()) ?: public_path();
        $real   = realpath($root) ?: $root;

        $norm = fn (string $p) => str_replace(chr(92), '/', $p);
        if ($root !== '' && str_starts_with($norm($real), $norm($public))) {
            $this->bad("Root disk bukti ({$real}) berada di bawah public/ — berkas bisa diakses publik.", 'Pindahkan PAYMENT_PROOF_ROOT ke luar public/.');
        }

        if (filled(config("filesystems.disks.{$name}.url"))) {
            $this->bad("Disk bukti \"{$name}\" punya 'url' publik.", "Hapus key 'url' dari disk tersebut.");
        }
    }
    private function checkMail(): void
    {
        $mailer = config('mail.default');
        $admin  = config('mail-notifications.admin_email');

        $this->line("  MAIL_MAILER   : {$mailer}");
        $this->line('  Email admin   : ' . ($admin ?: '(kosong)'));

        if ($mailer === 'log') {
            $this->warn('  CATATAN       : mailer "log" — email hanya ditulis ke storage/logs/laravel.log, tidak terkirim.');
        }

        if (blank($admin)) {
            $this->bad('Email admin kosong.', 'Isi MAIL_ADMIN_ADDRESS di .env.');
        }
    }

    private function checkQueue(): void
    {
        $driver = config('queue.default');

        $this->line("  QUEUE_CONNECTION: {$driver}");

        if ($driver === 'database' && !Schema::hasTable('jobs')) {
            $this->bad(
                'Antrean database dipakai tapi tabel "jobs" tidak ada.',
                'Jalankan: php artisan queue:table && php artisan migrate --force'
            );

            return;
        }

        if ($driver !== 'sync') {
            $pending = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;
            $this->line("  Antrean tertunda: {$pending} job");

            if ($pending > 20) {
                $this->warn('  CATATAN       : antrean menumpuk — pastikan schedule:run berjalan (queue:work dijadwalkan di routes/console.php).');
            }
        }
    }

    /* ok()/bad(), bukan pass()/fail(): Illuminate\Console\Command sudah
       punya fail() publik (Laravel 11), dan mendeklarasikannya ulang sebagai
       private adalah fatal error saat kelas ini dimuat — yang berarti SELURUH
       perintah artisan ikut mati, termasuk migrate. */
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
