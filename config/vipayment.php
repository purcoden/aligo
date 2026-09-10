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

    /*
    |--------------------------------------------------------------------------
    | Bentuk isian "Data Akun / Data Tujuan" di halaman produk storefront
    |--------------------------------------------------------------------------
    |
    | `storefront` di atas hanya menyediakan satu label per KIND — terlalu
    | generik: PLN, kartu e-money, voucher, dan pulsa sama-sama "Nomor Tujuan
    | 08xxxxxxxxxx", padahal PLN butuh ID pelanggan. Blok ini memilih preset
    | isian yang lebih tepat berdasarkan metadata yang MEMANG sudah ada:
    |
    |   - game   : hasil VipService::nicknameLookup() (daftar resmi 8 game yang
    |              didukung provider get-nickname). Di luar itu -> preset generik.
    |   - prepaid: kolom meta.type milik provider (token-pln, pulsa-reguler,
    |              saldo-emoney, ...). Slug kategori dipakai hanya untuk e-wallet
    |              yang formatnya sudah pasti nomor HP.
    |   - social : kata kunci pada nama kategori (followers vs likes/views vs live).
    |
    | Keterangan mentah dari provider (vip_services.note) TIDAK pernah ditampilkan
    | apa adanya di dekat field — sering panjang, campur aduk, dan berisi info
    | operasional internal. VipService::accountNotice() menyaringnya lewat
    | `notice_rules` di bawah menjadi satu-dua kalimat baku, ditampilkan sebagai
    | kotak "Informasi" amber yang terpisah dari input. Note yang cuma mengulang
    | cara mengisi field, atau yang tak cocok pola apa pun, tidak memunculkan
    | kotak itu sama sekali.
    |
    | Format target untuk kategori yang provider-nya BELUM jelas (kartu e-money,
    | TV/decoder, sebagian voucher, topup luar negeri) sengaja dibiarkan
    | 'prepaid_generic': label netral, tanpa placeholder yang menyesatkan.
    */
    'account_fields' => [

        'presets' => [
            'game_id' => [
                'heading'     => 'Data Akun',
                'label'       => 'User ID',
                'placeholder' => 'Masukkan User ID',
                'hint'        => 'User ID ada di halaman profil akun di dalam game.',
            ],
            'game_id_zone' => [
                'heading'          => 'Data Akun',
                'label'            => 'User ID',
                'placeholder'      => 'Masukkan User ID',
                'hint'             => 'User ID & Zone ID ada di halaman profil akun di dalam game.',
                'zone_label'       => 'Zone ID',
                'zone_placeholder' => 'Masukkan Zone ID',
                'zone_numeric'     => true,
            ],
            'game_uid_region' => [
                'heading'          => 'Data Akun',
                'label'            => 'UID',
                'placeholder'      => 'Masukkan UID',
                'hint'             => 'UID akun (biasanya 9 digit) beserta server/region-nya.',
                'zone_label'       => 'Server / Region',
                'zone_placeholder' => 'Server / Region akun',
                'zone_numeric'     => false,
            ],
            /* User ID + Server/Region berbentuk DAFTAR PILIHAN.
               Opsi dropdown datang dari service_categories.server_options
               (lihat ServiceCategory::server_choices). Kalau kolom itu kosong,
               purchase-panel.js otomatis jatuh ke kolom teks bebas. */
            'game_id_server' => [
                'heading'          => 'Data Akun',
                'label'            => 'User ID',
                'placeholder'      => 'Masukkan User ID',
                'hint'             => 'User ID ada di halaman profil akun di dalam game. Pilih Server/Region sesuai akun.',
                'zone_label'       => 'Server / Region',
                'zone_placeholder' => 'Pilih Server / Region',
                'zone_numeric'     => false,
            ],
            /* User ID + Server yang diketik bebas (mis. "ASIA-3"), bukan daftar. */
            'game_id_server_text' => [
                'heading'          => 'Data Akun',
                'label'            => 'User ID',
                'placeholder'      => 'Masukkan User ID',
                'hint'             => 'User ID beserta Server akun — keduanya ada di halaman profil / menu top-up di dalam game.',
                'zone_label'       => 'Server',
                'zone_placeholder' => 'contoh: ASIA-3',
                'zone_numeric'     => false,
            ],
            /* Produk akun/langganan: pelanggan cukup memberi email tujuan. */
            'email' => [
                'heading'     => 'Data Akun',
                'label'       => 'Email',
                'placeholder' => 'alamat email aktif',
                'hint'        => 'Akun atau tautan undangan dikirim ke email ini dan ke Riwayat Pesanan.',
            ],
            /* Email + nama profil aplikasi (mis. Spotify/Resso FamilyPlan). */
            'email_profile' => [
                'heading'          => 'Data Akun',
                'label'            => 'Email',
                'placeholder'      => 'alamat email aktif',
                'hint'             => 'Akun / tautan undangan dikirim ke email dan Riwayat Pesanan.',
                'zone_label'       => 'Nama Profil',
                'zone_placeholder' => 'nama profil pada aplikasi',
                'zone_numeric'     => false,
            ],
            /* Pelanggan menempelkan link pembayaran dari webshop resmi. */
            'payment_link' => [
                'heading'     => 'Data Tujuan',
                'label'       => 'Link Pembayaran',
                'placeholder' => 'tempel URL pembayaran dari webshop resmi',
                'hint'        => 'Buat pesanan di webshop resmi lalu tempel tautan pembayarannya di sini. Jangan menyelesaikan pembayaran sendiri di webshop.',
            ],
            /* Kode/voucher: tidak butuh data tujuan dari pelanggan. Backend
               mengisi data_no ke provider secara internal (nomor HP pelanggan). */
            'voucher_no_target' => [
                'heading'     => 'Kode Voucher',
                'label'       => 'Kode Voucher',
                'placeholder' => '',
                'hint'        => 'Kode dikirim otomatis ke Riwayat Pesanan dan email setelah pembayaran dikonfirmasi. Tidak perlu mengisi data tujuan.',
            ],
            'game_generic' => [
                'heading'     => 'Data Akun',
                'label'       => 'Data Akun',
                'placeholder' => 'Masukkan data akun game kamu',
                'hint'        => 'Periksa kembali sebelum melanjutkan. Pesanan yang sudah diproses tidak bisa dibatalkan.',
            ],
            'phone' => [
                'heading'     => 'Nomor Tujuan',
                'label'       => 'Nomor HP Terdaftar',
                'placeholder' => '08xxxxxxxxxx',
                'hint'        => 'Nomor HP tujuan pengisian. Pesanan yang sudah diproses tidak bisa dibatalkan.',
            ],
            'pln' => [
                'heading'     => 'Nomor Tujuan',
                'label'       => 'ID Pelanggan / No. Meter',
                'placeholder' => 'contoh: 12345678901',
                'hint'        => '11–12 digit yang tertera pada meteran atau struk token listrik.',
            ],
            'prepaid_generic' => [
                'heading'     => 'Nomor Tujuan',
                'label'       => 'Nomor / ID Tujuan',
                'placeholder' => 'Masukkan nomor atau ID tujuan',
                'hint'        => 'Periksa kembali sebelum melanjutkan. Pesanan yang sudah diproses tidak bisa dibatalkan.',
            ],
            'social_profile' => [
                'heading'     => 'Data Target',
                'label'       => 'Username / Link Profil',
                'placeholder' => '@username atau URL profil',
                'hint'        => 'Pastikan akun tidak digembok (private) selama pesanan diproses.',
            ],
            'social_content' => [
                'heading'     => 'Data Target',
                'label'       => 'Link Postingan / Video',
                'placeholder' => 'URL lengkap postingan atau video',
                'hint'        => 'Tempel tautan lengkap ke postingan/video target, bukan username.',
            ],
            'social_live' => [
                'heading'     => 'Data Target',
                'label'       => 'Link Live Streaming',
                'placeholder' => 'URL live streaming',
                'hint'        => 'Live harus sedang tayang / akan tayang saat pesanan diproses.',
            ],
            'social_generic' => [
                'heading'     => 'Data Target',
                'label'       => 'Username / Link Target',
                'placeholder' => 'username atau URL profil/postingan',
                'hint'        => 'Pastikan akun tidak digembok (private) selama pesanan diproses.',
            ],
        ],

        /* meta.type milik provider -> preset. type yang tidak terdaftar jatuh ke prepaid_generic. */
        'prepaid_types' => [
            'pulsa-reguler'  => 'phone',
            'pulsa-transfer' => 'phone',
            'paket-internet' => 'phone',
            'paket-telepon'  => 'phone',
            'token-pln'      => 'pln',
        ],

        /* Slug kategori -> preset. Hanya untuk e-wallet yang formatnya sudah pasti nomor HP. */
        'category_presets' => [
            'prepaid-dana'          => 'phone',
            'prepaid-ovo'           => 'phone',
            'prepaid-go-pay'        => 'phone',
            'prepaid-go-pay-driver' => 'phone',
            'prepaid-shopee-pay'    => 'phone',
            'prepaid-linkaja'       => 'phone',
            'prepaid-grab'          => 'phone',
            'prepaid-grab-driver'   => 'phone',
            'prepaid-maxim'         => 'phone',
        ],

        /*
        | Kata kunci pada nama kategori social -> preset. Dicek berurutan;
        | "live" didahulukan supaya "Live Stream / Views" tidak keburu kena "view".
        */
        'social_keywords' => [
            'live'        => 'social_live',
            'followers'   => 'social_profile',
            'subscriber'  => 'social_profile',
            'member'      => 'social_profile',
            'friend'      => 'social_profile',
            'connection'  => 'social_profile',
            'like'        => 'social_content',
            'view'        => 'social_content',
            'comment'     => 'social_content',
            'share'       => 'social_content',
            'save'        => 'social_content',
            'reaction'    => 'social_content',
            'watch time'  => 'social_content',
            'jam tayang'  => 'social_content',
            'impression'  => 'social_content',
            'story'       => 'social_content',
            'reels'       => 'social_content',
            'repost'      => 'social_content',
            'vote'        => 'social_content',
        ],

        /*
        | Penyaring keterangan provider (vip_services.note) -> kalimat "Informasi".
        |
        | Dipakai VipService::accountNotice(). SENGAJA konservatif: hanya pola yang
        | jelas bernilai bagi pembeli yang diterjemahkan, dan selalu menjadi
        | kalimat baku kita sendiri — bukan potongan teks provider. Note yang tak
        | cocok pola mana pun menghasilkan null (tidak ada kotak Informasi). Cek
        | berurutan; maksimal 2 kalimat pertama yang cocok yang ditampilkan.
        |
        | `when` : regex (PCRE, case-insensitive) diuji ke seluruh note.
        | `say`  : kalimat hasil; `{1}`,`{2}`,... diganti capture group dari regex.
        */
        'notice_rules' => [
            [
                'when' => '/\bmanual\s*process\b|proses\s*manual|dikerjakan\s*(?:secara\s*)?manual|not\s*instant/i',
                'say'  => 'Pesanan diproses manual, tidak instan.',
            ],
            [
                'when' => '/(\d{1,2}[:.]\d{2})\s*[-–]\s*(\d{1,2}[:.]\d{2})\s*(?:wib|wita|wit|gmt\s*\+?\s*7)?/i',
                'say'  => 'Jam layanan {1}–{2} GMT+7.',
            ],
            [
                'when' => '/pending.*(?:whatsapp|admin|cs)|push\s*ke\s*whatsapp|hubungi\s*(?:admin|cs)/i',
                'say'  => 'Jika pesanan tertahan, hubungi admin lewat WhatsApp.',
            ],
            [
                'when' => '/via\s*login|butuh\s*login|login\s*(?:akun|game)|email\s*(?:&|dan|\/)\s*password/i',
                'say'  => 'Perlu login akun. Siapkan email & kata sandi sesuai instruksi produk.',
            ],
            [
                'when' => '/jangan.*(?:privat|private|gembok)|un[-\s]?privat|non[-\s]?privat/i',
                'say'  => 'Pastikan akun tidak dikunci (private) selama pesanan diproses.',
            ],
            [
                'when' => '/maintenance|maintenence|pemeliharaan/i',
                'say'  => 'Pengisian dapat tertunda saat game sedang maintenance.',
            ],
        ],
    ],

];
