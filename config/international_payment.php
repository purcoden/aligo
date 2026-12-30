<?php

/**
 * Konfigurasi Tampilan Harga Internasional & Feature Gating QRIS Cross-Border ALIGO.
 *
 * ATURAN WAJIB:
 * 1. Indonesia (ID) tidak pernah memakai konfigurasi ini — tetap IDR penuh.
 * 2. Harga jual IDR dihitung otoritatif oleh App\Support\ProgressivePricing.
 * 3. Nilai tukar tampilan mata uang negara tujuan diperbarui harian secara
 *    otomatis oleh `php artisan fx:refresh-rates` dari Frankfurter (ECB
 *    Reference Rates) dengan fallback ExchangeRate-API (open.er-api.com).
 *    Nilai di bawah adalah fallback statis terakhir bila kedua sumber tidak
 *    dapat dijangkau. ALIGO TIDAK menambahkan markup FX sendiri; konversi FX
 *    aktual dilakukan oleh bank/aplikasi pembayar.
 * 4. Tagihan ke Duitku (paymentAmount), callback, dan settlement merchant tetap
 *    100% dalam Rupiah (IDR), dikunci saat order dibuat (meta.currency_snapshot).
 * 5. Feature flag Cross-Border QRIS DEFAULT OFF dan seluruh 5 negara DEFAULT
 *    verified = false sampai ada konfirmasi tertulis dari Duitku untuk merchant ALIGO.
 */
