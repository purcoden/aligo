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

    // Penyedia model: 'gemini' (langsung, default) atau 'router' (9Router, API kompatibel OpenAI).
    'provider' => env('ASSISTANT_PROVIDER', 'gemini'),

    // 9Router sebagai AI gateway: POST {base_url}/chat/completions dengan Authorization: Bearer.
    // Model (ID model atau nama Combo di dashboard 9Router) WAJIB diisi lewat env, tanpa default.
    'router' => [
        'key'             => trim((string) env('NINE_ROUTER_API_KEY')),
        'model'           => env('NINE_ROUTER_MODEL'),
        'base_url'        => env('NINE_ROUTER_BASE_URL', 'https://ai.aligo.id/v1'),
        // Opsional: ID model/nama Combo alternatif yang SUDAH ada di dashboard 9Router, dicoba SEKALI saat
        // provider menolak payload (HTTP 400/413/422), membalas 200 tanpa jawaban, atau gangguan sementara.
        // Kosong = percobaan ulang (hanya untuk penolakan payload/respons kosong) memakai model yang sama dengan payload ringkas.
        'fallback_model'  => trim((string) env('NINE_ROUTER_FALLBACK_MODEL')),
        'timeout'         => (int) env('NINE_ROUTER_TIMEOUT', 25),
        'connect_timeout' => (int) env('NINE_ROUTER_CONNECT_TIMEOUT', 5),
        'max_tokens'      => (int) env('NINE_ROUTER_MAX_TOKENS', 1000),
        'temperature'     => (float) env('NINE_ROUTER_TEMPERATURE', 0.2),
        'max_attempts'    => (int) env('NINE_ROUTER_MAX_ATTEMPTS', 3),
        'total_timeout'   => (int) env('NINE_ROUTER_TOTAL_TIMEOUT', 40),
    ],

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
        'max_tokens'      => (int) env('GEMINI_MAX_TOKENS', 1500),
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
        // Konteks percakapan: giliran terakhir yang dikirim ulang browser tiap pesan (server tidak menyimpan percakapan).
        // Cukup untuk pertanyaan lanjutan ("kalau yang 86?") tanpa memboroskan token. Masa berlaku konteks dijaga di browser
        // (public/assets/js/assistant.js: CONTEXT_TTL_MS); jumlah dan panjang dibatasi lagi di AssistantController.
        'history_items' => 6,
        'history_chars' => 500,
        'reply_chars'   => 1800,
        'reply_words'   => 100,  // batas kata jawaban final, diterapkan di server (limitWords)
        // Jawaban yang memakai tool dukungan (pesanan, kebijakan, SOP, data pemesanan); kini sama dengan batas umum.
        'reply_words_support' => 100,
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

    // Log minim data: hanya metrik per pesan (hasil, nama tool, latensi). Tanpa isi percakapan, IP, atau email.
    'metrics' => [
        'enabled'        => (bool) env('ASSISTANT_METRICS_ENABLED', true),
        'retention_days' => (int) env('ASSISTANT_METRICS_RETENTION_DAYS', 30),
    ],

    // Batas ukuran konteks katalog yang dikirim ke model.
    'catalog' => [
        'category_names' => 250, // daftar nama produk aktif (hanya nama)
        'matched'        => 3,   // produk yang dirinci nominal & harganya
        'nominals'       => 8,   // pilihan nominal per produk untuk model; daftar lengkap diarahkan ke halaman produk
        'flash_items'    => 15,
        'index_ttl'      => 300, // detik (batas atas); indeks nama otomatis diperbarui saat katalog berubah (sidik jari), harga selalu segar
    ],

    'whatsapp' => [
        'display' => '0851 2360 7821',
    ],
];
