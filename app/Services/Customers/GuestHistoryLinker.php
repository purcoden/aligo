<?php

namespace App\Services\Customers;

use App\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Satu-satunya tempat riwayat pesanan dipindahkan antar identitas.
 *
 * Yang diubah HANYA vip_transactions.customer_id (tautan). Baris transaksi, pembayaran,
 * invoice, dan kontak yang disalin saat checkout (customer_email/customer_phone) tidak
 * pernah disentuh, jadi semuanya bisa dikembalikan: setiap perpindahan mencatat id
 * transaksinya di log aplikasi (lihat docs/CUSTOMER-IDENTITY.md untuk prosedur rollback).
 *
 * Aturan keamanan:
 *  - Tautan otomatis hanya lewat linkVerifiedEmail(), dan hanya untuk email yang SAMA PERSIS
 *    dengan email akun yang kepemilikannya sudah terbukti (OTP / reset sandi / dibuat admin).
 *    Kesamaan nomor saja tidak pernah cukup: nomor tidak diverifikasi.
 *  - Tautan manual admin (linkGuest, merge) wajib punya setidaknya satu kontak yang
 *    sama dengan akun tujuan, dan tidak pernah menimpa transaksi milik akun lain.
 */
class GuestHistoryLinker
{
    /** Tautkan pesanan tamu ber-email sama dengan email terverifikasi akun ini. */
    public function linkVerifiedEmail(Customer $customer): int
    {
        $email = Customer::normalizeEmail($customer->email);

        if ($email === null || ! $customer->hasVerifiedEmail() || $customer->trashed()) {
            return 0;
        }

        $ids = DB::table('vip_transactions')
            ->whereNull('customer_id')
            ->whereRaw('LOWER(TRIM(customer_email)) = ?', [$email])
            ->pluck('id')->all();

        return $this->assign($ids, $customer, 'email-terverifikasi');
    }

    /**
     * Tautkan satu identitas tamu (pasangan email+nomor ternormalisasi) ke akun, oleh admin.
     *
     * @throws InvalidArgumentException bila tidak ada kontak yang sama dengan akun
     */
    public function linkGuest(Customer $customer, ?string $guestEmail, ?string $guestPhone): int
    {
        if ($customer->trashed()) {
            throw new InvalidArgumentException('Akun tujuan sudah dihapus.');
        }

        $email = Customer::normalizeEmail($guestEmail);
        $phone = Customer::normalizePhone($guestPhone);

        if ($email === null && $phone === null) {
            throw new InvalidArgumentException('Identitas tamu tidak punya email maupun nomor.');
        }

        $sharesEmail = $email !== null && $email === Customer::normalizeEmail($customer->email);
        $sharesPhone = $phone !== null && $phone === Customer::normalizePhone($customer->phone);

        if (! $sharesEmail && ! $sharesPhone) {
            throw new InvalidArgumentException('Identitas tamu tidak berbagi email atau nomor dengan akun ini.');
        }

        $ids = DB::table('vip_transactions')
            ->whereNull('customer_id')
            ->get(['id', 'customer_email', 'customer_phone'])
            ->filter(fn ($t) => Customer::normalizeEmail($t->customer_email) === $email
                && Customer::normalizePhone($t->customer_phone) === $phone)
            ->pluck('id')->all();

        return $this->assign($ids, $customer, 'admin-tautkan-tamu');
    }

    /**
     * Gabungkan dua akun: semua transaksi $source pindah ke $target, lalu $source di-soft-delete
     * (tidak dihapus permanen; bisa dipulihkan). Kedua akun harus berbagi email atau nomor.
     *
     * @throws InvalidArgumentException
     */
    public function merge(Customer $target, Customer $source): int
    {
        if ($target->is($source)) {
            throw new InvalidArgumentException('Akun sumber dan tujuan tidak boleh sama.');
        }
        if ($target->trashed()) {
            throw new InvalidArgumentException('Akun tujuan sudah dihapus.');
        }

        $sharesEmail = Customer::normalizeEmail($target->email) !== null
            && Customer::normalizeEmail($target->email) === Customer::normalizeEmail($source->email);
        $sharesPhone = Customer::normalizePhone($target->phone) !== null
            && Customer::normalizePhone($target->phone) === Customer::normalizePhone($source->phone);

        if (! $sharesEmail && ! $sharesPhone) {
            throw new InvalidArgumentException('Kedua akun tidak berbagi email atau nomor; penggabungan ditolak.');
        }

        return DB::transaction(function () use ($target, $source) {
            $ids = DB::table('vip_transactions')->where('customer_id', $source->getKey())->lockForUpdate()->pluck('id')->all();

            foreach (array_chunk($ids, 500) as $chunk) {
                DB::table('vip_transactions')->whereIn('id', $chunk)->where('customer_id', $source->getKey())
                    ->update(['customer_id' => $target->getKey()]);
            }

            if (! $source->trashed()) {
                $source->tokens()->delete();
                $source->delete();
            }

            Log::info('customers: akun digabung', [
                'target' => $target->getKey(), 'source' => $source->getKey(), 'transaction_ids' => $ids,
            ]);

            return count($ids);
        });
    }

    /**
     * @param  list<int|string>  $ids
     */
    private function assign(array $ids, Customer $customer, string $reason): int
    {
        if ($ids === []) {
            return 0;
        }

        $moved = 0;

        DB::transaction(function () use ($ids, $customer, &$moved) {
            foreach (array_chunk($ids, 500) as $chunk) {
                // whereNull: transaksi yang keburu ditautkan ke akun lain tidak pernah ditimpa.
                $moved += DB::table('vip_transactions')->whereIn('id', $chunk)->whereNull('customer_id')
                    ->update(['customer_id' => $customer->getKey()]);
            }
        });

        Log::info('customers: riwayat tamu ditautkan', [
            'customer_id' => $customer->getKey(), 'reason' => $reason, 'count' => $moved, 'transaction_ids' => $ids,
        ]);

        return $moved;
    }
}
