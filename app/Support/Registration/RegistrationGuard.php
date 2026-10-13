<?php

namespace App\Support\Registration;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Pembatas laju pendaftaran (anti spam/enumerasi). Dua tahap:
 *
 *  1. assertCanAttempt(): SETIAP pengiriman form daftar (termasuk yang ditolak
 *     validasi) dihitung per IP dan per perangkat — menahan pemindaian
 *     "email/nomor ini sudah terdaftar?" dan tebak-tebakan massal.
 *  2. assertCanRegister()/recordRegistration(): pendaftaran yang BERHASIL dibatasi
 *     per IP (per jam dan per hari), per perangkat, per email, dan per nomor.
 *
 * Pesan penolakan sengaja generik dan tidak menyebut pembatas mana yang kena.
 * Kunci IP/perangkat dari ClientKey (IP lewat trustProxies; cookie hanya pelengkap).
 * Log hanya berisi jenis pembatas dan IP (tanpa email/nomor/kata sandi).
 */
class RegistrationGuard
{
    public function assertCanAttempt(Request $request): void
    {
        $lim = config('registration.limits');

        $buckets = array_filter([
            ['reg-attempt:ip:' . ClientKey::ip($request), (int) $lim['register_attempt_ip_hourly'], 3600, 'attempt_ip'],
            ($d = ClientKey::device($request)) ? ['reg-attempt:dev:' . $d, (int) $lim['register_attempt_device_daily'], 86400, 'attempt_device'] : null,
        ]);

        $this->enforce($request, $buckets);

        foreach ($buckets as [$key, , $seconds]) {
            RateLimiter::hit($key, $seconds);
        }
    }

    public function assertCanRegister(Request $request, string $email, string $phone): void
    {
        $this->enforce($request, $this->registerBuckets($request, $email, $phone));
    }

    public function recordRegistration(Request $request, string $email, string $phone): void
    {
        foreach ($this->registerBuckets($request, $email, $phone) as [$key, , $seconds]) {
            RateLimiter::hit($key, $seconds);
        }
    }

    /** @return array<int, array{0: string, 1: int, 2: int, 3: string}> */
    private function registerBuckets(Request $request, string $email, string $phone): array
    {
        $lim    = config('registration.limits');
        $device = ClientKey::device($request);

        return array_values(array_filter([
            ['reg:ip-h:' . ClientKey::ip($request), (int) $lim['register_ip_hourly'], 3600, 'ip_hourly'],
            ['reg:ip-d:' . ClientKey::ip($request), (int) $lim['register_ip_daily'], 86400, 'ip_daily'],
            $device ? ['reg:dev-d:' . $device, (int) $lim['register_device_daily'], 86400, 'device_daily'] : null,
            ['reg:email-d:' . sha1($email), (int) $lim['register_email_daily'], 86400, 'email_daily'],
            ['reg:phone-d:' . sha1($phone), (int) $lim['register_phone_daily'], 86400, 'phone_daily'],
        ]));
    }

    /** @param array<int, array{0: string, 1: int, 2: int, 3: string}> $buckets */
    private function enforce(Request $request, array $buckets): void
    {
        foreach ($buckets as [$key, $max, , $name]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                Log::warning('registration.rate_limited', ['limiter' => $name, 'ip' => ClientKey::ip($request)]);

                throw ValidationException::withMessages([
                    'email' => 'Terlalu banyak percobaan pendaftaran. Coba lagi dalam ' . $this->human(RateLimiter::availableIn($key)) . '.',
                ]);
            }
        }
    }

    private function human(int $seconds): string
    {
        return $seconds < 90 ? max(1, $seconds) . ' detik' : (int) ceil($seconds / 60) . ' menit';
    }
}
