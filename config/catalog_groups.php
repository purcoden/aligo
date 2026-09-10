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
|       4. `kind = prepaid` + meta.type dominan milik provider
|          (token-pln, saldo-emoney, pulsa-*, ...) -> `prepaid_meta_type`.
|       5. selain itu -> `fallback` ("lainnya"). TIDAK PERNAH dipaksa masuk
|          grup lain. Kategori game baru yang belum dipetakan sengaja jatuh ke
|          "Lainnya", bukan ke "Topup Game", supaya salah-kelompok tidak
|          terjadi diam-diam saat Admin menjalankan sync.
|
| Aman terhadap Admin Sync: resolver hanya membaca kolom yang memang diisi
| provider (kind, meta.type) atau tabel ini — tidak menyentuh perilaku sync,
| tidak butuh kolom baru, tidak butuh migration.
|
| Menambah kategori baru ke sebuah grup: tambahkan id-nya di `by_id`
| (dan, opsional, namanya di `by_name`). Lihat catatan hasil audit di
| README-INTEGRASI.md.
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
    | meta.type milik provider (kolom vip_services.meta) -> grup. Hanya dipakai
    | untuk kind=prepaid dan hanya bila TIDAK ada entri by_id/by_name. type yang
    | tidak terdaftar (mis. "paket-lainnya", "voucher-game") jatuh ke fallback.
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
    | id kategori -> grup. Hasil audit katalog (read-only) terhadap DB produksi.
    | Tiap id hanya boleh muncul satu kali.
    */
    'by_id' => [

        // ---- Topup Game via ID / Server ----
        1 => 'topup-game', 3 => 'topup-game', 5 => 'topup-game', 6 => 'topup-game',
        7 => 'topup-game', 10 => 'topup-game', 11 => 'topup-game', 13 => 'topup-game',
        14 => 'topup-game', 15 => 'topup-game', 16 => 'topup-game', 17 => 'topup-game',
        18 => 'topup-game', 19 => 'topup-game', 20 => 'topup-game', 23 => 'topup-game',
        24 => 'topup-game', 28 => 'topup-game', 29 => 'topup-game', 33 => 'topup-game',
        38 => 'topup-game', 39 => 'topup-game', 42 => 'topup-game', 43 => 'topup-game',
        44 => 'topup-game', 46 => 'topup-game', 52 => 'topup-game', 53 => 'topup-game',
        54 => 'topup-game', 55 => 'topup-game', 56 => 'topup-game', 59 => 'topup-game',
        60 => 'topup-game', 65 => 'topup-game', 68 => 'topup-game', 69 => 'topup-game',
        70 => 'topup-game', 71 => 'topup-game', 72 => 'topup-game', 73 => 'topup-game',
        76 => 'topup-game', 79 => 'topup-game', 80 => 'topup-game', 81 => 'topup-game',
        83 => 'topup-game', 84 => 'topup-game', 102 => 'topup-game', 104 => 'topup-game',
        105 => 'topup-game', 108 => 'topup-game', 109 => 'topup-game', 117 => 'topup-game',
        119 => 'topup-game', 121 => 'topup-game', 124 => 'topup-game', 125 => 'topup-game',
        127 => 'topup-game', 128 => 'topup-game', 130 => 'topup-game', 135 => 'topup-game',
        138 => 'topup-game', 148 => 'topup-game', 149 => 'topup-game', 150 => 'topup-game',

        // ---- Game via Login (butuh username + password, alur checkout berbeda) ----
        118 => 'game-login',

        // ---- Voucher & Gift Card (kode redeem / kartu, tanpa User ID) ----
        4 => 'voucher', 66 => 'voucher', 85 => 'voucher', 99 => 'voucher',
        126 => 'voucher', 139 => 'voucher', 144 => 'voucher', 146 => 'voucher',
        202 => 'voucher', 252 => 'voucher',

        // ---- Sosial Media: aplikasi sosial/live yang kind-nya BUKAN social ----
        // (keputusan produk: Likee, Lita, Zepeto, LIKEE masuk Sosial Media)
        77 => 'sosmed',   // Likee (kind=game)
        78 => 'sosmed',   // Lita (kind=game)
        151 => 'sosmed',  // Zepeto (kind=game)
        172 => 'sosmed',  // LIKEE (kind=prepaid, duplikat 77)

        // ---- Pulsa & Paket Data (operator Indonesia) ----
        153 => 'pulsa', 156 => 'pulsa', 161 => 'pulsa', 162 => 'pulsa',
        164 => 'pulsa', 169 => 'pulsa', 187 => 'pulsa', 205 => 'pulsa',

        // ---- Pulsa Internasional ----
        189 => 'pulsa-intl', 190 => 'pulsa-intl', 208 => 'pulsa-intl',

        // ---- E-Wallet & Saldo Digital ----
        159 => 'ewallet', 165 => 'ewallet', 173 => 'ewallet', 180 => 'ewallet',
        185 => 'ewallet',

        // ---- Token Listrik PLN ----
        182 => 'pln',

        // ---- TV & Decoder (voucher TV satelit/parabola) ----
        171 => 'tv', 178 => 'tv', 179 => 'tv',

        // ---- Langganan & Streaming (akun video/musik) ----
        22 => 'streaming', 27 => 'streaming', 74 => 'streaming', 106 => 'streaming',
        133 => 'streaming', 141 => 'streaming', 142 => 'streaming', 143 => 'streaming',
        147 => 'streaming', 203 => 'streaming',

        // ---- Aplikasi & Tools Premium ----
        31 => 'apps', 32 => 'apps', 63 => 'apps',

        // ---- Voucher Belanja (redeem di gerai ritel) ----
        196 => 'retail', 200 => 'retail',

        // ---- Lainnya / belum jelas ----
        230 => 'lainnya', // "Z - Test API" (kind=social) — kategori uji internal;
                          // tidak bisa disembunyikan tanpa ubah DB (is_active=1
                          // di produksi), jadi diarahkan ke "Lainnya".
    ],

    /*
    | nama kategori (huruf kecil) -> grup. Cadangan bila id bergeser. Sengaja
    | ringkas: hanya kategori yang penempatannya hasil pertimbangan khusus di
    | audit, bukan seluruh katalog.
    */
    'by_name' => [
        'roblox via login'    => 'game-login',
        'voucher roblox'      => 'voucher',
        'voucher valorant'    => 'voucher',
        'steam wallet code'   => 'voucher',
        'voucher psn'         => 'voucher',
        'razer gold'          => 'voucher',
        'voucher razer gold'  => 'voucher',
        'voucher garena shell' => 'voucher',
        'voucher megaxus'     => 'voucher',
        'voucher pb zepetto'  => 'voucher',
        'google play us region' => 'voucher',
        'likee'               => 'sosmed',
        'lita'                => 'sosmed',
        'zepeto'              => 'sosmed',
        'growtopia'           => 'topup-game',
        'zenless zone zero (zzz)' => 'topup-game',
        'gemini'              => 'apps',
        'canva pro'           => 'apps',
        'capcut pro'          => 'apps',
        'spotify'             => 'streaming',
        'alfamart voucher'    => 'retail',
        'indomaret'           => 'retail',
        'pln'                 => 'pln',
        'z - test api'        => 'lainnya',
    ],

];
