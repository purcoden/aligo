<?php

namespace App\Support;

use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;
use App\Models\VipTransaction;
use App\Services\Duitku\DuitkuClient;
use App\Services\Tripay\TripayClient;

/**
 * Merangkai config/payment_channels.php + PaymentSetting + channel aktif
 * Tripay menjadi satu payload untuk purchase-panel.js. Hanya ATURAN fee yang
 * dikirim; fee final dihitung ulang otoritatif oleh PaymentService::quote()
 * saat checkout.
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
                // Dua gerbang independen (AND): AKTIF di Tripay (provider)
                // DAN diizinkan tampil dari admin (channelEnabled — toggle
                // per channel, beda dari isActive() yang levelnya grup).
                ->filter(fn(array $method, string $code) => self::gatewayChannelActive($method)
                    && (!$settingsKey || $settings->channelEnabled($settingsKey, $code)))
                ->map(function (array $method, string $code) use ($settings, $settingsKey, $groupFee) {
                    $fee = $settingsKey ? $settings->feeRuleFor($settingsKey, $code) : $groupFee;

                    $limits = self::activeGateway() === VipTransaction::GATEWAY_TRIPAY
                        ? self::tripayLimits($method)
                        : ['min' => null, 'max' => null];

                    return array_filter([
                        'code'  => $code,
                        'label' => $method['label'],
                        'logo'  => Media::publicUrl('assets/images/payment/' . $method['logo']) ?? asset('assets/images/payment/' . $method['logo']),
                        // Hanya dikirim bila berbeda dari biaya grup (Alfamart/Indomaret).
                        'fee'   => $fee !== $groupFee ? $fee : null,
                        // Batas nominal Tripay — berlaku untuk TOTAL tagihan
                        // (harga + biaya layanan), bukan harga produk saja.
                        'min'   => $limits['min'],
                        'max'   => $limits['max'],
                    ], fn($v) => $v !== null);
                })
                ->values()
                ->all();

            // Grup gateway yang seluruh channel-nya nonaktif di Tripay tidak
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
        $method = config("payment_channels.groups.{$group}.methods.{$methodCode}");

        if ($method === null) {
            return true;
        }

        $settingsKey = config("payment_channels.groups.{$group}.settings_key");

        if ($settingsKey && !PaymentSetting::current()->channelEnabled($settingsKey, $methodCode)) {
            return false;
        }

        return self::gatewayChannelActive($method);
    }

    /**
     * Kode Tripay yang dipakai untuk satu metode: 'tripay' boleh string atau
     * daftar kandidat — yang pertama aktif di akun merchant menang. Bila
     * daftar channel tidak diketahui (Tripay down), kandidat pertama dipakai.
     *
     * @param array<string, mixed> $method
     */
    public static function resolveTripayCode(array $method): ?string
    {
        $candidates = array_values(array_filter((array) ($method['tripay'] ?? []), 'is_string'));

        if ($candidates === []) {
            return null;
        }

        // activeChannelCodes() di-cache (config tripay.channel_cache_minutes).
        $active = app(TripayClient::class)->activeChannelCodes();

        if ($active === null) {
            return $candidates[0];
        }

        foreach ($candidates as $code) {
            if (in_array($code, $active, true)) {
                return $code;
            }
        }

        return null;
    }

    /**
     * Minimal & maksimal nominal channel Tripay (minimum_amount /
     * maximum_amount dari merchant/payment-channel). Null = tanpa batas
     * diketahui (metode manual, atau daftar channel tidak bisa diambil).
     *
     * @param  array<string, mixed> $method
     * @return array{min: int|null, max: int|null}
     */
    public static function tripayLimits(array $method): array
    {
        $code    = self::resolveTripayCode($method);
        $channel = $code ? app(TripayClient::class)->channel($code) : null;

        $min = (int) data_get($channel, 'minimum_amount', 0);
        $max = (int) data_get($channel, 'maximum_amount', 0);

        return ['min' => $min > 0 ? $min : null, 'max' => $max > 0 ? $max : null];
    }

    /**
     * Gateway pembayaran otomatis yang aktif saat ini.
     * Duitku diprioritaskan bila kredensialnya terisi; fallback ke Tripay
     * bila Tripay dikonfigurasi/disimulasikan; null bila hanya pembayaran manual.
     */
    public static function activeGateway(): ?string
    {
        if (app(DuitkuClient::class)->isConfigured()) {
            return VipTransaction::GATEWAY_DUITKU;
        }

        $tripay = app(TripayClient::class);

        if ($tripay->isConfigured() || $tripay->isSimulated()) {
            return VipTransaction::GATEWAY_TRIPAY;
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
     */
    public static function resolveDuitkuCode(array $method): ?string
    {
        $candidates = array_values(array_filter((array) ($method['duitku'] ?? []), 'is_string'));

        if ($candidates === []) {
            return null;
        }

        $active = app(DuitkuClient::class)->activeChannelCodes();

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
     * Metode gateway tampil hanya bila gateway aktif dan kodenya tersedia di
     * akun merchant. Metode manual (tanpa kunci 'tripay'/'duitku') selalu lolos.
     *
     * @param array<string, mixed> $method
     */
    private static function gatewayChannelActive(array $method): bool
    {
        if (empty($method['tripay']) && empty($method['duitku'])) {
            return true;
        }

        return match (self::activeGateway()) {
            VipTransaction::GATEWAY_DUITKU => self::resolveDuitkuCode($method) !== null,
            VipTransaction::GATEWAY_TRIPAY => self::resolveTripayCode($method) !== null,
            default                        => false,
        };
    }
}
