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
    public const ZONE_REQUIRED = ['game_id_zone', 'game_id_server', 'game_id_server_text', 'device_type'];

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

        $hasZone     = array_key_exists('zone_label', $preset);
        $noTarget    = $key === 'voucher_no_target';
        $zoneNumeric = $hasZone ? (bool) ($preset['zone_numeric'] ?? true) : null;

        return [
            'key'             => $key,
            'heading'         => $preset['heading'] ?? 'Data Tujuan',
            'label'           => $preset['label'] ?? 'Data Tujuan',
            'placeholder'     => $preset['placeholder'] ?? null,
            'hint'            => $preset['hint'] ?? null,
            'hasZone'         => $hasZone,
            'zoneLabel'       => $hasZone ? ($preset['zone_label'] ?? 'Server') : null,
            'zonePlaceholder' => $hasZone ? ($preset['zone_placeholder'] ?? null) : null,
            'zoneNumeric'     => $zoneNumeric,
            // Ambang batas digit sebelum auto-check Zone boleh jalan — HANYA
            // relevan untuk zone numerik (lihat purchase-panel.js checkId()).
            // Default 1 (praktis tanpa gate) untuk preset numerik yang TIDAK
            // mengatur 'zone_min_length' secara eksplisit di
            // config/vipayment.php — supaya game baru yang dipetakan ke
            // preset numerik apa pun tidak diam-diam ikut ke-gate angka yang
            // sebetulnya dituning untuk game lain (lihat komentar di preset
            // 'game_id_zone').
            'zoneMinLength'   => $zoneNumeric ? max(1, (int) ($preset['zone_min_length'] ?? 1)) : null,
            // Field kedua berupa dropdown (opsi dari service_categories.server_options)
            // vs kolom teks bebas. Datang dari config preset ('zone_options'), BUKAN
            // dicocokkan dari nama key preset — supaya preset baru (mis. 'device_type')
            // bisa dapat dropdown yang sama tanpa menyentuh controller/frontend.
            'zoneDropdown'    => $hasZone && (bool) ($preset['zone_options'] ?? false),
            'noTarget'        => $noTarget,
            'zoneRequired'    => in_array($key, self::ZONE_REQUIRED, true),
            'isPaymentLink'   => $key === 'payment_link',
        ];
    }

    /**
     * Langkah pemesanan yang tampil di halaman produk, mengikuti spec() produk.
     *
     * @param  array<string, mixed> $spec hasil spec()
     * @return array<int, string>
     */
    public static function steps(array $spec): array
    {
        return array_values(array_filter([
            $spec['noTarget'] ? null : 'Isi ' . mb_strtolower($spec['label'] ?? 'data tujuan'),
            $spec['hasZone'] ? 'Isi ' . ($spec['zoneLabel'] ?? 'Server') . ' sesuai akun' : null,
            'Pilih nominal yang diinginkan',
            'Isi email dan nomor WhatsApp aktif',
            'Klik Pesan Sekarang, lalu selesaikan pembayaran',
            'Pesanan diproses otomatis setelah pembayaran dikonfirmasi',
        ]));
    }

    /**
     * Aturan validasi Laravel untuk `target` + `zone` berdasarkan input_type.
     *
     * @return array{target: array<int, mixed>, zone: array<int, string>}
     */
    public static function rules(?string $inputType): array
    {
        $spec = self::spec($inputType);

        $targetRules = [
            $spec['noTarget'] ? 'nullable' : 'required',
            'string',
            'max:' . ($spec['isPaymentLink'] ? 255 : 190),
        ];

        if ($spec['key'] === 'telegram_username') {
            $targetRules[] = 'regex:/^@[A-Za-z][A-Za-z0-9_]{4,31}$/';
        }

        return [
            'target' => $targetRules,
            'zone' => [
                $spec['zoneRequired'] ? 'required' : 'nullable',
                'string',
                'max:64',
            ],
        ];
    }

    /**
     * Validasi prefix nomor HP sesuai operator (khusus Bundling Tri/Axis) agar
     * nomor operator lain ditolak sebelum transaksi masuk ke Digiflazz.
     */
    public static function operatorPhoneRule(?\App\Models\VipService $service): ?\Closure
    {
        if ($service === null) {
            return null;
        }

        if (mb_strtolower(trim((string) $service->provider_category)) !== 'bundling') {
            return null;
        }

        $categoryName = mb_strtolower(trim((string) ($service->serviceCategory?->name ?? $service->category)));
        $serviceName = mb_strtolower(trim((string) $service->name));

        $operator = null;
        $prefixes = [];

        if ($categoryName === 'tri' || preg_match('/\btri\b/i', $serviceName) === 1) {
            $operator = 'Tri (3)';
            $prefixes = ['0895', '0896', '0897', '0898', '0899'];
        } elseif ($categoryName === 'axis' || preg_match('/\baxis\b/i', $serviceName) === 1) {
            $operator = 'AXIS';
            $prefixes = ['0831', '0832', '0833', '0838'];
        }

        if ($operator === null) {
            return null;
        }

        return static function (string $attribute, mixed $value, \Closure $fail) use ($operator, $prefixes): void {
            $normalized = \App\Services\Digiflazz\CustomerNoFormatter::normalizeIndonesianPhone((string) $value);
            if (!preg_match('/^08\d{8,12}$/', $normalized)) {
                $fail("Masukkan nomor HP {$operator} yang valid (contoh: {$prefixes[0]}xxxxxxxx).");

                return;
            }

            foreach ($prefixes as $prefix) {
                if (str_starts_with($normalized, $prefix)) {
                    return;
                }
            }

            $fail("Nomor HP harus berasal dari operator {$operator} (awalan " . implode(', ', $prefixes) . ').');
        };
    }
}
