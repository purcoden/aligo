<?php

namespace App\Support\Auth;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Token reset kata sandi dikunci hanya oleh email. Tanpa pembersihan saat sandi/email
 * berubah atau akun dihapus, token lama tetap berlaku untuk pemilik email berikutnya.
 */
final class ResetTokens
{
    public static function forgetAdmin(?string $email): void
    {
        self::forget((string) config('auth.passwords.users.table'), $email);
    }

    public static function forgetCustomer(?string $email): void
    {
        self::forget((string) config('auth.passwords.customers.table'), $email);
    }

    /** Cabut token API (Sanctum) pelanggan bila tabelnya ada. */
    public static function revokeApiTokens(object $customer): void
    {
        if (Schema::hasTable('personal_access_tokens') && method_exists($customer, 'tokens')) {
            $customer->tokens()->delete();
        }
    }

    private static function forget(string $table, ?string $email): void
    {
        if ($email === null || $email === '' || $table === '' || ! Schema::hasTable($table)) {
            return;
        }

        DB::table($table)->where('email', $email)->delete();
    }
}
