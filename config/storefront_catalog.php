<?php

/*
|--------------------------------------------------------------------------
| Filter katalog "Top Up Langsung" (beranda /topup)
|--------------------------------------------------------------------------
| Pemetaan KATEGORI produk -> filter dilakukan App\Support\CatalogGroups, berdasarkan:
|   1. kind kategori (game) dan brand voucher game,
|   2. kategori provider pada SKU yang tersedia (vip_services.provider_category, mis. Digiflazz),
|   3. cadangan nama brand (SKU lama tanpa kategori provider),
|   4. sisanya "Voucher & Layanan" — tidak pernah jatuh ke Game.
| Filter ini mandiri dari Filter Katalog admin (catalog_filter_id), jadi tidak ada data yang diubah.
|
| Sebuah operator seluler yang menjual pulsa DAN paket data tampil di kedua filter (Pulsa dan
| Paket Data) — itu disengaja; Game, E-Wallet, dan Voucher & Layanan saling eksklusif.
*/

return [
    // Urutan tombol. Filter tanpa produk disembunyikan; "semua" selalu memuat seluruh produk.
    // "Internet & Pulsa" menggabungkan filter Pulsa dan Paket Data di level navigasi utama,
    // sementara isi produknya tetap dipisahkan pada kategori masing-masing (<Operator> vs <Operator> Data).
    'filters' => [
        'semua'          => 'Semua',
        'game'           => 'Game',
        'e-wallet'       => 'E-Wallet',
        'internet-pulsa' => 'Internet & Pulsa',
        'telpon-sms'     => 'Telpon & SMS',
        'pln-streaming'  => 'PLN & Hiburan',
    ],

    // kategori provider (case-insensitive) -> filter
    'provider_categories' => [
        'game'           => ['Games', 'Game'],
        'e-wallet'       => ['E-Money', 'E-Wallet'],
        'internet-pulsa' => ['Pulsa', 'Masa Aktif', 'Data', 'Aktivasi Voucher', 'Aktivasi Perdana', 'Bundling'],
        'telpon-sms'     => ['Paket SMS & Telpon'],
        'pln-streaming'  => ['PLN', 'Streaming', 'Media Sosial'],
        // TV, Gas, Voucher, PDAM, dst. tidak perlu didaftar: otomatis "layanan".
    ],

    // Brand voucher game (kategori provider-nya "Voucher") yang harus masuk Game.
    'game_voucher_brands' => ['MEGAXUS'],

    // Cadangan untuk kategori yang SKU-nya belum punya kategori provider (data lama).
    'brand_fallback' => [
        'internet-pulsa' => ['TELKOMSEL', 'XL', 'AXIS', 'INDOSAT', 'TRI', '3', 'SMARTFREN', 'BY.U', 'BYU', 'TELKOMSEL DATA', 'XL DATA', 'AXIS DATA', 'INDOSAT DATA', 'THREE DATA', 'SMARTFREN DATA', 'BY.U DATA'],
        'telpon-sms'     => ['TELKOMSEL TELPON & SMS', 'XL TELPON & SMS', 'INDOSAT TELPON & SMS', 'TRI TELPON & SMS', 'BY.U TELPON & SMS', 'AXIS TELPON & SMS'],
        'e-wallet'       => ['DANA', 'OVO', 'GO PAY', 'GOPAY', 'SHOPEE PAY', 'SHOPEEPAY', 'LINKAJA', 'LINK AJA', 'ISAKU', 'I.SAKU'],
        'pln-streaming'  => ['TELEGRAM', 'VIDIO', 'WETV', 'PLN', 'PLN PASCABAYAR'],
    ],
];
