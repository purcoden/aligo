<?php

namespace App\Console\Commands;

use App\Models\Customer;
use Illuminate\Console\Command;

/**
 * Mekanisme bantuan akun bermasalah (mis. akun lama dengan email salah/tidak aktif):
 *
 *   php artisan customers:verify {id|email|username}        tandai SATU akun terverifikasi
 *   php artisan customers:verify --legacy-with-orders       (dry-run) hitung akun belum
 *                                                           terverifikasi yang punya transaksi sukses
 *   php artisan customers:verify --legacy-with-orders --apply   tandai akun-akun itu terverifikasi
 *
 * Pengecualian "akun bertransaksi sukses" TIDAK otomatis: hanya operator yang memutuskan
 * menjalankannya (--apply). Tidak ada perubahan lain pada akun.
 */
class VerifyCustomerEmailCommand extends Command
{
    protected $signature = 'customers:verify
                            {identifier? : id, email, atau username akun}
                            {--legacy-with-orders : Pilih akun belum terverifikasi yang punya transaksi sukses}
                            {--apply : Terapkan (tanpa ini hanya dry-run untuk --legacy-with-orders)}';

    protected $description = 'Tandai email pelanggan terverifikasi secara manual (bantuan akun bermasalah).';

    public function handle(): int
    {
        if ($this->option('legacy-with-orders')) {
            return $this->legacy((bool) $this->option('apply'));
        }

        $identifier = (string) $this->argument('identifier');

        if ($identifier === '') {
            $this->error('Berikan id/email/username akun, atau gunakan --legacy-with-orders.');

            return self::FAILURE;
        }

        $customer = Customer::query()
            ->where(fn ($q) => $q->where('email', strtolower($identifier))->orWhere('username', $identifier)
                ->orWhere('id', ctype_digit($identifier) ? (int) $identifier : 0))
            ->first();

        if ($customer === null) {
            $this->error('Akun tidak ditemukan.');

            return self::FAILURE;
        }

        if ($customer->hasVerifiedEmail()) {
            $this->info("Akun #{$customer->id} sudah terverifikasi.");

            return self::SUCCESS;
        }

        $customer->markEmailAsVerified();
        $this->info("Akun #{$customer->id} ({$customer->username}) ditandai terverifikasi.");

        return self::SUCCESS;
    }

    private function legacy(bool $apply): int
    {
        $query = Customer::query()
            ->whereNull('email_verified_at')
            ->whereHas('transactions', fn ($q) => $q->where('status', 'success'));

        $count = (clone $query)->count();

        if (! $apply) {
            $this->info("[dry-run] {$count} akun belum terverifikasi dengan transaksi sukses. Tambahkan --apply untuk menandainya.");

            return self::SUCCESS;
        }

        $done = 0;
        $query->each(function (Customer $c) use (&$done) {
            $done += $c->markEmailAsVerified() ? 1 : 0;
        });

        $this->info("{$done} akun ditandai terverifikasi.");

        return self::SUCCESS;
    }
}
