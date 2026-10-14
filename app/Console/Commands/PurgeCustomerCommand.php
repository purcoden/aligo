<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\CustomerEmailVerification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Hapus PERMANEN satu akun customer yang terbukti aman (akun uji / permintaan hapus).
 *
 * Mengapa perlu: hapus di panel admin hanyalah soft delete, dan indeks unik email/nomor/username
 * tetap menghitung baris yang sudah dihapus, jadi email-nya tidak bisa dipakai mendaftar lagi.
 *
 * Aturan keselamatan (tidak ada opsi untuk melewatinya):
 *  - akun ditunjuk eksplisit: tepat satu dari --id atau --email (cocok persis, termasuk yang soft-deleted);
 *  - DITOLAK bila ada transaksi yang menunjuk akun (vip_transactions.customer_id; FK-nya ON DELETE
 *    SET NULL sehingga hapus permanen diam-diam memutus riwayat) atau transaksi tamu dengan
 *    email/nomor yang sama (tanda akun itu pernah dipakai bertransaksi);
 *  - yang ikut dihapus hanya data turunan akun itu sendiri: token Sanctum dan riwayat kode OTP;
 *  - tanpa --dry-run wajib konfirmasi: ketik ulang emailnya (prompt, atau --confirm=EMAIL);
 *  - dijalankan dalam satu transaksi database dan diperiksa ulang di dalamnya.
 */
class PurgeCustomerCommand extends Command
{
    protected $signature = 'customers:purge
        {--id= : ID customer}
        {--email= : Email customer (cocok persis)}
        {--dry-run : Tampilkan pratinjau saja, tidak ada yang dihapus}
        {--confirm= : Ketik ulang email akun untuk konfirmasi tanpa prompt}';

    protected $description = 'Hapus permanen satu akun customer yang aman (tanpa transaksi). Tolak bila punya riwayat transaksi.';

    public function handle(): int
    {
        $id    = $this->option('id');
        $email = $this->option('email');

        if (($id === null || $id === '') === ($email === null || $email === '')) {
            $this->error('Tentukan tepat satu akun: --id=ID atau --email=EMAIL.');

            return self::INVALID;
        }

        $customer = $this->find($id, $email);

        if ($customer === null) {
            $this->error('Customer tidak ditemukan. Tidak ada yang diubah.');

            return self::FAILURE;
        }

        $report = $this->report($customer);
        $this->preview($customer, $report);

        if ($report['blockers'] !== []) {
            $this->error('DITOLAK — akun tidak aman dihapus permanen:');
            foreach ($report['blockers'] as $reason) {
                $this->line("  - {$reason}");
            }

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->info('[dry-run] Akun aman dihapus. Tidak ada yang diubah.');

            return self::SUCCESS;
        }

        $typed = $this->option('confirm') ?? ($this->input->isInteractive()
            ? $this->ask("Ketik ulang email akun ({$customer->email}) untuk menghapus PERMANEN")
            : null);

        if (! is_string($typed) || ! hash_equals(mb_strtolower($customer->email), mb_strtolower(trim($typed)))) {
            $this->error('Konfirmasi tidak cocok atau tidak diberikan. Tidak ada yang diubah.');

            return self::FAILURE;
        }

        $deleted = DB::transaction(function () use ($customer): bool {
            $locked = Customer::withTrashed()->whereKey($customer->getKey())->lockForUpdate()->first();

            // Periksa ulang di dalam transaksi: transaksi baru bisa muncul sejak pratinjau.
            if ($locked === null || $this->report($locked)['blockers'] !== []) {
                return false;
            }

            CustomerEmailVerification::query()->where('customer_id', $locked->getKey())->delete();

            if (Schema::hasTable('personal_access_tokens')) {
                DB::table('personal_access_tokens')
                    ->where('tokenable_type', $locked->getMorphClass())
                    ->where('tokenable_id', $locked->getKey())
                    ->delete();
            }

            return (bool) $locked->forceDelete();
        });

        if (! $deleted) {
            $this->error('Dibatalkan: kondisi akun berubah saat penghapusan. Tidak ada yang diubah.');

            return self::FAILURE;
        }

        Log::info('customers:purge menghapus permanen akun', ['customer_id' => $customer->getKey(), 'email' => $customer->email]);
        $this->info("Akun #{$customer->getKey()} ({$customer->email}) dihapus permanen. Email/nomor/username-nya kini bisa dipakai mendaftar lagi.");

        return self::SUCCESS;
    }

    private function find(mixed $id, mixed $email): ?Customer
    {
        $query = Customer::withTrashed();

        if ($id !== null && $id !== '') {
            return ctype_digit((string) $id) ? $query->whereKey((int) $id)->first() : null;
        }

        return $query->where('email', trim((string) $email))->first();
    }

    /**
     * @return array{transactions: int, guest_transactions: int, tokens: int, otp_rows: int, blockers: list<string>}
     */
    private function report(Customer $customer): array
    {
        $transactions = DB::table('vip_transactions')->where('customer_id', $customer->getKey())->count();

        $guest = DB::table('vip_transactions')
            ->whereNull('customer_id')
            ->where(fn ($q) => $q->where('customer_email', $customer->email)->orWhere('customer_phone', $customer->phone))
            ->count();

        $tokens = Schema::hasTable('personal_access_tokens')
            ? DB::table('personal_access_tokens')
                ->where('tokenable_type', $customer->getMorphClass())->where('tokenable_id', $customer->getKey())->count()
            : 0;

        $otp = CustomerEmailVerification::query()->where('customer_id', $customer->getKey())->count();

        $blockers = [];
        if ($transactions > 0) {
            $blockers[] = "punya {$transactions} transaksi terkait (customer_id).";
        }
        if ($guest > 0) {
            $blockers[] = "ada {$guest} transaksi tamu dengan email/nomor yang sama.";
        }

        return ['transactions' => $transactions, 'guest_transactions' => $guest, 'tokens' => $tokens, 'otp_rows' => $otp, 'blockers' => $blockers];
    }

    /** @param array<string, mixed> $report */
    private function preview(Customer $customer, array $report): void
    {
        $this->table(['Field', 'Nilai'], [
            ['ID', $customer->getKey()],
            ['Nama', $customer->name],
            ['Username', $customer->username],
            ['Email', $customer->email],
            ['Nomor', $customer->phone],
            ['Status', $customer->trashed() ? 'soft-deleted ' . $customer->deleted_at : 'aktif'],
            ['Email terverifikasi', $customer->hasVerifiedEmail() ? 'ya' : 'tidak'],
            ['Transaksi terkait', $report['transactions']],
            ['Transaksi tamu (email/nomor sama)', $report['guest_transactions']],
            ['Akan ikut dihapus: token API', $report['tokens']],
            ['Akan ikut dihapus: riwayat OTP', $report['otp_rows']],
        ]);
    }
}
