<?php

namespace App\Support;

use App\Models\VipService;

/**
 * Klasifikasi region per SKU untuk produk GAME ALIGO:
 *  - 'indonesia' : produk khusus server/region Indonesia (termasuk server SEA resmi Indonesia).
 *  - 'global'    : produk cakupan Global / Multi-Server.
 *  - null        : belum terverifikasi (tidak boleh ditampilkan di grup INDONESIA maupun GLOBAL).
 *
 * Nilai otoritatif disimpan di vip_services.meta['region_group'] per SKU (bukan per brand),
 * dan dipertahankan otomatis oleh DigiflazzCatalogSync::attributesFor().
 */
class GameRegionClassifier
{
    public const INDONESIA = 'indonesia';
    public const GLOBAL    = 'global';

    public const LABELS = [
        self::INDONESIA => 'INDONESIA',
        self::GLOBAL    => 'GLOBAL',
    ];

    public static function forService(VipService $service): ?string
    {
        $raw = strtolower(trim((string) data_get($service->meta, 'region_group', '')));

        return in_array($raw, [self::INDONESIA, self::GLOBAL], true) ? $raw : null;
    }

    public static function label(?string $group): ?string
    {
        return $group !== null ? (self::LABELS[$group] ?? null) : null;
    }

    /**
     * Apakah SKU terverifikasi dan boleh tampil di grup INDONESIA atau GLOBAL.
     */
    public static function isVerifiedForRegionGroup(VipService $service): bool
    {
        return self::forService($service) !== null;
    }
}
