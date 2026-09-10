<?php

namespace App\Support;

/**
 * Satu sumber kebenaran untuk bentuk isian "Data Tujuan" — label, placeholder,
 * helper, field kedua (Zone/Server), dan aturan validasi — berdasarkan
 * input_type sebuah layanan.
 *
 * Dipakai bersama oleh storefront (StorefrontController::purchasePayload) dan
 * jalur order (CheckoutController, VipTransactionController) supaya UI dan
 * validasi TIDAK PERNAH lepas sinkron.
 *
 * Teks preset ada di config('vipayment.account_fields.presets') dan mengikuti
 * panduan resmi VIP Reseller — bukan asumsi.
 */
class DataTujuanField
{
    /** Preset netral untuk input_type yang belum ditentukan (REVIEW). */
    public const FALLBACK_KEY = 'generic';

    /** input_type yang MEWAJIBKAN field kedua (Zone/Server) diisi sebelum checkout. */
    public const ZONE_REQUIRED = ['game_id_zone', 'game_id_server', 'game_id_server_text'];

    /**
     * Spesifikasi lengkap field untuk sebuah input_type.
     *
     * @return array{
     *   key: string, heading: string, label: string|null, placeholder: string|null,
     *   hint: string|null, hasZone: bool, zoneLabel: string|null,
     *   zonePlaceholder: string|null, zoneNumeric: bool|null, noTarget: bool,
     *   zoneRequired: bool, isPaymentLink: bool
     * }
     */
    public static function spec(?string $inputType): array
    {
        $presets = config('vipayment.account_fields.presets', []);
        $key = $inputType !== null && $inputType !== '' && isset($presets[$inputType])
            ? $inputType
            : self::FALLBACK_KEY;

        $preset = $presets[$key]
            ?? $presets[self::FALLBACK_KEY]
            ?? ['heading' => 'Data Tujuan', 'label' => 'Data Tujuan', 'placeholder' => null, 'hint' => null];

        $hasZone  = array_key_exists('zone_label', $preset);
        $noTarget = $key === 'voucher_no_target';

        return [
            'key'             => $key,
            'heading'         => $preset['heading'] ?? 'Data Tujuan',
            'label'           => $preset['label'] ?? 'Data Tujuan',
            'placeholder'     => $preset['placeholder'] ?? null,
            'hint'            => $preset['hint'] ?? null,
            'hasZone'         => $hasZone,
            'zoneLabel'       => $hasZone ? ($preset['zone_label'] ?? 'Server') : null,
            'zonePlaceholder' => $hasZone ? ($preset['zone_placeholder'] ?? null) : null,
            'zoneNumeric'     => $hasZone ? (bool) ($preset['zone_numeric'] ?? true) : null,
            'noTarget'        => $noTarget,
            'zoneRequired'    => in_array($key, self::ZONE_REQUIRED, true),
            'isPaymentLink'   => $key === 'payment_link',
        ];
    }

    /**
     * Aturan validasi Laravel untuk `target` + `zone` berdasarkan input_type.
     *
     * @return array{target: array<int, string>, zone: array<int, string>}
     */
    public static function rules(?string $inputType): array
    {
        $spec = self::spec($inputType);

        return [
            'target' => [
                $spec['noTarget'] ? 'nullable' : 'required',
                'string',
                'max:' . ($spec['isPaymentLink'] ? 255 : 190),
            ],
            'zone' => [
                $spec['zoneRequired'] ? 'required' : 'nullable',
                'string',
                'max:64',
            ],
        ];
    }
}
