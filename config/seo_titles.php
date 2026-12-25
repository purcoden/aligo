<?php

/*
|--------------------------------------------------------------------------
| Judul SEO halaman produk (/produk/{slug}) — lapisan TAMPILAN SAJA
|--------------------------------------------------------------------------
|
| Tiga hal yang sengaja dipisah:
|   1. Nama resmi provider  -> service_categories.name (+ SKU/kode). TIDAK disentuh.
|   2. Label tampil katalog -> service_categories.label (kartu, H1, checkout). TIDAK disentuh.
|   3. Judul SEO (<title>, og:title, meta description, JSON-LD "name") -> berkas ini.
|
| `exact` memetakan NAMA PROVIDER (dinormalkan: huruf kecil, tanpa tanda baca) ke
| frasa judul yang menjawab intent pencari. Hanya dipakai bila label provider
| terbaca buruk sebagai judul ("Beli TELKOMSEL", "Beli DANA"). Kategori yang tidak
| terdaftar memakai label-nya sendiri (huruf kapital semua dirapikan, kata
| "murah"/"termurah" dibuang karena tidak ada data banding harga yang bisa
| dibuktikan), lalu diberi "Top Up " (game) atau "Beli " (selain game).
|
| Aturan menambah: frasa harus (a) benar menggambarkan isi produk, (b) UNIK di
| antara semua nilai di bawah, (c) tanpa klaim harga/promo/"termurah" dan tanpa
| deretan keyword. Isi tidak mengubah slug/URL, canonical, SKU, harga, atau
| checkout; kategori nonaktif tetap 404 (ditentukan ServiceCategory::storefront()).
*/

return [

    /*
    | Singkatan yang dipakai pencari ("top up ml", "diamond ff") ditambahkan di AKHIR
    | judul bila label diawali merek di bawah (cocok terpanjang dulu, kata utuh):
    | "Mobile Legends ID" -> "Mobile Legends ID (ML)". Tidak ditambahkan bila sudah ada.
    */
    'abbr' => [
        'free fire max'       => 'FF Max',
        'free fire'           => 'FF',
        'mobile legends'      => 'ML',
        'call of duty mobile' => 'CODM',
        'honor of kings'      => 'HoK',
        'magic chess'         => 'MCGG',
        'pubg new state'      => 'NC',
        'pubg mobile'         => 'UC',
        'pubg global'         => 'UC',
        'pubgm'               => 'UC',
    ],

    /*
    | Mata uang / barang utama game, disebut di META DESCRIPTION (bukan di title) agar
    | kueri "diamond ml", "uc pubg", "cp codm" terjawab tanpa menyesakkan judul. Cocok
    | merek di awal label (kata utuh, terpanjang dulu). Hanya isi yang benar-benar dijual
    | kategori itu; kategori voucher ("Voucher Valorant") sengaja tidak dicakup.
    */
    'currency' => [
        'mobile legends'      => 'Diamond, Weekly Diamond Pass & First Top Up',
        'free fire'           => 'Diamond',
        'pubg mobile'         => 'UC',
        'pubg global'         => 'UC',
        'pubgm'               => 'UC',
        'pubg new state'      => 'NC',
        'valorant'            => 'Valorant Points (VP)',
        'call of duty mobile' => 'CP',
        'genshin impact'      => 'Genesis Crystal & Welkin Moon',
        'honkai star rail'    => 'Oneiric Shard & Express Supply Pass',
        'zenless zone zero'   => 'Monochrome',
        'magic chess'         => 'Diamond, Weekly Card & First Top Up',
        'honor of kings'      => 'Token',
    ],

    'exact' => [
        // Operator seluler: katalog memuat Pulsa Reguler + Paket Internet (dicek di halaman produk).
        'telkomsel' => 'Beli Pulsa & Paket Data Telkomsel',
        'indosat'   => 'Beli Pulsa & Paket Data Indosat (IM3)',
        'xl'        => 'Beli Pulsa & Paket Data XL',
        'axis'      => 'Beli Pulsa & Paket Data Axis',
        'tri'       => 'Beli Pulsa & Paket Data Tri',
        'smartfren' => 'Beli Pulsa & Paket Data Smartfren',
        'by u'      => 'Beli Pulsa & Paket Data by.U',

        // PLN ("beli token listrik pln online": pola judul hasil Google, lihat docs/riset-google-serp-2026-10-15.md)
        'token listrik' => 'Beli Token Listrik PLN Online',
        'pln'           => 'Beli Token Listrik PLN Online',
        'pln promo'     => 'Beli Token PLN Prabayar Promo',

        // E-wallet & saldo
        'dana'           => 'Top Up Saldo DANA Online',
        'ovo'            => 'Top Up Saldo OVO',
        'go pay'         => 'Top Up Saldo GoPay',
        'go pay driver'  => 'Top Up Saldo GoPay Driver',
        'linkaja'        => 'Top Up Saldo LinkAja',
        'shopee pay'     => 'Top Up Saldo ShopeePay',
        'grab'           => 'Top Up Saldo Grab',
        'grab driver'    => 'Top Up Saldo Grab Driver',
        'maxim'          => 'Top Up Saldo Maxim',

        // Game dengan mata uang khas / nama panjang
        'mobile legends'               => 'Top Up Mobile Legends (MLBB)',
        'magic chess'                  => 'Top Up Magic Chess: Go Go',
        'arena of valor'               => 'Top Up Arena of Valor (AOV)',
        'call of duty mobile'          => 'Top Up Call of Duty Mobile (CODM)',
        'garena'                       => 'Top Up Garena Shell',
        'k vision dan gol'             => 'Beli Paket TV K-Vision & GOL',
        'valorant'                     => 'Top Up Valorant Points (VP)',
        'call of duty mobile indonesia' => 'Top Up CODM (Call of Duty Mobile) Indonesia',

        // Voucher & kode digital
        'voucher roblox'         => 'Beli Voucher Roblox (Robux)',
        'voucher psn'            => 'Beli Voucher PSN (PlayStation Network)',
        'alfamart voucher'       => 'Beli Voucher Alfamart',
        'indomaret'              => 'Beli Voucher Indomaret',
        'google play us region'  => 'Beli Kode Voucher Google Play (US Region)',
        'itunes'                 => 'Beli Voucher iTunes',
    ],

];
