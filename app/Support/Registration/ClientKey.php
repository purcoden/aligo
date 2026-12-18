<?php

namespace App\Support\Registration;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Kunci pembatas laju yang TIDAK memercayai input klien mentah:
 *
 *  - IP berasal dari $request->ip(), yang sudah melewati trustProxies
 *    (bootstrap/app.php + config/trustedproxies.php): header X-Forwarded-For hanya
 *    dipercaya dari proxy yang terdaftar. IPv6 dikelompokkan per /64 supaya
 *    penyerang tidak bisa berganti alamat dalam satu blok.
 *  - "Perangkat" = cookie `ag_dev` (acak, terenkripsi oleh EncryptCookies). Ini
 *    PELENGKAP saja: penyerang bisa menghapusnya, jadi batas per IP dan per
 *    email/akun tetap berlaku dan tidak pernah digantikan olehnya.
 */
class ClientKey
{
    public const DEVICE_COOKIE = 'ag_dev';

    public static function ip(Request $request): string
    {
        $ip = (string) $request->ip();

        if (str_contains($ip, ':')) {
            $packed = @inet_pton($ip);

            // IPv4-mapped IPv6 (::ffff:a.b.c.d) dikembalikan ke IPv4 agar klien IPv4
            // tidak runtuh ke satu bucket /64 yang sama.
            if ($packed !== false && strlen($packed) === 16 && str_starts_with($packed, str_repeat("\x00", 10) . "\xff\xff")) {
                return (string) inet_ntop(substr($packed, 12, 4));
            }

            if ($packed !== false && strlen($packed) === 16) {
                return bin2hex(substr($packed, 0, 8)) . '::/64';
            }
        }

        return $ip !== '' ? $ip : 'unknown';
    }

    /** Hash perangkat bila cookie valid, selain itu null (tidak ada kunci perangkat). */
    public static function device(Request $request): ?string
    {
        $id = $request->cookie(self::DEVICE_COOKIE);

        if (! is_string($id) || ! preg_match('/^[a-f0-9]{32}$/', $id)) {
            return null;
        }

        return hash_hmac('sha256', $id, (string) config('app.key'));
    }

    /** Pasang cookie perangkat bila belum ada/valid (dipanggil saat halaman form dibuka). */
    public static function ensureDevice(Request $request): void
    {
        if (self::device($request) !== null) {
            return;
        }

        Cookie::queue(Cookie::make(
            self::DEVICE_COOKIE,
            bin2hex(random_bytes(16)),
            60 * 24 * 365,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            'lax'
        ));
    }

    /** Potong string identitas log (alamat email, nama) agar tidak membocorkan data pribadi. */
    public static function domainOnly(string $email): string
    {
        return EmailPolicy::domainOf(EmailPolicy::normalize($email)) ?: 'unknown';
    }
}
