<?php

namespace App\Services\Customers;

use App\Models\Customer;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Mencocokkan kontak checkout TAMU dengan identitas yang sudah ada. Hasilnya hanya penanda
 * pada pesanan baru (vip_transactions.identity_flag / matched_customer_id); tidak ada baris
 * profil dibuat, tidak ada transaksi dipindah, tidak ada identitas digabung.
 *
 *  - Pasangan (email, nomor) ternormalisasi sudah ada di transaksi tamu lain -> profil tamu
 *    yang sama dipakai ulang secara otomatis (profil tamu = kunci pasangan itu; CustomerDirectory).
 *  - Email atau nomor cocok dengan akun terdaftar -> MATCHED_REGISTERED. Pesanan tetap milik tamu
 *    (customer_id NULL) sampai kepemilikan terbukti (GuestHistoryLinker).
 *  - Email dan nomor menunjuk dua profil berbeda -> CONFLICT. Hanya ditandai untuk ditinjau admin.
 *
 * Karena tidak ada profil yang di-INSERT, dua checkout serentak dari kontak yang sama tidak bisa
 * menghasilkan profil ganda: keduanya menurunkan kunci yang sama dari data yang sama.
 * Kegagalan di sini tidak boleh menggagalkan checkout, jadi error diubah menjadi "tanpa penanda".
 */
class CheckoutIdentityResolver
{
    public const MATCHED_REGISTERED = 'matched_registered';
    public const CONFLICT           = 'conflict';

    /** @return array{identity_flag: ?string, matched_customer_id: ?int} */
    public function resolve(?string $email, ?string $phone): array
    {
        $none = ['identity_flag' => null, 'matched_customer_id' => null];

        $email = Customer::normalizeEmail($email);
        $phone = Customer::normalizePhone($phone);

        if ($email === null && $phone === null) {
            return $none;
        }

        try {
            $byEmail = $email === null ? [] : Customer::withTrashed()->where('email', $email)->pluck('id')->all();
            $byPhone = $phone === null ? [] : Customer::withTrashed()->whereIn('phone', $this->phoneForms($phone))->pluck('id')->all();
            $all     = array_values(array_unique([...$byEmail, ...$byPhone]));

            if (count($all) > 1 || $this->guestProfilesConflict($email, $phone)) {
                return ['identity_flag' => self::CONFLICT, 'matched_customer_id' => null];
            }

            if (count($all) === 1) {
                return ['identity_flag' => self::MATCHED_REGISTERED, 'matched_customer_id' => (int) $all[0]];
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $none;
    }

    /** Email milik profil tamu A dan nomor milik profil tamu B (bukan pasangan yang sama). */
    private function guestProfilesConflict(?string $email, ?string $phone): bool
    {
        if ($email === null || $phone === null) {
            return false;
        }

        $guest = fn () => DB::table('vip_transactions')->whereNull('customer_id');

        $phonesOfEmail = $guest()->whereRaw('LOWER(TRIM(customer_email)) = ?', [$email])
            ->pluck('customer_phone')->map(fn ($p) => Customer::normalizePhone($p))->filter()->unique();

        if ($phonesOfEmail->isEmpty() || $phonesOfEmail->contains($phone)) {
            return false; // email belum dikenal, atau pasangan persis sudah ada (profil dipakai ulang)
        }

        return $guest()->whereIn('customer_phone', $this->phoneForms($phone))->exists();
    }

    /** @return list<string> bentuk penulisan nomor yang mungkin tersimpan ("62…", "0…", "+62…") */
    private function phoneForms(string $normalized): array
    {
        return [$normalized, '0' . substr($normalized, 2), '+' . $normalized];
    }
}
