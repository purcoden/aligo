<?php

/*
|--------------------------------------------------------------------------
| Duitku Payment Gateway
|--------------------------------------------------------------------------
|
| Konfigurasi persiapan integrasi Duitku sebagai payment gateway.
| Default selalu sandbox (is_production = false) dan kredensial kosong
| agar aman selama development lokal tanpa request keluar.
|
*/

$isProduction = (bool) env('DUITKU_IS_PRODUCTION', false);

return [

    'merchant_code' => env('DUITKU_MERCHANT_CODE'),

    'api_key' => env('DUITKU_API_KEY'),

    'is_production' => $isProduction,

    'mode' => env('DUITKU_MODE', $isProduction ? 'production' : 'sandbox'),

    'base_url' => env(
        'DUITKU_BASE_URL',
        $isProduction
            ? 'https://passport.duitku.com/webapi/api/merchant'
            : 'https://sandbox.duitku.com/webapi/api/merchant',
    ),

    'callback_url' => env('DUITKU_CALLBACK_URL'),

    'return_url' => env('DUITKU_RETURN_URL'),

    'expiry_minutes' => max(15, (int) env('DUITKU_EXPIRY_MINUTES', 60)),

    /*
    | Versi formula signature HMAC-SHA256 Duitku (docs.duitku.com/api/id/):
    |  - '2' (Direkomendasikan):
    |      request  : HMAC-SHA256(merchantCode + merchantOrderId + paymentAmount + email + paymentMethod, apiKey)
    |      callback : HMAC-SHA256(merchantCode + amount + merchantOrderId + reference + paymentCode + resultCode + publisherOrderId, apiKey)
    |  - '1' (Legacy HMAC-SHA256):
    |      request  : HMAC-SHA256(merchantCode + merchantOrderId + paymentAmount, apiKey)
    |      callback : HMAC-SHA256(merchantCode + amount + merchantOrderId, apiKey)
    | Metode MD5 dan SHA-256 biasa sudah deprecated per April 2026 dan tidak digunakan.
    */
    'signature_version' => in_array((string) env('DUITKU_SIGNATURE_VERSION', '2'), ['1', '2'], true)
        ? (string) env('DUITKU_SIGNATURE_VERSION', '2')
        : '2',

    'timeout' => max(5, (int) env('DUITKU_TIMEOUT', 20)),

    'channel_timeout' => max(2, min(15, (int) env('DUITKU_CHANNEL_TIMEOUT', 5))),

    'channel_cache_minutes' => max(1, (int) env('DUITKU_CHANNEL_CACHE_MINUTES', 60)),

    'channel_negative_cache_seconds' => max(60, min(120, (int) env('DUITKU_CHANNEL_NEGATIVE_CACHE_SECONDS', 90))),

    'callback_max_bytes' => max(1024, (int) env('DUITKU_CALLBACK_MAX_BYTES', 65536)),

    'callback_ips' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('DUITKU_CALLBACK_IPS', ''))
    ))),

    'ca_bundle' => env('DUITKU_CA_BUNDLE'),

];
