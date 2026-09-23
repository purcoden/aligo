<?php

return [

    /*
    | Kredensial merchant Tripay. Sandbox & production punya kredensial
    | terpisah (Simulator > Merchant > Detail untuk sandbox, Merchant > Opsi >
    | Edit untuk production) — jangan dicampur, signature akan selalu gagal.
    */
    'api_key'       => env('TRIPAY_API_KEY'),
    'private_key'   => env('TRIPAY_PRIVATE_KEY'),
    'merchant_code' => env('TRIPAY_MERCHANT_CODE'),

    'is_production' => (bool) env('TRIPAY_IS_PRODUCTION', false),

    'base_url' => [
        'sandbox'    => 'https://tripay.co.id/api-sandbox',
        'production' => 'https://tripay.co.id/api',
    ],

    'timeout' => (int) env('TRIPAY_TIMEOUT', 30),

    /*
    | Masa berlaku tagihan closed payment (expired_time pada transaction/create).
    | Lewat dari ini Tripay mengirim callback status EXPIRED.
    */
    'expiry_minutes' => (int) env('TRIPAY_EXPIRY_MINUTES', 60),

    /*
    | Daftar channel aktif dari merchant/payment-channel di-cache supaya
    | halaman produk tidak menembak API Tripay tiap dibuka. Channel yang tidak
    | aktif di akun merchant otomatis disembunyikan dari storefront.
    */
    'channel_cache_minutes' => (int) env('TRIPAY_CHANNEL_CACHE_MINUTES', 30),

    /*
    | Whitelist IP pengirim callback (opsional, dipisah koma). IP resmi Tripay:
    | 95.111.200.230,2a04:3543:1000:2310:ac92:4cff:fe87:63f9
    | Default kosong = nonaktif: di balik proxy/CDN tanpa TrustProxies yang
    | benar, request()->ip() berisi IP proxy dan filter ini justru memblok
    | semua callback. Signature HMAC tetap wajib valid.
    */
    /*
    | Batas ukuran body callback (byte). Callback asli Tripay jauh di bawah ini.
    */
    'callback_max_bytes' => (int) env('TRIPAY_CALLBACK_MAX_BYTES', 65536),

    'callback_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRIPAY_CALLBACK_IPS', ''))))),

];
