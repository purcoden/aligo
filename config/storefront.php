<?php

/*
|--------------------------------------------------------------------------
| Storefront ALIGO
|--------------------------------------------------------------------------
|
| Pengganti partials/config.php milik situs statis: yang di sana berupa
| define() dan fungsi helper dipindah ke sini supaya ikut ter-cache oleh
| `php artisan config:cache` dan bisa diubah tanpa menyunting Blade.
|
| Soal 'enabled': dulu sebagian tautan (invoices, leaderboard, dashboard,
| kalkulator, halaman legal) dimatikan karena belum punya halaman. Sekarang
| semuanya 'enabled' => true dan mengarah ke halaman sungguhan (lihat
| routes/web.php), jadi header/footer/bottom bar tampil sesuai desain
| aligo-statuc-new.
|
*/

return [

    'brand' => 'ALIGO',

    'ga4_measurement_id' => env('GA4_MEASUREMENT_ID', 'G-VDRQRQF7R3'),
    'ga4_enabled'        => env('GA4_ENABLED'),

    /*
    | Produk Pilihan (kurasi redaksi) untuk blok populer di beranda ketika BELUM ada data
    | popularitas nyata (transaksi sukses 30 hari terakhir = 0). Urutan = urutan tampil.
    | Nama harus sama persis dengan nama kategori; kategori yang tidak aktif/tidak punya
    | produk tampil otomatis dilewati. Begitu ada transaksi sukses, urutan memakai penjualan
    | nyata dan label kembali menjadi "Paling Banyak Dicari!".
    */
    'featured_categories' => [
        'MOBILE LEGENDS',
        'FREE FIRE',
        'Magic Chess',
        'PUBG MOBILE',
        'Free Fire Max',
        'Arena Breakout',
        'Call of Duty MOBILE',
        'PLN Pascabayar',
        'TELKOMSEL',
        'DANA',
    ],

    'whatsapp' => [
        'number'  => '6285123607821',
        'display' => '0851-2360-7821',
        'link'    => 'https://wa.me/6285123607821',
    ],

    'instagram' => 'https://www.instagram.com/aligo.topup',
    'tiktok'    => null,
    'facebook'  => null,

    'email'   => 'halo@aligo.id',
    'address' => 'Jl. Fort Timur No.31, RT.3/RW.12, Koja, Kec. Koja, Jkt Utara, Daerah Khusus Ibukota Jakarta 14220',

    /*
    | Google Maps untuk halaman Kontak. 'embed' dipakai sebagai src <iframe>,
    | 'link' dipakai sebagai href kartu "Lokasi" (buka titik yang sama di
    | Google Maps/aplikasi Maps). Koordinat diambil dari parameter 2d/3d pada
    | URL embed yang sama, supaya link & embed selalu menunjuk titik yang sama.
    */
    'maps' => [
        'embed' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3967.1400462124784!2d106.89223117531091!3d-6.111840293874729!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x2e6a1f935ee82f91%3A0x5d99ddbf5ceb7d4e!2sJl.%20Fort%20Timur%20No.31%2C%20RT.3%2FRW.12%2C%20Koja%2C%20Kec.%20Koja%2C%20Jkt%20Utara%2C%20Daerah%20Khusus%20Ibukota%20Jakarta%2014220!5e0!3m2!1sid!2sid!4v1790017271353!5m2!1sid!2sid',
        'link'  => 'https://www.google.com/maps?q=-6.111840293874729,106.89223117531091',
    ],

    'tagline' => 'Top up game dan voucher digital dengan proses otomatis. Pesanan masuk kapan pun, diproses saat itu juga.',

    /*
    | Legalitas & Informasi Usaha (footer). Angka & label disalin persis dari
    | dokumen resmi OSS: NIB-ALIGO.pdf (terbit 28 Sep 2026) dan PSE-ALIGO.pdf /
    | TDPSE-ALIGO.pdf (terbit 30 Sep 2026). Bukan badan hukum PT: jangan tambah
    | "PT" atau logo instansi tanpa dasar resmi. 'penyelenggara' sengaja null
    | (nama pemilik di dokumen belum dikonfirmasi untuk ditampilkan publik);
    | isi untuk menampilkannya.
    */
    'business_legal' => [
        'enabled'      => true,
        'penyelenggara' => null,
        'items' => [
            ['label' => 'Nama Sistem Elektronik',     'value' => 'ALIGO DIGITAL'],
            ['label' => 'Nomor TDPSE',                'value' => '030148.01/DJAI.PSE/09/2026'],
            // 'featured' = kartu tengah (tampil di tengah, lebar penuh baris sendiri).
            ['label' => 'Nomor Kegiatan Usaha',       'value' => '202609-2918-1739-2039-780', 'note' => 'KBLI 47901 — Platform Digital Intermediasi Perdagangan Eceran', 'featured' => true],
            ['label' => 'PB UMKU',                    'value' => '280926009153600000003'],
            ['label' => 'Nomor Induk Berusaha (NIB)', 'value' => '2809260091536'],
        ],
        /*
        | Instansi penerbit dokumen. Komdigi: pse.komdigi.go.id/images/logo-komdigi.png.
        | BKPM: simbol saja (tanpa tulisan) dipotong dari berkas resmi "Logo BKPM
        | (IDN Vers).zip" di bkpm.go.id/id/tentang-bkpm/logo-asset — hanya dipotong
        | & diperkecil, bentuk/warna tidak diubah. Logo OSS (memuat Garuda
        | Pancasila) sengaja TIDAK dipasang.
        */
        'issuers' => [
            [
                'name'  => 'Kementerian Komunikasi dan Digital',
                'doc'   => 'Pendaftaran PSE Lingkup Privat (TDPSE)',
                'logo'  => 'assets/images/legal/komdigi.webp',
                'width' => 300, 'height' => 210,
                'tile'  => 'light', // logo berwarna untuk latar terang
            ],
            [
                'name'  => 'Kementerian Investasi dan Hilirisasi/BKPM',
                'doc'   => 'Penerbitan NIB dan PB UMKU melalui sistem OSS',
                'logo'  => 'assets/images/legal/bkpm-simbol.webp',
                'width' => 142, 'height' => 112,
                'tile'  => 'light', // simbol berwarna untuk latar terang
            ],
        ],
        'note' => 'Sesuai dokumen perizinan berusaha yang diterbitkan melalui sistem OSS: NIB (28 September 2026) dan Pendaftaran Penyelenggara Sistem Elektronik Lingkup Privat (30 September 2026).',
    ],

    // Teks pengantar beranda (H1 + dua paragraf) di bawah banner. Isi hanya
    // produk/metode bayar yang memang ada.
    'home_intro' => [
        'h1'     => 'Top Up Game & Voucher Otomatis 24 Jam',
        'lead'   => 'ALIGO adalah tempat top up game dan voucher digital dengan proses otomatis. Pilih produk, masukkan ID tujuan, bayar, dan pesanan langsung diproses tanpa menunggu admin. Layanan buka 24 jam, termasuk malam hari dan hari libur.',
        'detail' => 'Top up Mobile Legends, Free Fire, PUBG Mobile, Valorant, Genshin Impact, Honor of Kings, dan Call of Duty Mobile tersedia di satu tempat, lengkap dengan saldo DANA, GoPay, dan OVO, voucher Steam dan Roblox, token listrik PLN, serta paket data Telkomsel, XL, dan Axis. Bayar lewat QRIS, e-wallet, virtual account bank, atau Alfamart dan Indomaret.',
    ],

    /*
    | Navigasi utama (header desktop + drawer mobile). 'key' menandai halaman
    | aktif: tiap view mengirim $page dengan nilai yang sama.
    */
    // Urutan render di header: item 'articles' diikuti dropdown "Lainnya"
    // (lihat header.blade.php), lalu sisanya. Jadi urutan tampil:
    // Top Up | Informasi & Berita | Lainnya ▾ | Cek Transaksi.
    // Kalkulator & Leaderboard TIDAK jadi menu utama — hanya di dalam "Lainnya".
    'nav' => [
        ['key' => 'home',        'href' => '/',            'label' => 'Top Up',        'icon' => 'bolt',    'enabled' => true],
        ['key' => 'articles',    'href' => '/informasi',   'label' => 'Informasi & Berita', 'icon' => 'news', 'enabled' => true],
        ['key' => 'invoices',    'href' => '/invoices',    'label' => 'Cek Transaksi', 'icon' => 'receipt', 'enabled' => true],
        ['key' => 'confirm',     'href' => '/konfirmasi-pembayaran', 'label' => 'Konfirmasi Bayar', 'icon' => 'wallet', 'enabled' => true],
    ],

    // Isi grup "Kalkulator" di dalam dropdown "Lainnya" (header desktop +
    // submenu drawer). Kosongkan array untuk menyembunyikan grupnya. Item
    // "Leaderboard" pada dropdown itu di-render langsung di header.blade.php.
    'calculators' => [
        ['href' => '/calculator/winrate',     'label' => 'Win Rate',    'desc' => 'Match untuk capai target win rate', 'icon' => 'calculator', 'enabled' => true],
        ['href' => '/calculator/magic-wheel', 'label' => 'Magic Wheel', 'desc' => 'Estimasi diamond event Magic Wheel', 'icon' => 'calculator', 'enabled' => true],
        ['href' => '/calculator/zodiac',      'label' => 'Zodiac',      'desc' => 'Estimasi diamond event Zodiac',      'icon' => 'calculator', 'enabled' => true],
    ],

    // Slug kategori Mobile Legends untuk CTA "Top Up Diamond" di kalkulator.
    // Dipakai StorefrontController::mobileLegendsTopupUrl(); bila kategorinya
    // tidak ketemu, CTA jatuh ke beranda (tidak pernah link mati).
    'calculator_topup_slug' => 'mobile-legends',

    // Menu akun (dropdown navbar untuk user login) sekarang berasal dari
    // config/dashboard.php lewat App\Support\DashboardNav::accountMenu() —
    // satu sumber dengan sidebar dashboard, jadi tidak ada lagi tautan ke
    // halaman yang tidak ada (dulu "Mutasi Saldo" dan "Affiliate" → 404).

    'legal' => [
        ['href' => '/faq',               'label' => 'FAQ',                'icon' => 'info',   'enabled' => true],
        ['href' => '/refund-policy',     'label' => 'Refund policy',      'icon' => 'wallet', 'enabled' => true],
        ['href' => '/syarat-ketentuan',  'label' => 'Syarat & ketentuan', 'icon' => 'doc',    'enabled' => true],
        ['href' => '/kebijakan-privasi', 'label' => 'Kebijakan privasi',  'icon' => 'shield', 'enabled' => true],
        ['href' => '/kontak',            'label' => 'Kontak',             'icon' => 'headset', 'enabled' => true],
    ],

    /*
    | Bar bawah khusus mobile. Jumlah kolomnya mengikuti entri yang aktif.
    */
    'bottom_nav' => [
        ['key' => 'home',     'href' => '/',          'label' => 'Beranda',   'icon' => 'bolt',    'enabled' => true],
        ['key' => 'articles', 'href' => '/informasi', 'label' => 'Info',      'icon' => 'news',    'enabled' => true],
        ['key' => 'katalog',  'href' => '/#katalog',  'label' => 'Top Up',    'icon' => 'plus',    'enabled' => true, 'main' => true],
        ['key' => 'invoices', 'href' => '/invoices',  'label' => 'Transaksi', 'icon' => 'receipt', 'enabled' => true],
        ['key' => 'akun',     'href' => '/dashboard', 'label' => 'Akun',      'icon' => 'user',    'enabled' => true],
    ],

    /*
    | Section "Alasan Memilih ALIGO". Statis; tidak ada sumber data lain yang
    | masuk akal untuk ini.
    */
    'advantages' => [
        ['icon' => 'bolt',    'tone' => 'lime',  'title' => 'Otomatis & Instan',    'text' => 'Sistem serba otomatis, pesanan langsung masuk seketika.'],
        ['icon' => 'wallet',  'tone' => 'blue',  'title' => 'Pembayaran Fleksibel', 'text' => 'Puluhan jalur pembayaran siap memudahkan transaksi harianmu.'],
        ['icon' => 'lock',    'tone' => 'amber', 'title' => 'Tanpa Akses Password', 'text' => 'Cukup kirimkan ID tujuan, keamanan akunmu adalah prioritas kami.'],
        ['icon' => 'headset', 'tone' => 'pink',  'title' => 'Selalu Siap 24 Jam',   'text' => 'Order kapan pun kamu butuh, transaksi langsung jalan tanpa tunda.'],
    ],

    /*
    | Logo metode pembayaran di beranda. Murni etalase: kanal yang benar-benar
    | aktif ditentukan Tripay, bukan daftar ini. Berkasnya sudah ada di
    | public/assets/images/payment.
    */
    /*
    | Section "Informasi & Berita" di beranda sekarang berasal dari tabel
    | articles (modul CRUD admin, App\Http\Controllers\ArticleController) —
    | BUKAN lagi array tetap di sini. Array 'news' yang sebelumnya ada di
    | bagian ini sudah dihapus; kalau butuh mengubah konten artikel, lakukan
    | lewat panel admin (Admin → Informasi & Berita), bukan menyunting file ini.
    */

    'payment_logos' => [
        ['file' => 'qris.webp',          'name' => 'QRIS'],
        ['file' => 'gopay.webp',         'name' => 'GoPay'],
        ['file' => 'ovo.webp',           'name' => 'OVO'],
        ['file' => 'dana.webp',          'name' => 'DANA'],
        ['file' => 'shopeepay.webp',     'name' => 'ShopeePay'],
        ['file' => 'linkaja.webp',       'name' => 'LinkAja'],
        ['file' => 'bca-va.webp',        'name' => 'BCA Virtual Account'],
        ['file' => 'bni-va.webp',        'name' => 'BNI Virtual Account'],
        ['file' => 'bri-va.webp',        'name' => 'BRI Virtual Account'],
        ['file' => 'mandiri-va.webp',    'name' => 'Mandiri Virtual Account'],
        ['file' => 'permata-va.webp',    'name' => 'Permata Virtual Account'],
        ['file' => 'cimb-niaga-va.webp', 'name' => 'CIMB Niaga Virtual Account'],
        ['file' => 'bsi-va.webp',         'name' => 'BSI Virtual Account'],
        ['file' => 'danamon-va.webp',    'name' => 'Danamon Virtual Account'],
        ['file' => 'btn-va.webp',         'name' => 'BTN Virtual Account'],
        ['file' => 'ocbc-va.webp',        'name' => 'OCBC Virtual Account'],
        ['file' => 'alfamart.webp',      'name' => 'Alfamart'],
        ['file' => 'indomaret.webp',     'name' => 'Indomaret'],
    ],

    /*
    | Ticker "order berjalan" di header. Diisi transaksi sukses terakhir dan
    | di-cache; lihat App\Support\StorefrontTicker.
    */
    'ticker' => [
        'limit' => 8,
        'ttl'   => 120, // detik
    ],

    /*
    | Notifikasi "social proof" di beranda (public/assets/js/social-proof.js).
    |
    | BUKAN data transaksi: nama pembeli/waktu dikarang di klien, produk & item
    | diambil dari katalog nyata lewat StorefrontController::socialProofPool().
    | Hanya tampil di beranda supaya tidak pernah menabrak sticky CTA / tombol
    | WhatsApp / toast di halaman produk & checkout.
    */
    'social_proof' => [
        'enabled'       => true,
        'first_delay'   => 6000,   // ms sebelum notif pertama
        'interval_min'  => 15000,  // ms — jeda minimum antar notif
        'interval_max'  => 20000,  // ms — jeda maksimum antar notif
        'visible'       => 5000,   // ms — lama satu notif terlihat
        'window_hours'  => 72,     // jam — hanya transaksi sukses sedalam ini yang boleh ditampilkan
        'limit'         => 30,     // maksimal entri (nama depan unik)
        'cache_ttl'     => 120,    // detik — singkat supaya produk nonaktif cepat hilang
    ],

    /*
    | Section "Layanan Digital Terfavorit" di beranda — daftar tetap yang sama
    | dengan aligo-statuc-new/index.php (assets/data/quicklinks.json), bukan
    | query otomatis. Tiap entri menunjuk ke slug service_categories yang
    | sungguhan lewat 'slug'; StorefrontController::quickLinks() melihat isi
    | slug itu di database dan melewati entri yang belum ada / nonaktif,
    | supaya daftar ini aman ditambah sebelum kategorinya dibuat admin.
    |
    | 'icon' menunjuk ke public/assets/images/quicklinks/{icon} — bukan
    | thumbnail kategori (image_thumb/storage/...), karena ikon rail ini
    | memang aset ikon flat, bukan foto produk.
    |
    | Dua entri pertama ("Pulsa" dan "Paket Data") TIDAK diisi slug: katalog
    | saat ini tidak punya kategori umbrella "Pulsa" atau "Paket Data" — tiap
    | operator (Telkomsel, XL, Axis, Tri, ...) adalah kategori sendiri-sendiri.
    | Keduanya tidak dirender sampai 'slug' diisi. Lihat catatan di
    | README-INTEGRASI.md.
    */
    'quicklinks' => [
        ['label' => 'Pulsa',       'icon' => 'pulsa.svg',       'slug' => null],
        ['label' => 'Paket Data',  'icon' => 'paket-data.svg',  'slug' => null],
        ['label' => 'PLN',         'icon' => 'pln.svg',         'slug' => 'prepaid-pln'],
        ['label' => 'Netflix',     'icon' => 'netflix.svg',     'slug' => 'game-netflix-premium'],
        ['label' => 'Vidio',       'icon' => 'vidio.svg',       'slug' => 'game-vidio-premier'],
        ['label' => 'Vision+',     'icon' => 'vision-plus.svg', 'slug' => 'game-vision-plus'],
        ['label' => 'Spotify',     'icon' => 'spotify.svg',     'slug' => 'game-spotify-premium'],
        ['label' => 'Prime Video', 'icon' => 'prime-video.svg', 'slug' => 'game-amazon-prime-video'],
        ['label' => 'Canva PRO',   'icon' => 'canva.svg',       'slug' => 'game-canva-pro'],
        ['label' => 'CapCut Pro',  'icon' => 'capcut.svg',      'slug' => 'game-capcut-pro'],
        ['label' => 'Indomaret',   'icon' => 'indomaret.svg',   'slug' => 'prepaid-indomaret'],
        ['label' => 'Alfamart',    'icon' => 'alfamart.svg',    'slug' => 'prepaid-alfamart-voucher'],
    ],

    /*
    | Label "⚡ Pengiriman Instan" pada kartu nominal (kanan bawah kartu).
    |
    | Berlaku untuk game/topup/prepaid/voucher/streaming. TIDAK berlabel:
    | sosial media (kind=social — lihat ServiceLabel::showsInstantLabel()),
    | via-login, joki, dan nominal yang sedang habis (pengecualian per-SKU,
    | lihat StorefrontController::nominalItem()). Murni presentation label —
    | tidak mencerminkan/mengubah timing fulfillment sebenarnya (dispatch
    | provider, webhook, polling, reconcile tetap apa adanya).
    | Matikan total: STOREFRONT_INSTANT_LABEL=false.
    */
    'instant_label' => [
        'enabled' => (bool) env('STOREFRONT_INSTANT_LABEL', true),
    ],

    /*
    | Ikon SVG inline (viewBox 24, stroke 1.8). Dipakai <x-ag-icon name="..." />.
    | Dipindah dari ag_icon() di partials/config.php.
    */
    'icons' => [
        'gamepad' => '<rect x="2.5" y="7" width="19" height="11" rx="5.5"/><path d="M7.5 10.5v4M5.5 12.5h4"/><circle cx="15.5" cy="11.5" r=".7"/><circle cx="18" cy="13.7" r=".7"/>',
        'ticket' => '<path d="M3 8.5A1.5 1.5 0 0 1 4.5 7h15A1.5 1.5 0 0 1 21 8.5V10a2 2 0 0 0 0 4v1.5a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 15.5V14a2 2 0 0 0 0-4z"/><path d="M14 7v2M14 11v2M14 15v2"/>',
        'signal' => '<path d="M4.5 10.5a10.5 10.5 0 0 1 15 0M7.7 13.7a6 6 0 0 1 8.6 0"/><circle cx="12" cy="17.6" r="1.1"/>',
        'check' => '<circle cx="12" cy="12" r="9"/><path d="m8.5 12.3 2.4 2.4 4.6-4.9"/>',
        'bolt' => '<path d="M13 2 4.5 13.2c-.4.5 0 1.3.7 1.3H11l-1 8.5 8.5-11.2c.4-.5 0-1.3-.7-1.3H12z"/>',
        'news' => '<path d="M4 5.5h11a1 1 0 0 1 1 1v12H5.5A1.5 1.5 0 0 1 4 17z"/><path d="M16 9h2.5A1.5 1.5 0 0 1 20 10.5V17a1.5 1.5 0 0 1-1.5 1.5H16"/><path d="M7 9h5M7 12.5h5M7 16h3"/>',
        'tag' => '<path d="M20.6 12.4 12.4 20.6a2 2 0 0 1-2.8 0l-6.2-6.2a2 2 0 0 1-.6-1.4V4.5A1.5 1.5 0 0 1 4.3 3h8.5a2 2 0 0 1 1.4.6l6.4 6.4a1.4 1.4 0 0 1 0 2.4z"/><circle cx="7.5" cy="7.5" r="1.3"/>',
        'receipt' => '<path d="M6 2.5h12v19l-2.2-1.5-2 1.5-2-1.5-2 1.5L6 21.5z"/><path d="M9.5 8.5h5M9.5 12.5h5M9.5 16.5h3"/>',
        'trophy' => '<path d="M7 4h10v5a5 5 0 0 1-10 0z"/><path d="M7 5.5H4.5v1A3.5 3.5 0 0 0 8 10M17 5.5h2.5v1A3.5 3.5 0 0 1 16 10"/><path d="M12 14v3.5M8.5 21h7l-.7-3.5h-5.6z"/>',
        'calculator' => '<rect x="5" y="2.5" width="14" height="19" rx="2.5"/><path d="M8.5 6.5h7"/><path d="M9 11h.01M12 11h.01M15 11h.01M9 14.5h.01M12 14.5h.01M15 14.5h.01M9 18h.01M12 18h3"/>',
        'chart' => '<path d="M4 20V12M10 20V5M16 20v-6M21 20H3"/>',
        'wheel' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="2.2"/><path d="M12 3v6.8M12 14.2V21M3 12h6.8M14.2 12H21"/>',
        'star' => '<path d="m12 3.5 2.6 5.4 5.9.8-4.3 4.1 1.1 5.9L12 17l-5.3 2.7 1.1-5.9-4.3-4.1 5.9-.8z"/>',
        'search' => '<circle cx="11" cy="11" r="7.5"/><path d="m21 21-4.3-4.3"/>',
        'menu' => '<path d="M4 6.5h16M4 12h16M4 17.5h11"/>',
        'caret' => '<path d="m6 9 6 6 6-6"/>',
        'chevron' => '<path d="m9 6 6 6-6 6"/>',
        'grid' => '<rect x="3.5" y="3.5" width="7" height="7" rx="2"/><rect x="13.5" y="3.5" width="7" height="7" rx="2"/><rect x="3.5" y="13.5" width="7" height="7" rx="2"/><rect x="13.5" y="13.5" width="7" height="7" rx="2"/>',
        'wallet' => '<path d="M3.5 8.5A2.5 2.5 0 0 1 6 6h12a2.5 2.5 0 0 1 2.5 2.5v9A2.5 2.5 0 0 1 18 20H6a2.5 2.5 0 0 1-2.5-2.5z"/><path d="M3.5 9.5h17M16.5 14h1.5"/>',
        'users' => '<circle cx="9" cy="8.5" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 5.2a3.5 3.5 0 0 1 0 6.6M17.5 14.5a6.5 6.5 0 0 1 4 5.5"/>',
        'user' => '<circle cx="12" cy="8.5" r="3.8"/><path d="M4.5 20.5a7.5 7.5 0 0 1 15 0"/>',
        'logout' => '<path d="M15 4.5h2.5A2.5 2.5 0 0 1 20 7v10a2.5 2.5 0 0 1-2.5 2.5H15"/><path d="M10 16.5 5.5 12 10 7.5M5.5 12H16"/>',
        'whatsapp' => '<path d="M3.5 20.5 5 16.4A8 8 0 1 1 8.2 19.4z"/><path d="M9 9.2c.3 2.6 2.6 4.9 5.2 5.2.5.1 1-.3 1.1-.8l.1-.6-2-.9-.8.9a6 6 0 0 1-2.2-2.2l.9-.8-.9-2-.6.1c-.5.1-.9.6-.8 1.1z"/>',
        'doc' => '<path d="M6 3.5h7l5 5v12H6z"/><path d="M13 3.5v5h5M9 13h6M9 16.5h4"/>',
        'shield' => '<path d="M12 3 5 6v5.5c0 4.3 2.9 7.9 7 9.5 4.1-1.6 7-5.2 7-9.5V6z"/><path d="m9.2 12 2 2 3.6-3.8"/>',
        'info' => '<circle cx="12" cy="12" r="9.5"/><path d="M12 11v5.5M12 7.8h.01"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5.2l3.2 2"/>',
        'headset' => '<path d="M4 13v-1a8 8 0 0 1 16 0v1"/><path d="M4 13h2.2a1 1 0 0 1 1 1v3.5a1 1 0 0 1-1 1H5.5A1.5 1.5 0 0 1 4 17zM20 13h-2.2a1 1 0 0 0-1 1v3.5a1 1 0 0 0 1 1h.7a1.5 1.5 0 0 0 1.5-1.5z"/><path d="M20 17.5v.5a3 3 0 0 1-3 3h-2.5"/>',
        'lock' => '<rect x="4.5" y="10" width="15" height="10.5" rx="2.5"/><path d="M8 10V7.5a4 4 0 0 1 8 0V10"/>',
        'mail' => '<rect x="3" y="5.5" width="18" height="13" rx="2.5"/><path d="m4 7.5 8 6 8-6"/>',
        'location' => '<path d="M12 21s7-7.6 7-12.5a7 7 0 1 0-14 0C5 13.4 12 21 12 21z"/><circle cx="12" cy="8.5" r="2.3"/>',
        'coins' => '<ellipse cx="12" cy="6.5" rx="7.5" ry="3"/><path d="M4.5 6.5v5c0 1.7 3.4 3 7.5 3s7.5-1.3 7.5-3v-5"/><path d="M4.5 11.5v5c0 1.7 3.4 3 7.5 3s7.5-1.3 7.5-3v-5"/>',
        'plus' => '<path d="M12 5.5v13M5.5 12h13"/>',
        'instagram' => '<rect x="3.5" y="3.5" width="17" height="17" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17 7h.01"/>',
        'tiktok' => '<path d="M15.2 4c.4 2 1.9 3.4 3.9 3.6v2.7c-1.3 0-2.6-.4-3.7-1.1v5.6a5.4 5.4 0 1 1-5.4-5.4c.3 0 .5 0 .8.1v2.8a2.6 2.6 0 1 0 1.8 2.5V4z"/>',
        'facebook' => '<path d="M14.5 8.5h-1.6c-.5 0-.9.4-.9.9v1.8h2.4l-.4 2.6h-2v6.7H9.4v-6.7H7.5v-2.6h1.9V9c0-2.1 1.3-3.5 3.3-3.5h1.8z"/>',

        /*
        | Badge layanan. Dipakai App\Support\ServiceLabel untuk mengganti emoji
        | marketing yang ditempel provider VIPayment di nama layanan (⚡🔥⭐💧♻⛔…)
        | dengan ikon SVG yang seragam. Gaya mengikuti ikon lain di daftar ini.
        */
        'flame' => '<path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.4-.5-2-1-3-1.1-2.1-.2-4 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.2.4-2.3 1-3a2.5 2.5 0 0 0 2 2.5z"/>',
        'droplet' => '<path d="M12 22a7 7 0 0 0 7-7c0-2-1-3.9-3-5.5S12.5 5.5 12 3c-.5 2.5-2 4.9-4 6.5S5 13 5 15a7 7 0 0 0 7 7z"/>',
        'refresh' => '<path d="M3 12a9 9 0 0 1 15-6.7L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-15 6.7L3 16"/><path d="M3 21v-5h5"/>',
        'ban' => '<circle cx="12" cy="12" r="9.5"/><path d="M5.3 5.3l13.4 13.4"/>',
        'rocket' => '<path d="M12 2.5c2.9 2.6 4.3 6.2 4.3 10.3l-1.8 3.2H9.5l-1.8-3.2C7.7 8.7 9.1 5.1 12 2.5z"/><path d="M9.5 16 6.5 19l3.4-1.1M14.5 16l3 3-3.4-1.1"/><circle cx="12" cy="10" r="1.7"/>',
        'sparkles' => '<path d="m12 3-1.9 5.8a2 2 0 0 1-1.3 1.3L3 12l5.8 1.9a2 2 0 0 1 1.3 1.3L12 21l1.9-5.8a2 2 0 0 1 1.3-1.3L21 12l-5.8-1.9a2 2 0 0 1-1.3-1.3z"/><path d="M5 3v4M3 5h4M19 17v4M17 19h4"/>',
    ],

    /*
    | Emoji marketing dari provider → nama ikon di 'icons' di atas.
    | Sumber tunggal untuk App\Support\ServiceLabel; jangan menaruh pemetaan
    | ini di JS/Blade. Emoji yang TIDAK ada di sini (emoji reaksi Love/Angry,
    | bendera negara, dsb.) tetap dihapus dari tampilan tetapi tanpa ikon
    | pengganti — maknanya sudah ada di teks nama layanan.
    */
    'service_badges' => [
        "\u{26A1}"  => 'bolt',      // ⚡ instant / fast start
        "\u{1F525}" => 'flame',     // 🔥 populer / best-seller
        "\u{2B50}"  => 'star',      // ⭐ kualitas / HQ
        "\u{1F31F}" => 'star',      // 🌟
        "\u{1F48E}" => 'star',      // 💎
        "\u{1F4A7}" => 'droplet',   // 💧 drip-feed
        "\u{267B}"  => 'refresh',   // ♻ refill / auto-refill
        "\u{1F504}" => 'refresh',   // 🔄
        "\u{26D4}"  => 'ban',       // ⛔ no refill / restricted
        "\u{1F6AB}" => 'ban',       // 🚫
        "\u{1F680}" => 'rocket',    // 🚀 super cepat
        "\u{1F929}" => 'sparkles',  // 🤩 unggulan
        "\u{2728}"  => 'sparkles',  // ✨
        "\u{1F389}" => 'sparkles',  // 🎉 promo / bonus
        "\u{1F3C6}" => 'trophy',    // 🏆

        // Emoji reaksi (Like 👍 / Love ❤️ / Haha 😆 …) & bendera negara
        // SENGAJA tidak dipetakan: kata "Like"/"Love"/"Haha"/region-nya sudah
        // tertera di nama layanan, jadi cukup dihapus tanpa ikon pengganti.
    ],

];
