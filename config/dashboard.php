<?php

/*
|--------------------------------------------------------------------------
| Navigasi dashboard pelanggan (user login)
|--------------------------------------------------------------------------
|
| SATU sumber menu untuk sidebar desktop, drawer mobile, bottom bar mobile,
| dan dropdown akun di navbar publik (lihat App\Support\DashboardNav).
| Hanya fitur yang benar-benar ada: tidak ada Saldo/Mutasi/Affiliate karena
| modulnya tidak ada. Menu "Order" ditambahkan di tahap yang membuat
| halamannya, bukan sebelumnya (Order sudah ada sejak tahap 5).
|
| Field item:
|   key      pengenal unik (dipakai bottom bar dan tes)
|   route    nama route Laravel; ATAU 'config' (kunci config berisi URL luar)
|   match    pola routeIs() untuk status aktif (default: route)
|   label    teks di sidebar/drawer
|   short    label pendek untuk bottom bar (default: label)
|   account  label di dropdown akun navbar publik (null = tidak ditampilkan)
|   icon     nama di config('storefront.icons')
|   main     true = tombol utama (FAB) di bottom bar mobile
|   enabled  saklar
*/

return [

    'groups' => [
        [
            'label' => 'Menu Utama',
            'items' => [
                ['key' => 'dashboard', 'route' => 'storefront.dashboard.index', 'match' => 'storefront.dashboard.index',
                 'label' => 'Dashboard', 'short' => 'Dashboard', 'account' => 'Dashboard', 'icon' => 'grid', 'enabled' => true],
            ],
        ],
        [
            'label' => 'Transaksi',
            'items' => [
                ['key' => 'history', 'route' => 'storefront.dashboard.history', 'match' => 'storefront.dashboard.history*',
                 'label' => 'Riwayat Transaksi', 'short' => 'Transaksi', 'account' => 'Riwayat Transaksi', 'icon' => 'receipt', 'enabled' => true],
                ['key' => 'mutations', 'route' => 'storefront.dashboard.mutations', 'match' => 'storefront.dashboard.mutations*',
                 'label' => 'Mutasi Pembayaran', 'short' => 'Mutasi', 'account' => 'Mutasi Pembayaran', 'icon' => 'wallet', 'enabled' => true],
                ['key' => 'report', 'route' => 'storefront.dashboard.report', 'match' => 'storefront.dashboard.report*',
                 'label' => 'Laporan', 'short' => 'Laporan', 'account' => 'Laporan', 'icon' => 'chart', 'enabled' => true],
            ],
        ],
        [
            'label' => 'Lainnya',
            'items' => [
                ['key' => 'affiliate', 'route' => 'storefront.dashboard.affiliate', 'match' => 'storefront.dashboard.affiliate*',
                 'label' => 'Program Affiliate', 'short' => 'Affiliate', 'account' => 'Program Affiliate', 'icon' => 'users', 'enabled' => true],
            ],
        ],
    ],

    /* Avatar maskot "Alibot": jumlah varian di sprite (public/assets/images/avatars/alibot.svg). */
    'avatar' => ['variants' => 8],

    /* Bottom bar mobile: kunci item dari 'groups', urut kiri → kanan. */
    'bottom' => ['dashboard', 'history', 'mutations', 'report', 'affiliate'],

    /*
    |--------------------------------------------------------------------------
    | Panel "Informasi Terbaru" di beranda dashboard
    |--------------------------------------------------------------------------
    | Sumber tiap entri ada di App\Support\DashboardInfoFeed. Semua isi berasal
    | dari data nyata (transaksi akun, pengaturan pembayaran,
    | katalog aktif, config kontak, artikel terbit). Tidak ada promo/harga/klaim
    | layanan yang ditulis tangan di sini.
    |
    | article_categories: kata kunci (huruf kecil) yang dicocokkan ke kolom
    | articles.category (boleh berisi beberapa label dipisah koma). Hanya artikel
    | TERBIT yang cocok yang tampil; berita esports/olahraga sengaja tidak
    | termasuk. Bila tidak ada yang cocok, tidak ada artikel yang ditampilkan.
    */
    'info' => [
        'announcement_keyword' => 'pengumuman',
        'article_categories'   => ['pengumuman', 'panduan', 'tutorial', 'tips', 'keamanan', 'informasi game', 'info game', 'top up', 'topup', 'transaksi'],
        'articles_limit'       => 4,
        'announcements_limit'  => 2,
        'max_entries'          => 14,
        'cache_seconds'        => 300,
    ],

    /*
    |--------------------------------------------------------------------------
    | Ikon & warna tile kategori beranda dashboard
    |--------------------------------------------------------------------------
    | Daftar kategori TIDAK ditulis di sini: dibaca dari filter katalog aktif
    | (StorefrontController::catalogTabs()). Berkas ini hanya memilih ikon.
    | Urutan penentuan: kata kunci pada LABEL filter (yang diubah admin dan
    | dilihat pelanggan) -> key filter -> ikon cadangan. Filter baru tanpa
    | padanan memakai 'fallback'.
    | tone: blue | yellow | lime | cyan | amber | neutral
    */
    'category_icons' => [
        'label_keywords' => [
            ['keywords' => ['wallet', 'e-money', 'emoney', 'saldo'],        'icon' => 'wallet',  'tone' => 'lime'],
            ['keywords' => ['pln', 'listrik'],                              'icon' => 'bolt',    'tone' => 'amber'],
            ['keywords' => ['internet', 'paket data', 'data', 'pulsa'],     'icon' => 'signal',  'tone' => 'cyan'],
            ['keywords' => ['voucher', 'gift'],                             'icon' => 'ticket',  'tone' => 'yellow'],
            ['keywords' => ['game'],                                        'icon' => 'gamepad', 'tone' => 'blue'],
            ['keywords' => ['sosial', 'sosmed', 'social'],                  'icon' => 'users',   'tone' => 'cyan'],
        ],
        'by_key' => [
            'game'           => ['icon' => 'gamepad', 'tone' => 'blue'],
            'voucher'        => ['icon' => 'ticket',  'tone' => 'yellow'],
            'streaming'      => ['icon' => 'wallet',  'tone' => 'lime'],
            'token-pln'      => ['icon' => 'bolt',    'tone' => 'amber'],
            'paket-internet' => ['icon' => 'signal',  'tone' => 'cyan'],
        ],
        'fallback' => ['icon' => 'grid', 'tone' => 'neutral'],
    ],
];
