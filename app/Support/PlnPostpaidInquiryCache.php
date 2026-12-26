<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Cache server-side untuk hasil inquiry PLN Pascabayar (inq-pasca Digiflazz).
 *
 * - Mengikat ref_id inquiry ke customer_no tertentu agar pay-pasca menggunakan
 *   ref_id yang persis sama.
 * - Berlaku maksimal 30 menit DAN hanya pada tanggal WIB yang sama (menghindari
 *   inquiry lintas hari/bulan tagihan yang ditolak Digiflazz).
 * - Harga jual, modal aktual, admin, dan margin dihitung & dibekukan di server.
 */
final class PlnPostpaidInquiryCache
{
    public const TTL_MINUTES = 30;

    public static function normalize(string $customerNo): string
    {
        return preg_replace('/\D+/', '', trim($customerNo)) ?? '';
    }

    public static function cacheKey(string $customerNo): string
    {
        return 'pln_postpaid_inquiry:' . self::normalize($customerNo);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function put(string $customerNo, array $data): array
    {
        $normalized = self::normalize($customerNo);
        $now = Carbon::now('Asia/Jakarta');

        $payload = [
            'customer_no' => $normalized,
            'ref_id' => (string) ($data['ref_id'] ?? ''),
            'buyer_sku_code' => (string) ($data['buyer_sku_code'] ?? ''),
            'customer_name' => trim((string) ($data['customer_name'] ?? '')),
            'period' => trim((string) ($data['period'] ?? '')),
            'segment_power' => trim((string) ($data['segment_power'] ?? '')),
            'bill_amount' => (int) ($data['bill_amount'] ?? 0),
            'admin_fee' => (int) ($data['admin_fee'] ?? 0),
            'cost_price' => (int) ($data['cost_price'] ?? 0),
            'sell_price' => (int) ($data['sell_price'] ?? 0),
            'margin' => (int) ($data['margin'] ?? 0),
            'customer_admin' => (int) ($data['customer_admin'] ?? 0),
            'inquired_at' => $now->toIso8601String(),
            'expires_at' => $now->copy()->addMinutes(self::TTL_MINUTES)->toIso8601String(),
            'valid_date' => $now->toDateString(),
        ];

        Cache::put(self::cacheKey($normalized), $payload, now()->addMinutes(self::TTL_MINUTES));

        return $payload;
    }

    /**
     * Mengembalikan data inquiry yang masih valid (belum kedaluwarsa & tanggal WIB sama),
     * atau null bila tidak ada / sudah kedaluwarsa.
     *
     * @return array<string, mixed>|null
     */
    public static function get(string $customerNo): ?array
    {
        $normalized = self::normalize($customerNo);
        if ($normalized === '') {
            return null;
        }

        $hit = Cache::get(self::cacheKey($normalized));
        if (!is_array($hit)) {
            return null;
        }

        if (($hit['customer_no'] ?? '') !== $normalized || ($hit['ref_id'] ?? '') === '') {
            return null;
        }

        $now = Carbon::now('Asia/Jakarta');
        if (($hit['valid_date'] ?? '') !== $now->toDateString()) {
            self::forget($normalized);

            return null;
        }

        if (!empty($hit['expires_at']) && Carbon::parse($hit['expires_at'])->isPast()) {
            self::forget($normalized);

            return null;
        }

        return $hit;
    }

    public static function forget(string $customerNo): void
    {
        $normalized = self::normalize($customerNo);
        if ($normalized !== '') {
            Cache::forget(self::cacheKey($normalized));
        }
    }
}
