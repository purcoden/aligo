<?php

/**
 * Konfigurasi katalog internasional multi-negara ALIGO.
 *
 * Setiap negara di daftar `countries` bersifat terisolasi: hanya SKU yang
 * secara eksplisit dipetakan di tabel `service_country_mappings` untuk kode
 * negara tersebut yang tampil di katalog `/global/{country}`.
 *
 * Pembayaran tetap memakai mekanisme ALIGO saat ini dalam IDR (QRIS, E-Wallet,
 * VA) tanpa konversi mata uang otomatis.
 */
return [
    'default_country' => 'ID',

    'payment_disclaimer' => 'Pembayaran diproses dalam Rupiah (IDR) melalui QRIS, E-Wallet, dan Virtual Account ALIGO.',

    'global' => [
        'code'         => 'GLOBAL',
        'slug'         => 'global',
        'name'         => 'Global',
        'short_label'  => 'GLOBAL',
        'badge_label'  => 'Region Global (Lintas Negara)',
        'region_alert' => 'Khusus akun game region Global / Multi-Server. Pastikan server akun Anda didukung oleh produk Global ini sebelum checkout.',
        'enabled'      => true,
    ],

    'countries' => [
        'MY' => [
            'code'         => 'MY',
            'slug'         => 'my',
            'name'         => 'Malaysia',
            'short_label'  => 'MY',
            'badge_label'  => 'Region Malaysia (MY)',
            'region_alert' => 'Khusus akun game region Malaysia (MY) atau Global yang mendukung Malaysia. Akun Indonesia atau region lain dapat gagal diproses.',
            'enabled'      => true,
            'sort_order'   => 1,
        ],
        'TH' => [
            'code'         => 'TH',
            'slug'         => 'th',
            'name'         => 'Thailand',
            'short_label'  => 'TH',
            'badge_label'  => 'Region Thailand (TH)',
            'region_alert' => 'Khusus akun game region Thailand (TH) atau Global yang mendukung Thailand. Akun Indonesia, Malaysia, atau Singapura dapat gagal pada SKU khusus TH.',
            'enabled'      => true,
            'sort_order'   => 2,
        ],
        'SG' => [
            'code'         => 'SG',
            'slug'         => 'sg',
            'name'         => 'Singapore',
            'short_label'  => 'SG',
            'badge_label'  => 'Region Singapore (SG)',
            'region_alert' => 'Khusus akun game region Singapore (SG) atau Global yang mendukung Singapore. Akun Indonesia atau region lain dapat gagal diproses.',
            'enabled'      => true,
            'sort_order'   => 3,
        ],
        'JP' => [
            'code'         => 'JP',
            'slug'         => 'jp',
            'name'         => 'Japan',
            'short_label'  => 'JP',
            'badge_label'  => 'Region Japan (JP)',
            'region_alert' => 'Khusus akun game region Japan (JP) atau Global yang mendukung Japan. Akun Indonesia atau region lain dapat gagal diproses.',
            'enabled'      => true,
            'sort_order'   => 4,
        ],
    ],
];
