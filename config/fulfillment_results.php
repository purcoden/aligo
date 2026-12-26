<?php

/*
|--------------------------------------------------------------------------
| Customer Fulfillment Result — mapping SKU/kategori -> jenis hasil
|--------------------------------------------------------------------------
|
| Satu-satunya sumber kebenaran untuk pertanyaan "apa yang boleh dilihat
| pelanggan setelah pesanan berhasil". Urutan resolusi
| (App\Services\Fulfillment\FulfillmentMapping):
|
|   1. sku_rules      — aturan tingkat SKU (kategori + pola kode/nama)
|   2. categories     — default kategori (service_categories.id)
|   3. prepaid_meta_types — hanya untuk kind=prepaid (meta.type provider)
|   4. fallback       — STATUS_ONLY (aman: tidak ada hasil yang ditampilkan)
|
| Prinsip:
|   - TIDAK ada tebakan dari nama produk. Kata "Voucher" pada voucher operator
|     (Telkomsel/XL/Axis/Indosat/Smart) tetap STATUS_ONLY karena kategorinya
|     tidak terdaftar di sini.
|   - `note` provider tidak pernah dianggap hasil. Hanya tipe TOKEN/CODE/ACCESS/
|     LINK yang mengurai note lewat parser strict; yang tidak dikenali tidak
|     pernah ditampilkan (default-deny).
|   - Joki dan via-login tidak pernah menjadi hasil (guard di resolver).
|
| Kunci kategori = service_categories.id (sumber: audit katalog produksi,
| lihat docs/customer-fulfillment-result-master-spec.md). `name` hanya
| dokumentasi dan dipakai `php artisan fulfillment:check-mapping`.
*/

