<?php

return [

    'server_key' => env('MIDTRANS_SERVER_KEY'),
    'client_key' => env('MIDTRANS_CLIENT_KEY'),

    'is_production' => (bool) env('MIDTRANS_IS_PRODUCTION', false),

    /*
    | Snap dipanggil langsung lewat HTTP client Laravel, bukan lewat SDK
    | midtrans/midtrans-php. Alasannya sama dengan VipaymentClient: SDK-nya
    | memakai state global statis (Config::$serverKey) yang menyulitkan
    | pengujian, dan tidak memberi kendali atas timeout di jalur uang.
    */
    'snap_url' => [
        'sandbox'    => 'https://app.sandbox.midtrans.com/snap/v1/transactions',
        'production' => 'https://app.midtrans.com/snap/v1/transactions',
    ],

    'api_url' => [
        'sandbox'    => 'https://api.sandbox.midtrans.com/v2',
        'production' => 'https://api.midtrans.com/v2',
    ],

    'timeout' => (int) env('MIDTRANS_TIMEOUT', 30),

    /*
    | Masa berlaku tagihan. Lewat dari ini Snap menolak pembayaran dan
    | transaksi lokal ditandai kedaluwarsa oleh perintah payments:expire.
    */
    'expiry_minutes' => (int) env('MIDTRANS_EXPIRY_MINUTES', 60),

    /*
    | Halaman storefront tempat pelanggan dikembalikan setelah Snap selesai.
    | Kosongkan bila storefront memakai popup dan menangani callback sendiri.
    */
    'finish_url' => env('MIDTRANS_FINISH_URL'),

    /*
    | Batasi metode pembayaran yang muncul di Snap. Kosong = semua yang aktif
    | di akun Midtrans. Contoh: MIDTRANS_ENABLED_PAYMENTS="qris,gopay,bca_va"
    */
    'enabled_payments' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('MIDTRANS_ENABLED_PAYMENTS', '')))
    )),

];
