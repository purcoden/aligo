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
        'free fire max'  => 'FF Max',
        'free fire'      => 'FF',
        'mobile legends' => 'ML',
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

        // PLN
        'token listrik' => 'Beli Token Listrik PLN',
        'pln'           => 'Beli Token PLN Prabayar',
        'pln promo'     => 'Beli Token PLN Prabayar Promo',

        // E-wallet & saldo
        'dana'           => 'Top Up Saldo DANA',
        'ovo'            => 'Top Up Saldo OVO',
        'go pay'         => 'Top Up Saldo GoPay',
        'go pay driver'  => 'Top Up Saldo GoPay Driver',
        'linkaja'        => 'Top Up Saldo LinkAja',
        'shopee pay'     => 'Top Up Saldo ShopeePay',
        'grab'           => 'Top Up Saldo Grab',
        'grab driver'    => 'Top Up Saldo Grab Driver',
        'maxim'          => 'Top Up Saldo Maxim',
    ],

];
