<?php

namespace App\Support;

use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;

/**
 * Merangkai config/payment_channels.php + App\Models\PaymentSetting menjadi
 * satu payload untuk purchase-panel.js. Hanya ATURAN (minimal & tipe/nilai
 * fee) yang dikirim — bukan fee final, karena itu bergantung pada nominal
 * yang baru dipilih pelanggan di klien. purchase-panel.js menghitung
 * estimasi fee dari aturan ini murni untuk tampilan; App\Services\Midtrans\
 * PaymentService::quote() yang menghitung ulang secara otoritatif di server
 * saat checkout — mengikuti prinsip yang sama dengan harga/nominal lain di
 * halaman produk ini.
 */
class PaymentChannelCatalog
{
    /** @return array<string, mixed> */
    public static function forStorefront(): array
    {
        $settings = PaymentSetting::current();
        $groups   = [];

        foreach (config('payment_channels.groups') as $key => $group) {
            $settingsKey = $group['settings_key'];

            // Grup dengan settings_key (semua kecuali Transfer Manual) bisa
            // dimatikan admin dari halaman Pengaturan Pembayaran — kalau
            // nonaktif, tidak dikirim sama sekali ke storefront supaya
            // purchase-panel.js tidak perlu tahu soal status aktif/nonaktif.
            if ($settingsKey && !$settings->isActive($settingsKey)) {
                continue;
            }

            $groups[$key] = [
                'label'      => $group['label'],
                'min_amount' => $settingsKey ? $settings->minAmountFor($settingsKey) : 0,
                'fee_type'   => self::feeType($settings, $settingsKey),
                'fee_value'  => self::feeValue($settings, $settingsKey),
                'methods'    => collect($group['methods'])->map(fn(array $method, string $code) => [
                    'code'  => $code,
                    'label' => $method['label'],
                    'logo'  => asset('assets/images/payment/' . $method['logo']),
                ])->values()->all(),
            ];
        }

        $groups['manual_transfer']['accounts'] = ManualTransferAccount::active()->ordered()->get()
            ->map(fn(ManualTransferAccount $account) => [
                'id'             => $account->id,
                'bank_name'      => $account->bank_name,
                'account_number' => $account->account_number,
                'account_holder' => $account->account_holder,
                'note'           => $account->note,
                'logo'           => $account->logo_url,
            ])->values()->all();

        return $groups;
    }

    private static function feeType(PaymentSetting $settings, ?string $settingsKey): string
    {
        return match ($settingsKey) {
            'qris'        => $settings->qris_fee_type,
            'ewallet'     => $settings->ewallet_fee_type,
            'credit_card' => $settings->cc_fee_type,
            'qris_manual' => $settings->qris_manual_fee_type,
            default       => 'flat',
        };
    }

    private static function feeValue(PaymentSetting $settings, ?string $settingsKey): float
    {
        return match ($settingsKey) {
            'va_cstore'   => (float) $settings->va_cstore_fee,
            'qris'        => (float) $settings->qris_fee_value,
            'ewallet'     => (float) $settings->ewallet_fee_value,
            'credit_card' => (float) $settings->cc_fee_value,
            'qris_manual' => (float) $settings->qris_manual_fee_value,
            default       => 0.0,
        };
    }
}
