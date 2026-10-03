<?php

/*
|--------------------------------------------------------------------------
| Asisten pelanggan "ALIGO" (chat melayang di storefront)
|--------------------------------------------------------------------------
|
| Backend memanggil Google Gemini (generateContent + function calling). GEMINI_API_KEY hanya dibaca di
| server — tidak pernah dikirim ke browser maupun ditulis ke log.
*/

return [

    'enabled' => (bool) env('ASSISTANT_ENABLED', true),

    'gemini' => [
        'key'      => env('GEMINI_API_KEY'),
        'model'    => env('GEMINI_MODEL'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        // Detik. connect_timeout dipisah supaya provider yang mati tidak menahan request.
        'timeout'         => (int) env('GEMINI_TIMEOUT', 20),
        'connect_timeout' => (int) env('GEMINI_CONNECT_TIMEOUT', 5),
        'max_tokens'      => (int) env('GEMINI_MAX_TOKENS', 2048),
        'temperature'     => (float) env('GEMINI_TEMPERATURE', 0.2),
    ],

    // Batas input. Percakapan tidak disimpan di server: riwayat dikirim ulang
    // browser tiap pesan dan dibuang setelah request selesai.
    'limits' => [
        'message_chars' => 500,
        'history_items' => 6,
        'history_chars' => 600,
        'reply_chars'   => 1800,
    ],

    // Dua lapis: per menit (anti-spam) dan per hari (anti-penyalahgunaan kuota API).
    'rate_limit' => [
        'per_minute' => (int) env('ASSISTANT_RATE_PER_MINUTE', 10),
        'per_day'    => (int) env('ASSISTANT_RATE_PER_DAY', 120),
    ],

    // Batas ukuran konteks katalog yang dikirim ke model.
    'catalog' => [
        'category_names' => 250, // daftar nama produk aktif (hanya nama)
        'matched'        => 3,   // produk yang dirinci nominal & harganya
        'nominals'       => 40,  // nominal per produk yang dirinci
        'flash_items'    => 15,
        'index_ttl'      => 600, // detik; hanya untuk daftar nama, harga selalu segar
    ],

    'whatsapp' => [
        'display' => '0851 2360 7821',
    ],
];
