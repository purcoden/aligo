<?php

namespace App\Enums;

/**
 * Jenis hasil pesanan yang boleh dilihat pelanggan setelah fulfillment.
 *
 * Hanya TOKEN/CODE/ACCESS/LINK yang membawa "barang" (nilai berharga) dan
 * karena itu lewat parser + kontrol kepemilikan. STATUS_ONLY dan ASSISTED
 * tidak pernah menampilkan isi note provider.
 */
enum FulfillmentResultType: string
{
    case STATUS_ONLY = 'STATUS_ONLY';
    case TOKEN       = 'TOKEN';
    case CODE        = 'CODE';
    case ACCESS      = 'ACCESS';
    case LINK        = 'LINK';
    case ASSISTED    = 'ASSISTED';

    public static function tryFromName(?string $value): ?self
    {
        return $value === null ? null : self::tryFrom(strtoupper(trim($value)));
    }
}
