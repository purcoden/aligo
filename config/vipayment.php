<?php

return [

    'base_url' => env('VIPAYMENT_BASE_URL', 'https://vip-reseller.co.id/api'),

    'api_id'   => env('VIPAYMENT_API_ID'),
    'api_key'  => env('VIPAYMENT_API_KEY'),

    /*
    | Tier harga akun reseller yang dipakai sebagai harga modal.
    | Nilai: basic | premium | special
    */
    'price_tier' => env('VIPAYMENT_PRICE_TIER', 'basic'),

    /*
    | Pembulatan harga jual ke kelipatan rupiah terdekat (ke atas).
    | 0 = tanpa pembulatan, 100 = bulatkan ke Rp100 terdekat.
    */
    'price_rounding' => (int) env('VIPAYMENT_PRICE_ROUNDING', 0),

    /*
    | Margin default untuk layanan yang baru pertama kali masuk saat sinkronisasi.
    | Layanan yang sudah ada tidak akan ditimpa.
    */
    'default_margin' => [
        'type'  => env('VIPAYMENT_MARGIN_TYPE', 'percent'),
        'value' => (float) env('VIPAYMENT_MARGIN_VALUE', 0),
    ],

    /*
    | Tiga katalog VIP Reseller berbagi satu tabel dan satu UI. Yang berbeda
    | hanya label kolom, karena bentuk datanya tidak identik:
    |
    |   kolom "category"  game: game    | prepaid: brand | social: category
    |   kolom "code"      game: code    | prepaid: code  | social: id
    |   ringkasan "info"  game: server  | prepaid: type  | social: min-maks
    */
    /*
    | Endpoint get-nickname TIDAK memakai kode layanan (mis. ML14-S14),
    | melainkan kode game milik VIP Reseller. Daftar resminya ada di
    | https://vip-reseller.co.id/api/nickname-game-code.txt dan hanya
    | mencakup game di bawah ini — di luar itu provider tidak menyediakan
    | pencarian nickname.
    |
    | `match` dicocokkan sebagai substring (case-insensitive) terhadap kolom
    | `category` layanan, jadi "Mobile Legends A" dan "Mobile Legends Gift"
    | sama-sama mengarah ke mobile-legends. Urutan menentukan: pola yang
    | lebih spesifik harus didahulukan.
    |
    | `zone` menandai game yang mewajibkan additional_target (zone/server).
    */
    /*
    | `servers` bersifat opsional dan mengubah bentuk isian Server di halaman
    | produk:
    |
    |   servers kosong  -> kolom teks bebas (pemain mengetik zone ID-nya,
    |                      mis. Mobile Legends: 2685)
    |   servers terisi  -> dropdown
    |
    | Formatnya ['value' => 'yang dikirim ke provider', 'label' => 'yang dilihat pelanggan'].
    | `value` harus PERSIS nilai yang diterima parameter additional_target milik
    | endpoint get-nickname — kalau salah, cek ID gagal dan pesanan yang sudah
    | dibayar ikut gagal. Nilai yang benar bisa dipastikan lewat menu
    | "Callback Tester" / "Check Region MLBB" di dashboard VIP Reseller.
    | Sengaja dibiarkan kosong: menebak kode zone di jalur uang tidak aman.
    */
    'nickname' => [
        ['match' => 'honkai star rail', 'code' => 'honkai-star-rail', 'zone' => true,  'servers' => []],
        ['match' => 'mobile legends',   'code' => 'mobile-legends',   'zone' => true,  'servers' => []],
        ['match' => 'genshin',          'code' => 'genshin-impact',   'zone' => true,  'servers' => []],
        ['match' => 'free fire',        'code' => 'free-fire',        'zone' => false, 'servers' => []],
        ['match' => 'pubg',             'code' => 'pubgm',            'zone' => false, 'servers' => []],
        ['match' => 'valorant',         'code' => 'valorant',         'zone' => false, 'servers' => []],
        ['match' => 'point blank',      'code' => 'pointblank',       'zone' => false, 'servers' => []],
    ],

    'kinds' => [
        'game' => [
            'label'          => 'Game & Streaming',
            'category_label' => 'Brand / Game',
            'info_label'     => 'Server',
            'icon'           => 'ph-game-controller',
        ],
        'prepaid' => [
            'label'          => 'Prepaid',
            'category_label' => 'Brand',
            'info_label'     => 'Tipe',
            'icon'           => 'ph-device-mobile',
        ],
        'social' => [
            'label'          => 'Sosial Media',
            'category_label' => 'Kategori',
            'info_label'     => 'Min - Maks',
            'icon'           => 'ph-share-network',
        ],
    ],

    /*
    | Pesan penolakan provider yang berarti "saldo reseller kurang", bukan
    | "pesanan salah". Bedanya menentukan: pesanan pelanggan yang sudah lunas
    | TIDAK boleh ditandai gagal hanya karena saldo kami habis — itu masalah
    | kami, bukan masalah pelanggan. Dicocokkan sebagai substring huruf kecil.
    */
    'balance_rejection' => [
        'saldo anda tidak cukup',
        'saldo tidak cukup',
        'insufficient balance',
    ],

    /*
    | Label dan bentuk isian yang dipakai storefront. Sengaja dipisah dari
    | `kinds` di atas: label admin ("Game & Streaming", "Prepaid") adalah
    | bahasa operator, bukan bahasa pelanggan. Urutan kunci di sini juga
    | menentukan urutan tab katalog di beranda.
    |
    | `quantity` = apakah pelanggan boleh memesan lebih dari satu:
    |   game    -> tidak. OrderService::dispatch() memanggil orderGame() tanpa
    |              parameter jumlah, jadi qty > 1 hanya menggandakan tagihan
    |              tanpa menggandakan pesanan ke provider. Joki (meta.joki)
    |              adalah pengecualian, ditentukan per layanan.
    |   prepaid -> tidak. resolveQuantity() memaksa 1.
    |   social  -> ya, dibatasi meta.min / meta.max milik layanan.
    */
    'storefront' => [
        'game' => [
            'label'              => 'Topup Game',
            'target_label'       => 'ID',
            'target_placeholder' => 'Masukkan ID',
            'target_hint'        => 'ID ditemukan di dalam game, pada halaman profil akun kamu.',
            'quantity'           => false,
        ],
        'social' => [
            'label'              => 'Social Media',
            'target_label'       => 'Username / Link Target',
            'target_placeholder' => 'username atau URL profil/postingan',
            'target_hint'        => 'Pastikan akun tidak digembok (private) selama pesanan diproses.',
            'quantity'           => true,
        ],
        'prepaid' => [
            'label'              => 'Pulsa & Lainnya',
            'target_label'       => 'Nomor Tujuan',
            'target_placeholder' => '08xxxxxxxxxx',
            'target_hint'        => 'Periksa kembali nomor tujuan. Pesanan yang sudah diproses tidak bisa dibatalkan.',
            'quantity'           => false,
        ],
    ],

];
