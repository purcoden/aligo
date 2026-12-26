<?php

namespace App\Support;

use App\Models\VipTransaction;

/**
 * Ekstraktor nomor token listrik PLN Prabayar (20 digit) dari SN Digiflazz
 * tanpa mengubah atau merusak SN asli.
 *
 * Contoh format SN Digiflazz:
 *  - "1234-5678-9012-3456-7890/BUDI SANTOSO/R1/1300VA/14.5 kWh"
 *  - "12345678901234567890/NAMA/TARIF/DAYA/KWH"
 *  - "TOKEN: 1234 5678 9012 3456 7890"
 */
final class PlnTokenExtractor
{
    /**
     * Ekstrak tepat 20 digit token PLN dari string SN.
     *
     * @return array{digits: string, formatted: string}|null
     */
    public static function extract(?string $sn): ?array
    {
        if ($sn === null || trim($sn) === '') {
            return null;
        }

        // 1. Cek segmen pertama sebelum "/" (format standar Digiflazz: TOKEN/NAMA/TARIF/DAYA/KWH)
        $segments = explode('/', $sn);
        foreach ($segments as $segment) {
            $found = self::matchTwentyDigits($segment);
            if ($found !== null) {
                return $found;
            }
        }

        // 2. Fallback: cari pola 20 digit di seluruh string SN
        return self::matchTwentyDigits($sn);
    }

    /**
     * Cek apakah transaksi merupakan pembelian Token Listrik PLN Prabayar
     * (BUKAN PLN Pascabayar dan bukan produk lain).
     */
    public static function isPlnPrepaid(VipTransaction $transaction): bool
    {
        // Pengecualian eksplisit PLN Pascabayar
        if (!empty(data_get($transaction->meta, 'pln_postpaid'))) {
            return false;
        }

        $service = $transaction->service;
        if ($service !== null) {
            if (data_get($service->meta, 'billing_type') === 'postpaid') {
                return false;
            }
            $slug = strtolower(trim((string) ($service->serviceCategory?->slug ?? '')));
            if ($slug === 'pln') {
                return true;
            }
            if ($slug === 'pln-pascabayar') {
                return false;
            }
        }

        $code = strtolower(trim((string) $transaction->service_code));
        $name = strtolower(trim((string) $transaction->service_name));

        if ($code === strtolower((string) config('digiflazz.pln_postpaid_sku', 'post816850'))) {
            return false;
        }

        return str_contains($name, 'token pln') || str_contains($name, 'pln ') && !str_contains($name, 'pascabayar');
    }

    /**
     * @return array{digits: string, formatted: string}|null
     */
    private static function matchTwentyDigits(string $text): ?array
    {
        // Cocokkan 20 digit yang bisa dipisah tanda hubung (-) atau spasi (mis. 4-4-4-4-4)
        if (preg_match('/(?<!\d)((?:\d[\s\-]?){19}\d)(?!\d)/', $text, $m) !== 1) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $m[1]) ?? '';
        if (strlen($digits) !== 20) {
            return null;
        }

        return [
            'digits' => $digits,
            'formatted' => implode('-', str_split($digits, 4)),
        ];
    }
}
