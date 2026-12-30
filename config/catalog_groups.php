<?php

/*
|--------------------------------------------------------------------------
| Grouping katalog storefront (fungsi produk)
|--------------------------------------------------------------------------
|
| `service_categories.kind` (game / prepaid / social) hanya menandai endpoint
| sync VIPayment — bukan bahasa pelanggan. Blok ini memetakan tiap kategori ke
| GRUP fungsional yang dipakai sebagai tab katalog di beranda
| (StorefrontController::catalogTabs()).
|
| Prinsip:
|   - Pemetaan TIDAK boleh menebak dari substring nama kategori. Kunci yang
|     dipakai, berurutan:
|       1. `by_id`   — id kategori (paling stabil; tidak berubah walau provider
|                       me-rename kategori). Sumber: audit katalog.
|       2. `by_name` — nama kategori (case-insensitive), cadangan bila id
|                       bergeser karena rebuild DB.
|       3. `kind = social`            -> selalu grup "sosmed".
|       4. `input_type` kategori (voucher_no_target, ...) -> `input_type`.
|          Sinyal STRUKTURAL (kolom service_categories.input_type, dipakai
|          juga oleh App\Support\DataTujuanField untuk bentuk isian "Data
|          Tujuan"), bukan tebakan nama — jadi kategori kode-redeem/voucher
|          baru dari sync (id/nama berubah karena rebuild atau rename
|          provider) otomatis masuk grup yang benar tanpa perlu ditambahkan
|          manual ke by_id/by_name di atas.
|       5. `kind = prepaid` + meta.type dominan milik provider
|          (token-pln, saldo-emoney, pulsa-*, ...) -> `prepaid_meta_type`.
|       6. selain itu -> `fallback` ("lainnya"). TIDAK PERNAH dipaksa masuk
|          grup lain. Kategori game baru yang belum dipetakan sengaja jatuh ke
|          "Lainnya", bukan ke "Topup Game", supaya salah-kelompok tidak
|          terjadi diam-diam saat Admin menjalankan sync.
|
| Aman terhadap Admin Sync: resolver hanya membaca kolom yang memang diisi
| provider (kind, meta.type) atau admin (input_type) atau tabel ini — tidak
| menyentuh perilaku sync, tidak butuh kolom baru, tidak butuh migration.
|
| Menambah kategori baru ke sebuah grup: tambahkan id-nya di `by_id`
| (dan, opsional, namanya di `by_name`). Kategori voucher/kode-redeem baru
| biasanya tidak perlu disentuh sama sekali — lihat poin 4 di atas. Lihat
| catatan hasil audit di README-INTEGRASI.md.
*/

