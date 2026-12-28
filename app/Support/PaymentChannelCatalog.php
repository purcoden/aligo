<?php

namespace App\Support;

use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;
use App\Models\VipTransaction;
use App\Services\Duitku\DuitkuClient;

/**
 * Merangkai config/payment_channels.php + PaymentSetting + channel aktif
 * Duitku menjadi satu payload untuk purchase-panel.js. Hanya ATURAN fee yang
 * dikirim; fee final dihitung ulang otoritatif oleh PaymentService::quote()
 * saat checkout.
 */
class PaymentChannelCatalog
{
    /** @return array<string, mixed> */
    public static function forStorefront(): array
    {
        $settings = PaymentSetting::current();
        $activeGateway = self::activeGateway();
        $activeCodes = $activeGateway === VipTransaction::GATEWAY_DUITKU
            ? app(DuitkuClient::class)->activeChannelCodes()
            : null;
        $groups   = [];

        foreach (config('payment_channels.groups') as $key => $group) {
            $settingsKey = $group['settings_key'];

            if ($settingsKey && !$settings->isActive($settingsKey)) {
                continue;
            }

            // Transfer Manual tidak lewat rangkaian gateway/methods di bawah
            // (config-nya memang tanpa methods) — ketersediaannya murni dari
            // ada/tidaknya rekening aktif, sama seperti grup lain yang
            // hilang total dari respons saat tidak ada opsi yang bisa
            // ditampilkan (bukan tampil disabled).
            if ($key === 'manual_transfer') {
                $accounts = ManualTransferAccount::active()->ordered()->get()
                    ->map(fn(ManualTransferAccount $account) => [
                        'id'             => $account->id,
                        'bank_name'      => $account->bank_name,
                        'account_number' => $account->account_number,
                        'account_holder' => $account->account_holder,
                        'note'           => $account->note,
                        'logo'           => $account->logo_url,
                    ])->values()->all();

                if ($accounts === []) {
                    continue;
                }

                $groups[$key] = [
                    'label'      => $group['label'],
                    'badge'      => $group['badge'] ?? null,
                    'min_amount' => 0,
                    'fee'        => ['flat' => 0, 'percent' => 0.0],
                    'accounts'   => $accounts,
                ];

                continue;
            }

            $groupFee = $settingsKey ? $settings->feeRuleFor($settingsKey) : ['flat' => 0, 'percent' => 0.0];

            $methods = collect($group['methods'])
                // Dua gerbang independen (AND): AKTIF di Duitku (provider)
                // DAN diizinkan tampil dari admin (channelEnabled — toggle
                // per channel, beda dari isActive() yang levelnya grup).
                ->filter(fn(array $method, string $code) => self::gatewayChannelActive($method, $key, $activeGateway, $activeCodes, true)
                    && (!$settingsKey || $settings->channelEnabled($settingsKey, $code)))
                ->map(function (array $method, string $code) use ($settings, $settingsKey, $groupFee) {
                    $fee = $settingsKey ? $settings->feeRuleFor($settingsKey, $code) : $groupFee;

                    return array_filter([
                        'code'  => $code,
                        'label' => $method['label'],
                        'logo'  => Media::publicUrl('assets/images/payment/' . $method['logo']) ?? asset('assets/images/payment/' . $method['logo']),
                        // Hanya dikirim bila berbeda dari biaya grup (Alfamart/Indomaret).
                        'fee'   => $fee !== $groupFee ? $fee : null,
                    ], fn($v) => $v !== null);
                })
                ->values()
                ->all();

            // Grup gateway yang seluruh channel-nya nonaktif di Duitku tidak
            // ditampilkan sama sekali.
            if ($methods === []) {
                continue;
            }

            $groups[$key] = [
                'label'      => $group['label'],
                'badge'      => $group['badge'] ?? null,
                'min_amount' => $settingsKey ? $settings->minAmountFor($settingsKey) : 0,
                'fee'        => $groupFee,
                'methods'    => $methods,
            ];
        }

        return $groups;
    }

    /**
     * Dipakai CheckoutController: metode harus lolos aturan yang SAMA PERSIS
     * dengan yang menentukan tampil/tidaknya di storefront (gatewayChannelActive
     * + channelEnabled per-channel) — bukan cuma ada di config. Tanpa
     * channelEnabled di sini, mematikan satu channel dari admin cuma
     * menyembunyikannya dari UI tapi POST checkout manual ke channel itu
     * tetap lolos — toggle admin jadi tidak benar-benar berarti apa-apa.
     */
    public static function isMethodAvailable(string $group, string $methodCode): bool
    {
        if ($group === VipTransaction::GROUP_MANUAL_TRANSFER) {
            return true;
        }

        $method = config("payment_channels.groups.{$group}.methods.{$methodCode}");

        if ($method === null) {
            return false;
        }

        $settingsKey = config("payment_channels.groups.{$group}.settings_key");

        if ($settingsKey && !PaymentSetting::current()->channelEnabled($settingsKey, $methodCode)) {
            return false;
        }

        return self::gatewayChannelActive($method, $group);
    }

    /**
     * Gateway pembayaran otomatis yang aktif saat ini (Duitku-only).
     */
    public static function activeGateway(): ?string
    {
        if (app(DuitkuClient::class)->isConfigured()) {
            return VipTransaction::GATEWAY_DUITKU;
        }

        return null;
    }

    /**
     * Kode Duitku (`paymentMethod`) yang dipakai untuk satu metode.
     * 'duitku' boleh string atau daftar kandidat — yang pertama aktif di akun
     * merchant menang. Bila daftar channel tidak diketahui (Duitku sedang
     * gangguan), kandidat pertama dipakai.
     *
     * @param array<string, mixed> $method
     * @param array<int, string>|null $activeCodes
     */
    public static function resolveDuitkuCode(array $method, ?array $activeCodes = null, bool $activeCodesLoaded = false): ?string
    {
        $candidates = array_values(array_filter((array) ($method['duitku'] ?? []), 'is_string'));

        if ($candidates === []) {
            return null;
        }

        $active = $activeCodesLoaded
            ? $activeCodes
            : app(DuitkuClient::class)->activeChannelCodes();

        if ($active === null) {
            return $candidates[0];
        }

        foreach ($candidates as $code) {
            if (in_array(strtoupper($code), $active, true)) {
                return strtoupper($code);
            }
        }

        return null;
    }

    /**
     * Metode gateway tampil hanya bila Duitku aktif dan kodenya tersedia di
     * akun merchant. Grup manual (manual_transfer, qris_manual) selalu lolos.
     *
     * @param array<string, mixed> $method
     * @param array<int, string>|null $activeCodes
     */
    private static function gatewayChannelActive(
        array $method,
        string $groupKey = '',
        ?string $activeGateway = null,
        ?array $activeCodes = null,
        bool $activeCodesLoaded = false
    ): bool {
        if (in_array($groupKey, [VipTransaction::GROUP_MANUAL_TRANSFER, VipTransaction::GROUP_QRIS_MANUAL], true)) {
            return true;
        }

        if (empty($method['duitku'])) {
            return false;
        }

        $gateway = $activeCodesLoaded ? $activeGateway : self::activeGateway();

        return $gateway === VipTransaction::GATEWAY_DUITKU
            && self::resolveDuitkuCode($method, $activeCodes, $activeCodesLoaded) !== null;
    }
}
