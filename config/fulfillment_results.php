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
        27  => ['name' => 'PLN',         'type' => 'TOKEN'],

        // ---- ASSISTED: kartu NFC e-money (wajib update saldo setelah top-up) ----
        65  => ['name' => 'TAPCASH BNI', 'type' => 'ASSISTED', 'guide' => 'emoney_update'],
    ],

    /*
    | LINK wajib punya host_allow (kategori atau aturan); tanpa itu link ditolak
    | (default-deny).
    |
    | Aturan tingkat SKU — dievaluasi berurutan, yang pertama cocok menang, dan
    | MENDAHULUI default kategori. Kunci yang dipakai (semuanya opsional kecuali
    | id/type): category (id), code (regex pada kode SKU), name (regex pada nama
    | SKU — hanya untuk kasus yang tidak punya pola kode).
    */
    'sku_rules' => [
        // Streaming Digiflazz (Vidio & WeTV): pengiriman akun / voucher otomatis.
        ['id' => 'S01', 'code' => '/^pre37481333$/i', 'type' => 'ACCESS', 'host_allow' => ['vidio.com']],
        ['id' => 'S02', 'code' => '/^pre37481359$|^pre37481360$/i', 'type' => 'CODE'],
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
