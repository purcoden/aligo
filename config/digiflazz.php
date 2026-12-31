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
    | SKU Pascabayar PLN di Digiflazz Buyer Dashboard (default: post816850).
    */
    'pln_postpaid_sku' => env('DIGIFLAZZ_PLN_POSTPAID_SKU', 'post816850'),

    /*
    | Guard staging untuk SKU baru dari Digiflazz.
    | Selama false (default aman), SKU yang baru pertama kali masuk dari
    | digiflazz:sync-catalog dibuat nonaktif (meta.manual_deactivated = pending_approval)
    | sehingga cron sinkronisasi tidak otomatis menayangkan kandidat HOLD/belum terverifikasi.
    */
    'auto_activate_new_skus' => (bool) env('DIGIFLAZZ_AUTO_ACTIVATE_NEW_SKUS', false),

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
        'small_nominal_max_cost_rp' => 10000,
        'small_nominal_cost_min_profit_rp' => 200,
        'small_nominal_max_sell_rp' => 10000,
        'small_nominal_min_profit_rp' => 1,

        'sku_overrides' => [
            // Pulsa mikro Telkomsel 2.000: modal Rp2.105 -> flat Rp800 + pembulatan Rp100 = Rp3.000
            'pre34880578' => ['type' => 'flat', 'value' => 800, 'tier' => 'pulsa_mikro'],
            // Valorant 475 VP: modal Rp50.388 -> flat Rp900 + pembulatan Rp100 = Rp51.300 (kompetitif)
            'pre34881626' => ['type' => 'flat', 'value' => 900, 'tier' => 'valorant_kompetitif'],
            // Override kompetitif khusus di bawah tier kategori (> Rp10.000, min laba >= Rp500, bulat Rp100)
            'kvision30d'  => ['type' => 'flat', 'value' => 600, 'tier' => 'reconcile_vps'],
            'pre34883331' => ['type' => 'flat', 'value' => 500, 'tier' => 'reconcile_vps'],
            'pre37097170' => ['type' => 'flat', 'value' => 600, 'tier' => 'reconcile_vps'],
            'pre37097178' => ['type' => 'flat', 'value' => 600, 'tier' => 'reconcile_vps'],
            'pre37097214' => ['type' => 'flat', 'value' => 600, 'tier' => 'reconcile_vps'],
            'vax2'        => ['type' => 'flat', 'value' => 600, 'tier' => 'reconcile_vps'],
            // High-value Games (> Rp1.000.000) terverifikasi masih Rp99k-Rp238k lebih murah dari kompetitor
            'pre34881407' => ['type' => 'flat', 'value' => 10000, 'tier' => 'high_value_competitive'],
            'pre34882098' => ['type' => 'flat', 'value' => 10000, 'tier' => 'high_value_competitive'],
            'pre37097143' => ['type' => 'flat', 'value' => 10000, 'tier' => 'high_value_competitive'],
            'pre37097133' => ['type' => 'flat', 'value' => 10000, 'tier' => 'high_value_competitive'],
            'pre34881619' => ['type' => 'flat', 'value' => 10000, 'tier' => 'high_value_competitive'],
            'pre34881625' => ['type' => 'flat', 'value' => 10000, 'tier' => 'high_value_competitive'],
            // Pengecualian SKU mikro (modal <= Rp10.000, margin ringan >= Rp142, bulat Rp100)
            'pre34881570' => ['type' => 'flat', 'value' => 142, 'tier' => 'reconcile_vps_small'],
            'ff12'        => ['type' => 'flat', 'value' => 205, 'tier' => 'reconcile_vps_small'],
            'ml5'         => ['type' => 'flat', 'value' => 205, 'tier' => 'reconcile_vps_small'],
            'pre34881571' => ['type' => 'flat', 'value' => 189, 'tier' => 'reconcile_vps_small'],
            'pre34882060' => ['type' => 'flat', 'value' => 172, 'tier' => 'reconcile_vps_small'],
            'pre34883047' => ['type' => 'flat', 'value' => 245, 'tier' => 'reconcile_vps_small'],
        ],

        'brand_overrides' => [
            // Override spesifik per brand (case-insensitive) bila diperlukan
        ],

        // Strategi harga global kompetitif berdasarkan harga modal (price_basic <= max_cost).
        // - Modal Rp1 - Rp10.000: margin ringan mulai Rp200 (pembulatan Rp100 ke atas).
        // - Modal > Rp10.000: minimum keuntungan Rp500, bertingkat wajar & kompetitif.
        'provider_category_tiers' => [
            'Games' => [
                ['max_cost' => 5000,   'type' => 'flat', 'value' => 200,  'tier' => 'game_small_1'],
                ['max_cost' => 10000,  'type' => 'flat', 'value' => 300,  'tier' => 'game_small_2'],
                ['max_cost' => 24999,  'type' => 'flat', 'value' => 700,  'tier' => 'game_tier_2'],
                ['max_cost' => 49999,  'type' => 'flat', 'value' => 1000, 'tier' => 'game_tier_3'],
                ['max_cost' => 99999,  'type' => 'flat', 'value' => 1200, 'tier' => 'game_tier_4'],
                ['max_cost' => 249999, 'type' => 'flat', 'value' => 2000, 'tier' => 'game_tier_5'],
                ['max_cost' => 499999,  'type' => 'flat', 'value' => 3000, 'tier' => 'game_tier_6'],
                ['max_cost' => 1000000, 'type' => 'flat', 'value' => 5000, 'tier' => 'game_tier_7'],
                ['max_cost' => null,    'type' => 'flat', 'value' => 8000, 'tier' => 'game_tier_8'],
            ],
            'Pulsa' => [
                ['max_cost' => 5000,  'type' => 'flat', 'value' => 400,  'tier' => 'pulsa_small_1'],
                ['max_cost' => 10000, 'type' => 'flat', 'value' => 500,  'tier' => 'pulsa_small_2'],
                ['max_cost' => 49999, 'type' => 'flat', 'value' => 700,  'tier' => 'pulsa_tier_2'],
                ['max_cost' => 99999, 'type' => 'flat', 'value' => 900,  'tier' => 'pulsa_tier_3'],
                ['max_cost' => null,  'type' => 'flat', 'value' => 1200, 'tier' => 'pulsa_tier_4'],
            ],
            'Data' => [
                ['max_cost' => 10000, 'type' => 'flat', 'value' => 300,  'tier' => 'data_small'],
                ['max_cost' => 19999, 'type' => 'flat', 'value' => 700,  'tier' => 'data_tier_1'],
                ['max_cost' => 49999, 'type' => 'flat', 'value' => 1000, 'tier' => 'data_tier_2'],
                ['max_cost' => 99999, 'type' => 'flat', 'value' => 1500, 'tier' => 'data_tier_3'],
                ['max_cost' => null,  'type' => 'flat', 'value' => 2000, 'tier' => 'data_tier_4'],
            ],
            'PLN' => [
                ['max_cost' => 10000,  'type' => 'flat', 'value' => 250,  'tier' => 'pln_small'],
                ['max_cost' => 49999,  'type' => 'flat', 'value' => 700,  'tier' => 'pln_tier_1'],
                ['max_cost' => 199999, 'type' => 'flat', 'value' => 1000, 'tier' => 'pln_tier_2'],
                ['max_cost' => null,   'type' => 'flat', 'value' => 1500, 'tier' => 'pln_tier_3'],
            ],
            'E-Money' => [
                ['max_cost' => 10000, 'type' => 'flat', 'value' => 300,  'tier' => 'ewallet_small'],
                ['max_cost' => 49999, 'type' => 'flat', 'value' => 700,  'tier' => 'ewallet_tier_1'],
                ['max_cost' => null,  'type' => 'flat', 'value' => 1000, 'tier' => 'ewallet_tier_2'],
            ],
            'Voucher' => [
                ['max_cost' => 10000, 'type' => 'flat', 'value' => 300,  'tier' => 'voucher_small'],
                ['max_cost' => 24999, 'type' => 'flat', 'value' => 700,  'tier' => 'voucher_tier_1'],
                ['max_cost' => 99999, 'type' => 'flat', 'value' => 1000, 'tier' => 'voucher_tier_2'],
                ['max_cost' => null,  'type' => 'flat', 'value' => 1500, 'tier' => 'voucher_tier_3'],
            ],
            'TV' => [
                ['max_cost' => 10000, 'type' => 'flat', 'value' => 300,  'tier' => 'utilitas_small'],
                ['max_cost' => 49999, 'type' => 'flat', 'value' => 700,  'tier' => 'utilitas_tier_1'],
                ['max_cost' => null,  'type' => 'flat', 'value' => 1000, 'tier' => 'utilitas_tier_2'],
            ],
            'Paket SMS & Telpon' => [
                ['max_cost' => 10000, 'type' => 'flat', 'value' => 300,  'tier' => 'utilitas_small'],
                ['max_cost' => 49999, 'type' => 'flat', 'value' => 700,  'tier' => 'utilitas_tier_1'],
                ['max_cost' => null,  'type' => 'flat', 'value' => 1000, 'tier' => 'utilitas_tier_2'],
            ],
            'Aktivasi Voucher' => [
                ['max_cost' => 10000, 'type' => 'flat', 'value' => 300,  'tier' => 'utilitas_small'],
                ['max_cost' => 49999, 'type' => 'flat', 'value' => 700,  'tier' => 'utilitas_tier_1'],
                ['max_cost' => null,  'type' => 'flat', 'value' => 1000, 'tier' => 'utilitas_tier_2'],
            ],
            'Masa Aktif' => [
                ['max_cost' => 10000, 'type' => 'flat', 'value' => 300,  'tier' => 'utilitas_small'],
                ['max_cost' => 49999, 'type' => 'flat', 'value' => 700,  'tier' => 'utilitas_tier_1'],
                ['max_cost' => null,  'type' => 'flat', 'value' => 1000, 'tier' => 'utilitas_tier_2'],
            ],
        ],

        'provider_category_rules' => [
            'Gas' => ['type' => 'flat', 'value' => 1000, 'tier' => 'utilitas'],
        ],

        'fallback' => ['type' => 'flat', 'value' => 1000, 'tier' => 'default'],
    ],

    /*
    | Pemetaan nama kategori Digiflazz -> gambar LOKAL di public/assets (digiflazz:assign-category-images).
    | Hanya gambar yang benar-benar sesuai dengan produk. Kategori yang tidak ada di sini
    | (Aniimo, Heartopia, K-VISION dan GOL, Pertamina Gas) memang belum punya gambar lokal.
    */
    'category_images' => [
        'ARENA OF VALOR'      => 'assets/aligo/products/arena-of-valor.webp',
        'Blood Strike'        => 'assets/aligo/products/blood-strike.webp',
        'Call of Duty MOBILE' => 'assets/aligo/products/call-of-duty-mobile.webp',
        'Eggy Party'          => 'assets/aligo/products/eggy-party.webp',
        'FREE FIRE'           => 'assets/aligo/products/free-fire.webp',
        'GARENA'              => 'assets/aligo/products/garena-shell.webp',
        'Genshin Impact'      => 'assets/aligo/products/genshin-impact.webp',
        'Honkai Star Rail'    => 'assets/aligo/products/honkai-star-rail.webp',
        'Honor of Kings'      => 'assets/aligo/products/honor-of-kings-tp.webp',
        'MOBILE LEGENDS'      => 'assets/aligo/products/mobile-legends.webp',
        'Magic Chess'         => 'assets/aligo/products/magic-chess-go-go.webp',
        'POINT BLANK'         => 'assets/images/catalog/point-blank.webp',
        'PUBG MOBILE'         => 'assets/aligo/products/pubg-mobile-tp.webp',
        'Super Sus'           => 'assets/aligo/products/super-sus.webp',
        'Valorant'            => 'assets/aligo/products/valorant.webp',
        'Zepeto'              => 'assets/images/catalog/zepeto.webp',
        'MEGAXUS'             => 'assets/aligo/products/megaxus.webp',
        'AXIS'                => 'assets/aligo/products/axis.webp',
        'INDOSAT'             => 'assets/aligo/products/indosat.webp',
        'SMARTFREN'           => 'assets/aligo/catalog/smartfren.webp',
        'TELKOMSEL'           => 'assets/aligo/products/telkomsel.webp',
        'TRI'                 => 'assets/aligo/catalog/three.webp',
        'XL'                  => 'assets/aligo/products/xl.webp',
        'by.U'                => 'assets/aligo/catalog/byu.webp',
        'DANA'                => 'assets/aligo/products/dana.webp',
        'OVO'                 => 'assets/aligo/products/ovo.webp',
        'GO PAY'              => 'assets/aligo/products/gopay.webp',
        'SHOPEE PAY'          => 'assets/aligo/products/shopeepay.webp',
        'PLN'                 => 'assets/aligo/products/pln.webp',
        'Delta Force'         => 'assets/aligo/products/delta-force.webp',
        'FC Mobile'           => 'assets/aligo/products/ea-sports-fc-mobile.webp',
        'League of Legends Wild Rift' => 'assets/aligo/products/league-of-legends-wild-rift.webp',
        'Stumble Guys'        => 'assets/aligo/products/stumble-guys.webp',
        'Zenless Zone Zero'   => 'assets/aligo/products/zenless-zone-zero.webp',
        'ALFAMART VOUCHER'    => 'assets/aligo/products/alfamart-voucher.webp',
        'GOOGLE PLAY INDONESIA' => 'assets/aligo/products/googleplay-indonesia.webp',
        'INDOMARET'           => 'assets/aligo/products/indomaret.webp',
        'K-VISION dan GOL'    => 'assets/aligo/products/k-vision-dan-gol.webp',
        'LinkAja'             => 'assets/aligo/products/linkaja.webp',
        'Pertamina Gas'       => 'assets/aligo/products/pertamina-gas.webp',
        'Razer Gold'          => 'assets/aligo/products/razer-gold.webp',
        'SPOTIFY'             => 'assets/aligo/products/spotify.webp',
        'Steam Wallet (IDR)'  => 'assets/aligo/products/steam-wallet.webp',
        'Unipin Voucher'      => 'assets/aligo/products/unipin.webp',
        'Vidio'               => 'assets/aligo/products/vidio.webp',
        'Wuthering Waves'     => 'assets/aligo/products/wuthering-waves.webp',
        'Arena Breakout'      => 'assets/aligo/products/arena-breakout.webp',
        'Honkai Impact 3'     => 'assets/aligo/products/honkai-impact-3.webp',
        'Ragnarok Origin'     => 'assets/aligo/products/ragnarok-origin.webp',
        'Free Fire Max'       => 'assets/aligo/products/free-fire-max.webp',
        'Growtopia'           => 'assets/aligo/products/growtopia.webp',
        'Marvel Rivals'       => 'assets/aligo/products/marvel-rivals.webp',
        'Sausage Man'         => 'assets/aligo/products/sausage-man.webp',
        'League of Legends PC' => 'assets/aligo/products/league-of-legends-pc.webp',
        'Whiteout Survival Frost Star' => 'assets/aligo/products/whiteout-survival-frost-star-v2.webp',
        // Batch 1-3 — 43 Brand Game Baru PASS Terverifikasi QC & Uploaded R2
        // (Rainbow Six Mobile dikeluarkan permanen: EOS 15 Jan 2027)
        'Age of Empires Mobile'        => 'assets/images/catalog/age-of-empires-mobile.webp',
        'Aniimo'                       => 'assets/images/catalog/aniimo.webp',
        'AU2 MOBILE'                   => 'assets/images/catalog/au2-mobile.webp',
        'Bleach Soul Resonance'        => 'assets/images/catalog/bleach-soul-resonance.webp',
        'Crystal of Atlan'             => 'assets/images/catalog/crystal-of-atlan.webp',
        'Dragon Nest M Classic'        => 'assets/images/catalog/dragon-nest-m-classic.webp',
        'Dragon Raja SEA'              => 'assets/images/catalog/dragon-raja-sea.webp',
        'Duet Night Abyss'             => 'assets/images/catalog/duet-night-abyss.webp',
        'Farlight 84'                  => 'assets/images/catalog/farlight-84.webp',
        'Football Master 2'            => 'assets/images/catalog/football-master-2.webp',
        'Ghost Story'                  => 'assets/images/catalog/ghost-story.webp',
        'Guns of Glory'                => 'assets/images/catalog/guns-of-glory.webp',
        'Haikyu Fly High'              => 'assets/images/catalog/haikyu-fly-high.webp',
        'Harry Potter Magic Awakened'  => 'assets/images/catalog/harry-potter-magic-awakened.webp',
        'Heaven Burns Red'             => 'assets/images/catalog/heaven-burns-red.webp',
        'Heroes Evolved'               => 'assets/images/catalog/heroes-evolved.webp',
        'Identity V'                   => 'assets/images/catalog/identity-v.webp',
        'King of Avalon'               => 'assets/images/catalog/king-of-avalon.webp',
        'Kings Choice'                 => 'assets/images/catalog/kings-choice.webp',
        'Laplace M'                    => 'assets/images/catalog/laplace-m.webp',
        'LifeAfter Credits'            => 'assets/images/catalog/lifeafter-credits.webp',
        'Lineage2M'                    => 'assets/images/catalog/lineage2m.webp',
        'Lords Mobile'                 => 'assets/images/catalog/lords-mobile.webp',
        'Monster Hunter Outlanders'    => 'assets/images/catalog/monster-hunter-outlanders.webp',
        'Moonlight Blade M'            => 'assets/images/catalog/moonlight-blade-m.webp',
        'MU ORIGIN 3'                  => 'assets/images/catalog/mu-origin-3.webp',
        'NBA Infinite'                 => 'assets/images/catalog/nba-infinite.webp',
        'Octopath Traveler'            => 'assets/images/catalog/octopath-traveler.webp',
        'One Punch Man'                => 'assets/images/catalog/one-punch-man.webp',
        'Petit Planet'                 => 'assets/images/catalog/petit-planet.webp',
        'PUBG New State Mobile'        => 'assets/images/catalog/pubg-new-state-mobile.webp',
        'Ragnarok M Classic'           => 'assets/images/catalog/ragnarok-m-classic.webp',
        'Ragnarok Twilight'            => 'assets/images/catalog/ragnarok-twilight.webp',
        'Revelation Infinite Journey'  => 'assets/images/catalog/revelation-infinite-journey.webp',
        'Snowbreak Containment Zone'   => 'assets/images/catalog/snowbreak-containment-zone.webp',
        'Soul Land New World'          => 'assets/images/catalog/soul-land-new-world.webp',
        'Speed Drifters'               => 'assets/images/catalog/speed-drifters.webp',
        'State of Survival'            => 'assets/images/catalog/state-of-survival.webp',
        'Sword of Justice'             => 'assets/images/catalog/sword-of-justice.webp',
        'The Ants Underground Kingdom' => 'assets/images/catalog/the-ants-underground-kingdom.webp',
        'Tomb Busters'                 => 'assets/images/catalog/tomb-busters.webp',
        'Watcher of Realms'            => 'assets/images/catalog/watcher-of-realms.webp',
        'Where Winds Meet'             => 'assets/images/catalog/where-winds-meet.webp',
        // Wave 2 Batch 1 — 4 Brand Game Baru APPROVED (33 SKU; Local QA, belum R2/Production)
        'Crossfire'                    => 'assets/images/catalog/crossfire.webp',
        'Gangstar Mirage City'         => 'assets/images/catalog/gangstar-mirage-city.webp',
        'Heartopia'                    => 'assets/images/catalog/heartopia.webp',
        'Legends of Runeterra'         => 'assets/images/catalog/legends-of-runeterra.webp',
        // Batch 1 Katalog Internasional per Negara Tujuan (MY / TH / SG / JP) — 15 hero artwork unik standar Production V2 (1005x1350 + thumb 320x430)
        'Mobile Legends (Malaysia)'              => 'assets/images/catalog/mobile-legends-malaysia.webp',
        'Mobile Legends (Singapore)'             => 'assets/images/catalog/mobile-legends-singapore.webp',
        'Mobile Legends (Thailand)'              => 'assets/images/catalog/mobile-legends-thailand.webp',
        'Mobile Legends (Japan)'                 => 'assets/images/catalog/mobile-legends-japan.webp',
        'PUBG Mobile (Malaysia)'                 => 'assets/images/catalog/pubg-mobile-malaysia.webp',
        'PUBG Mobile (Thailand)'                 => 'assets/images/catalog/pubg-mobile-thailand.webp',
        'PUBG Mobile (Singapore)'                => 'assets/images/catalog/pubg-mobile-singapore.webp',
        'Free Fire (Malaysia)'                   => 'assets/images/catalog/free-fire-malaysia.webp',
        'Free Fire (Singapore)'                  => 'assets/images/catalog/free-fire-singapore.webp',
        'Free Fire (Thailand)'                   => 'assets/images/catalog/free-fire-thailand.webp',
        'Magic Chess (Malaysia)'                 => 'assets/images/catalog/magic-chess-malaysia.webp',
        'Valorant (Malaysia)'                    => 'assets/images/catalog/valorant-malaysia.webp',
        'Valorant (Singapore)'                   => 'assets/images/catalog/valorant-singapore.webp',
        'Valorant (Thailand)'                    => 'assets/images/catalog/valorant-thailand.webp',
        'League of Legends Wild Rift (Malaysia)' => 'assets/images/catalog/league-of-legends-wild-rift-malaysia.webp',
        // Batch 2 Katalog Internasional — Delta Force Garena (Malaysia) (7 SKU APPROVED)
        'Delta Force Garena (Malaysia)'          => 'assets/images/catalog/delta-force-garena-malaysia.webp',
    ],

    /*
    | Klasifikasi Filter Katalog storefront (Semua | Game | Pulsa | Lainnya).
    |  - Game   : semua kategori kind=game + voucher game (brand di game_voucher_brands).
    |  - Pulsa  : pulsa dan paket data operator seluler (kategori provider di pulsa_provider_categories).
    |  - Lainnya: e-wallet, token listrik/PLN, TV, gas, voucher digital, dan prepaid lain.
    */
    'catalog_filters' => [
        'pulsa_provider_categories'      => ['Pulsa', 'Masa Aktif', 'Aktivasi Voucher'],
        'data_provider_categories'       => ['Data'],
        'telpon_sms_provider_categories' => ['Paket SMS & Telpon'],
        'game_voucher_brands'            => ['MEGAXUS'],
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
            'Wuthering Waves'      => 'game_id_server',
            'Ragnarok Origin'      => 'game_id_server',
            'Arena Breakout'       => 'game_id',
            'Honkai Impact 3'      => 'game_id',
            'Free Fire Max'        => 'game_id',
            'Growtopia'            => 'game_id',
            'Whiteout Survival Frost Star' => 'game_id',
            'Marvel Rivals'        => 'game_id',
            'Sausage Man'          => 'game_id',
            'Zepeto'               => 'game_username',
            'Aniimo'               => 'game_id',
            'Crystal of Atlan'     => 'game_id',
            // Wave 2 Batch 1 — 4 Brand Game Baru APPROVED (33 SKU)
            'Crossfire'            => 'game_id',
            'Heartopia'            => 'game_id_server',
            'Gangstar Mirage City' => 'game_id_server',
            'Legends of Runeterra' => 'game_id',
            // Batch 1 Katalog Internasional per Negara Tujuan (MY / TH / SG / JP) — tanpa kategori Global
            'Mobile Legends (Malaysia)'              => 'game_id_zone',
            'Mobile Legends (Singapore)'             => 'game_id_zone',
            'Mobile Legends (Thailand)'              => 'game_id_zone',
            'Mobile Legends (Japan)'                 => 'game_id_zone',
            'PUBG Mobile (Malaysia)'                 => 'game_id',
            'PUBG Mobile (Thailand)'                 => 'game_id',
            'PUBG Mobile (Singapore)'                => 'game_id',
            'Free Fire (Malaysia)'                   => 'game_id',
            'Free Fire (Singapore)'                  => 'game_id',
            'Free Fire (Thailand)'                   => 'game_id',
            'Magic Chess (Malaysia)'                 => 'game_id_zone',
            'Valorant (Malaysia)'                    => 'game_id',
            'Valorant (Singapore)'                   => 'game_id',
            'Valorant (Thailand)'                    => 'game_id',
            'League of Legends Wild Rift (Malaysia)' => 'game_id',
            // Batch 2 Katalog Internasional — Delta Force Garena (Malaysia) (Garena MY UID)
            'Delta Force Garena (Malaysia)'          => 'game_id',
            // Batch 3 — Brand PASS Terverifikasi (Server Dropdown, Server Text, Zone; Rainbow Six Mobile dikeluarkan: EOS 15 Jan 2027)
            'Identity V'                   => 'game_id_server',
            'Harry Potter Magic Awakened'  => 'game_id_server',
            'Snowbreak Containment Zone'   => 'game_id_server',
            'Duet Night Abyss'             => 'game_id_server',
            'Age of Empires Mobile'        => 'game_id_server_text',
            'Dragon Nest M Classic'        => 'game_id_server_text',
            'Heroes Evolved'               => 'game_id_server_text',
            'LifeAfter Credits'            => 'game_id_server_text',
            'Lineage2M'                    => 'game_id_server_text',
            'NBA Infinite'                 => 'game_id_server_text',
            'Octopath Traveler'            => 'game_id_server_text',
            'One Punch Man'                => 'game_id_server_text',
            'Petit Planet'                 => 'game_id_server_text',
            'Sword of Justice'             => 'game_id_server_text',
            'The Ants Underground Kingdom' => 'game_id_server_text',
            'Watcher of Realms'            => 'game_id_zone',
            'MEGAXUS'              => 'voucher_no_target',
            'XL'                   => 'phone',
            'PLN'                  => 'pln',
            'Telegram'             => 'telegram_username',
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
            'Bundling'           => 'phone',
            'Media Sosial'       => 'telegram_username',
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
    | Produk yang dikeluarkan permanen dari katalog ALIGO.
    | Sinkronisasi Digiflazz (DigiflazzCatalogSync) TIDAK pernah membuat SKU/kategori
    | ini dalam kondisi aktif maupun mengaktifkannya kembali, sambil tetap menjaga
    | record & histori transaksi lama.
    */
    'excluded_brands' => [
        'spotify',
        'unipin',
        'unipin voucher',
        'pertamina gas',
        'pertagas',
    ],

    'excluded_skus' => [
        'pertagas20',
        'pre37441584',
    ],

    /*
    | Batas resmi price-list (RC 83): semua produk/kategori/brand/type hanya
    | boleh 1x per 5 menit. Hasil di-cache di store `file` selama waktu ini.
    */
    'pricelist_cache_seconds' => (int) env('DIGIFLAZZ_PRICELIST_CACHE_SECONDS', 300),

    /*
    | Cek saldo live Digiflazz (/cek-saldo) sebelum mengirim transaksi.
    | Pada mode production otomatis aktif; pada mode development dikendalikan env ini
    | agar unit test lama yang mem-mock /transaction saja tidak terganggu.
    */
    'check_balance_before_dispatch' => (bool) env('DIGIFLAZZ_CHECK_BALANCE_BEFORE_DISPATCH', false),

    /*
    | Cek saldo live Digiflazz saat admin menekan tombol LANJUTKAN pada Antrean Keputusan Harga.
    */
    'check_balance_on_price_decision' => (bool) env('DIGIFLAZZ_CHECK_BALANCE_ON_PRICE_DECISION', true),

    /*
    | Cek saldo live Digiflazz sebelum admin mengeksekusi Kirim Ulang (retry).
    | Pada mode production otomatis aktif; pada mode development dikendalikan env ini.
    */
    'check_balance_on_retry' => (bool) env('DIGIFLAZZ_CHECK_BALANCE_ON_RETRY', false),

    /*
    | Auto-recovery transaksi yang tertahan karena saldo Digiflazz kurang
    | (recovery_status = waiting_supplier_balance).
    | Scheduler memeriksa saldo berkala; begitu saldo mencukupi, transaksi dilanjutkan
    | secara otomatis dengan locking, batas retry, interval aman, dan re-validasi
    | harga/margin ProgressivePricing + DynamicPriceProtectionService.
    */
    'auto_recovery_enabled' => (bool) env('DIGIFLAZZ_AUTO_RECOVERY_ENABLED', true),
    'balance_check_interval_minutes' => max(1, (int) env('DIGIFLAZZ_BALANCE_CHECK_INTERVAL_MINUTES', 2)),
    'recovery_idle_balance_refresh_minutes' => max(2, (int) env('DIGIFLAZZ_RECOVERY_IDLE_REFRESH_MINUTES', 10)),
    'recovery_max_attempts' => max(1, (int) env('DIGIFLAZZ_RECOVERY_MAX_ATTEMPTS', 5)),
    'recovery_retry_cooldown_seconds' => max(10, (int) env('DIGIFLAZZ_RECOVERY_RETRY_COOLDOWN_SECONDS', 120)),
    'recovery_batch_limit' => max(1, (int) env('DIGIFLAZZ_RECOVERY_BATCH_LIMIT', 25)),
];
