<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Penyimpanan sementara hasil validasi pelanggan Token PLN (server-side).
 * Terikat pada nomor meter / ID pelanggan yang divalidasi (TTL 30 menit).
 * Checkout tidak pernah mempercayai nama pelanggan dari frontend.
 */
final class PlnInquiryCache
{
    public const TTL_MINUTES = 30;

    public static function normalize(string $customerNo): string
    {
        return preg_replace('/\D+/', '', trim($customerNo)) ?? '';
    }

    public static function cacheKey(string $customerNo): string
    {
        return 'aligo.pln_inquiry.v1.' . sha1(self::normalize($customerNo));
    }

    /**
     * @param  array{customer_no: string, name: string, meter_no?: ?string, subscriber_id?: ?string, segment_power?: ?string}  $payload
     * @return array{customer_no: string, name: string, meter_no: ?string, subscriber_id: ?string, segment_power: ?string, verified_at: string}
     */
    public static function put(string $customerNo, array $payload): array
    {
        $normalized = self::normalize($customerNo);
        $record = [
            'customer_no'   => $normalized,
            'name'          => trim((string) ($payload['name'] ?? '')),
            'meter_no'      => isset($payload['meter_no']) && trim((string) $payload['meter_no']) !== '' ? trim((string) $payload['meter_no']) : null,
            'subscriber_id' => isset($payload['subscriber_id']) && trim((string) $payload['subscriber_id']) !== '' ? trim((string) $payload['subscriber_id']) : null,
            'segment_power' => isset($payload['segment_power']) && trim((string) $payload['segment_power']) !== '' ? trim((string) $payload['segment_power']) : null,
            'verified_at'   => now()->toIso8601String(),
        ];

        Cache::put(self::cacheKey($normalized), $record, now()->addMinutes(self::TTL_MINUTES));

        return $record;
    }

    /**
     * @return array{customer_no: string, name: string, meter_no: ?string, subscriber_id: ?string, segment_power: ?string, verified_at: string}|null
     */
    public static function get(string $customerNo): ?array
    {
        $normalized = self::normalize($customerNo);
        if ($normalized === '') {
            return null;
        }

        $record = Cache::get(self::cacheKey($normalized));

        return is_array($record) && ! empty($record['name']) && ($record['customer_no'] ?? '') === $normalized
            ? $record
            : null;
    }

    public static function forget(string $customerNo): void
    {
        $normalized = self::normalize($customerNo);
        if ($normalized !== '') {
            Cache::forget(self::cacheKey($normalized));
        }
    }
}
