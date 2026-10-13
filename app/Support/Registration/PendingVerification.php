<?php

namespace App\Support\Registration;

use App\Models\Customer;
use Illuminate\Http\Request;

/**
 * Sesi "menunggu verifikasi" untuk akun yang BELUM boleh login. Sesinya hanya
 * menyimpan id akun + kedaluwarsa (tanpa kredensial); verifikasi OTP yang benar
 * baru mengubahnya menjadi sesi login. Selama belum login, `auth('customer')`
 * kosong sehingga checkout memperlakukan pengguna sebagai tamu.
 */
class PendingVerification
{
    private const KEY = 'customer_pending_verification';

    public static function set(Request $request, Customer $customer, string $purpose = 'register'): void
    {
        $request->session()->put(self::KEY, [
            'id'      => $customer->getKey(),
            'purpose' => $purpose,
            'expires' => now()->addMinutes((int) config('registration.pending_session_minutes', 120))->getTimestamp(),
        ]);
    }

    public static function customer(Request $request): ?Customer
    {
        $data = $request->session()->get(self::KEY);

        if (! is_array($data) || ($data['expires'] ?? 0) < now()->getTimestamp()) {
            self::clear($request);

            return null;
        }

        $customer = Customer::query()->find($data['id'] ?? 0);

        // Hanya akun yang memang belum terverifikasi dan aktif yang boleh memakai halaman ini.
        if ($customer === null || $customer->hasVerifiedEmail() || ! $customer->is_active) {
            self::clear($request);

            return null;
        }

        return $customer;
    }

    public static function clear(Request $request): void
    {
        $request->session()->forget(self::KEY);
    }
}