return [

    'fallback' => 'STATUS_ONLY',

    /*
    | Default kategori. Kategori yang TIDAK terdaftar = STATUS_ONLY.
    | Opsi per entri: type (wajib), name, guide, host_allow (parser LINK/ACCESS; ACCESS tanpa host_allow = tautan dari provider tidak ditampilkan).
    */
    'categories' => [

        // ---- TOKEN ----
        182 => ['name' => 'PLN',                    'type' => 'TOKEN'],
        183 => ['name' => 'PLN Promo',              'type' => 'TOKEN'],

        // ---- CODE: voucher/gift card digital (form voucher_no_target) ----
        4   => ['name' => 'Voucher Roblox',         'type' => 'CODE', 'guide' => 'code_roblox'],
        184 => ['name' => 'ROBLOX',                 'type' => 'CODE', 'guide' => 'code_roblox'],
        61  => ['name' => 'Voucher Fortnite V Bucks', 'type' => 'CODE'],
        62  => ['name' => 'Apple Gift Card',        'type' => 'CODE'],
        66  => ['name' => 'Voucher Garena Shell',   'type' => 'CODE'],
        75  => ['name' => 'Warp Plus',              'type' => 'CODE'],
        85  => ['name' => 'Voucher Megaxus',        'type' => 'CODE'],
        99  => ['name' => 'Steam Wallet Code',      'type' => 'CODE'],
        112 => ['name' => 'PO Garena Shell',        'type' => 'CODE'],
        126 => ['name' => 'Voucher Razer Gold',     'type' => 'CODE'],
        139 => ['name' => 'Voucher PB Zepetto',     'type' => 'CODE'],
        140 => ['name' => 'Garena Shell Murah',     'type' => 'CODE'],
        144 => ['name' => 'Voucher PSN',            'type' => 'CODE'],
        145 => ['name' => 'PlayStation Network (PSN)', 'type' => 'CODE'],
        146 => ['name' => 'Voucher Valorant',       'type' => 'CODE'],
        252 => ['name' => 'Google Play Us Region',  'type' => 'CODE'],
        170 => ['name' => 'ITUNES',                 'type' => 'CODE'],
        203 => ['name' => 'SPOTIFY',                'type' => 'CODE'],
        154 => ['name' => 'BAKMI GM',               'type' => 'CODE'],
        196 => ['name' => 'ALFAMART VOUCHER',       'type' => 'CODE'],
        197 => ['name' => 'CARREFOUR / TRANSMART',  'type' => 'CODE'],
        200 => ['name' => 'INDOMARET',              'type' => 'CODE'],
        201 => ['name' => 'JUNGLELAND',             'type' => 'CODE'],
        202 => ['name' => 'RAZER GOLD',             'type' => 'CODE'],
        204 => ['name' => 'ANCOL',                  'type' => 'CODE'],
        206 => ['name' => 'YOSHINOYA',              'type' => 'CODE'],

        // ---- LINK: undangan ----
        31  => ['name' => 'Canva Pro',              'type' => 'LINK', 'host_allow' => ['canva.com']],
        63  => ['name' => 'Gemini',                 'type' => 'LINK', 'host_allow' => ['google.com']],
        116 => ['name' => 'Resso Premium',          'type' => 'LINK', 'host_allow' => ['resso.com', 'tiktok.com']],
        134 => ['name' => 'TikTok Music',           'type' => 'LINK', 'host_allow' => ['tiktok.com', 'resso.com']],

        // ---- ACCESS: akun langganan ----
        22  => ['name' => 'Amazon Prime Video',     'type' => 'ACCESS', 'host_allow' => ['primevideo.com', 'amazon.com']],
        27  => ['name' => 'Bstation Premium',       'type' => 'ACCESS', 'host_allow' => ['bilibili.tv', 'bstation.com']],
        32  => ['name' => 'CapCut Pro',             'type' => 'ACCESS', 'host_allow' => ['capcut.com']],
        34  => ['name' => 'ChatGPT',                'type' => 'ACCESS', 'host_allow' => ['chatgpt.com', 'openai.com']],
        74  => ['name' => 'iQIYI Premium',          'type' => 'ACCESS', 'host_allow' => ['iq.com', 'iqiyi.com']],
        106 => ['name' => 'Netflix Premium',        'type' => 'ACCESS', 'host_allow' => ['netflix.com']],
        110 => ['name' => 'Perplexity AI',          'type' => 'ACCESS', 'host_allow' => ['perplexity.ai']],
        111 => ['name' => 'PicsArt Pro',            'type' => 'ACCESS', 'host_allow' => ['picsart.com']],
        115 => ['name' => 'RCTI Plus',              'type' => 'ACCESS', 'host_allow' => ['rctiplus.com', 'rctiplus.id']],
        129 => ['name' => 'Spotify Premium',        'type' => 'ACCESS', 'host_allow' => ['spotify.com']],
        133 => ['name' => 'Youtube Premium',        'type' => 'ACCESS', 'host_allow' => ['youtube.com', 'google.com']],
        141 => ['name' => 'Vidio Premier',          'type' => 'ACCESS', 'host_allow' => ['vidio.com']],
        142 => ['name' => 'Vision Plus',            'type' => 'ACCESS', 'host_allow' => ['visionplus.id']],
        143 => ['name' => 'Viu Premium',            'type' => 'ACCESS', 'host_allow' => ['viu.com']],
        147 => ['name' => 'WeTV Premium',           'type' => 'ACCESS', 'host_allow' => ['wetv.vip', 'wetv.com']],

        // ---- ASSISTED: butuh tindakan lanjutan ----
        40  => ['name' => 'Disney Hotstar',         'type' => 'ASSISTED', 'guide' => 'assisted_admin'],
        64  => ['name' => 'Getcontact Premium',     'type' => 'ASSISTED', 'guide' => 'assisted_admin'],
        132 => ['name' => 'Telegram Premium',       'type' => 'ASSISTED', 'guide' => 'assisted_admin'],
        155 => ['name' => 'BRI BRIZZI',             'type' => 'ASSISTED', 'guide' => 'emoney_update'],
        174 => ['name' => 'MANDIRI E-TOLL',         'type' => 'ASSISTED', 'guide' => 'emoney_update'],
        191 => ['name' => 'TAPCASH BNI',            'type' => 'ASSISTED', 'guide' => 'emoney_update'],
    ],

    /*
    | LINK wajib punya host_allow (kategori atau aturan); tanpa itu link ditolak
    | (default-deny). Domain di atas adalah perkiraan: verifikasi dengan sampel
    | produksi, yang tidak cocok jatuh ke `unparsed` + alert ops.
    |
    | Aturan tingkat SKU — dievaluasi berurutan, yang pertama cocok menang, dan
    | MENDAHULUI default kategori. Kunci yang dipakai (semuanya opsional kecuali
    | id/type): category (id), code (regex pada kode SKU), name (regex pada nama
    | SKU — hanya untuk kasus yang tidak punya pola kode).
    */
    'sku_rules' => [
        // Mobile Legends Gift: skin PO wajib berteman dengan akun gift.
        ['id' => 'G01', 'category' => 1,   'code' => '/^MLGIFT/i', 'name' => '/\bSKIN\b/i', 'type' => 'ASSISTED', 'guide' => 'ml_gift'],

        // Voucher yang hidup di dalam kategori topup: BUKAN topup langsung.
        ['id' => 'G03', 'category' => 5,   'code' => '/^VPUBM/i', 'type' => 'CODE'],   // Voucher PUBG Mobile (bukan UC instant)
        ['id' => 'G04', 'category' => 109, 'code' => '/^VPB/i',   'type' => 'CODE'],   // Voucher PB Cash (bukan PBID*)
        ['id' => 'G05', 'category' => 146, 'code' => '/^VVAL/i',  'type' => 'CODE'],   // Valorant Gift Card
        ['id' => 'G06', 'category' => 146, 'code' => '/^VRC/i',   'type' => 'STATUS_ONLY'], // Riot Cash langsung ke akun

        // Streaming/aplikasi: pola pengiriman berbeda dalam satu kategori.
        ['id' => 'G11', 'category' => 63,  'code' => '/HEAD/i', 'type' => 'ACCESS'],
        ['id' => 'G14', 'category' => 106, 'code' => '/^NTFLXSHARE/i', 'type' => 'ASSISTED', 'guide' => 'netflix_share', 'host_allow' => ['netflix.com'], 'extract' => ['username', 'login_url']],
        ['id' => 'G16', 'category' => 129, 'code' => '/INVT/i', 'type' => 'LINK', 'host_allow' => ['spotify.com']],
        ['id' => 'G17', 'category' => 129, 'code' => '/^SPYINDVINDO/i', 'type' => 'ASSISTED', 'guide' => 'assisted_admin'],
        ['id' => 'G19', 'category' => 133, 'code' => '/INVT|^YTPREM\d/i', 'type' => 'LINK', 'host_allow' => ['youtube.com', 'google.com']],
        ['id' => 'G20', 'category' => 133, 'code' => '/^YTPREMIND(V|PO)/i', 'type' => 'ASSISTED', 'guide' => 'assisted_admin'],
        ['id' => 'G22', 'category' => 116, 'code' => '/ADMIN/i', 'type' => 'ACCESS'],
        ['id' => 'G23', 'category' => 134, 'code' => '/ADMIN/i', 'type' => 'ACCESS'],

        // Streaming Digiflazz (Vidio & WeTV): pengiriman akun / voucher otomatis.
        ['id' => 'S01', 'code' => '/^pre37481333$/i', 'type' => 'ACCESS', 'host_allow' => ['vidio.com']],
        ['id' => 'S02', 'code' => '/^pre3748135[89]$|^pre37481360$/i', 'type' => 'CODE'],
    ],

    /* meta.type provider (hanya kind=prepaid) -> tipe, bila kategori tidak terdaftar. */
    'prepaid_meta_types' => [
        'token-pln' => 'TOKEN',
    ],

    /* Guide bawaan per tipe (dapat ditimpa `guide` pada entri kategori/aturan). */
    'default_guides' => [
        'TOKEN'  => 'token_pln',
        'CODE'   => 'code_generic',
        'LINK'   => 'link_generic',
        'ACCESS' => 'access_generic',
    ],

    /*
    | Teks bantuan milik ALIGO (BUKAN dari provider). Hanya berisi langkah yang
    | sudah pasti berlaku; tidak ada klaim yang belum terverifikasi.
    */
    'guides' => [
        'token_pln' => [
            'Masukkan 20 digit token ke meteran listrik prabayar.',
            'Tekan Enter/OK sampai muncul konfirmasi.',
            'Simpan token ini sampai kWh masuk ke meteran.',
        ],
        'code_generic' => [
            'Salin kode di atas.',
            'Tukarkan (redeem) di aplikasi atau situs resmi produknya.',
            'Kode hanya bisa dipakai sekali. Jangan dibagikan ke siapa pun.',
        ],
        'code_roblox' => [
            'Salin kode di atas.',
            'Buka roblox.com/redeem dan masuk ke akun Roblox Anda.',
            'Masukkan kode lalu tekan Redeem. Kode hanya bisa dipakai sekali.',
        ],
        'link_generic' => [
            'Klik Buka Link.',
            'Masuk dengan email yang Anda isi saat memesan.',
            'Terima undangan, lalu mulai gunakan.',
        ],
        'access_generic' => [
            'Masuk memakai akun di atas.',
            'Jangan mengubah kata sandi atau nama profil.',
            'Ada kendala? Hubungi kami lewat WhatsApp dengan Nomor Pesanan.',
        ],
        'ml_gift' => [
            'Pesanan berhasil, tetapi skin dikirim sebagai hadiah.',
            'Hubungi admin lewat WhatsApp untuk mendapatkan akun gift yang perlu Anda tambahkan sebagai teman di game.',
            'Jangan mengganti nickname sebelum skin diterima.',
        ],
        'netflix_share' => [
            'Buka link login di bawah lalu ikuti langkahnya.',
            'Ada kendala login? Chat admin lewat WhatsApp dengan Nomor Pesanan.',
        ],
        'assisted_admin' => [
            'Pesanan berhasil. Satu langkah lagi untuk menyelesaikan akses.',
            'Hubungi admin lewat WhatsApp dengan Nomor Pesanan.',
            'Siapkan kode verifikasi (OTP) bila diminta.',
        ],
        'emoney_update' => [
            'Setelah pengisian berhasil, lakukan update saldo di mesin atau aplikasi resmi kartu Anda.',
            'Ada kendala? Hubungi kami lewat WhatsApp dengan Nomor Pesanan.',
        ],
    ],

    /* Akses hasil: masa berlaku tautan bertanda tangan di email (hari). */
    'access_link_days' => (int) env('FULFILLMENT_ACCESS_LINK_DAYS', 90),

    /*
    | Email memuat nilai hasil (token/kode/akun) sebagai cadangan. Set false
    | untuk hanya mengirim tombol "Lihat hasil" tanpa nilai rahasia di email.
    */
    'email_include_secrets' => (bool) env('FULFILLMENT_EMAIL_INCLUDE_SECRETS', true),

    /* Berhenti polling hasil di halaman pembayaran setelah sekian menit. */
    'poll_max_minutes' => (int) env('FULFILLMENT_POLL_MAX_MINUTES', 30),
];
