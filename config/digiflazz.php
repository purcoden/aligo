<?php

return [

    /*
    | Mode koneksi: development | production.
    |
    | Digiflazz membedakan mode lewat API Key (Development Key vs Production
    | Key) dan daftar IP whitelist, bukan lewat endpoint. Karena itu kredensial
    | kedua mode DIPISAH dan tidak pernah dicampur:
    |   - development -> DIGIFLAZZ_USERNAME / DIGIFLAZZ_API_KEY
    |   - production  -> DIGIFLAZZ_PROD_USERNAME / DIGIFLAZZ_PROD_API_KEY
    | Mode production juga ditolak klien kecuali DIGIFLAZZ_ALLOW_PRODUCTION=true.
    */
    'mode' => env('DIGIFLAZZ_MODE', 'development'),

    'allow_production' => (bool) env('DIGIFLAZZ_ALLOW_PRODUCTION', false),

    // Kunci tambahan khusus TRANSAKSI. Tetap false: fulfillment production terkunci.
    'allow_production_transactions' => (bool) env('DIGIFLAZZ_ALLOW_PRODUCTION_TRANSACTIONS', false),

    'base_url' => env('DIGIFLAZZ_BASE_URL', 'https://api.digiflazz.com/v1'),

    'credentials' => [
        'development' => [
            'username' => env('DIGIFLAZZ_USERNAME'),
            'api_key'  => env('DIGIFLAZZ_API_KEY'),
        ],
        'production' => [
            'username' => env('DIGIFLAZZ_PROD_USERNAME'),
            'api_key'  => env('DIGIFLAZZ_PROD_API_KEY'),
        ],
    ],

    /*
    | Kredensial khusus endpoint /price-list (read-only). Development Key ditolak
    | price-list (RC 41), jadi katalog boleh diambil dengan kredensial production
    | TANPA mengubah DIGIFLAZZ_MODE. Hanya price-list yang memakai ini; cek-saldo
    | tetap mengikuti 'mode'. Default 'mode' (ikut mode aktif).
    | Nilai: mode | production
    */
    'pricelist_credentials' => env('DIGIFLAZZ_PRICELIST_CREDENTIALS', 'mode'),

    /*
    | Fulfillment (pengiriman order) ke Digiflazz BELUM dibangun. Selama false,
    | SKU provider 'digiflazz' tampil & bisa dikelola di admin, tetapi tidak bisa
    | dibeli (dianggap "Habis") supaya tidak pernah salah dikirim ke VIP Reseller.
    */
    'fulfillment_enabled' => (bool) env('DIGIFLAZZ_FULFILLMENT_ENABLED', false),

    /*
    | Margin default SKU Digiflazz (hanya dipakai saat SKU BARU dibuat oleh sync
    | dan oleh digiflazz:apply-default-margin). Tidak memengaruhi VIPayment.
    | Admin bisa mengubah margin per layanan atau massal per kategori.
    */
    'default_margin' => [
        'type'  => env('DIGIFLAZZ_MARGIN_TYPE', 'percent'),
        'value' => (float) env('DIGIFLAZZ_MARGIN_VALUE', 10),
    ],

    // Pembulatan ke atas harga jual SKU Digiflazz (rupiah). 0/1 = tanpa pembulatan.
    // Terpisah dari vipayment.price_rounding agar harga VIPayment lama tidak berubah.
    'price_rounding' => (int) env('DIGIFLAZZ_PRICE_ROUNDING', 100),

    /*
    | Kebijakan margin nominal Rupiah bertingkat per kategori provider & rentang modal
    | (digiflazz:apply-pricing-policy).
    | Prioritas resolusi: sku_overrides -> brand_overrides -> provider_category_tiers
    |                     -> provider_category_rules -> fallback.
    | Biaya payment gateway Duitku dibebankan terpisah ke pelanggan di PaymentService::quote(),
    | sehingga TIDAK dimasukkan ulang ke harga jual produk (mencegah pembebanan ganda).
    | Seluruh harga dibulatkan ke atas kelipatan `price_rounding` (Rp100) dan dijaga >= modal + min_profit_rp.
    */
    'pricing_policy' => [
        'min_profit_rp' => 500,
        'small_nominal_max_sell_rp' => 10000,
        'small_nominal_min_profit_rp' => 1,

        'sku_overrides' => [
            // Pulsa mikro Telkomsel 2.000: modal Rp2.105 -> flat Rp800 + pembulatan Rp100 = Rp3.000
            'pre34880578' => ['type' => 'flat', 'value' => 800, 'tier' => 'pulsa_mikro'],
            // Valorant 475 VP: modal Rp52.060 -> flat Rp900 + pembulatan Rp100 = Rp53.000 (laba Rp940)
            'pre34881626' => ['type' => 'flat', 'value' => 900, 'tier' => 'valorant_kompetitif'],
            // Rekonsiliasi kompetitif Local vs VPS (> Rp10.000, min laba >= Rp500, bulat Rp100)
            'axdj1'       => ['type' => 'flat', 'value' => 900,  'tier' => 'reconcile_vps'],
            'axdss2'      => ['type' => 'flat', 'value' => 700,  'tier' => 'reconcile_vps'],
            'ff140'       => ['type' => 'flat', 'value' => 900,  'tier' => 'reconcile_vps'],
            'flash1'      => ['type' => 'flat', 'value' => 600,  'tier' => 'reconcile_vps'],
            'happy1'      => ['type' => 'flat', 'value' => 500,  'tier' => 'reconcile_vps'],
            'happy3'      => ['type' => 'flat', 'value' => 900,  'tier' => 'reconcile_vps'],
            'if2'         => ['type' => 'flat', 'value' => 900,  'tier' => 'reconcile_vps'],
            'if3g3d'      => ['type' => 'flat', 'value' => 900,  'tier' => 'reconcile_vps'],
            'kvision30d'  => ['type' => 'flat', 'value' => 600,  'tier' => 'reconcile_vps'],
            'pas20'       => ['type' => 'flat', 'value' => 600,  'tier' => 'reconcile_vps'],
            'pertagas20'  => ['type' => 'flat', 'value' => 600,  'tier' => 'reconcile_vps'],
            'pre34881378' => ['type' => 'flat', 'value' => 900,  'tier' => 'reconcile_vps'],
            'pre34881580' => ['type' => 'flat', 'value' => 900,  'tier' => 'reconcile_vps'],
            'pre34881581' => ['type' => 'flat', 'value' => 900,  'tier' => 'reconcile_vps'],
            'pre34882064' => ['type' => 'flat', 'value' => 900,  'tier' => 'reconcile_vps'],
            'pre37097170' => ['type' => 'flat', 'value' => 600,  'tier' => 'reconcile_vps'],
            'pre37097178' => ['type' => 'flat', 'value' => 600,  'tier' => 'reconcile_vps'],
            'pre37097184' => ['type' => 'flat', 'value' => 700,  'tier' => 'reconcile_vps'],
            'pre37097214' => ['type' => 'flat', 'value' => 600,  'tier' => 'reconcile_vps'],
            'pre37097218' => ['type' => 'flat', 'value' => 700,  'tier' => 'reconcile_vps'],
            'pre37097312' => ['type' => 'flat', 'value' => 1300, 'tier' => 'reconcile_vps'],
            'pre37097316' => ['type' => 'flat', 'value' => 900,  'tier' => 'reconcile_vps'],
            'pre37097320' => ['type' => 'flat', 'value' => 800,  'tier' => 'reconcile_vps'],
            'pre37097325' => ['type' => 'flat', 'value' => 700,  'tier' => 'reconcile_vps'],
            'pre37097326' => ['type' => 'flat', 'value' => 600,  'tier' => 'reconcile_vps'],
            'pre37097332' => ['type' => 'flat', 'value' => 700,  'tier' => 'reconcile_vps'],
            'pre37097333' => ['type' => 'flat', 'value' => 900,  'tier' => 'reconcile_vps'],
            'vax2'        => ['type' => 'flat', 'value' => 600,  'tier' => 'reconcile_vps'],
            // Optimasi nominal kecil (<= Rp10.000): menyamai VPS, margin > 0 (tidak rugi), bulat Rp100
            'pre34881570' => ['type' => 'flat', 'value' => 142, 'tier' => 'reconcile_vps_small'],
            'ff12'        => ['type' => 'flat', 'value' => 205, 'tier' => 'reconcile_vps_small'],
            'ml5'         => ['type' => 'flat', 'value' => 205, 'tier' => 'reconcile_vps_small'],
            'pre34881571' => ['type' => 'flat', 'value' => 189, 'tier' => 'reconcile_vps_small'],
            'pre34882060' => ['type' => 'flat', 'value' => 172, 'tier' => 'reconcile_vps_small'],
            'pre34882003' => ['type' => 'flat', 'value' => 284, 'tier' => 'reconcile_vps_small'],
            'pre34881572' => ['type' => 'flat', 'value' => 284, 'tier' => 'reconcile_vps_small'],
            'ml10'        => ['type' => 'flat', 'value' => 255, 'tier' => 'reconcile_vps_small'],
            'yellow1'     => ['type' => 'flat', 'value' => 300, 'tier' => 'reconcile_vps_small'],
            'ml12'        => ['type' => 'flat', 'value' => 350, 'tier' => 'reconcile_vps_small'],
            'pre34881573' => ['type' => 'flat', 'value' => 331, 'tier' => 'reconcile_vps_small'],
            'pre37097134' => ['type' => 'flat', 'value' => 407, 'tier' => 'reconcile_vps_small'],
            'pre34881634' => ['type' => 'flat', 'value' => 381, 'tier' => 'reconcile_vps_small'],
            'pre37097169' => ['type' => 'flat', 'value' => 369, 'tier' => 'reconcile_vps_small'],
            'pre34881574' => ['type' => 'flat', 'value' => 378, 'tier' => 'reconcile_vps_small'],
            'pre37097324' => ['type' => 'flat', 'value' => 325, 'tier' => 'reconcile_vps_small'],
            'pre37097213' => ['type' => 'flat', 'value' => 395, 'tier' => 'reconcile_vps_small'],
            'pre37097208' => ['type' => 'flat', 'value' => 395, 'tier' => 'reconcile_vps_small'],
            'pre37097124' => ['type' => 'flat', 'value' => 454, 'tier' => 'reconcile_vps_small'],
            'pre34881376' => ['type' => 'flat', 'value' => 495, 'tier' => 'reconcile_vps_small'],
            'pre37097125' => ['type' => 'flat', 'value' => 495, 'tier' => 'reconcile_vps_small'],
            'pas10'       => ['type' => 'flat', 'value' => 390, 'tier' => 'reconcile_vps_small'],
            'pre34883047' => ['type' => 'flat', 'value' => 245, 'tier' => 'reconcile_vps_small'],
        ],

        'brand_overrides' => [
            // Override spesifik per brand (case-insensitive) bila diperlukan
        ],

        // Margin nominal Rupiah bertingkat berdasarkan harga modal (price_basic <= max_cost).
        // `max_cost => null` berarti batas atas tak terbatas.
        'provider_category_tiers' => [
            'Games' => [
                ['max_cost' => 9999,   'type' => 'flat', 'value' => 500,  'tier' => 'game_tier_1'],
                ['max_cost' => 24999,  'type' => 'flat', 'value' => 1000, 'tier' => 'game_tier_2'],
                ['max_cost' => 49999,  'type' => 'flat', 'value' => 1500, 'tier' => 'game_tier_3'],
                ['max_cost' => 99999,  'type' => 'flat', 'value' => 1800, 'tier' => 'game_tier_4'],
                ['max_cost' => 249999, 'type' => 'flat', 'value' => 3000, 'tier' => 'game_tier_5'],
                ['max_cost' => 499999, 'type' => 'flat', 'value' => 5000, 'tier' => 'game_tier_6'],
                ['max_cost' => null,   'type' => 'flat', 'value' => 9000, 'tier' => 'game_tier_7'],
            ],
            'Pulsa' => [
                ['max_cost' => 9999,  'type' => 'flat', 'value' => 800,  'tier' => 'pulsa_tier_1'],
                ['max_cost' => 49999, 'type' => 'flat', 'value' => 1000, 'tier' => 'pulsa_tier_2'],
                ['max_cost' => 99999, 'type' => 'flat', 'value' => 1200, 'tier' => 'pulsa_tier_3'],
                ['max_cost' => null,  'type' => 'flat', 'value' => 1500, 'tier' => 'pulsa_tier_4'],
            ],
            'Data' => [
                ['max_cost' => 19999, 'type' => 'flat', 'value' => 1000, 'tier' => 'data_tier_1'],
                ['max_cost' => 49999, 'type' => 'flat', 'value' => 1500, 'tier' => 'data_tier_2'],
                ['max_cost' => 99999, 'type' => 'flat', 'value' => 2000, 'tier' => 'data_tier_3'],
                ['max_cost' => null,  'type' => 'flat', 'value' => 2500, 'tier' => 'data_tier_4'],
            ],
            'PLN' => [
                ['max_cost' => 49999,  'type' => 'flat', 'value' => 1000, 'tier' => 'pln_tier_1'],
                ['max_cost' => 199999, 'type' => 'flat', 'value' => 1500, 'tier' => 'pln_tier_2'],
                ['max_cost' => null,   'type' => 'flat', 'value' => 2000, 'tier' => 'pln_tier_3'],
            ],
            'E-Money' => [
                ['max_cost' => 49999, 'type' => 'flat', 'value' => 1000, 'tier' => 'ewallet_tier_1'],
                ['max_cost' => null,  'type' => 'flat', 'value' => 1500, 'tier' => 'ewallet_tier_2'],
            ],
            'Voucher' => [
                ['max_cost' => 24999, 'type' => 'flat', 'value' => 1000, 'tier' => 'voucher_tier_1'],
                ['max_cost' => 99999, 'type' => 'flat', 'value' => 1500, 'tier' => 'voucher_tier_2'],
                ['max_cost' => null,  'type' => 'flat', 'value' => 2500, 'tier' => 'voucher_tier_3'],
            ],
        ],

        'provider_category_rules' => [
            'TV'                 => ['type' => 'flat', 'value' => 1500, 'tier' => 'utilitas'],
            'Gas'                => ['type' => 'flat', 'value' => 1500, 'tier' => 'utilitas'],
            'Paket SMS & Telpon' => ['type' => 'flat', 'value' => 1000, 'tier' => 'utilitas'],
            'Aktivasi Voucher'   => ['type' => 'flat', 'value' => 1000, 'tier' => 'utilitas'],
            'Masa Aktif'         => ['type' => 'flat', 'value' => 1000, 'tier' => 'utilitas'],
        ],

        'fallback' => ['type' => 'flat', 'value' => 1500, 'tier' => 'default'],
    ],

    /*
    | Pemetaan nama kategori Digiflazz -> gambar LOKAL di public/assets (digiflazz:assign-category-images).
    | Hanya gambar yang benar-benar sesuai dengan produk. Kategori yang tidak ada di sini
    | (Aniimo, Heartopia, K-VISION dan GOL, Pertamina Gas) memang belum punya gambar lokal.
    */
    'category_images' => [
        'ARENA OF VALOR'      => 'assets/recovered/nesstatopup/products-blue/arena-of-valor.webp',
        'Blood Strike'        => 'assets/recovered/nesstatopup/products-blue/blood-strike.webp',
        'Call of Duty MOBILE' => 'assets/recovered/nesstatopup/products-blue/call-of-duty-mobile.webp',
        'Eggy Party'          => 'assets/recovered/nesstatopup/products-blue/eggy-party.webp',
        'FREE FIRE'           => 'assets/recovered/nesstatopup/products-blue/free-fire.webp',
        'GARENA'              => 'assets/recovered/nesstatopup/products-blue/garena-shell.webp',
        'Genshin Impact'      => 'assets/recovered/nesstatopup/products-blue/genshin-impact.webp',
        'Honkai Star Rail'    => 'assets/recovered/nesstatopup/products-blue/honkai-star-rail.webp',
        'Honor of Kings'      => 'assets/recovered/nesstatopup/products-blue/honor-of-kings-tp.webp',
        'MOBILE LEGENDS'      => 'assets/recovered/nesstatopup/products-blue/mobile-legends.webp',
        'Magic Chess'         => 'assets/recovered/nesstatopup/products-blue/magic-chess-go-go.webp',
        'POINT BLANK'         => 'assets/recovered/nesstatopup/products-blue/point-blank.webp',
        'PUBG MOBILE'         => 'assets/recovered/nesstatopup/products-blue/pubg-mobile-tp.webp',
        'Super Sus'           => 'assets/recovered/nesstatopup/products-blue/super-sus.webp',
        'Valorant'            => 'assets/recovered/nesstatopup/products-blue/valorant.webp',
        'Zepeto'              => 'assets/recovered/nesstatopup/products-blue/zepeto.webp',
        'MEGAXUS'             => 'assets/recovered/nesstatopup/products-blue/megaxus.webp',
        'AXIS'                => 'assets/recovered/nesstatopup/products-blue/axis.webp',
        'INDOSAT'             => 'assets/recovered/nesstatopup/products-blue/indosat.webp',
        'SMARTFREN'           => 'assets/topupgamez/products/smartfren.webp',
        'TELKOMSEL'           => 'assets/recovered/nesstatopup/products-blue/telkomsel.webp',
        'TRI'                 => 'assets/topupgamez/products/three.webp',
        'XL'                  => 'assets/recovered/nesstatopup/products-blue/xl.webp',
        'by.U'                => 'assets/topupgamez/products/byu.webp',
        'DANA'                => 'assets/recovered/nesstatopup/products-blue/dana.webp',
        'OVO'                 => 'assets/recovered/nesstatopup/products-blue/ovo.webp',
        'GO PAY'              => 'assets/recovered/nesstatopup/products-blue/gopay.webp',
        'SHOPEE PAY'          => 'assets/recovered/nesstatopup/products-blue/shopeepay.webp',
        'PLN'                 => 'assets/recovered/nesstatopup/products-blue/pln.webp',
        'Delta Force'         => 'assets/recovered/nesstatopup/products-blue/delta-force.webp',
        'FC Mobile'           => 'assets/recovered/nesstatopup/products-blue/ea-sports-fc-mobile.webp',
        'League of Legends Wild Rift' => 'assets/recovered/nesstatopup/products-blue/league-of-legends-wild-rift.webp',
        'Stumble Guys'        => 'assets/recovered/nesstatopup/products-blue/stumble-guys.webp',
        'Zenless Zone Zero'   => 'assets/recovered/nesstatopup/products-blue/zenless-zone-zero.webp',
        'ALFAMART VOUCHER'    => 'assets/recovered/nesstatopup/products-blue/alfamart-voucher.webp',
        'GOOGLE PLAY INDONESIA' => 'assets/recovered/nesstatopup/products-blue/googleplay-indonesia.webp',
        'INDOMARET'           => 'assets/recovered/nesstatopup/products-blue/indomaret.webp',
        'K-VISION dan GOL'    => 'assets/recovered/nesstatopup/products-blue/k-vision-dan-gol.webp',
        'LinkAja'             => 'assets/recovered/nesstatopup/products-blue/linkaja.webp',
        'Pertamina Gas'       => 'assets/recovered/nesstatopup/products-blue/pertamina-gas.webp',
        'Razer Gold'          => 'assets/recovered/nesstatopup/products-blue/razer-gold.webp',
        'SPOTIFY'             => 'assets/recovered/nesstatopup/products-blue/spotify.webp',
        'Steam Wallet (IDR)'  => 'assets/recovered/nesstatopup/products-blue/steam-wallet.webp',
        'Unipin Voucher'      => 'assets/recovered/nesstatopup/products-blue/unipin.webp',
        'Vidio'               => 'assets/recovered/nesstatopup/products-blue/vidio.webp',
    ],

    /*
    | Klasifikasi Filter Katalog storefront (Semua | Game | Pulsa | Lainnya).
    |  - Game   : semua kategori kind=game + voucher game (brand di game_voucher_brands).
    |  - Pulsa  : pulsa dan paket data operator seluler (kategori provider di pulsa_provider_categories).
    |  - Lainnya: e-wallet, token listrik/PLN, TV, gas, voucher digital, dan prepaid lain.
    */
    'catalog_filters' => [
        'pulsa_provider_categories' => ['Pulsa', 'Paket SMS & Telpon', 'Masa Aktif', 'Aktivasi Voucher'],
        'data_provider_categories'  => ['Data'],
        'game_voucher_brands' => ['MEGAXUS'],
    ],

    /*
    | Pemetaan jenis input "Data Tujuan" (service_categories.input_type) dan
    | normalisasi `customer_no` ke Digiflazz.
    |  - brands: override per nama kategori/brand (case-insensitive).
    |  - provider_categories: fallback berdasarkan `category` di price-list Digiflazz.
    */
    'category_input_types' => [
        'brands' => [
            'MOBILE LEGENDS'       => 'game_id_zone',
            'Magic Chess'          => 'game_id_zone',
            'Genshin Impact'       => 'game_id_server',
            'Honkai Star Rail'     => 'game_id_server',
            'Eggy Party'           => 'game_id',
            'Super Sus'            => 'game_id',
            'FREE FIRE'            => 'game_id',
            'Valorant'             => 'game_id',
            'League of Legends PC' => 'game_id',
            'Zepeto'               => 'game_id',
            'Aniimo'               => 'game_id',
            'Heartopia'            => 'game_id',
            'MEGAXUS'              => 'voucher_no_target',
            'XL'                   => 'phone',
            'PLN'                  => 'pln',
            'K-VISION dan GOL'     => 'customer_id',
            'Pertamina Gas'        => 'customer_id',
        ],
        'provider_categories' => [
            'Pulsa'              => 'phone',
            'Data'               => 'phone',
            'E-Money'            => 'phone',
            'Paket SMS & Telpon' => 'phone',
            'Masa Aktif'         => 'phone',
            'Aktivasi Voucher'   => 'phone',
            'PLN'                => 'pln',
            'TV'                 => 'customer_id',
            'Gas'                => 'customer_id',
            'Voucher'            => 'voucher_no_target',
            'Games'              => 'game_id',
        ],
    ],

    /*
    | Kategori yang BELUM punya gambar lokal. Letakkan file gambar yang sah di path ini lalu jalankan
    | `php artisan digiflazz:assign-category-images --apply`; selama file belum ada, kategori tetap
    | memakai tampilan cadangan. Tidak ada gambar yang diunduh otomatis dari situs mana pun.
    */
    'category_images_pending' => [
        'Aniimo'           => 'assets/topup/games/aniimo.webp',
        'Heartopia'        => 'assets/topup/games/heartopia.webp',
        'PLN'              => 'assets/topup/vouchers/pln.webp',
        'K-VISION dan GOL' => 'assets/topup/vouchers/k-vision.webp',
        'Pertamina Gas'    => 'assets/topup/vouchers/pertamina-gas.webp',
    ],

    // Sinkronisasi ditolak bila jumlah produk valid dari provider < rasio x jumlah SKU yang sudah dikenal
    // (indikasi respons tidak lengkap). Berlaku bila SKU dikenal >= 20.
    'sync_min_ratio' => (float) env('DIGIFLAZZ_SYNC_MIN_RATIO', 0.5),

    // Secret webhook (HMAC-SHA1 header X-Hub-Signature). Dipakai di fase webhook.
    'webhook_secret' => env('DIGIFLAZZ_WEBHOOK_SECRET'),

    'timeout' => (int) env('DIGIFLAZZ_TIMEOUT', 30),

    // Opsional: path CA bundle bila PHP lokal (Windows) tidak punya. TLS tetap diverifikasi.
    'ca_bundle' => env('DIGIFLAZZ_CA_BUNDLE'),

    // Retry hanya untuk request baca (cek-saldo, price-list); tidak untuk transaksi.
    'retry_times' => (int) env('DIGIFLAZZ_RETRY_TIMES', 2),
    'retry_sleep_ms' => (int) env('DIGIFLAZZ_RETRY_SLEEP_MS', 500),

    /*
    | Batas resmi price-list (RC 83): semua produk/kategori/brand/type hanya
    | boleh 1x per 5 menit. Hasil di-cache di store `file` selama waktu ini.
    */
    'pricelist_cache_seconds' => (int) env('DIGIFLAZZ_PRICELIST_CACHE_SECONDS', 300),
];
