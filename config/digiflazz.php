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
    | Kebijakan margin kompetitif per brand / kategori provider (digiflazz:apply-pricing-policy).
    | Prioritas resolusi: sku_overrides -> brand_overrides -> provider_category_rules -> fallback.
    | Seluruh harga dibulatkan ke atas kelipatan `price_rounding` (Rp100) dan dijaga >= modal + min_profit_rp.
    */
    'pricing_policy' => [
        'min_profit_rp' => 200,

        'sku_overrides' => [
            // Pulsa mikro Telkomsel 2.000: modal Rp2.105 -> flat Rp800 + pembulatan Rp100 = Rp3.000 (laba Rp895 / 42,52%)
            'pre34880578' => ['type' => 'flat', 'value' => 800, 'tier' => 'pulsa_mikro'],
        ],

        'brand_overrides' => [
            // Override spesifik per brand (case-insensitive)
            'Valorant'           => ['type' => 'percent', 'value' => 7.0,  'tier' => 'valorant'],
            'Steam Wallet (IDR)' => ['type' => 'percent', 'value' => 5.0,  'tier' => 'steam_wallet'],

            // Game populer (target 7-9% -> 8%)
            'MOBILE LEGENDS'              => ['type' => 'percent', 'value' => 8.0, 'tier' => 'game_populer'],
            'FREE FIRE'                   => ['type' => 'percent', 'value' => 8.0, 'tier' => 'game_populer'],
            'PUBG MOBILE'                 => ['type' => 'percent', 'value' => 8.0, 'tier' => 'game_populer'],
            'Genshin Impact'              => ['type' => 'percent', 'value' => 8.0, 'tier' => 'game_populer'],
            'Honkai Star Rail'            => ['type' => 'percent', 'value' => 8.0, 'tier' => 'game_populer'],
            'Honor of Kings'              => ['type' => 'percent', 'value' => 8.0, 'tier' => 'game_populer'],
            'Call of Duty MOBILE'         => ['type' => 'percent', 'value' => 8.0, 'tier' => 'game_populer'],
            'Magic Chess'                 => ['type' => 'percent', 'value' => 8.0, 'tier' => 'game_populer'],
            'GARENA'                      => ['type' => 'percent', 'value' => 8.0, 'tier' => 'game_populer'],
            'FC Mobile'                   => ['type' => 'percent', 'value' => 8.0, 'tier' => 'game_populer'],
            'Delta Force'                 => ['type' => 'percent', 'value' => 8.0, 'tier' => 'game_populer'],
            'Zenless Zone Zero'           => ['type' => 'percent', 'value' => 8.0, 'tier' => 'game_populer'],
            'League of Legends Wild Rift' => ['type' => 'percent', 'value' => 8.0, 'tier' => 'game_populer'],
        ],

        'provider_category_rules' => [
            'Games'              => ['type' => 'percent', 'value' => 9.5,  'tier' => 'game_lainnya'],
            'E-Money'            => ['type' => 'flat',    'value' => 2000, 'tier' => 'ewallet'],
            'Pulsa'              => ['type' => 'flat',    'value' => 1500, 'tier' => 'pulsa'],
            'Data'               => ['type' => 'percent', 'value' => 6.0,  'tier' => 'paket_data'],
            'Voucher'            => ['type' => 'percent', 'value' => 7.0,  'tier' => 'voucher'],
            'PLN'                => ['type' => 'percent', 'value' => 3.0,  'tier' => 'utilitas'],
            'TV'                 => ['type' => 'percent', 'value' => 3.0,  'tier' => 'utilitas'],
            'Gas'                => ['type' => 'percent', 'value' => 3.0,  'tier' => 'utilitas'],
            'Paket SMS & Telpon' => ['type' => 'percent', 'value' => 5.0,  'tier' => 'utilitas'],
            'Aktivasi Voucher'   => ['type' => 'percent', 'value' => 5.0,  'tier' => 'utilitas'],
            'Masa Aktif'         => ['type' => 'percent', 'value' => 5.0,  'tier' => 'utilitas'],
        ],

        'fallback' => ['type' => 'percent', 'value' => 10.0, 'tier' => 'default'],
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
        'pulsa_provider_categories' => ['Pulsa', 'Data', 'Paket SMS & Telpon', 'Masa Aktif', 'Aktivasi Voucher'],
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
