<?php

namespace App\Support\Phone;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberType;
use libphonenumber\PhoneNumberUtil;
use Propaganistas\LaravelPhone\PhoneNumber;

/**
 * Validasi nomor WhatsApp untuk pendaftaran/profil: HANYA seluler Indonesia,
 * diperiksa dengan libphonenumber (propaganistas/laravel-phone), lalu disaring
 * dari pola nomor palsu.
 *
 * Format simpan = E.164 TANPA "+" ("62812…"), identik dengan data yang sudah ada,
 * sehingga indeks unik `customers.phone`, login-dengan-nomor, OrderAccess, dan
 * pencocokan checkout tetap berjalan. Sengaja kelas terpisah: Customer::normalizePhone()
 * dipakai checkout/fulfillment dan perilakunya TIDAK boleh diubah.
 *
 * Batasan: format dan jenis seluler yang valid tidak membuktikan nomor aktif atau
 * milik pengguna.
 */
class RegistrationPhone
{
    public const MESSAGE_INVALID = 'Nomor WhatsApp tidak valid. Gunakan nomor seluler Indonesia, contoh 0812xxxxxxxx.';
    public const MESSAGE_FAKE    = 'Nomor WhatsApp tidak valid. Masukkan nomor aktif milikmu.';

    /** @return array{ok: bool, number: ?string, error: ?string} */
    public static function parse(?string $raw): array
    {
        $raw = trim((string) $raw);

        if ($raw === '' || strlen($raw) > 32 || ! preg_match('/^\+?[0-9\s\-().]+$/', $raw)) {
            return self::fail(self::MESSAGE_INVALID);
        }

        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if (strlen($digits) < 9 || strlen($digits) > 15) {
            return self::fail(self::MESSAGE_INVALID);
        }

        // "62812…" tanpa "+" dibaca libphonenumber sebagai nomor nasional; jadikan internasional.
        $candidate = str_starts_with($raw, '+') ? '+' . $digits
            : (str_starts_with($digits, '62') ? '+' . $digits : $digits);

        try {
            $phone = new PhoneNumber($candidate, config('registration.phone.region', 'ID'));
            $lib   = $phone->toLibPhoneObject();
            $util  = PhoneNumberUtil::getInstance();
            $region = (string) config('registration.phone.region', 'ID');

            if (! $util->isValidNumberForRegion($lib, $region)) {
                return self::fail(self::MESSAGE_INVALID);
            }

            if (config('registration.phone.mobile_only', true)) {
                $type = $util->getNumberType($lib);

                if (! in_array($type, [PhoneNumberType::MOBILE, PhoneNumberType::FIXED_LINE_OR_MOBILE], true)) {
                    return self::fail(self::MESSAGE_INVALID);
                }
            }

            $e164 = ltrim($phone->formatE164(), '+');
        } catch (NumberParseException) {
            return self::fail(self::MESSAGE_INVALID);
        } catch (\Throwable) {
            return self::fail(self::MESSAGE_INVALID);
        }

        if (self::looksFake($e164)) {
            return self::fail(self::MESSAGE_FAKE);
        }

        return ['ok' => true, 'number' => $e164, 'error' => null];
    }

    /** Pola nomor palsu pada bagian nasional (tanpa "62"). */
    public static function looksFake(string $e164): bool
    {
        $cfg      = config('registration.phone');
        $national = str_starts_with($e164, '62') ? substr($e164, 2) : $e164;

        if (in_array($national, (array) $cfg['blocked'], true)) {
            return true;
        }

        if (count(array_unique(str_split($national))) < (int) $cfg['min_distinct']) {
            return true;
        }

        return self::longestRun($national, 0) > (int) $cfg['max_same_run']
            || self::longestRun($national, 1) > (int) $cfg['max_sequence_run']
            || self::longestRun($national, -1) > (int) $cfg['max_sequence_run'];
    }

    /** Panjang run terpanjang dengan selisih antar-digit konstan ($step: 0 sama, 1 naik, -1 turun). */
    private static function longestRun(string $digits, int $step): int
    {
        $best = $run = 1;

        for ($i = 1, $n = strlen($digits); $i < $n; $i++) {
            $run  = ((int) $digits[$i] - (int) $digits[$i - 1]) === $step ? $run + 1 : 1;
            $best = max($best, $run);
        }

        return $best;
    }

    /** @return array{ok: bool, number: ?string, error: ?string} */
    private static function fail(string $message): array
    {
        return ['ok' => false, 'number' => null, 'error' => $message];
    }
}
