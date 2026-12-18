<?php

/**
 * Panduan pengisian Data Akun untuk setiap kategori produk ALIGO.
 *
 * Ditampilkan di modal "Panduan" (ikon info di dekat input Data Tujuan) pada
 * halaman detail produk. Kunci dicocokkan berdasarkan nama kategori
 * (case-insensitive) atau fallback berdasarkan preset input (ProductInputResolver).
 */

return [
    'by_category' => [
        // ── GAME ─────────────────────────────────────────────────────────────
        'mobile legends' => [
            'title' => 'Panduan Data Akun Mobile Legends',
            'fields' => ['User ID (wajib)', 'Zone ID / Server (wajib)'],
            'example' => 'User ID: 12345678 | Server: 1234',
            'steps' => [
                'Buka aplikasi Mobile Legends: Bang Bang di perangkat Anda.',
                'Ketuk foto profil (avatar) di pojok kiri atas layar utama.',
                'Lihat bagian kanan profil: terdapat angka dengan format ID (Zone), contoh 12345678 (1234).',
                'Masukkan angka sebelum tanda kurung ke kolom User ID, dan angka di dalam tanda kurung ke kolom Server.',
            ],
            'note' => 'Pastikan User ID dan Zone ID sesuai akun tujuan. Kesalahan ID dapat menyebabkan diamond terkirim ke akun lain.',
        ],
        'magic chess' => [
            'title' => 'Panduan Data Akun Magic Chess: Go Go',
            'fields' => ['User ID (wajib)', 'Zone ID / Server (wajib)'],
            'example' => 'User ID: 12345678 | Server: 1234',
            'steps' => [
                'Buka game Magic Chess: Go Go.',
                'Ketuk foto profil di pojok kiri atas lobi.',
                'Salin User ID dan Zone ID (angka di dalam tanda kurung) yang tertera pada halaman profil.',
            ],
            'note' => 'Gunakan ID akun Magic Chess: Go Go yang aktif.',
        ],
        'free fire' => [
            'title' => 'Panduan Data Akun Free Fire',
            'fields' => ['Player ID (wajib)'],
            'example' => 'Player ID: 1234567890',
            'steps' => [
                'Buka aplikasi Garena Free Fire.',
                'Ketuk banner profil / nickname Anda di pojok kiri atas lobi.',
                'Player ID berupa deretan angka tertera tepat di bawah nickname Anda (tersedia tombol salin).',
            ],
            'note' => 'Hanya memerlukan Player ID tanpa Server/Zone ID.',
        ],
        'pubg mobile' => [
            'title' => 'Panduan Data Akun PUBG Mobile',
            'fields' => ['Character ID / User ID (wajib)'],
            'example' => 'User ID: 5123456789',
            'steps' => [
                'Buka aplikasi PUBG Mobile.',
                'Ketuk ikon profil (avatar) di pojok kiri atas layar utama.',
                'Character ID (deretan angka) tertera di atas atau samping nickname Anda.',
                'Gunakan tombol Cek Username untuk memverifikasi nickname sebelum checkout.',
            ],
            'note' => 'Hanya mendukung server Global/Indonesia (bukan versi KR/JP/VN/TW).',
        ],
        'genshin impact' => [
            'title' => 'Panduan Data Akun Genshin Impact',
            'fields' => ['UID (wajib, 9 digit)', 'Server (wajib)'],
            'example' => 'UID: 801234567 | Server: Asia',
            'steps' => [
                'Buka game Genshin Impact dan masuk ke dalam dunia game.',
                'Lihat pojok kanan bawah layar: UID 9 digit selalu tampil di sana (atau buka Menu Paimon di pojok kiri atas).',
                'Pilih Server yang sesuai dengan akun Anda (Asia, America, Europe, atau TW/HK/MO).',
            ],
            'note' => 'Digit pertama UID biasanya menandakan server (8 = Asia, 6 = America, 7 = Europe, 9 = TW/HK/MO).',
        ],
        'honkai star rail' => [
            'title' => 'Panduan Data Akun Honkai: Star Rail',
            'fields' => ['UID (wajib, 9 digit)', 'Server (wajib)'],
            'example' => 'UID: 801234567 | Server: Asia',
            'steps' => [
                'Buka game Honkai: Star Rail.',
                'UID 9 digit terlihat di pojok kiri bawah layar atau di dalam menu Ponsel (Phone) di bawah nickname.',
                'Pilih Server yang sesuai dengan akun Anda (Asia, America, Europe, atau TW/HK/MO).',
            ],
            'note' => 'Pastikan UID dan Server cocok agar Oneiric Shard masuk ke akun yang benar.',
        ],
        'zenless zone zero' => [
            'title' => 'Panduan Data Akun Zenless Zone Zero',
            'fields' => ['UID (wajib, 10 digit)'],
            'example' => 'UID: 1301234567',
            'steps' => [
                'Buka game Zenless Zone Zero.',
                'Buka menu profil Inter-Knot di pojok kiri atas layar.',
                'Salin UID yang tertera di bawah nama Proxy Anda.',
            ],
            'note' => 'Pastikan akun berada pada server yang didukung (umumnya Asia / SEA untuk digit awal 13).',
        ],
        'valorant' => [
            'title' => 'Panduan Data Akun Valorant',
            'fields' => ['Riot ID lengkap dengan Tagline (wajib)'],
            'example' => 'Riot ID: PlayerName#1234',
            'steps' => [
                'Buka klien Valorant di PC atau login ke account.riotgames.com.',
                'Arahkan kursor ke kartu profil Anda di pojok kanan atas lobi.',
                'Salin Riot ID lengkap beserta tanda # dan Tagline-nya (contoh: AligoPlayer#ID01).',
            ],
            'note' => 'Wajib menyertakan tanda # beserta Tagline. Berlaku untuk region Indonesia / APAC.',
        ],
        'league of legends wild rift' => [
            'title' => 'Panduan Data Akun League of Legends: Wild Rift',
            'fields' => ['Riot ID lengkap dengan Tagline (wajib)'],
            'example' => 'Riot ID: SummonerName#1234',
            'steps' => [
                'Buka aplikasi League of Legends: Wild Rift.',
                'Ketuk ikon profil di pojok kiri atas layar utama.',
                'Ketuk ikon salin di samping nama akun Anda untuk menyalin Riot ID#Tagline.',
            ],
            'note' => 'Sertakan tanda # dan Tagline agar Wild Cores masuk ke akun yang benar.',
        ],
        'call of duty mobile' => [
            'title' => 'Panduan Data Akun Call of Duty: Mobile',
            'fields' => ['OpenID (wajib)'],
            'example' => 'OpenID: 1234567890123456789',
            'steps' => [
                'Buka aplikasi Call of Duty: Mobile (Garena).',
                'Ketuk ikon Pengaturan (roda gigi) di pojok kanan atas.',
                'Pilih tab Legal & Privacy (Hukum & Privasi).',
                'Salin deretan angka PlayerID / OpenID yang tertera di sana.',
            ],
            'note' => 'Gunakan OpenID dari menu Legal & Privacy, bukan UID profil biasa.',
        ],
        'arena of valor' => [
            'title' => 'Panduan Data Akun Arena of Valor (AOV)',
            'fields' => ['OpenID (wajib)'],
            'example' => 'OpenID: 123456789012345678',
            'steps' => [
                'Buka aplikasi Arena of Valor (Garena).',
                'Ketuk ikon Pengaturan (roda gigi) di pojok kanan atas lobi.',
                'Pilih tab Umum / General, lalu ketuk tombol OpenID di bagian bawah.',
                'Salin deretan angka OpenID Anda.',
            ],
            'note' => 'Pastikan menggunakan OpenID akun Garena Indonesia.',
        ],
        'garena' => [
            'title' => 'Panduan Data Akun Garena Shell',
            'fields' => ['Nomor HP / ID Tujuan (wajib)'],
            'example' => 'Contoh: 081234567890 atau User ID Garena',
            'steps' => [
                'Masukkan nomor HP aktif atau ID akun Garena sesuai kebutuhan pengiriman kode/topup.',
                'Pastikan data yang dimasukkan benar sebelum melanjutkan pembayaran.',
            ],
            'note' => 'Kode voucher atau konfirmasi pengiriman akan tersedia pada halaman invoice setelah pembayaran berhasil.',
        ],
        'honor of kings' => [
            'title' => 'Panduan Data Akun Honor of Kings',
            'fields' => ['Player ID / UID (wajib)'],
            'example' => 'Player ID: 123456789012345',
            'steps' => [
                'Buka aplikasi Honor of Kings.',
                'Ketuk foto profil di pojok kiri atas lobi.',
                'Ketuk ikon Pengaturan / Lihat UID di halaman profil untuk menyalin Player ID Anda.',
            ],
            'note' => 'Hanya memerlukan Player ID tanpa Server ID.',
        ],
        'blood strike' => [
            'title' => 'Panduan Data Akun Blood Strike',
            'fields' => ['User ID (wajib)'],
            'example' => 'User ID: 123456789012',
            'steps' => [
                'Buka game Blood Strike.',
                'Ketuk avatar profil di pojok kiri atas lobi.',
                'Salin deretan angka User ID yang tertera di bawah nickname Anda.',
            ],
            'note' => 'Pastikan seluruh digit User ID dimasukkan tanpa spasi.',
        ],
        'delta force' => [
            'title' => 'Panduan Data Akun Delta Force',
            'fields' => ['Player ID / OpenID (wajib)'],
            'example' => 'Player ID: 123456789012345',
            'steps' => [
                'Buka game Delta Force.',
                'Masuk ke halaman Profil akun Anda di pojok kanan/kiri layar.',
                'Salin deretan angka Player ID / UID yang tertera pada profil.',
            ],
            'note' => 'Periksa kembali ID akun Anda sebelum melanjutkan pembayaran.',
        ],
        'eggy party' => [
            'title' => 'Panduan Data Akun Eggy Party',
            'fields' => ['User ID (wajib)'],
            'example' => 'User ID: 1234567890',
            'steps' => [
                'Buka aplikasi Eggy Party.',
                'Ketuk avatar profil di pojok kiri atas lobi.',
                'Salin angka ID yang tertera di bawah nama karakter Anda.',
            ],
            'note' => 'Pastikan server akun Anda adalah Asia/SEA.',
        ],
        'fc mobile' => [
            'title' => 'Panduan Data Akun EA SPORTS FC Mobile',
            'fields' => ['UID (wajib)'],
            'example' => 'UID: 123456789012345678',
            'steps' => [
                'Buka aplikasi EA SPORTS FC Mobile.',
                'Ketuk ikon Pengaturan (roda gigi) di pojok kanan atas layar utama.',
                'Lihat deretan angka UID di bagian atas atau pojok kanan atas menu Pengaturan, lalu salin.',
            ],
            'note' => 'Gunakan UID numerik dari menu Pengaturan, bukan nama tim/nickname.',
        ],
        'stumble guys' => [
            'title' => 'Panduan Data Akun Stumble Guys',
            'fields' => ['Username / In-Game Name (wajib)'],
            'example' => 'Username: PlayerName123',
            'steps' => [
                'Buka aplikasi Stumble Guys.',
                'Ketuk kotak profil di pojok kiri atas layar utama.',
                'Salin Username (nama dalam game) persis termasuk huruf besar/kecil dan simbol jika ada.',
            ],
            'note' => 'Perhatikan huruf kapital dan simbol pada username Anda agar pengiriman tidak gagal.',
        ],
        'super sus' => [
            'title' => 'Panduan Data Akun Super Sus',
            'fields' => ['Space ID (wajib)'],
            'example' => 'Space ID: 123456789',
            'steps' => [
                'Buka aplikasi Super Sus.',
                'Ketuk foto profil di pojok kiri atas lobi.',
                'Salin deretan angka Space ID yang tertera di bawah nickname Anda.',
            ],
            'note' => 'Masukkan angka Space ID saja tanpa spasi.',
        ],

        // ── PULSA & PAKET DATA ───────────────────────────────────────────────
        'telkomsel' => [
            'title' => 'Panduan Pengisian Nomor Telkomsel',
            'fields' => ['Nomor HP Telkomsel aktif (wajib)'],
            'example' => '081234567890',
            'steps' => [
                'Masukkan nomor HP Telkomsel (SimPATI, Kartu AS, Loop) yang diawali 08.',
                'Pastikan nomor masih aktif dan tidak dalam masa tenggang.',
            ],
            'note' => 'Jangan gunakan spasi, tanda hubung (-), atau awalan +62.',
        ],
        'indosat' => [
            'title' => 'Panduan Pengisian Nomor Indosat IM3',
            'fields' => ['Nomor HP Indosat aktif (wajib)'],
            'example' => '085612345678',
            'steps' => [
                'Masukkan nomor HP Indosat Ooredoo Hutchison (IM3 / Mentari) diawali 08.',
                'Pastikan nomor aktif agar pulsa atau paket data langsung masuk.',
            ],
            'note' => 'Periksa kembali digit nomor sebelum membayar.',
        ],
        'xl' => [
            'title' => 'Panduan Pengisian Nomor XL',
            'fields' => ['Nomor HP XL aktif (wajib)'],
            'example' => '081712345678',
            'steps' => [
                'Masukkan nomor HP XL Axiata yang diawali 08.',
                'Pastikan kartu tidak sedang dalam masa tenggang.',
            ],
            'note' => 'Tanpa spasi atau tanda baca.',
        ],
        'axis' => [
            'title' => 'Panduan Pengisian Nomor AXIS',
            'fields' => ['Nomor HP AXIS aktif (wajib)'],
            'example' => '083812345678',
            'steps' => [
                'Masukkan nomor HP AXIS yang diawali 08.',
                'Pastikan nomor aktif dan benar.',
            ],
            'note' => 'Untuk produk Aktivasi Voucher, pastikan membaca keterangan nominal terlebih dahulu.',
        ],
        'tri' => [
            'title' => 'Panduan Pengisian Nomor Tri (3)',
            'fields' => ['Nomor HP Tri aktif (wajib)'],
            'example' => '089612345678',
            'steps' => [
                'Masukkan nomor HP Tri (3) yang diawali 08.',
                'Pastikan nomor aktif sebelum melanjutkan pembayaran.',
            ],
            'note' => 'Tanpa spasi atau awalan +62.',
        ],
        'smartfren' => [
            'title' => 'Panduan Pengisian Nomor Smartfren',
            'fields' => ['Nomor HP Smartfren aktif (wajib)'],
            'example' => '088112345678',
            'steps' => [
                'Masukkan nomor HP Smartfren yang diawali 088.',
                'Pastikan nomor aktif agar pulsa atau paket data langsung aktif.',
            ],
            'note' => 'Tanpa spasi atau tanda baca.',
        ],
        'by.u' => [
            'title' => 'Panduan Pengisian Nomor by.U',
            'fields' => ['Nomor HP by.U aktif (wajib)'],
            'example' => '085155123456',
            'steps' => [
                'Masukkan nomor HP by.U Anda yang diawali 0851.',
                'Pastikan nomor aktif di aplikasi by.U.',
            ],
            'note' => 'Tanpa spasi atau awalan +62.',
        ],

        // ── E-WALLET ─────────────────────────────────────────────────────────
        'dana' => [
            'title' => 'Panduan Top Up Saldo DANA',
            'fields' => ['Nomor HP terdaftar di DANA (wajib)'],
            'example' => '081234567890',
            'steps' => [
                'Masukkan nomor HP yang terdaftar pada akun DANA tujuan.',
                'Pastikan akun DANA tujuan belum melebihi limit saldo bulanan.',
            ],
            'note' => 'Saldo yang sudah terkirim ke nomor terdaftar tidak dapat dibatalkan.',
        ],
        'go pay' => [
            'title' => 'Panduan Top Up Saldo GoPay',
            'fields' => ['Nomor HP terdaftar di GoPay / Gojek (wajib)'],
            'example' => '081234567890',
            'steps' => [
                'Masukkan nomor HP akun GoPay Customer yang terdaftar di aplikasi Gojek/GoPay.',
                'Pastikan nomor benar dan akun belum mencapai batas saldo.',
            ],
            'note' => 'Produk ini untuk akun GoPay Customer (bukan Driver).',
        ],
        'ovo' => [
            'title' => 'Panduan Top Up Saldo OVO',
            'fields' => ['Nomor HP terdaftar di OVO (wajib)'],
            'example' => '081234567890',
            'steps' => [
                'Masukkan nomor HP yang terdaftar pada aplikasi OVO tujuan.',
                'Pastikan akun OVO aktif dan masih memiliki sisa kuota limit saldo.',
            ],
            'note' => 'Periksa kembali nomor tujuan sebelum checkout.',
        ],
        'shopee pay' => [
            'title' => 'Panduan Top Up Saldo ShopeePay',
            'fields' => ['Nomor HP terdaftar di ShopeePay (wajib)'],
            'example' => '081234567890',
            'steps' => [
                'Masukkan nomor HP yang terhubung dengan akun Shopee / ShopeePay tujuan.',
                'Pastikan fitur ShopeePay sudah diaktifkan pada akun tersebut.',
            ],
            'note' => 'Pastikan nomor tujuan tidak salah ketik.',
        ],
        'linkaja' => [
            'title' => 'Panduan Top Up Saldo LinkAja',
            'fields' => ['Nomor HP terdaftar di LinkAja (wajib)'],
            'example' => '081234567890',
            'steps' => [
                'Masukkan nomor HP yang terdaftar di aplikasi LinkAja.',
                'Pastikan akun LinkAja aktif dan belum melebihi batas saldo.',
            ],
            'note' => 'Tanpa spasi atau awalan +62.',
        ],

        // ── UTILITAS & TV ────────────────────────────────────────────────────
        'pln' => [
            'title' => 'Panduan Pembelian Token Listrik PLN',
            'fields' => ['Nomor Meter / ID Pelanggan PLN (wajib, 11–12 digit)'],
            'example' => '14234567890',
            'steps' => [
                'Lihat Nomor Meter (11 digit) pada stiker barcode di meteran listrik prabayar Anda, atau ID Pelanggan (12 digit) pada kartu PLN.',
                'Masukkan angka saja tanpa spasi.',
                'Kode 20 digit token (stroom) akan tampil pada halaman invoice setelah pembayaran berhasil.',
            ],
            'note' => 'Hanya untuk meteran PLN Prabayar (Token).',
        ],
        'k-vision dan gol' => [
            'title' => 'Panduan Paket TV K-Vision & GOL',
            'fields' => ['Nomor Pelanggan / SMC ID (wajib)'],
            'example' => '800123456789',
            'steps' => [
                'Lihat Nomor Pelanggan atau SMC ID pada stiker di bagian bawah decoder/receiver K-Vision atau GOL Anda.',
                'Masukkan deretan angka tanpa spasi.',
            ],
            'note' => 'Pastikan decoder dalam kondisi menyala pada saluran yang sesuai saat aktivasi paket.',
        ],
        'pertamina gas' => [
            'title' => 'Panduan Token Pertamina Gas (Pertagas)',
            'fields' => ['Nomor Meter / ID Pelanggan Pertagas (wajib)'],
            'example' => '123456789012',
            'steps' => [
                'Lihat ID Pelanggan / Nomor Meter pada meteran gas prabayar Pertagas Anda.',
                'Masukkan angka saja tanpa spasi.',
            ],
            'note' => 'Kode token akan tampil di halaman invoice setelah pembayaran berhasil.',
        ],

        // ── VOUCHER DIGITAL ──────────────────────────────────────────────────
        'alfamart voucher' => [
            'title' => 'Panduan Voucher Alfamart',
            'fields' => ['Tidak memerlukan ID akun (kode voucher tampil di invoice)'],
            'example' => 'Isi nomor WhatsApp aktif di langkah Kontak untuk menerima invoice',
            'steps' => [
                'Pilih nominal Voucher Alfamart yang diinginkan.',
                'Selesaikan pembayaran sesuai metode yang dipilih.',
                'Kode voucher akan muncul otomatis di halaman invoice dan dapat ditunjukkan ke kasir Alfamart.',
            ],
            'note' => 'Simpan kode voucher dengan aman dan jangan dibagikan ke pihak lain.',
        ],
        'indomaret' => [
            'title' => 'Panduan Voucher Indomaret',
            'fields' => ['Tidak memerlukan ID akun (kode voucher tampil di invoice)'],
            'example' => 'Isi nomor WhatsApp aktif di langkah Kontak untuk menerima invoice',
            'steps' => [
                'Pilih nominal Voucher Indomaret yang diinginkan.',
                'Selesaikan pembayaran.',
                'Kode voucher akan tampil di halaman invoice untuk digunakan di kasir Indomaret.',
            ],
            'note' => 'Pastikan nomor WhatsApp/kontak aktif agar mudah melacak invoice.',
        ],
        'google play indonesia' => [
            'title' => 'Panduan Voucher Google Play Indonesia',
            'fields' => ['Tidak memerlukan ID akun (kode redeem tampil di invoice)'],
            'example' => 'Kode redeem untuk akun Google Play region Indonesia',
            'steps' => [
                'Pilih nominal Voucher Google Play Indonesia.',
                'Setelah pembayaran lunas, salin kode redeem dari halaman invoice.',
                'Buka aplikasi Google Play Store → Profil → Pembayaran & langganan → Tukarkan kode.',
            ],
            'note' => 'Hanya berlaku untuk akun Google Play dengan negara/region Indonesia.',
        ],
        'steam wallet (idr)' => [
            'title' => 'Panduan Steam Wallet Code (IDR)',
            'fields' => ['Tidak memerlukan ID akun (kode redeem tampil di invoice)'],
            'example' => 'Kode redeem untuk akun Steam mata uang IDR',
            'steps' => [
                'Pilih nominal Steam Wallet (IDR).',
                'Salin kode voucher yang tampil di halaman invoice setelah pembayaran berhasil.',
                'Buka Steam → Games → Redeem a Steam Wallet Code → tempel kode.',
            ],
            'note' => 'Hanya untuk akun Steam dengan mata uang Rupiah (IDR).',
        ],
        'razer gold' => [
            'title' => 'Panduan Voucher Razer Gold',
            'fields' => ['Tidak memerlukan ID akun (kode PIN tampil di invoice)'],
            'example' => 'Serial & PIN Razer Gold Indonesia',
            'steps' => [
                'Pilih nominal Razer Gold yang diinginkan.',
                'Setelah pembayaran berhasil, kode PIN/Voucher tampil pada halaman invoice.',
                'Tukarkan melalui situs resmi gold.razer.com (Reload Now → Razer Gold PIN).',
            ],
            'note' => 'Berlaku untuk akun Razer Gold Indonesia.',
        ],
        'unipin voucher' => [
            'title' => 'Panduan UniPin Voucher',
            'fields' => ['Tidak memerlukan ID akun (kode voucher tampil di invoice)'],
            'example' => 'Serial & PIN UniPin Voucher',
            'steps' => [
                'Pilih nominal UniPin Voucher.',
                'Salin kode voucher dari halaman invoice setelah pembayaran selesai.',
                'Tukarkan di unipin.com melalui menu Reload / Voucher.',
            ],
            'note' => 'Simpan kode voucher dengan aman.',
        ],
        'spotify' => [
            'title' => 'Panduan Voucher Spotify Premium',
            'fields' => ['Tidak memerlukan ID akun (kode voucher tampil di invoice)'],
            'example' => 'Kode redeem Spotify Premium Indonesia',
            'steps' => [
                'Pilih durasi Voucher Spotify Premium (1, 3, atau 6 Bulan).',
                'Salin kode voucher pada halaman invoice setelah pembayaran berhasil.',
                'Tukarkan di spotify.com/id-id/redeem menggunakan akun Spotify Indonesia Anda.',
            ],
            'note' => 'Berlaku untuk akun Spotify region Indonesia.',
        ],
        'vidio' => [
            'title' => 'Panduan Voucher Vidio',
            'fields' => ['Tidak memerlukan ID akun (kode voucher tampil di invoice)'],
            'example' => 'Kode redeem paket Vidio',
            'steps' => [
                'Pilih paket Voucher Vidio yang diinginkan.',
                'Salin kode voucher dari halaman invoice setelah pembayaran selesai.',
                'Buka vidio.com/redeem atau menu Voucher di aplikasi Vidio untuk mengaktifkan paket.',
            ],
            'note' => 'Perhatikan keterangan jenis paket (Mobile vs All Screen) sebelum membeli.',
        ],
    ],

    'fallback_by_preset' => [
        'game_id_zone' => [
            'title' => 'Panduan Data Akun Game',
            'fields' => ['User ID (wajib)', 'Zone / Server ID (wajib)'],
            'example' => 'User ID: 12345678 | Server: 1234',
            'steps' => [
                'Buka game dan masuk ke halaman profil akun Anda.',
                'Salin User ID dan Zone/Server ID yang tertera pada profil.',
            ],
            'note' => 'Pastikan User ID dan Server benar sebelum melanjutkan pembayaran.',
        ],
        'game_id_server' => [
            'title' => 'Panduan Data Akun Game',
            'fields' => ['UID (wajib)', 'Server (wajib)'],
            'example' => 'UID: 801234567 | Server: Asia',
            'steps' => [
                'Buka game dan lihat UID pada pojok layar atau menu profil.',
                'Pilih server yang sesuai dengan akun Anda.',
            ],
            'note' => 'Pastikan UID dan Server cocok dengan akun tujuan.',
        ],
        'game_id' => [
            'title' => 'Panduan Data Akun Game',
            'fields' => ['User ID / Player ID (wajib)'],
            'example' => 'User ID: 1234567890',
            'steps' => [
                'Buka game dan buka halaman profil akun Anda.',
                'Salin User ID / Player ID yang tertera di profil.',
            ],
            'note' => 'Pastikan ID akun benar sebelum melanjutkan pembayaran.',
        ],
        'phone' => [
            'title' => 'Panduan Pengisian Nomor HP',
            'fields' => ['Nomor HP aktif (wajib)'],
            'example' => '081234567890',
            'steps' => [
                'Masukkan nomor HP tujuan yang diawali 08 tanpa spasi atau tanda baca.',
                'Pastikan nomor masih aktif.',
            ],
            'note' => 'Periksa kembali digit nomor tujuan sebelum membayar.',
        ],
        'pln' => [
            'title' => 'Panduan Nomor Meter / ID Pelanggan PLN',
            'fields' => ['Nomor Meter / ID Pelanggan (wajib)'],
            'example' => '14234567890',
            'steps' => [
                'Masukkan 11 digit Nomor Meter atau 12 digit ID Pelanggan PLN Prabayar.',
                'Kode token 20 digit akan muncul di halaman invoice setelah lunas.',
            ],
            'note' => 'Khusus listrik PLN prabayar (token).',
        ],
        'customer_id' => [
            'title' => 'Panduan ID Pelanggan',
            'fields' => ['ID Pelanggan / Nomor Meter (wajib)'],
            'example' => '123456789012',
            'steps' => [
                'Masukkan ID Pelanggan sesuai yang tertera pada kartu/perangkat layanan Anda.',
                'Masukkan angka saja tanpa spasi.',
            ],
            'note' => 'Pastikan ID Pelanggan benar sebelum melanjutkan pembayaran.',
        ],
        'voucher_no_target' => [
            'title' => 'Panduan Pembelian Voucher',
            'fields' => ['Tidak memerlukan ID akun'],
            'example' => 'Kode voucher tampil otomatis di halaman invoice',
            'steps' => [
                'Pilih nominal voucher yang diinginkan.',
                'Selesaikan pembayaran dan salin kode voucher dari halaman invoice.',
            ],
            'note' => 'Simpan kode voucher dengan aman.',
        ],
    ],
];