return [

    /*
    | Urutan kunci = urutan tab katalog di beranda. Grup yang tidak punya
    | kategori aktif tidak dirender (lihat catalogTabs()).
    */
    'groups' => [
        'topup-game'  => 'Topup Game',
        'game-login'  => 'Game (via Login)',
        'voucher'     => 'Voucher & Gift Card',
        'sosmed'      => 'Sosial Media',
        'pulsa'       => 'Pulsa & Paket Data',
        'pulsa-intl'  => 'Pulsa Internasional',
        'ewallet'     => 'E-Wallet & Saldo',
        'pln'         => 'Token Listrik PLN',
        'tv'          => 'TV & Decoder',
        'streaming'   => 'Langganan & Streaming',
        'apps'        => 'Aplikasi & Tools',
        'retail'      => 'Voucher Belanja',
        'lainnya'     => 'Lainnya',
    ],

    /* Grup untuk semua kategori kind=social. */
    'social_group' => 'sosmed',

    /* Kategori yang belum punya pemetaan apa pun berakhir di sini. */
    'fallback' => 'lainnya',

    /*
    | service_categories.input_type -> grup. Dicek untuk SEMUA kind (game
    | maupun prepaid) sebelum prepaid_meta_type, dan hanya bila TIDAK ada
    | entri by_id/by_name. "voucher_no_target" berarti kode redeem/gift card
    | digital tanpa target (lihat App\Support\DataTujuanField::spec()) — arti
    | ini identik dengan definisi grup "voucher" di atas, jadi aman dipakai
    | sebagai fallback otomatis, bukan tebakan.
    */
    'input_type' => [
        'voucher_no_target' => 'voucher',
    ],

    /*
    | meta.type milik provider (kolom vip_services.meta) -> grup. Hanya dipakai
    | untuk kind=prepaid dan hanya bila TIDAK ada entri by_id/by_name/input_type.
    | type yang tidak terdaftar (mis. "paket-lainnya", "voucher-game") jatuh ke
    | fallback.
    */
    'prepaid_meta_type' => [
        'token-pln'           => 'pln',
        'saldo-emoney'        => 'ewallet',
        'streaming-tv'        => 'tv',
        'pulsa-internasional' => 'pulsa-intl',
        'pulsa-reguler'       => 'pulsa',
        'pulsa-transfer'      => 'pulsa',
        'paket-internet'      => 'pulsa',
        'paket-telepon'       => 'pulsa',
    ],

    /*
    | id kategori -> grup. Hasil audit katalog "Data Tujuan": SELURUH 227
    | kategori aktif dipetakan eksplisit di sini (bukan hanya kasus khusus),
    | supaya tidak ada produk yang jatuh diam-diam ke filter yang salah.
    |
    | Grup diturunkan dari jenis produk sebenarnya (input_type + kind + meta.type
    | provider), bukan substring nama:
    |   game topup (User ID / Zone / Server / payment link) -> topup-game
    |   game via login (kredensial)                          -> game-login
    |   kode redeem / gift card / voucher digital            -> voucher
    |   voucher gerai ritel / resto / rekreasi               -> retail
    |   followers / likes / views / live                     -> sosmed
    |   pulsa & paket data operator ID                       -> pulsa
    |   pulsa/topup operator luar negeri                     -> pulsa-intl
    |   saldo e-wallet / kartu e-money / ride-hailing        -> ewallet
    |   token listrik                                        -> pln
    |   voucher TV satelit / decoder                         -> tv
    |   akun langganan video/musik                           -> streaming
    |   akun aplikasi / tools produktivitas / AI             -> apps
    |
    | Tiap id hanya boleh muncul satu kali.
    */
    'by_id' => [

        // ---- Topup Game (86) ----
        1 => 'topup-game', 3 => 'topup-game', 5 => 'topup-game', 6 => 'topup-game', 7 => 'topup-game', 8 => 'topup-game',
        10 => 'topup-game', 11 => 'topup-game', 12 => 'topup-game', 13 => 'topup-game', 14 => 'topup-game', 15 => 'topup-game',
        16 => 'topup-game', 17 => 'topup-game', 18 => 'topup-game', 19 => 'topup-game', 20 => 'topup-game', 23 => 'topup-game',
        24 => 'topup-game', 25 => 'topup-game', 26 => 'topup-game', 28 => 'topup-game', 29 => 'topup-game', 33 => 'topup-game',
        35 => 'topup-game', 36 => 'topup-game', 37 => 'topup-game', 38 => 'topup-game', 39 => 'topup-game', 41 => 'topup-game',
        42 => 'topup-game', 43 => 'topup-game', 44 => 'topup-game', 46 => 'topup-game', 52 => 'topup-game', 53 => 'topup-game',
        54 => 'topup-game', 55 => 'topup-game', 56 => 'topup-game', 57 => 'topup-game', 59 => 'topup-game', 60 => 'topup-game',
        65 => 'topup-game', 68 => 'topup-game', 69 => 'topup-game', 70 => 'topup-game', 71 => 'topup-game', 72 => 'topup-game',
        73 => 'topup-game', 76 => 'topup-game', 79 => 'topup-game', 80 => 'topup-game', 81 => 'topup-game', 82 => 'topup-game',
        83 => 'topup-game', 84 => 'topup-game', 100 => 'topup-game', 101 => 'topup-game', 102 => 'topup-game', 103 => 'topup-game',
        104 => 'topup-game', 105 => 'topup-game', 107 => 'topup-game', 108 => 'topup-game', 109 => 'topup-game', 113 => 'topup-game',
        117 => 'topup-game', 119 => 'topup-game', 120 => 'topup-game', 121 => 'topup-game', 122 => 'topup-game', 123 => 'topup-game',
        124 => 'topup-game', 125 => 'topup-game', 127 => 'topup-game', 128 => 'topup-game', 130 => 'topup-game', 131 => 'topup-game',
        135 => 'topup-game', 136 => 'topup-game', 137 => 'topup-game', 138 => 'topup-game', 148 => 'topup-game', 149 => 'topup-game',
        150 => 'topup-game', 152 => 'topup-game',

        // ---- Game (via Login) (3) ----
        45 => 'game-login', 67 => 'game-login', 118 => 'game-login',

        // ---- Voucher & Gift Card (18) ----
        4 => 'voucher', 61 => 'voucher', 62 => 'voucher', 66 => 'voucher', 85 => 'voucher', 99 => 'voucher',
        112 => 'voucher', 126 => 'voucher', 139 => 'voucher', 140 => 'voucher', 144 => 'voucher', 145 => 'voucher',
        146 => 'voucher', 170 => 'voucher', 184 => 'voucher', 202 => 'voucher', 203 => 'voucher', 252 => 'voucher',

        // ---- Sosial Media (44) ----
        77 => 'sosmed', 78 => 'sosmed', 151 => 'sosmed', 172 => 'sosmed', 209 => 'sosmed', 210 => 'sosmed',
        211 => 'sosmed', 212 => 'sosmed', 213 => 'sosmed', 214 => 'sosmed', 215 => 'sosmed', 216 => 'sosmed',
        217 => 'sosmed', 218 => 'sosmed', 219 => 'sosmed', 220 => 'sosmed', 221 => 'sosmed', 222 => 'sosmed',
        223 => 'sosmed', 224 => 'sosmed', 225 => 'sosmed', 226 => 'sosmed', 227 => 'sosmed', 228 => 'sosmed',
        229 => 'sosmed', 231 => 'sosmed', 232 => 'sosmed', 233 => 'sosmed', 234 => 'sosmed', 235 => 'sosmed',
        236 => 'sosmed', 237 => 'sosmed', 238 => 'sosmed', 239 => 'sosmed', 240 => 'sosmed', 241 => 'sosmed',
        242 => 'sosmed', 243 => 'sosmed', 244 => 'sosmed', 245 => 'sosmed', 246 => 'sosmed', 247 => 'sosmed',
        248 => 'sosmed', 249 => 'sosmed',

        // ---- Pulsa & Paket Data (9) ----
        153 => 'pulsa', 156 => 'pulsa', 161 => 'pulsa', 162 => 'pulsa', 164 => 'pulsa', 169 => 'pulsa',
        187 => 'pulsa', 205 => 'pulsa', 207 => 'pulsa',

        // ---- Pulsa Internasional (15) ----
        157 => 'pulsa-intl', 158 => 'pulsa-intl', 160 => 'pulsa-intl', 163 => 'pulsa-intl', 177 => 'pulsa-intl', 181 => 'pulsa-intl',
        186 => 'pulsa-intl', 188 => 'pulsa-intl', 189 => 'pulsa-intl', 190 => 'pulsa-intl', 192 => 'pulsa-intl', 194 => 'pulsa-intl',
        195 => 'pulsa-intl', 199 => 'pulsa-intl', 208 => 'pulsa-intl',

        // ---- E-Wallet & Saldo (14) ----
        155 => 'ewallet', 159 => 'ewallet', 165 => 'ewallet', 166 => 'ewallet', 167 => 'ewallet', 168 => 'ewallet',
        173 => 'ewallet', 174 => 'ewallet', 175 => 'ewallet', 176 => 'ewallet', 180 => 'ewallet', 185 => 'ewallet',
        191 => 'ewallet', 193 => 'ewallet',

        // ---- Token Listrik PLN (2) ----
        182 => 'pln', 183 => 'pln',

        // ---- TV & Decoder (3) ----
        171 => 'tv', 178 => 'tv', 179 => 'tv',

        // ---- Langganan & Streaming (15) ----
        22 => 'streaming', 27 => 'streaming', 40 => 'streaming', 74 => 'streaming', 106 => 'streaming', 115 => 'streaming',
        116 => 'streaming', 129 => 'streaming', 133 => 'streaming', 134 => 'streaming', 141 => 'streaming', 142 => 'streaming',
        143 => 'streaming', 147 => 'streaming', 198 => 'streaming',

        // ---- Aplikasi & Tools (9) ----
        31 => 'apps', 32 => 'apps', 34 => 'apps', 63 => 'apps', 64 => 'apps', 75 => 'apps',
        110 => 'apps', 111 => 'apps', 132 => 'apps',

        // ---- Voucher Belanja (7) ----
        154 => 'retail', 196 => 'retail', 197 => 'retail', 200 => 'retail', 201 => 'retail', 204 => 'retail',
        206 => 'retail',

        // ---- Lainnya (2) ----
        114 => 'lainnya', // Generate QR Upi — utilitas, bukan produk jual
        230 => 'lainnya', // "Z - Test API" (kind=social) — kategori uji internal,
                          // is_active=1 di produksi jadi tidak bisa disembunyikan
                          // tanpa ubah DB.

    ],

    /*
    | nama kategori (huruf kecil) -> grup. CADANGAN bila id bergeser karena
    | rebuild DB; `by_id` selalu diperiksa lebih dulu. Konsisten dengan by_id.
    */
    'by_name' => [
        'roblox via login'        => 'game-login',
        'efootball 2023 vilog'    => 'game-login',
        'genshin impact vilog'    => 'game-login',
        // Mobile Legends bukan lagi satu kategori gabungan (lihat audit
        // pemisahan katalog) — tiap varian/region provider berikut jadi
        // ServiceCategory sendiri dan didaftarkan eksplisit di sini supaya
        // langsung masuk tab "Topup Game", bukan menunggu jatuh ke "Lainnya".
        // "Mobile Legends Vilog" sengaja diarahkan ke "game-login" (belum
        // dibuka Aligo) — juga otomatis tersembunyi dari storefront lewat
        // ServiceCategory::looksLikeViaLogin().
        'mobile legends'                => 'topup-game',
        'mobile legends a'              => 'topup-game',
        'mobile legends b'              => 'topup-game',
        'mobile legends gift'           => 'topup-game',
        'mobile legends (global)'       => 'topup-game',
        'mobile legends (malaysia)'     => 'topup-game',
        'mobile legends (philippines)'  => 'topup-game',
        'mobile legends (brazil)'       => 'topup-game',
        'mobile legends (russia)'       => 'topup-game',
        'mobile legends (singapore)'    => 'topup-game',
        'mobile legends (turkey)'       => 'topup-game',
        'mobile legends vilog'          => 'game-login',
        'voucher roblox'          => 'voucher',
        'voucher valorant'        => 'voucher',
        'voucher fortnite v bucks' => 'voucher',
        'steam wallet code'       => 'voucher',
        'voucher psn'             => 'voucher',
        'playstation network (psn)' => 'voucher',
        'apple gift card'         => 'voucher',
        'razer gold'              => 'voucher',
        'voucher razer gold'      => 'voucher',
        'voucher garena shell'    => 'voucher',
        'garena shell murah'      => 'voucher',
        'po garena shell'         => 'voucher',
        'voucher megaxus'         => 'voucher',
        'voucher pb zepetto'      => 'voucher',
        'google play us region'   => 'voucher',
        'itunes'                  => 'voucher',
        'roblox'                  => 'voucher',
        'spotify'                 => 'voucher',
        'likee'                   => 'sosmed',
        'lita'                    => 'sosmed',
        'zepeto'                  => 'sosmed',
        'growtopia'               => 'topup-game',
        'zenless zone zero (zzz)' => 'topup-game',
        'zenless zone zero'       => 'topup-game',
        // Batch 1-3 — 43 Brand Game Baru PASS Terverifikasi (Zepeto tetap di 'sosmed' sesuai CatalogGroupsTest)
        'where winds meet'             => 'topup-game',
        'speed drifters'               => 'topup-game',
        'ragnarok m classic'           => 'topup-game',
        'farlight 84'                  => 'topup-game',
        'bleach soul resonance'        => 'topup-game',
        'crystal of atlan'             => 'topup-game',
        'football master 2'            => 'topup-game',
        'au2 mobile'                   => 'topup-game',
        'aniimo'                       => 'topup-game',
        'dragon raja sea'              => 'topup-game',
        'ghost story'                  => 'topup-game',
        'guns of glory'                => 'topup-game',
        'haikyu fly high'              => 'topup-game',
        'heaven burns red'             => 'topup-game',
        'king of avalon'               => 'topup-game',
        'kings choice'                 => 'topup-game',
        'laplace m'                    => 'topup-game',
        'lords mobile'                 => 'topup-game',
        'mu origin 3'                  => 'topup-game',
        'monster hunter outlanders'    => 'topup-game',
        'moonlight blade m'            => 'topup-game',
        'pubg new state mobile'        => 'topup-game',
        'ragnarok twilight'            => 'topup-game',
        'revelation infinite journey'  => 'topup-game',
        'soul land new world'          => 'topup-game',
        'state of survival'            => 'topup-game',
        'tomb busters'                 => 'topup-game',
        'age of empires mobile'        => 'topup-game',
        'dragon nest m classic'        => 'topup-game',
        'duet night abyss'             => 'topup-game',
        'harry potter magic awakened'  => 'topup-game',
        'heroes evolved'               => 'topup-game',
        'identity v'                   => 'topup-game',
        'lifeafter credits'            => 'topup-game',
        'lineage2m'                    => 'topup-game',
        'nba infinite'                 => 'topup-game',
        'octopath traveler'            => 'topup-game',
        'one punch man'                => 'topup-game',
        'petit planet'                 => 'topup-game',
        'snowbreak containment zone'   => 'topup-game',
        'sword of justice'             => 'topup-game',
        'the ants underground kingdom' => 'topup-game',
        'watcher of realms'            => 'topup-game',
        // Wave 2 Batch 1 — 4 Brand Game Baru APPROVED (33 SKU)
        'crossfire'                    => 'topup-game',
        'heartopia'                    => 'topup-game',
        'gangstar mirage city'         => 'topup-game',
        'legends of runeterra'         => 'topup-game',
        // Batch 1 Katalog Internasional per Negara Tujuan (MY / TH / SG / JP) — tanpa kategori Global
        'mobile legends (thailand)'              => 'topup-game',
        'mobile legends (japan)'                 => 'topup-game',
        'pubg mobile (malaysia)'                 => 'topup-game',
        'pubg mobile (thailand)'                 => 'topup-game',
        'pubg mobile (singapore)'                => 'topup-game',
        'free fire (malaysia)'                   => 'topup-game',
        'free fire (singapore)'                  => 'topup-game',
        'free fire (thailand)'                   => 'topup-game',
        'magic chess (malaysia)'                 => 'topup-game',
        'valorant (malaysia)'                    => 'topup-game',
        'valorant (singapore)'                   => 'topup-game',
        'valorant (thailand)'                    => 'topup-game',
        'league of legends wild rift (malaysia)' => 'topup-game',
        // Batch 2 Katalog Internasional — Delta Force Garena (Malaysia)
        'delta force garena (malaysia)'          => 'topup-game',
        'gemini'                  => 'apps',
        'canva pro'               => 'apps',
        'capcut pro'              => 'apps',
        'picsart pro'             => 'apps',
        'chatgpt'                 => 'apps',
        'perplexity ai'           => 'apps',
        'warp plus'               => 'apps',
        'getcontact premium'      => 'apps',
        'telegram premium'        => 'apps',
        'netflix premium'         => 'streaming',
        'youtube premium'         => 'streaming',
        'disney hotstar'          => 'streaming',
        'spotify premium'         => 'streaming',
        'vidio'                   => 'streaming',
        'alfamart voucher'        => 'retail',
        'indomaret'               => 'retail',
        'carrefour / transmart'   => 'retail',
        'ancol'                   => 'retail',
        'jungleland'              => 'retail',
        'bakmi gm'                => 'retail',
        'yoshinoya'               => 'retail',
        'k-vision dan gol'        => 'tv',
        'nex parabola'            => 'tv',
        'orange tv'               => 'tv',
        'doku'                    => 'ewallet',
        'maxim'                   => 'ewallet',
        'bri brizzi'              => 'ewallet',
        'mandiri e-toll'          => 'ewallet',
        'tapcash bni'             => 'ewallet',
        'wifi id'                 => 'pulsa',
        'pln'                     => 'pln',
        'pln promo'               => 'pln',
        'z - test api'            => 'lainnya',
        'generate qr upi'         => 'lainnya',
    ],

];