return [
    'rate_source' => 'Kurs Acuan Referensi Pasar (Fallback Statis — ECB/Frankfurter)',
    'rate_effective_at' => env('ALIGO_FX_RATE_EFFECTIVE_AT', '2026-12-30T10:00:00+07:00'),
    'rate_ttl_hours' => (int) env('ALIGO_FX_RATE_TTL_HOURS', 24),
    'conversion_markup_percent' => 0.0,

    /*
    | Konfigurasi scheduler pembaruan kurs harian (`php artisan fx:refresh-rates`).
    | Primary: Frankfurter (European Central Bank reference rates, JSON, tanpa API key).
    | Fallback: ExchangeRate-API open endpoint (open.er-api.com).
    | Jika kedua sumber gagal atau nilai melampaui batas kewajaran (sanity_bounds),
    | kurs terakhir yang valid / fallback statis di atas tetap dipertahankan.
    */
    'fx_refresh' => [
        'storage_path'      => env('ALIGO_FX_STORAGE_PATH', storage_path('app/fx_rates_live.json')),
        'cache_key'         => 'aligo.fx.live_rates',
        'cache_ttl_seconds' => 3600,
        'timeout_seconds'   => 10,
        'primary_url'       => env('ALIGO_FX_PRIMARY_URL', 'https://api.frankfurter.dev/v1/latest?base=IDR&symbols=MYR,THB,SGD,JPY,KRW'),
        'fallback_url'      => env('ALIGO_FX_FALLBACK_URL', 'https://open.er-api.com/v6/latest/IDR'),
        'sanity_bounds'     => [
            'MY' => ['min' => 2500.0, 'max' => 6500.0],
            'TH' => ['min' => 300.0,  'max' => 850.0],
            'SG' => ['min' => 9000.0, 'max' => 20000.0],
            'JP' => ['min' => 65.0,   'max' => 200.0],
            'KR' => ['min' => 7.0,    'max' => 25.0],
        ],
    ],

    'idr_billing_disclaimer' => 'Harga dalam mata uang lokal adalah estimasi berdasarkan kurs acuan. Pembayaran ke payment gateway (Duitku) diproses dan ditagihkan dalam Rupiah (IDR).',

    /*
    | Mata uang tampilan per kode negara internasional.
    | rate_idr_per_unit = berapa IDR untuk 1 satuan mata uang asing.
    |   MYR: (4466.21 + 4416.46) / 2 = 4441.34
    |   THB: (546.29 + 540.38) / 2   = 543.34
    |   SGD: (14243.94 + 14094.62) / 2 = 14169.28
    |   JPY: (11461.39 + 11345.94) / 200 = 114.04 (BI melapor per 100 JPY)
    |   KRW: (13.84 + 13.70) / 2     = 13.77
    */
    'currencies' => [
        'MY' => [
            'country_name'      => 'Malaysia',
            'code'              => 'MYR',
            'symbol'            => 'RM',
            'decimals'          => 2,
            'locale'            => 'ms-MY',
            'rate_idr_per_unit' => (float) env('ALIGO_FX_MYR_IDR', 4441.34),
        ],
        'TH' => [
            'country_name'      => 'Thailand',
            'code'              => 'THB',
            'symbol'            => '฿',
            'decimals'          => 2,
            'locale'            => 'th-TH',
            'rate_idr_per_unit' => (float) env('ALIGO_FX_THB_IDR', 543.34),
        ],
        'SG' => [
            'country_name'      => 'Singapore',
            'code'              => 'SGD',
            'symbol'            => 'S$',
            'decimals'          => 2,
            'locale'            => 'en-SG',
            'rate_idr_per_unit' => (float) env('ALIGO_FX_SGD_IDR', 14169.28),
        ],
        'JP' => [
            'country_name'      => 'Japan',
            'code'              => 'JPY',
            'symbol'            => '¥',
            'decimals'          => 0,
            'locale'            => 'ja-JP',
            'rate_idr_per_unit' => (float) env('ALIGO_FX_JPY_IDR', 114.04),
        ],
        'KR' => [
            'country_name'      => 'South Korea',
            'code'              => 'KRW',
            'symbol'            => '₩',
            'decimals'          => 0,
            'locale'            => 'ko-KR',
            'rate_idr_per_unit' => (float) env('ALIGO_FX_KRW_IDR', 13.77),
        ],
    ],

    /*
    | Feature Gating Identitas Jaringan QRIS Cross-Border.
    | DEFAULT OFF. Jangan pernah mengaktifkan negara sebelum ada konfirmasi resmi
    | tertulis dari Duitku bahwa QRIS dinamis akun merchant ALIGO menerima inbound
    | Cross-Border untuk koridor negara tersebut.
    */
    'cross_border_qris' => [
        'enabled' => (bool) env('ALIGO_CROSS_BORDER_QRIS_ENABLED', false),

        'networks' => [
            'MY' => [
                'verified'            => (bool) env('ALIGO_CROSS_BORDER_QRIS_MY_VERIFIED', false),
                'network_name'        => 'DuitNow QR',
                'provider'            => 'PayNet (Malaysia)',
                'logo_path'           => 'assets/images/payments/cross-border/duitnow-qr.svg',
                'secondary_logo_path' => null,
                'asset_verified'      => true,
                'duitku_status'       => 'pending_merchant_confirmation',
            ],
            'TH' => [
                'verified'            => (bool) env('ALIGO_CROSS_BORDER_QRIS_TH_VERIFIED', false),
                'network_name'        => 'Thai QR Payment / PromptPay',
                'provider'            => 'Bank of Thailand / ITMX',
                'logo_path'           => 'assets/images/payments/cross-border/promptpay.png',
                'secondary_logo_path' => null,
                'asset_verified'      => true,
                'duitku_status'       => 'pending_merchant_confirmation',
            ],
            'SG' => [
                'verified'            => (bool) env('ALIGO_CROSS_BORDER_QRIS_SG_VERIFIED', false),
                'network_name'        => 'NETS QR / SGQR',
                'provider'            => 'NETS / MAS (Singapore)',
                'logo_path'           => 'assets/images/payments/cross-border/sgqr.svg',
                'secondary_logo_path' => 'assets/images/payments/cross-border/nets-qr.svg',
                'asset_verified'      => true,
                'duitku_status'       => 'pending_merchant_confirmation',
            ],
            'JP' => [
                'verified'            => (bool) env('ALIGO_CROSS_BORDER_QRIS_JP_VERIFIED', false),
                'network_name'        => 'JPQR Global',
                'provider'            => 'Payments Japan Association (PJA)',
                'logo_path'           => null,
                'secondary_logo_path' => null,
                'asset_verified'      => false,
                'duitku_status'       => 'pending_merchant_confirmation',
            ],
            'KR' => [
                'verified'            => (bool) env('ALIGO_CROSS_BORDER_QRIS_KR_VERIFIED', false),
                'network_name'        => 'SeoulPay / JejuPay',
                'provider'            => 'Bank of Korea / KFTC / Local Pay Operators',
                'logo_path'           => null,
                'secondary_logo_path' => null,
                'asset_verified'      => false,
                'duitku_status'       => 'pending_merchant_confirmation',
            ],
        ],
    ],
];
