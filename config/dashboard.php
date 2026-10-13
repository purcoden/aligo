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
            'label' => 'Utama',
            'items' => [
                ['key' => 'dashboard', 'route' => 'storefront.dashboard.index', 'match' => 'storefront.dashboard.index',
                 'label' => 'Dashboard', 'short' => 'Dashboard', 'account' => 'Dashboard', 'icon' => 'grid', 'enabled' => true],
                ['key' => 'order', 'route' => 'storefront.dashboard.order', 'match' => 'storefront.dashboard.order*',
                 'label' => 'Order / Top Up', 'short' => 'Order', 'account' => 'Order / Top Up', 'icon' => 'plus', 'main' => true, 'enabled' => true],
            ],
        ],
        [
            'label' => 'Akun',
            'items' => [
                ['key' => 'history', 'route' => 'storefront.dashboard.history', 'match' => 'storefront.dashboard.history',
                 'label' => 'Riwayat Transaksi', 'short' => 'Transaksi', 'account' => 'Riwayat Transaksi', 'icon' => 'receipt', 'enabled' => true],
                ['key' => 'report', 'route' => 'storefront.dashboard.report', 'match' => 'storefront.dashboard.report',
                 'label' => 'Laporan', 'short' => 'Laporan', 'account' => 'Laporan', 'icon' => 'doc', 'enabled' => true],
                ['key' => 'profile', 'route' => 'storefront.dashboard.profile', 'match' => 'storefront.dashboard.profile*',
                 'label' => 'Profil & Keamanan', 'short' => 'Profil', 'account' => 'Profil', 'icon' => 'user', 'enabled' => true],
            ],
        ],
        [
            'label' => 'Bantuan',
            'items' => [
                ['key' => 'payment-confirmation', 'route' => 'storefront.payment-confirmation', 'match' => 'storefront.payment-confirmation*',
                 'label' => 'Konfirmasi Pembayaran', 'account' => null, 'icon' => 'wallet', 'enabled' => true],
                ['key' => 'whatsapp', 'config' => 'storefront.whatsapp.link', 'external' => true,
                 'label' => 'Chat Admin', 'account' => null, 'icon' => 'whatsapp', 'enabled' => true],
                ['key' => 'site', 'route' => 'storefront.home', 'match' => null,
                 'label' => 'Lihat Situs', 'account' => null, 'icon' => 'bolt', 'enabled' => true],
            ],
        ],
    ],

    /* Avatar maskot "Alibot": jumlah varian di sprite (public/assets/images/avatars/alibot.svg). */
    'avatar' => ['variants' => 8],

    /* Bottom bar mobile: kunci item dari 'groups', urut kiri → kanan. */
    'bottom' => ['dashboard', 'history', 'order', 'report', 'profile'],

    /*
    |--------------------------------------------------------------------------
    | Panel "Informasi Terbaru" di beranda dashboard
    |--------------------------------------------------------------------------
    | Sumber tiap entri ada di App\Support\DashboardInfoFeed. Semua isi berasal
    | dari data nyata (transaksi akun, Flash Sale aktif, pengaturan pembayaran,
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
