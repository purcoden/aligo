<?php

/*
|--------------------------------------------------------------------------
| Asisten pelanggan "ALIGO" (chat melayang di storefront)
|--------------------------------------------------------------------------
|
| Backend memanggil Groq (API kompatibel OpenAI). GROQ_API_KEY hanya dibaca di
| server — tidak pernah dikirim ke browser maupun ditulis ke log.
*/

return [

    'enabled' => (bool) env('ASSISTANT_ENABLED', true),

    'groq' => [
        'key'      => env('GROQ_API_KEY'),
        'model'    => env('GROQ_MODEL', 'llama-3.3-70b-versatile'),
        'base_url' => env('GROQ_BASE_URL', 'https://api.groq.com/openai/v1'),
        // Detik. connect_timeout dipisah supaya provider yang mati tidak menahan request.
        'timeout'         => (int) env('GROQ_TIMEOUT', 15),
        'connect_timeout' => (int) env('GROQ_CONNECT_TIMEOUT', 5),
        'max_tokens'      => (int) env('GROQ_MAX_TOKENS', 450),
        'temperature'     => (float) env('GROQ_TEMPERATURE', 0.2),
    ],

    // Batas input. Percakapan tidak disimpan di server: riwayat dikirim ulang
    // browser tiap pesan dan dibuang setelah request selesai.
    'limits' => [
        'message_chars' => 500,
        'history_items' => 6,
        'history_chars' => 600,
        'reply_chars'   => 1200,
    ],

    // Dua lapis: per menit (anti-spam) dan per hari (anti-penyalahgunaan kuota Groq).
    'rate_limit' => [
        'per_minute' => (int) env('ASSISTANT_RATE_PER_MINUTE', 10),
        'per_day'    => (int) env('ASSISTANT_RATE_PER_DAY', 120),
    ],

    // Batas ukuran konteks katalog yang dikirim ke Groq.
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
