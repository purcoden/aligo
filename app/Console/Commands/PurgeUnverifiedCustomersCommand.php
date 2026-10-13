<?php

namespace App\Console\Commands;

use App\Models\CustomerEmailVerification;
use App\Services\Auth\StaleUnverifiedCustomers;
use Illuminate\Console\Command;

/**
 * Membersihkan akun yang tidak pernah diverifikasi (mencegah email/nomor "diduduki")
 * dan riwayat kode OTP lama. HANYA menyentuh akun yang dibuat pada/setelah
 * REGISTRATION_OTP_SINCE dan tidak punya transaksi; bila otp_since kosong, tidak ada
 * akun yang dihapus (akun lama tidak pernah dihapus oleh perintah ini).
 */
class PurgeUnverifiedCustomersCommand extends Command
{
    protected $signature = 'customers:purge-unverified {--dry-run : Hanya hitung, jangan hapus}';

    protected $description = 'Hapus permanen akun belum terverifikasi tanpa transaksi (setelah masa tenggang) dan riwayat OTP lama.';

    public function handle(StaleUnverifiedCustomers $stale): int
    {
        if ($stale->since() === null) {
            $this->warn('REGISTRATION_OTP_SINCE kosong: tidak ada akun yang boleh dibersihkan.');
        }

        $dry     = (bool) $this->option('dry-run');
        $accounts = $stale->purge($dry);

        $history = CustomerEmailVerification::query()->where('created_at', '<', now()->subDays(30));
        $oldRows = $dry ? $history->count() : $history->delete();

        $this->info(($dry ? '[dry-run] ' : '') . "Akun belum terverifikasi: {$accounts}; riwayat OTP > 30 hari: {$oldRows}.");

        return self::SUCCESS;
    }
}
