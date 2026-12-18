<?php

namespace App\Services\Auth;

use App\Models\Customer;
use App\Models\CustomerEmailVerification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * Mencegah "pendudukan" email/nomor/username oleh akun yang tidak pernah
 * diverifikasi: akun belum terverifikasi, TANPA transaksi, yang lebih tua dari
 * N jam boleh digantikan pendaftar baru, dan dihapus permanen oleh
 * `customers:purge-unverified` setelah N hari.
 *
 * Aman terhadap akun lama: HANYA akun yang dibuat pada/setelah
 * config('registration.otp_since') yang pernah dianggap kedaluwarsa. Bila
 * `otp_since` kosong, tidak ada akun yang disentuh sama sekali (akun lama yang
 * belum terverifikasi tidak boleh hilang hanya karena belum sempat login).
 */
class StaleUnverifiedCustomers
{
    public function since(): ?CarbonImmutable
    {
        $raw = config('registration.otp_since');

        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($raw);
        } catch (Throwable) {
            return null;
        }
    }

    /** Akun yang memenuhi syarat kedaluwarsa pada ambang $olderThan. */
    public function query(\DateTimeInterface $olderThan): ?Builder
    {
        $since = $this->since();

        if ($since === null) {
            return null;
        }

        return Customer::query()
            ->whereNull('email_verified_at')
            ->where('created_at', '>=', $since)
            ->where('created_at', '<', $olderThan)
            ->doesntHave('transactions');
    }

    /** Hapus akun kedaluwarsa yang bentrok dengan email/nomor/username pendaftar baru. */
    public function release(string $email, string $phone, string $username): int
    {
        $query = $this->query(now()->subHours((int) config('registration.stale_unverified_hours', 24)));

        if ($query === null) {
            return 0;
        }

        $stale = $query->where(fn (Builder $q) => $q
            ->where('email', $email)->orWhere('phone', $phone)->orWhere('username', $username))->get();

        foreach ($stale as $customer) {
            $this->destroy($customer);
        }

        return $stale->count();
    }

    /** Hapus permanen akun belum terverifikasi yang lebih tua dari N hari. Mengembalikan jumlahnya. */
    public function purge(bool $dryRun = false): int
    {
        $query = $this->query(now()->subDays((int) config('registration.purge_unverified_days', 3)));

        if ($query === null) {
            return 0;
        }

        $accounts = $query->get();

        if (! $dryRun) {
            foreach ($accounts as $customer) {
                $this->destroy($customer);
            }
        }

        return $accounts->count();
    }

    private function destroy(Customer $customer): void
    {
        // Dinonaktifkan, bukan dihapus: baris ini dasar kuota kirim OTP per email/global.
        CustomerEmailVerification::query()->where('customer_id', $customer->getKey())->whereNull('invalidated_at')->update(['invalidated_at' => now()]);
        $customer->forceDelete();
        \App\Support\Auth\ResetTokens::forgetCustomer($customer->email);
    }
}
