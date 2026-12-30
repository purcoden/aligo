<?php

return [

    /*
    | KILL SWITCH VIPayment. Keputusan arsitektur: Digiflazz satu-satunya provider
    | operasional; VIPayment hanya tersisa sebagai data historis (read-only).
    | false  -> VipaymentClient menolak SEMUA request keluar (orderan, katalog,
    |           stok, status, nickname) sebelum HTTP; scheduler dan webhook
    |           VIPayment nonaktif; SKU vipayment tidak tampil/tidak bisa dibeli.
    | Tidak ada fallback otomatis dari Digiflazz ke VIPayment.
    */
    'enabled' => (bool) env('VIPAYMENT_ENABLED', false),

    'base_url' => env('VIPAYMENT_BASE_URL', 'https://vip-reseller.co.id/api'),

    'api_id'   => env('VIPAYMENT_API_ID'),
    'api_key'  => env('VIPAYMENT_API_KEY'),

    /*
    | Timeout (detik) untuk setiap request ke VIP Reseller, termasuk order.
    | Nilai 60 sama dengan fallback lama di VipaymentClient. Request order yang
    | timeout ditandai AMBIGU dan tidak dikirim ulang otomatis (lihat
    | OrderService::fulfill), jadi menurunkannya memperbesar peluang state
    | ambigu, sedangkan menaikkannya menahan worker PHP lebih lama.
    */
    'timeout' => (int) env('VIPAYMENT_TIMEOUT', 60),

    /*
    | Timeout (detik) KHUSUS verifikasi status dari webhook VIP Reseller yang
    | tiba real-time (Reconciler::verifyAndApply dipanggil VipaymentWebhookController).
    | Beda dari 'timeout' di atas: verifikasi status read-only dan idempoten
    | (bukan order), jadi aman diberi batas lebih pendek supaya worker PHP-FPM
    | tidak tertahan lama saat provider lambat merespons — webhook yang gagal
    | dalam batas ini dibalas 503 (provider retry) dan tetap dijaring
    | vipayment:reconcile --only=orphans,status (2 menit) sebagai fallback.
    | TIDAK dipakai untuk order/dispatch, polling cron, replay orphan, maupun
    | tombol "Tarik Status" admin — semuanya tetap memakai 'timeout' di atas.
    */
    'webhook_status_timeout' => (int) env('VIPAYMENT_WEBHOOK_STATUS_TIMEOUT', 20),

    /*
    | Pesanan LUNAS yang layanannya tidak bisa dikirim (nonaktif/kosong/hilang):
    | dicoba lagi tiap reconcile selama batas ini, lalu ditandai "butuh
    | penanganan" dan admin diberi tahu. Tidak pernah refund/gagal otomatis.
    */
    'unavailable_grace_minutes' => (int) env('VIPAYMENT_UNAVAILABLE_GRACE_MINUTES', 30),

    /*
    | Lunas tetapi belum punya hasil pengiriman ke provider selama ini: ditandai
    | "butuh penanganan" apa pun penyebabnya (saldo, macet, proses mati).
    */
    'paid_unfulfilled_alert_minutes' => (int) env('VIPAYMENT_PAID_UNFULFILLED_ALERT_MINUTES', 30),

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
    | Nilai minimum satu pesanan Sosial Media (rupiah), dihitung dari
    | sell_price per 1000 x jumlah / 1000. Ditegakkan di OrderService::draft().
    | 0 = tanpa minimum.
    */
    'social_min_order' => (int) env('VIPAYMENT_SOCIAL_MIN_ORDER', 10000),

    /*
    | Otomatis matikan (is_active = 0) layanan berstatus empty saat sync.
    | Default MATI: produk empty yang diaktifkan admin tetap tampil "Habis" di
    | storefront tetapi tidak bisa dipesan. Sync tidak pernah menyalakan produk.
    */
    'deactivate_empty_on_sync' => (bool) env('VIPAYMENT_DEACTIVATE_EMPTY_ON_SYNC', false),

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
        ['match' => 'pubg mobile',      'code' => 'pubgm',            'zone' => false, 'servers' => []],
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
    | Kategori yang TIDAK BOLEH dijual di storefront meskipun aktif & punya stok.
    |
    | - `not_sellable_patterns`: pencocokan case-insensitive pada nama kategori
    |   (portabel lintas database — tidak bergantung pada auto-increment ID).
    |   Menangkap seluruh kategori via-login ("Vilog") serta kategori uji
    |   internal provider ("Z - Test API", "Test API").
    | - `not_sellable`: override eksplisit berbasis ID (kosong secara default;
    |   hanya untuk blokir darurat per-instance bila diperlukan, jangan diisi
    |   ID statis yang bisa bertabrakan dengan auto-increment DB baru).
    */
    'not_sellable' => [],

    'not_sellable_patterns' => [
        'vilog',
        'z - test api',
        'test api',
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
    | Bentuk isian "Data Tujuan" di halaman produk storefront
    |--------------------------------------------------------------------------
    |
    | SATU preset per JENIS TARGET (input_type). Kunci = nilai
    | service_categories.input_type / vip_services.input_type (diisi dari audit,
    | lihat database/data/data_tujuan_category_mappings.php). Bentuk field —
    | label, placeholder, helper, field kedua, dan aturan validasi — dibaca lewat
    | App\Support\DataTujuanField, dipakai bersama storefront + CheckoutController
    | supaya UI dan validasi tidak mungkin lepas sinkron.
    |
    | Kategori yang input_type-nya belum ditentukan (REVIEW) atau kategori baru
    | dari sync jatuh ke `generic` — NETRAL, tidak berkata "game". Detail spesifik
    | ada di kotak keterangan produk (VipService::accountNotice()).
    |
    | Fallback turunan (bila input_type kosong, StorefrontController::legacyPresetKey):
    |   - game   : hasil VipService::nicknameLookup() (daftar resmi get-nickname).
    |   - prepaid: meta.type milik provider (token-pln -> pln, pulsa-* -> phone).
    |   - social : kata kunci nama layanan (followers vs likes/views vs live).
    | Tidak cocok -> `generic`.
    */
    'account_fields' => [

        /*
        | Satu preset per JENIS TARGET. Teksnya mengikuti panduan resmi VIP
        | Reseller (form order /order/game/<slug>, /order/<kategori>, dan
        | "Contoh Target" di /page/general-questions) — bukan asumsi sendiri.
        |
        | Kunci preset = nilai service_categories.input_type / vip_services.input_type.
        | Kategori yang input_type-nya belum ditentukan (REVIEW) jatuh ke
        | `generic` — netral, TIDAK berkata "game".
        |
        | field kedua: preset yang punya `zone_label` memunculkan input kedua.
        |   game_id_server        -> dropdown (opsi dari service_categories.server_options;
        |                            kosong -> input teks)
        |   game_id_zone          -> input teks numerik (Server unik tiap akun)
        |   game_id_server_text   -> input teks bebas (mis. "ASIA-3")
        |   email_profile         -> input teks (nama profil aplikasi)
        */
        'presets' => [
            'game_id' => [
                'heading'     => 'Data Akun Game',
                'label'       => 'User ID',
                'placeholder' => 'Masukkan User ID akun',
                'hint'        => 'User ID terlihat di halaman profil / menu top-up di dalam game. Periksa kembali sebelum melanjutkan.',
            ],
            'game_id_zone' => [
                'heading'          => 'Data Akun Game',
                'label'            => 'User ID',
                'placeholder'      => 'Masukkan User ID',
                'hint'             => 'User ID & Server ada di halaman profil akun di dalam game (mis. 12345678 (1234)).',
                'zone_label'       => 'Server',
                'zone_placeholder' => 'Masukkan Server',
                'zone_numeric'     => true,
                // Ambang batas jumlah digit sebelum auto-check Server boleh
                // menembak — cegah request dikirim dengan nilai yang jelas
                // belum selesai diketik (lihat App\Support\DataTujuanField
                // ::spec() & purchase-panel.js checkId()). 4 dipilih dari
                // contoh Server di 'hint' di atas ("1234"), SATU-SATUNYA
                // game yang dipetakan ke preset ini saat ini adalah Mobile
                // Legends (lihat database/data/data_tujuan_category_mappings.php)
                // — kalau game numeric-zone LAIN dipetakan ke preset ini nanti
                // dan konvensi panjang zone-nya beda, override di sini lewat
                // preset terpisah, JANGAN ubah angka ini begitu saja karena
                // akan memengaruhi Mobile Legends juga.
                'zone_min_length' => 4,
            ],
            'game_id_server' => [
                'heading'          => 'Data Akun Game',
                'label'            => 'User ID',
                'placeholder'      => 'Masukkan User ID',
                'hint'             => 'User ID ada di halaman profil akun. Pilih Server/Region yang sesuai dengan akunmu.',
                'zone_label'       => 'Server / Region',
                'zone_placeholder' => 'Pilih server / region',
                'zone_numeric'     => false,
                // Field kedua dropdown dari service_categories.server_options
                // (App\Support\DataTujuanField::spec() -> 'zoneDropdown'; lihat
                // StorefrontController::accountFieldsPayload()). Preset lain yang
                // butuh dropdown serupa (mis. 'device_type') cukup set flag ini —
                // TIDAK perlu hardcode nama preset di controller/frontend.
                'zone_options'     => true,
            ],
            'game_id_server_text' => [
                'heading'          => 'Data Akun Game',
                'label'            => 'User ID',
                'placeholder'      => 'Masukkan User ID',
                'hint'             => 'Isi User ID dan nama Server akun PERSIS seperti yang tertera di dalam game (mis. server "ASIA-3", "Empire #123", atau "SamKok-45"). Keduanya ada di menu top-up di dalam game — salah ketik server membuat pesanan gagal.',
                'zone_label'       => 'Server',
                'zone_placeholder' => 'tulis nama server persis seperti di dalam game',
                'zone_numeric'     => false,
            ],
            'game_username' => [
                'heading'     => 'Data Akun Game',
                'label'       => 'Username / ID Akun',
                'placeholder' => 'Masukkan username atau ID akun',
                'hint'        => 'Masukkan username atau ID akun yang tertera di halaman profil (tanpa spasi). Periksa kembali sebelum melanjutkan.',
            ],
            /*
            | Akun berbagi-perangkat (mis. Netflix Premium): provider butuh Nama
            | Device (bebas, penanda perangkat customer) + Tipe Device (dropdown
            | tetap — VIP membedakan alur fulfillment per tipe, lihat catatan di
            | database/data/data_tujuan_category_mappings.php id 106). Opsi
            | dropdown-nya diisi lewat service_categories.server_options, SAMA
            | seperti 'game_id_server' (lihat 'zone_options' di atas) — bukan
            | daftar tetap di controller/frontend.
            */
            'device_type' => [
                'heading'          => 'Data Perangkat',
                'label'            => 'Nama Device',
                'placeholder'      => 'Contoh: iPhone Andi, Laptop Kerja',
                'hint'             => 'Nama/penanda perangkat yang dipakai untuk login. Pilih juga Tipe Device di bawah — provider memprosesnya berbeda per tipe.',
                'zone_label'       => 'Tipe Device',
                'zone_placeholder' => 'Pilih tipe device',
                'zone_numeric'     => false,
                'zone_options'     => true,
            ],
            'email' => [
                'heading'     => 'Email Tujuan',
                'label'       => 'Email',
                'placeholder' => 'nama@email.com',
                'hint'        => 'Email tujuan aktivasi / undangan langganan. Akun atau tautan dikirim ke email ini dan ke Riwayat Pesanan.',
            ],
            'email_profile' => [
                'heading'          => 'Email Tujuan',
                'label'            => 'Email',
                'placeholder'      => 'nama@email.com',
                'hint'             => 'Email untuk undangan langganan, beserta nama profil di aplikasi.',
                'zone_label'       => 'Nama Profil',
                'zone_placeholder' => 'nama profil di aplikasi',
                'zone_numeric'     => false,
            ],
            'phone' => [
                'heading'     => 'Nomor Tujuan',
                'label'       => 'Nomor HP / Nomor Tujuan',
                'placeholder' => '08xxxxxxxxxx',
                'hint'        => 'Nomor tujuan pengisian. Periksa kembali — pesanan yang sudah diproses tidak bisa dibatalkan.',
            ],
            'pln' => [
                'heading'     => 'Nomor Tujuan',
                'label'       => 'Nomor Meter / ID Pelanggan',
                'placeholder' => 'contoh: 123456789012',
                'hint'        => '11–12 digit yang tertera pada meteran atau struk token listrik.',
            ],
            /* Nomor pelanggan / nomor kartu — decoder TV satelit, kartu e-money
               (Brizzi / e-Toll / TapCash). BUKAN nomor HP: placeholder & hint
               tidak boleh menyebut "08xx" seperti preset `phone`. */
            'customer_id' => [
                'heading'     => 'Nomor Tujuan',
                'label'       => 'Nomor Pelanggan / Nomor Kartu',
                'placeholder' => 'nomor pelanggan / nomor kartu tujuan',
                'hint'        => 'Nomor pelanggan pada tagihan/struk, atau nomor kartu yang tercetak di fisik kartu. Periksa kembali — pesanan yang sudah diproses tidak bisa dibatalkan.',
            ],
            /* Pelanggan menempelkan link pembayaran dari webshop resmi. */
            'payment_link' => [
                'heading'     => 'Link Pembayaran',
                'label'       => 'Link Pembayaran',
                'placeholder' => 'tempel URL pembayaran dari webshop resmi',
                'hint'        => 'Buat pesanan di webshop resmi lalu tempel tautan pembayarannya di sini. Jangan menyelesaikan pembayaran sendiri di webshop.',
            ],
            /* Kode/voucher: tidak butuh data tujuan dari pelanggan. Backend
               mengisi data_no ke provider secara internal (nomor HP pelanggan). */
            'voucher_no_target' => [
                'heading'     => 'Kode Voucher',
                'label'       => null,
                'placeholder' => '',
                'hint'        => 'Kode/voucher dikirim otomatis ke Riwayat Pesanan dan email setelah pembayaran dikonfirmasi. Tidak perlu mengisi data tujuan.',
            ],
            /* Username Telegram (Telegram Stars & Telegram Premium) — wajib awalan @. */
            'telegram_username' => [
                'heading'     => 'Akun Telegram',
                'label'       => 'Username Telegram',
                'placeholder' => '@username',
                'hint'        => 'Masukkan username Telegram dengan awalan @ (contoh: @namakamu, 5–32 karakter huruf/angka/underscore). Periksa kembali — pesanan yang sudah diproses tidak bisa dibatalkan.',
            ],
            /* Sosmed — kata-katanya persis panduan "Contoh Target" VIP Reseller. */
            'social_profile' => [
                'heading'     => 'Target Pesanan',
                'label'       => 'Username / Link Profil',
                'placeholder' => 'username (tanpa @) atau URL profil',
                'hint'        => 'Isi username akun (tanpa tanda @) atau link profil/channel/halaman. Pastikan akun tidak digembok (private) selama pesanan diproses.',
            ],
            'social_content' => [
                'heading'     => 'Target Pesanan',
                'label'       => 'Link Postingan / Video',
                'placeholder' => 'https://... (URL lengkap postingan / video)',
                'hint'        => 'Tempel link lengkap ke postingan, video, atau produk target — bukan username.',
            ],
            'social_live' => [
                'heading'     => 'Target Pesanan',
                'label'       => 'Link Live',
                'placeholder' => 'https://... (URL video live)',
                'hint'        => 'Tempel link video live yang sedang atau akan tayang saat pesanan diproses.',
            ],
            /* Fallback NETRAL untuk kategori REVIEW / belum dipetakan. Tidak
               berkata "game" / "akun game". Detail spesifik ada di kotak
               keterangan produk di bawah field. */
            'generic' => [
                'heading'     => 'Data Tujuan',
                'label'       => 'Data Tujuan',
                'placeholder' => 'Isi sesuai keterangan produk',
                'hint'        => 'Isi sesuai keterangan produk di bawah. Periksa kembali sebelum melanjutkan — pesanan yang sudah diproses tidak bisa dibatalkan.',
            ],
        ],

        /* meta.type milik provider -> preset. type yang tidak terdaftar jatuh ke `generic`. */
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
