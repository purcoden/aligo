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
        // Hingga 10 kunci (GEMINI_API_KEY_1..10) dipakai bergiliran (round-robin) dengan failover.
        // GEMINI_API_KEY (tunggal) tetap diterima sebagai kunci tambahan agar konfigurasi lama tidak putus.
        'keys'     => array_values(array_unique(array_filter(array_map(
            fn($v) => trim((string) $v),
            array_merge([env('GEMINI_API_KEY')], array_map(fn($i) => env('GEMINI_API_KEY_' . $i), range(1, 10)))
        )))),
        'model'    => env('GEMINI_MODEL'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        // Detik. connect_timeout dipisah supaya provider yang mati tidak menahan request.
        'timeout'         => (int) env('GEMINI_TIMEOUT', 25),
        'connect_timeout' => (int) env('GEMINI_CONNECT_TIMEOUT', 5),
        'max_tokens'      => (int) env('GEMINI_MAX_TOKENS', 1024),
        'temperature'     => (float) env('GEMINI_TEMPERATURE', 0.2),
        // Anggaran per REQUEST pengguna: total panggilan HTTP ke model (termasuk failover antar kunci dan
        // putaran tool) dan total waktu dinding. Satu request tidak pernah membakar seluruh kunci.
        'max_attempts'    => (int) env('GEMINI_MAX_ATTEMPTS', 4),
        'total_timeout'   => (int) env('GEMINI_TOTAL_TIMEOUT', 40),
    ],

    // Batas input. Percakapan tidak disimpan di server: riwayat dikirim ulang
    // browser tiap pesan dan dibuang setelah request selesai.
    'limits' => [
        'message_chars' => 1000,
        'history_items' => 4,   // hemat token: hanya beberapa giliran terakhir yang dikirim ke model
        'history_chars' => 400,
        'reply_chars'   => 1800,
        'request_bytes' => 24576,   // ukuran body maksimum endpoint chat
    ],

    // Dua lapis: per menit (anti-spam) dan per hari (anti-penyalahgunaan kuota API).
    'rate_limit' => [
        'per_minute' => (int) env('ASSISTANT_RATE_PER_MINUTE', 10),
        'per_day'    => (int) env('ASSISTANT_RATE_PER_DAY', 120),
    ],

    // Pembatas global (semua IP) untuk panggilan ke model: perisai terakhir bila penyerang
    // memutar IP/sesi sehingga batas per IP tidak cukup.
    'global_per_minute' => (int) env('ASSISTANT_GLOBAL_PER_MINUTE', 100),

    // Tool check_order: tebak kode transaksi dibatasi per IP dan global.
    'order_lookup' => [
        'max_attempts'    => 10,
        'decay_seconds'   => 600,
        'global_attempts' => 200,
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
