<?php

/*
| Teks SEO per produk di /produk/{slug}. Kunci = slug kategori. Produk yang
| tidak terdaftar di sini tidak menampilkan blok narasi apa pun.
|
| <title> dan meta description TIDAK diatur di sini: keduanya dibangun
| App\Support\SeoTitle + config/seo_titles.php (riset SERP, lihat
| docs/riset-google-serp-2026-10-15.md). Berkas ini hanya untuk narasi & FAQ.
|
| Field per entri (heading & body wajib):
|   heading           H2 blok narasi
|   body              daftar blok: ['p' => 'teks'] atau ['h3' => 'subjudul'],
|                     ['ul' => ['butir', ...]]
|   faq               daftar [pertanyaan, jawaban]; tampil di halaman dan
|                     ikut sebagai FAQPage JSON-LD (isinya harus sama dengan
|                     yang terlihat pengunjung)
|
| Tulis hanya fakta yang bisa dipertanggungjawabkan: tanpa "termurah",
| "terpercaya", atau perbandingan harga tanpa data.
*/
return [

    'mobile-legends' => [
        'heading'          => 'Top Up Diamond Mobile Legends: Isi ID, Bayar, Diamond Masuk Otomatis',
        'body'             => [
            ['p' => 'Lagi butuh diamond untuk beli skin, hero, atau ikut event? Di ALIGO, top up diamond Mobile Legends tidak perlu chat admin dan tidak perlu menunggu orang. Masukkan User ID dan Zone ID, pilih nominal diamond, bayar, dan pesanan langsung diproses otomatis oleh sistem.'],
            ['p' => 'Kamu juga tidak perlu memberikan password atau login akun. Cukup data tujuan yang diminta di form, jadi akun Mobile Legends-mu tetap di tanganmu. Layanan buka 24 jam, jadi mau top up tengah malam sebelum rank push atau pas hari libur tetap bisa.'],
            ['h3' => 'Cara menemukan User ID dan Zone ID'],
            ['p' => 'Buka Mobile Legends, ketuk foto profil di pojok kiri atas. User ID dan Zone ID tampil di bawah nama karakter, biasanya dalam format ID (Zone). Salin angkanya persis seperti yang tampil, lalu isi ke kolom User ID dan Zone ID di halaman ini.'],
            ['h3' => 'Kenapa top up di ALIGO'],
            ['ul' => [
                'Pilih nominal sesuai budget, dari top up kecil sampai paket besar, lalu lihat total bayar sebelum checkout.',
                'Bayar lewat QRIS, e-wallet, virtual account bank, atau Alfamart dan Indomaret.',
                'Status pesanan bisa dicek kapan saja di menu Cek Transaksi.',
                'Admin siap membantu lewat WhatsApp, aktif 24 jam, kalau ada kendala.',
            ]],
        ],
        'faq' => [
            ['Berapa lama diamond Mobile Legends masuk setelah bayar?', 'Pesanan diproses otomatis setelah pembayaran terkonfirmasi. Biasanya diamond masuk dalam hitungan menit; kalau belum masuk, cek statusnya di menu Cek Transaksi atau hubungi admin.'],
            ['Apakah harus memberikan password akun ML?', 'Tidak. Top up hanya membutuhkan User ID dan Zone ID. Jangan pernah membagikan password akun ke siapa pun.'],
            ['Salah memasukkan User ID atau Zone ID, bagaimana?', 'Segera hubungi admin lewat WhatsApp dengan nomor invoice. Semakin cepat dilaporkan, semakin besar peluang dibantu.'],
            ['Metode pembayaran apa saja yang bisa dipakai?', 'QRIS, e-wallet, virtual account bank, serta Alfamart dan Indomaret. Pilihan yang aktif ditampilkan saat kamu memilih metode bayar.'],
        ],
        'links' => [
            ['Kalkulator Win Rate Mobile Legends', '/calculator/winrate'],
            ['Kalkulator Magic Wheel MLBB', '/calculator/magic-wheel'],
            ['Kalkulator Zodiac MLBB', '/calculator/zodiac'],
        ],
    ],

    'free-fire' => [
        'heading'          => 'Top Up Diamond Free Fire: Cukup ID Player, Langsung Diproses',
        'body'             => [
            ['p' => 'Skin bundle baru muncul dan diamond tinggal sedikit? Top up diamond Free Fire di ALIGO bisa selesai dalam beberapa langkah: isi ID Player, pilih nominal, bayar, dan sistem memprosesnya otomatis tanpa menunggu admin membalas chat.'],
            ['p' => 'Kami hanya meminta ID Player, bukan password. Akun Free Fire-mu tidak perlu dibagikan ke siapa pun, dan layanan buka 24 jam, jadi cocok untuk kamu yang baru sempat main malam hari.'],
            ['h3' => 'Cara cek ID Player Free Fire'],
            ['p' => 'Buka Free Fire, ketuk foto profil di lobi. ID Player berupa deretan angka yang tampil di bawah nickname. Salin angkanya lalu tempel di kolom ID Player. Kalau halaman ini menyediakan cek nickname, pastikan nama yang muncul sesuai dengan akunmu sebelum lanjut membayar.'],
            ['h3' => 'Yang kamu dapat'],
            ['ul' => [
                'Pilihan nominal diamond dengan harga tertera jelas sebelum checkout.',
                'Pembayaran fleksibel: QRIS, e-wallet, virtual account bank, atau gerai retail.',
                'Pesanan bisa dilacak lewat menu Cek Transaksi.',
                'Bantuan lewat WhatsApp 24 jam kalau pesanan belum masuk.',
            ]],
            ['p' => 'Tips: bayar sesuai nominal yang tampil di halaman pembayaran, lalu tunggu konfirmasi. Diamond akan masuk ke akun yang ID Player-nya kamu isi.'],
        ],
        'faq' => [
            ['Apakah top up Free Fire di ALIGO butuh password?', 'Tidak. Cukup ID Player. Jangan bagikan password atau kode verifikasi akunmu.'],
            ['Di mana saya melihat ID Player Free Fire?', 'Ketuk foto profil di lobi game. ID Player tampil sebagai deretan angka di bawah nickname.'],
            ['Diamond belum masuk, apa yang harus dilakukan?', 'Cek status pesanan di menu Cek Transaksi. Kalau masih bermasalah, hubungi admin lewat WhatsApp dengan nomor invoice.'],
            ['Bisakah top up Free Fire malam hari atau hari libur?', 'Bisa. Layanan buka 24 jam dan pesanan diproses otomatis.'],
        ],
    ],

    'pubg-mobile' => [
        'heading'          => 'Top Up UC PUBG Mobile: Siapkan Character ID, Sisanya Otomatis',
        'body'             => [
            ['p' => 'Season baru, Royale Pass baru, dan UC tinggal sedikit? Top up UC PUBG Mobile di ALIGO dibuat ringkas: masukkan Character ID, pilih nominal UC, bayar, lalu pesanan diproses otomatis. Tidak ada antrean chat dan tidak ada jam tutup.'],
            ['p' => 'Kamu cukup memberikan Character ID. Password dan data login tidak pernah diminta, jadi akun PUBG Mobile-mu tetap aman di tanganmu sendiri.'],
            ['p' => 'UC dipakai untuk membeli Royale Pass, skin senjata, dan item kosmetik lain di dalam game. Top up sesuai kebutuhanmu, tidak harus langsung besar, dan total bayar terlihat jelas sebelum checkout.'],
            ['h3' => 'Cara melihat Character ID'],
            ['p' => 'Buka PUBG Mobile, ketuk foto profil di lobi. Character ID tampil di dekat nama karakter. Salin angkanya dan isi di kolom data tujuan. Periksa lagi sebelum bayar, karena UC akan masuk ke ID yang kamu isi.'],
            ['h3' => 'Kenapa pemain top up di sini'],
            ['ul' => [
                'Nominal UC beragam, total bayar terlihat sebelum checkout.',
                'Metode bayar lengkap: QRIS, e-wallet, virtual account, Alfamart, dan Indomaret.',
                'Layanan 24 jam, termasuk malam hari dan hari libur.',
                'Riwayat dan status pesanan bisa dicek lewat Cek Transaksi.',
            ]],
            ['p' => 'Perlu bantuan di tengah proses? Admin ALIGO siap membantu lewat WhatsApp.'],
        ],
        'faq' => [
            ['Berapa lama UC PUBG Mobile masuk?', 'Setelah pembayaran terkonfirmasi, pesanan diproses otomatis. Pantau statusnya di menu Cek Transaksi.'],
            ['Apa itu UC di PUBG Mobile?', 'UC (Unknown Cash) adalah mata uang premium di PUBG Mobile untuk membeli Royale Pass, skin, dan item kosmetik.'],
            ['Apakah perlu login akun PUBG Mobile?', 'Tidak. Hanya Character ID yang dibutuhkan untuk top up.'],
            ['Salah memasukkan Character ID, bagaimana?', 'Hubungi admin lewat WhatsApp secepatnya dengan nomor invoice agar bisa dicek.'],
            ['Bisa bayar pakai minimarket?', 'Bisa, lewat Alfamart atau Indomaret. Pilih metode tersebut saat memilih pembayaran.'],
        ],
    ],

    'valorant' => [
        'heading'          => 'Top Up Valorant Points (VP): Pilih Nominal, Bayar, Proses Otomatis',
        'body'             => [
            ['p' => 'Skin senjata baru, battle pass, atau bundle terbatas sedang tayang? Beli Valorant Points (VP) lewat ALIGO tanpa repot: pilih nominal, isi data yang diminta di form, bayar, dan pesanan diproses otomatis.'],
            ['p' => 'Semua dilakukan mandiri di halaman ini. Tidak perlu menunggu admin membalas, dan layanan tetap buka 24 jam, termasuk malam hari dan hari libur.'],
            ['p' => 'VP dipakai untuk membeli skin senjata, battle pass, dan bundle di dalam game. Pilih nominal sesuai kebutuhanmu, lihat total bayar sebelum checkout, lalu lanjutkan pembayaran dengan metode yang paling nyaman.'],
            ['h3' => 'Sebelum memesan'],
            ['ul' => [
                'Isi data tujuan persis seperti yang diminta di form, lalu periksa lagi sebelum membayar.',
                'Gunakan email dan nomor WhatsApp aktif supaya bukti pesanan sampai ke kamu.',
                'Simpan nomor invoice untuk mengecek status di menu Cek Transaksi.',
            ]],
            ['h3' => 'Pembayaran fleksibel'],
            ['p' => 'Bayar lewat QRIS, e-wallet, virtual account bank, atau Alfamart dan Indomaret. Total yang harus dibayar terlihat jelas sebelum checkout, tanpa kejutan di akhir.'],
            ['p' => 'Kalau ada kendala, admin ALIGO siap membantu lewat WhatsApp kapan saja.'],
        ],
        'faq' => [
            ['Apa itu VP di Valorant?', 'Valorant Points (VP) adalah mata uang dalam game yang dipakai untuk membeli skin, battle pass, dan item kosmetik lainnya.'],
            ['Apakah pesanan VP diproses otomatis?', 'Ya. Setelah pembayaran terkonfirmasi, pesanan diproses otomatis oleh sistem.'],
            ['Apakah saya perlu membagikan password akun Riot?', 'Jangan pernah membagikan password akun Riot ke siapa pun, termasuk admin. Isi hanya data tujuan yang diminta di form.'],
            ['Berapa lama VP masuk setelah bayar?', 'Pesanan diproses otomatis setelah pembayaran terkonfirmasi. Pantau statusnya lewat menu Cek Transaksi.'],
            ['Bagaimana cek status pesanan?', 'Buka menu Cek Transaksi dan masukkan nomor invoice-mu.'],
            ['Metode pembayaran apa yang tersedia?', 'QRIS, e-wallet, virtual account bank, serta Alfamart dan Indomaret.'],
        ],
    ],

    'honor-of-kings' => [
        'heading'          => 'Top Up Token Honor of Kings: Masukkan Player ID, Pesanan Jalan Otomatis',
        'body'             => [
            ['p' => 'Mau beli skin hero atau ikut event terbaru di Honor of Kings? Top up Token di ALIGO bisa dilakukan sendiri dalam beberapa menit: isi Player ID, pilih nominal, bayar, dan sistem memproses pesananmu secara otomatis.'],
            ['p' => 'Tidak ada permintaan password. Kamu hanya mengisi data tujuan yang diminta di form, dan layanan tersedia 24 jam, jadi tidak perlu menyesuaikan jam admin.'],
            ['p' => 'Token dipakai untuk membeli skin hero dan item kosmetik lain di Honor of Kings. Pilih nominal sesuai kebutuhanmu dan lihat total bayar sebelum checkout, jadi tidak ada biaya yang mengejutkan di akhir.'],
            ['h3' => 'Cara melihat Player ID'],
            ['p' => 'Player ID ada di halaman profil akun di dalam game. Salin dan tempel di kolom data tujuan, lalu cek sekali lagi sebelum membayar agar Token masuk ke akun yang benar.'],
            ['h3' => 'Keuntungan top up di ALIGO'],
            ['ul' => [
                'Nominal tertera jelas, total bayar terlihat sebelum checkout.',
                'Banyak pilihan bayar: QRIS, e-wallet, virtual account, Alfamart, Indomaret.',
                'Pesanan bisa dilacak kapan saja lewat Cek Transaksi.',
                'Admin siap membantu lewat WhatsApp 24 jam.',
            ]],
            ['p' => 'Kalau pesanan belum masuk, jangan panik: cek status di menu Cek Transaksi, lalu hubungi admin dengan nomor invoice. Kami bantu telusuri sampai jelas.'],
        ],
        'faq' => [
            ['Apa itu Token di Honor of Kings?', 'Token adalah mata uang premium di game yang dipakai untuk membeli skin hero dan item kosmetik.'],
            ['Apakah top up Honor of Kings butuh password?', 'Tidak. Hanya Player ID yang dibutuhkan.'],
            ['Berapa lama Token masuk?', 'Pesanan diproses otomatis setelah pembayaran terkonfirmasi. Cek statusnya di menu Cek Transaksi.'],
            ['Salah mengisi Player ID, apa yang harus dilakukan?', 'Hubungi admin lewat WhatsApp dengan nomor invoice secepatnya.'],
            ['Apakah layanan buka malam hari?', 'Ya, layanan buka 24 jam termasuk hari libur.'],
        ],
    ],

    'genshin-impact' => [
        'heading'          => 'Top Up Genesis Crystal & Welkin Moon Genshin Impact Otomatis',
        'body'             => [
            ['p' => 'Butuh Genesis Crystal atau Blessing of the Welkin Moon untuk banner karakter terbaru? Di ALIGO, top up Genshin Impact diproses otomatis 24 jam tanpa perlu login akun. Cukup masukkan UID dan pilih Server yang sesuai.'],
            ['h3' => 'Cara melihat UID dan Server Genshin Impact'],
            ['p' => 'Buka Genshin Impact, lihat deretan angka UID di pojok kanan bawah layar atau di menu Paimon. Pastikan Server yang dipilih (Asia, America, Europe, atau TW/HK/MO) cocok dengan akunmu sebelum melanjutkan pembayaran.'],
            ['h3' => 'Keunggulan top up di ALIGO'],
            ['ul' => [
                'Cukup UID dan Server, tanpa meminta password akun HoYoverse.',
                'Pilihan nominal Genesis Crystal dan Welkin Moon dengan harga jelas sebelum checkout.',
                'Pembayaran lengkap lewat QRIS, e-wallet (DANA, OVO, ShopeePay), virtual account bank, dan gerai retail.',
                'Status pesanan dapat dipantau kapan saja lewat menu Cek Transaksi.',
            ]],
        ],
        'faq' => [
            ['Apakah top up Genshin Impact di ALIGO membutuhkan password?', 'Tidak. Hanya UID dan pilihan Server yang dibutuhkan. Jangan pernah membagikan password akun HoYoverse ke siapa pun.'],
            ['Server apa saja yang didukung?', 'Pilih server sesuai akun Genshin Impact-mu (Asia, America, Europe, atau TW/HK/MO) pada kolom data tujuan.'],
            ['Berapa lama Genesis Crystal masuk setelah bayar?', 'Pesanan diproses otomatis setelah pembayaran terkonfirmasi. Pantau statusnya di menu Cek Transaksi atau hubungi admin jika ada kendala.'],
        ],
        'links' => [
            ['Top Up Honkai: Star Rail (Oneiric Shard)', '/produk/honkai-star-rail'],
            ['Top Up Mobile Legends (Diamond & WDP)', '/produk/mobile-legends'],
        ],
    ],

    'honkai-star-rail' => [
        'heading'          => 'Top Up Oneiric Shard & Express Supply Pass Honkai: Star Rail',
        'body'             => [
            ['p' => 'Siapkan Oneiric Shard untuk warp karakter atau perpanjang Express Supply Pass di ALIGO. Proses top up Honkai: Star Rail berjalan otomatis 24 jam cukup dengan UID dan pilihan Server akunmu.'],
            ['h3' => 'Cara menemukan UID Honkai: Star Rail'],
            ['p' => 'UID 9 digit terlihat di pojok kiri bawah layar permainan atau pada menu Ponsel (Phone) di bawah nickname. Salin UID dengan tepat dan pilih server yang sesuai sebelum membayar.'],
            ['h3' => 'Metode pembayaran & layanan'],
            ['ul' => [
                'Mendukung QRIS, e-wallet, virtual account bank, serta gerai retail.',
                'Total bayar ditampilkan transparan sebelum checkout.',
                'Riwayat transaksi dan status pesanan dapat dicek melalui menu Cek Transaksi.',
            ]],
        ],
        'faq' => [
            ['Apakah top up Honkai: Star Rail aman tanpa login?', 'Ya. ALIGO hanya meminta UID dan Server, tidak pernah meminta email login atau password akun.'],
            ['Apa perbedaan Oneiric Shard dan Express Supply Pass?', 'Oneiric Shard adalah mata uang premium yang bisa ditukar menjadi Stellar Jade, sedangkan Express Supply Pass memberikan bonus harian selama 30 hari.'],
            ['Bagaimana jika salah memilih Server?', 'Pastikan UID dan Server sudah dicek sebelum membayar. Jika terlanjur salah, segera hubungi admin dengan nomor invoice.'],
        ],
        'links' => [
            ['Top Up Genshin Impact (Genesis Crystal)', '/produk/genshin-impact'],
            ['Top Up Valorant Points (VP)', '/produk/valorant'],
        ],
    ],

    'pln' => [
        'heading'          => 'Beli Token Listrik PLN Prabayar Online 24 Jam',
        'body'             => [
            ['p' => 'Meteran listrik prabayar mulai berbunyi? Beli token listrik PLN di ALIGO kapan saja 24 jam dengan proses otomatis. Setelah pembayaran terkonfirmasi, 20 digit kode token langsung tersedia di halaman pesanan dan invoice.'],
            ['h3' => 'Cara memasukkan kode token ke meteran PLN'],
            ['p' => 'Masukkan ID Pelanggan atau Nomor Meter (11–12 digit) pada kolom data tujuan, pilih nominal token, lalu selesaikan pembayaran. Setelah kode token 20 digit muncul, ketikkan angkanya pada keypad meteran listrik lalu tekan Enter/Accept.'],
            ['h3' => 'Informasi penting pembelian token PLN'],
            ['ul' => [
                'Nominal tersedia mulai dari Rp5.000 hingga nominal besar sesuai ketersediaan sistem.',
                'Jumlah kWh yang masuk ke meteran mengikuti tarif golongan daya dan Pajak Penerangan Jalan (PPJ) daerah masing-masing.',
                'Pembayaran mendukung QRIS, e-wallet, virtual account bank, dan gerai retail.',
            ]],
        ],
        'faq' => [
            ['Di mana saya bisa melihat 20 digit kode token PLN?', 'Kode token muncul otomatis di halaman detail pesanan setelah pembayaran terkonfirmasi dan dapat dicek ulang lewat menu Cek Transaksi.'],
            ['Apakah produk ini untuk listrik prabayar atau tagihan pascabayar?', 'Halaman ini khusus untuk Token Listrik PLN Prabayar yang menghasilkan 20 digit kode untuk dimasukkan ke meteran.'],
            ['Mengapa transaksi PLN terkadang tertunda sekitar tengah malam?', 'Sistem PLN rutin melakukan cut-off harian sekitar pukul 23:30–00:30 WIB. Pesanan di luar jam tersebut diproses otomatis.'],
        ],
        'links' => [
            ['Beli Pulsa & Paket Data Telkomsel', '/produk/telkomsel'],
            ['Top Up Saldo DANA', '/produk/dana'],
        ],
    ],

    'telkomsel' => [
        'heading'          => 'Beli Pulsa Reguler & Paket Data Telkomsel Otomatis 24 Jam',
        'body'             => [
            ['p' => 'Isi ulang pulsa reguler atau beli paket internet Telkomsel langsung dari satu halaman di ALIGO. Gunakan tab Pulsa untuk isi ulang pulsa reguler dan tab Paket Data untuk memilih paket internet sesuai kuota dan masa aktif yang dibutuhkan.'],
            ['h3' => 'Cara transaksi pulsa dan paket data Telkomsel'],
            ['p' => 'Masukkan nomor HP Telkomsel aktif (diawali 08xx), pilih tab Pulsa atau Paket Data, klik nominal yang diinginkan, lalu pilih metode pembayaran. Pesanan diproses otomatis ke nomor tujuan setelah pembayaran terkonfirmasi.'],
            ['h3' => 'Hal yang perlu diperhatikan'],
            ['ul' => [
                'Pastikan nomor HP tujuan dalam masa aktif dan tidak salah ketik sebelum membayar.',
                'Produk Pulsa reguler dan Paket Data dipisahkan pada tab masing-masing agar tidak tertukar.',
                'Mendukung pembayaran via QRIS, e-wallet, dan virtual account bank.',
            ]],
        ],
        'faq' => [
            ['Apakah pulsa reguler dan paket data Telkomsel dipisahkan?', 'Ya. Halaman ini menyediakan tab Pulsa khusus isi ulang pulsa reguler dan tab Paket Data khusus paket internet.'],
            ['Berapa lama pulsa atau kuota Telkomsel masuk?', 'Pesanan diproses otomatis setelah pembayaran terkonfirmasi. Cek statusnya kapan saja melalui menu Cek Transaksi.'],
            ['Apakah pembelian pulsa reguler menambah masa aktif kartu?', 'Ya, isi ulang pulsa reguler Telkomsel mengikuti ketentuan penambahan masa aktif dari operator.'],
        ],
        'links' => [
            ['Beli Token Listrik PLN Prabayar', '/produk/pln'],
            ['Top Up Saldo DANA', '/produk/dana'],
            ['Top Up Saldo OVO', '/produk/ovo'],
        ],
    ],

    'dana' => [
        'heading'          => 'Top Up Saldo DANA Online Cepat & Otomatis',
        'body'             => [
            ['p' => 'Isi saldo dompet digital DANA di ALIGO secara praktis 24 jam. Masukkan nomor HP yang terdaftar pada akun DANA tujuan, pilih nominal saldo, dan selesaikan pembayaran melalui metode pilihanmu.'],
            ['h3' => 'Cara top up saldo DANA di ALIGO'],
            ['p' => 'Ketik nomor HP yang terhubung dengan akun DANA (format 08xx), pilih nominal pengisian saldo yang tersedia, lalu bayar melalui QRIS, virtual account bank, atau metode pembayaran aktif lainnya.'],
            ['h3' => 'Tips sebelum checkout'],
            ['ul' => [
                'Periksa kembali nomor HP tujuan karena saldo masuk otomatis ke akun DANA yang terdaftar pada nomor tersebut.',
                'Pastikan limit saldo bulanan akun DANA tujuan masih mencukupi.',
                'Simpan nomor invoice untuk memantau status pesanan di menu Cek Transaksi.',
            ]],
        ],
        'faq' => [
            ['Apakah harus menggunakan akun DANA Premium untuk top up?', 'Tidak wajib, namun akun non-Premium memiliki batas maksimal saldo sesuai ketentuan DANA. Pastikan limit akun masih mencukupi.'],
            ['Berapa lama saldo DANA masuk setelah pembayaran?', 'Saldo diproses otomatis setelah pembayaran terkonfirmasi oleh sistem.'],
            ['Bagaimana jika salah memasukkan nomor HP DANA?', 'Segera hubungi admin lewat WhatsApp dengan menyertakan nomor invoice untuk dibantu pengecekan.'],
        ],
        'links' => [
            ['Top Up Saldo OVO', '/produk/ovo'],
            ['Beli Token Listrik PLN Prabayar', '/produk/pln'],
            ['Beli Pulsa & Paket Data Telkomsel', '/produk/telkomsel'],
        ],
    ],

    'ovo' => [
        'heading'          => 'Top Up Saldo OVO Online Otomatis 24 Jam',
        'body'             => [
            ['p' => 'Isi ulang saldo OVO Cash secara praktis di ALIGO kapan saja. Cukup masukkan nomor HP yang terdaftar di aplikasi OVO, pilih nominal saldo yang tersedia, lalu selesaikan pembayaran melalui QRIS, virtual account bank, atau metode pembayaran aktif lainnya.'],
            ['h3' => 'Cara top up OVO di ALIGO'],
            ['p' => 'Ketik nomor ponsel akun OVO tujuan (format 08xx), pilih nominal top up yang diinginkan, periksa rincian total pembayaran, dan lakukan pembayaran. Saldo OVO akan diproses otomatis setelah pembayaran terkonfirmasi.'],
            ['h3' => 'Hal yang perlu diperhatikan sebelum membayar'],
            ['ul' => [
                'Pastikan nomor HP tujuan sudah terdaftar dan aktif di aplikasi OVO.',
                'Perhatikan batas maksimal saldo akun OVO Club maupun OVO Premier sesuai ketentuan OVO.',
                'Simpan nomor referensi pesanan untuk melacak status pengiriman di halaman Cek Transaksi.',
            ]],
        ],
        'faq' => [
            ['Apakah top up OVO bisa dibayar pakai QRIS dan Virtual Account?', 'Ya. Metode pembayaran yang tersedia seperti QRIS, e-wallet, dan virtual account bank akan tampil otomatis sesuai nominal pada halaman checkout.'],
            ['Berapa lama saldo OVO masuk setelah pembayaran berhasil?', 'Pesanan diproses otomatis segera setelah pembayaran terkonfirmasi oleh sistem.'],
            ['Apakah akun OVO Club (belum upgrade Premier) bisa diisi saldo?', 'Bisa, selama total saldo dan batas transaksi bulanan akun OVO Club tujuan masih mencukupi.'],
        ],
        'links' => [
            ['Top Up Saldo DANA', '/produk/dana'],
            ['Beli Token Listrik PLN Prabayar', '/produk/pln'],
            ['Beli Pulsa & Paket Data Telkomsel', '/produk/telkomsel'],
        ],
    ],

    'delta-force-indonesia' => [
        'heading'          => 'Top Up Delta Coins Delta Force Garena Indonesia Otomatis 24 Jam',
        'body'             => [
            ['p' => 'Halaman ini khusus untuk top up Delta Coins pada akun Delta Force Garena Indonesia (akun yang sudah terhubung/bind Garena). Masukkan User ID akun Delta Force Garena, pilih nominal Delta Coins, lalu selesaikan pembayaran melalui QRIS, e-wallet, atau virtual account.'],
            ['p' => 'Jika akun Delta Force Anda menggunakan server Global (Level Infinite / Steam / non-Garena), gunakan halaman Delta Force Global agar pengiriman sesuai region akun.'],
        ],
        'faq' => [
            ['Apakah halaman ini cocok untuk akun Delta Force Bind Garena Indonesia?', 'Ya. Seluruh nominal pada halaman Delta Force ini khusus untuk akun Delta Force Garena Indonesia (Bind Garena).'],
            ['Apa perbedaan Delta Force ini dengan Delta Force Global?', 'Halaman Delta Force (/produk/delta-force-indonesia) khusus untuk akun Garena Indonesia, sedangkan Delta Force Global (/produk/delta-force) untuk akun server Global (Level Infinite / Steam non-Garena).'],
            ['Apakah top up Delta Force di ALIGO membutuhkan password akun?', 'Tidak. Anda hanya perlu memasukkan User ID akun Delta Force Garena tanpa login dan tanpa membagikan password.'],
            ['Berapa lama Delta Coins masuk setelah pembayaran berhasil?', 'Pesanan diproses otomatis segera setelah pembayaran terkonfirmasi oleh sistem 24 jam.'],
        ],
        'links' => [
            ['Top Up Delta Force Global (Level Infinite / Steam)', '/produk/delta-force'],
            ['Top Up Delta Force Garena Malaysia (MY)', '/produk/delta-force-garena-malaysia'],
        ],
    ],

    'delta-force' => [
        'heading'          => 'Top Up Delta Coins Delta Force Global (Level Infinite / Steam)',
        'body'             => [
            ['p' => 'Halaman ini khusus untuk top up Delta Coins pada akun Delta Force server Global (Level Infinite / Steam, non-Garena). Masukkan ID Akun, pilih nominal Delta Coins, dan bayar secara otomatis 24 jam.'],
            ['p' => 'Untuk akun Delta Force versi Garena Indonesia, gunakan halaman khusus Delta Force Indonesia agar pesanan diproses pada server Garena yang tepat.'],
        ],
        'faq' => [
            ['Apakah Delta Force Global bisa dipakai untuk akun Garena Indonesia?', 'Tidak. Delta Force Global (/produk/delta-force) khusus untuk akun server Global (Level Infinite / Steam). Untuk akun Garena Indonesia, silakan pesan di halaman Delta Force Indonesia (/produk/delta-force-indonesia).'],
            ['Apakah top up Delta Force Global membutuhkan login akun?', 'Tidak. Cukup masukkan ID Akun sesuai instruksi pada halaman produk tanpa memberikan password.'],
            ['Metode pembayaran apa saja yang didukung?', 'QRIS, e-wallet, virtual account bank, serta gerai retail yang aktif saat checkout.'],
        ],
        'links' => [
            ['Top Up Delta Force Garena Indonesia', '/produk/delta-force-indonesia'],
            ['Top Up Delta Force Garena Malaysia (MY)', '/produk/delta-force-garena-malaysia'],
        ],
    ],

    'mobile-legends-global' => [
        'heading'          => 'Top Up Diamond Mobile Legends Global — Akun Non-Indonesia',
        'body'             => [
            ['p' => 'Katalog Mobile Legends Global ditujukan bagi akun Mobile Legends: Bang Bang lintas region yang mendukung top up jalur Global. Masukkan User ID dan Zone ID dengan benar sebelum menyelesaikan pembayaran.'],
        ],
        'faq' => [
            ['Apa bedanya Mobile Legends Global dengan Mobile Legends Indonesia?', 'Mobile Legends Global (/produk/mobile-legends-global) ditujukan untuk akun lintas region Global, sedangkan untuk akun server Indonesia Anda dapat langsung menggunakan halaman Mobile Legends Indonesia (/produk/mobile-legends).'],
            ['Data apa yang dibutuhkan untuk top up Mobile Legends Global?', 'Cukup masukkan User ID dan Zone ID akun MLBB Anda tanpa perlu login atau membagikan password.'],
            ['Apakah pesanan diproses otomatis 24 jam?', 'Ya. Pesanan diproses otomatis oleh sistem segera setelah pembayaran terkonfirmasi.'],
        ],
        'links' => [
            ['Top Up Mobile Legends Indonesia', '/produk/mobile-legends'],
            ['Kalkulator Win Rate MLBB', '/calculator/winrate'],
        ],
    ],

    'pubg-mobile-global' => [
        'heading'          => 'Top Up UC PUBG Mobile Global Otomatis 24 Jam',
        'body'             => [
            ['p' => 'Halaman PUBG Mobile Global menyediakan pilihan UC untuk akun PUBG Mobile jalur Global. Cukup masukkan Character ID yang valid tanpa perlu login akun.'],
        ],
        'faq' => [
            ['Apa perbedaan PUBG Mobile Global dan PUBG Mobile Indonesia?', 'PUBG Mobile Global (/produk/pubg-mobile-global) ditujukan untuk akun region Global, sedangkan akun region Indonesia dapat menggunakan halaman PUBG Mobile (/produk/pubg-mobile).'],
            ['Apakah top up UC PUBG Mobile Global memerlukan password?', 'Tidak. Cukup masukkan Character ID akun PUBG Mobile Anda.'],
        ],
        'links' => [
            ['Top Up PUBG Mobile Indonesia', '/produk/pubg-mobile'],
        ],
    ],

    'free-fire-global' => [
        'heading'          => 'Top Up Diamond Free Fire Global Otomatis 24 Jam',
        'body'             => [
            ['p' => 'Halaman Free Fire Global menyediakan pilihan diamond untuk akun Free Fire jalur Global. Masukkan Player ID dengan tepat dan selesaikan pembayaran secara otomatis.'],
        ],
        'faq' => [
            ['Apa perbedaan Free Fire Global dengan Free Fire Indonesia?', 'Free Fire Global (/produk/free-fire-global) ditujukan untuk akun region Global, sedangkan akun server Indonesia menggunakan halaman Free Fire (/produk/free-fire).'],
            ['Apakah perlu memberikan password akun Free Fire?', 'Tidak. Top up hanya membutuhkan Player ID akun Free Fire Anda.'],
        ],
        'links' => [
            ['Top Up Free Fire Indonesia', '/produk/free-fire'],
        ],
    ],

];
