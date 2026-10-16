<?php

/*
|--------------------------------------------------------------------------
| Knowledge base resmi asisten ALIGO
|--------------------------------------------------------------------------
|
| SATU-SATUNYA sumber teks kebijakan dan SOP yang boleh dikutip asisten (tool search_policy / get_sop).
| Isinya disalin dari halaman publik: resources/views/store/legal/{faq,refund,terms,privacy,contact}.blade.php
| (tanggal pembaruan halaman dicantumkan di 'updated'). Bila halaman berubah, perbarui entri di sini;
| tests/Feature/AssistantKnowledgeTest memeriksa bahwa fakta kunci (mis. batas pengaduan 7x24 jam) masih
| konsisten dengan halaman.
|
| Aturan menulis:
|  - hanya fakta yang ADA di halaman resmi; jangan menambah janji, angka, atau waktu;
|  - hindari istilah infrastruktur (filter output menggantinya dengan balasan baku);
|  - 'kw' = kata kunci pencarian (huruf kecil); 'body' = isi ringkas yang dikutip.
|
| type: faq | policy | sop. 'sop' juga punya 'scenario' (dipakai tool get_sop).
*/

return [

    'entries' => [

        // ---------------------------------------------------------------- FAQ umum
        ['id' => 'umum-aligo', 'type' => 'faq', 'updated' => '22 September 2026', 'title' => 'Apa itu ALIGO',
            'kw' => ['apa itu aligo', 'tentang aligo', 'aligo itu apa', 'platform'],
            'body' => 'ALIGO adalah platform top up game dan voucher digital: diamond, UC, pulsa, paket data, token listrik, hingga voucher e-wallet dan produk digital sejenis. Pesanan diproses otomatis setelah pembayaran dikonfirmasi.'],

        ['id' => 'umum-akun', 'type' => 'faq', 'updated' => '22 September 2026', 'title' => 'Wajib punya akun atau tidak',
            'kw' => ['wajib akun', 'buat akun', 'daftar akun', 'tanpa akun', 'perlu akun', 'akun opsional'],
            'body' => 'Tidak wajib. Pelanggan bisa memesan tanpa akun. Akun ALIGO bersifat opsional, gunanya untuk melacak riwayat pesanan dan mengelola data pribadi lewat dashboard.'],

        ['id' => 'umum-24jam', 'type' => 'faq', 'updated' => '22 September 2026', 'title' => 'Jam operasional',
            'kw' => ['buka 24 jam', 'jam operasional', 'hari libur', 'jam buka', 'tutup', 'libur'],
            'body' => 'Sistem pemesanan dan pembayaran berjalan otomatis 24 jam, termasuk hari libur. Admin juga siap membantu lewat WhatsApp kapan pun.'],

        // ---------------------------------------------------------------- FAQ pemesanan
        ['id' => 'pesan-cara', 'type' => 'faq', 'updated' => '22 September 2026', 'title' => 'Cara memesan',
            'kw' => ['cara memesan', 'cara beli', 'cara order', 'cara top up', 'cara topup', 'langkah beli', 'gimana beli'],
            'body' => 'Pilih produk di katalog, masukkan ID akun atau nomor tujuan (dan Server untuk game yang memerlukannya), pilih nominal, lalu selesaikan pembayaran. Pesanan diproses otomatis begitu pembayaran terkonfirmasi.'],

        ['id' => 'pesan-salah-id', 'type' => 'faq', 'updated' => '22 September 2026', 'title' => 'Salah memasukkan ID atau Server',
            'kw' => ['salah id', 'salah server', 'salah nomor', 'salah masukin id', 'id salah', 'salah akun', 'salah tujuan', 'typo id'],
            'body' => 'Untuk layanan yang mendukungnya, gunakan fitur cek ID otomatis sebelum menyelesaikan pesanan. Pesanan yang sudah berhasil diproses ke akun tujuan tidak dapat dibatalkan, jadi data selalu perlu diperiksa ulang sebelum membayar.'],

        ['id' => 'pesan-batal', 'type' => 'faq', 'updated' => '22 September 2026', 'title' => 'Membatalkan pesanan',
            'kw' => ['batalkan pesanan', 'batal pesanan', 'cancel', 'membatalkan', 'batal order', 'batalin'],
            'body' => 'Pesanan yang belum dibayar otomatis dibatalkan saat tagihan kedaluwarsa. Pesanan yang sudah dibayar dan diteruskan ke penyedia layanan tidak dapat dibatalkan karena produk langsung terkirim ke akun tujuan. Ketentuan refund ada di Refund Policy.'],

        // ---------------------------------------------------------------- FAQ pembayaran
        ['id' => 'bayar-metode', 'type' => 'faq', 'updated' => '22 September 2026', 'title' => 'Metode pembayaran',
            'kw' => ['metode pembayaran', 'cara bayar', 'bayar pakai', 'qris', 'e-wallet', 'virtual account', 'retail', 'gerai'],
            'body' => 'ALIGO mendukung QRIS, e-wallet, virtual account bank, dan pembayaran tunai lewat gerai retail. Metode yang tersedia bisa berbeda tergantung nominal transaksi dan tampil otomatis saat checkout. Daftar yang aktif saat ini hanya dari alat list_payment_methods.'],

        ['id' => 'bayar-batas-waktu', 'type' => 'faq', 'updated' => '22 September 2026', 'title' => 'Batas waktu pembayaran',
            'kw' => ['batas waktu', 'kedaluwarsa', 'expired', 'kadaluarsa', 'waktu bayar', 'tagihan hangus'],
            'body' => 'Setiap tagihan punya batas waktu yang ditampilkan di halaman pembayaran. Jika kedaluwarsa sebelum dibayar, tagihan otomatis dibatalkan dan pelanggan perlu membuat pesanan baru.'],

        ['id' => 'bayar-sudah-belum-masuk', 'type' => 'faq', 'updated' => '22 September 2026', 'title' => 'Sudah bayar tetapi pesanan belum masuk',
            'kw' => ['sudah bayar belum masuk', 'belum masuk', 'sudah transfer', 'sudah bayar', 'pesanan belum masuk', 'diamond belum masuk', 'belum diterima'],
            'body' => 'Pantau status di halaman Cek Transaksi. Jika status masih menunggu setelah pembayaran berhasil, pelanggan bisa mengonfirmasi pembayaran lewat halaman Konfirmasi Pembayaran atau menghubungi admin lewat WhatsApp.'],

        // ---------------------------------------------------------------- FAQ status
        ['id' => 'status-lama', 'type' => 'faq', 'updated' => '22 September 2026', 'title' => 'Lama proses pesanan',
            'kw' => ['berapa lama', 'lama proses', 'lama banget', 'kapan masuk', 'estimasi', 'proses lama'],
            'body' => 'Pesanan diproses otomatis begitu pembayaran diterima dan terkonfirmasi. Dalam kondisi tertentu, misalnya volume transaksi tinggi pada penyedia layanan, proses bisa lebih lama dari biasanya.'],

        ['id' => 'status-cek', 'type' => 'faq', 'updated' => '22 September 2026', 'title' => 'Cara mengecek status pesanan',
            'kw' => ['cek status', 'cek pesanan', 'cek transaksi', 'lacak pesanan', 'riwayat pesanan', 'status pesanan'],
            'body' => 'Buka halaman Cek Transaksi dan masukkan nomor referensi pesanan. Pelanggan yang sudah login juga bisa melihat seluruh riwayat pesanan di dashboard akun.'],

        // ---------------------------------------------------------------- Refund Policy
        ['id' => 'refund-prinsip', 'type' => 'policy', 'updated' => '22 September 2026', 'title' => 'Refund: prinsip dasar',
            'kw' => ['refund', 'pengembalian dana', 'uang kembali', 'dikembalikan', 'kebijakan refund'],
            'body' => 'Produk ALIGO dikirim otomatis dan instan ke akun tujuan begitu pembayaran terkonfirmasi, dan tidak bisa ditarik kembali. Pesanan dengan data benar yang sudah berhasil diproses tidak dapat dibatalkan atau di-refund.'],

        ['id' => 'refund-berhak', 'type' => 'policy', 'updated' => '22 September 2026', 'title' => 'Refund: kondisi yang berhak',
            'kw' => ['berhak refund', 'syarat refund', 'bisa refund', 'dapat refund', 'penggantian', 'refund kapan', 'gagal diproses', 'pesanan ganda', 'produk tidak sesuai'],
            'body' => 'Berhak atas refund atau penggantian: (1) pesanan gagal karena gangguan teknis di sistem ALIGO atau penyedia layanan, bukan karena kesalahan data pelanggan; (2) pembayaran berhasil tetapi pesanan tidak diproses karena kendala teknis, tanpa perlu bayar ulang; (3) produk yang diterima tidak sesuai pesanan akibat kesalahan sistem; (4) pesanan ganda akibat gangguan sistem.'],

        ['id' => 'refund-tidak', 'type' => 'policy', 'updated' => '22 September 2026', 'title' => 'Refund: kondisi yang tidak dapat direfund',
            'kw' => ['tidak bisa refund', 'tidak dapat refund', 'ditolak refund', 'salah id refund', 'ganti pikiran', 'akun diblokir'],
            'body' => 'Tidak dapat direfund: pesanan dengan data benar yang sudah berhasil diterima akun tujuan; kesalahan data yang dimasukkan sendiri (ID, Server, nomor tujuan); perubahan pikiran setelah pesanan diproses; akun tujuan yang diblokir penerbit setelah produk terkirim; tagihan kedaluwarsa (tidak ada dana terpotong).'],

        ['id' => 'refund-cara', 'type' => 'policy', 'updated' => '22 September 2026', 'title' => 'Refund: cara mengajukan',
            'kw' => ['cara refund', 'ajukan refund', 'mengajukan refund', 'minta refund', 'komplain', 'pengaduan', 'lapor'],
            'body' => 'Hubungi admin lewat WhatsApp dengan nomor referensi pesanan, jelaskan kendala, dan sertakan tangkapan layar bukti pembayaran atau status pesanan. Tim memverifikasi kondisi pesanan sesuai ketentuan. Bila memenuhi syarat, dana dikembalikan ke metode pembayaran asal atau pesanan diproses ulang tanpa biaya tambahan.'],

        ['id' => 'refund-waktu', 'type' => 'policy', 'updated' => '22 September 2026', 'title' => 'Refund: estimasi waktu dan batas pengaduan',
            'kw' => ['berapa lama refund', 'waktu refund', 'batas pengaduan', '7x24', '7 x 24', 'durasi refund'],
            'body' => 'Lama verifikasi tergantung kompleksitas kasus, dan pengembalian dana ke metode pembayaran asal bisa memakan waktu tambahan sesuai kebijakan penyedia metode pembayaran. Pengaduan sebaiknya diajukan selambat-lambatnya 7x24 jam setelah transaksi.'],

        // ---------------------------------------------------------------- Syarat & Ketentuan
        ['id' => 'syarat-akun', 'type' => 'policy', 'updated' => '4 September 2026', 'title' => 'Syarat: akun pelanggan',
            'kw' => ['syarat akun', 'satu email', 'satu nomor', 'akun dinonaktifkan', 'kata sandi', 'password'],
            'body' => 'Data akun harus benar dan kerahasiaan kata sandi menjadi tanggung jawab pelanggan. Satu nomor WhatsApp dan satu alamat email hanya untuk satu akun. ALIGO berhak menonaktifkan akun yang terindikasi disalahgunakan, termasuk untuk transaksi ilegal atau penipuan.'],

        ['id' => 'syarat-data-pesanan', 'type' => 'policy', 'updated' => '4 September 2026', 'title' => 'Syarat: tanggung jawab data pemesanan',
            'kw' => ['tanggung jawab data', 'kesalahan data', 'data pemesanan', 'syarat dan ketentuan', 'ketentuan'],
            'body' => 'Pelanggan bertanggung jawab atas kebenaran data saat memesan (ID akun, Server, nomor tujuan, email, WhatsApp). Pesanan yang sudah diproses ke penyedia layanan tidak dapat dibatalkan, dan kesalahan data yang dimasukkan sendiri bukan tanggung jawab ALIGO.'],

        ['id' => 'syarat-tanggung-jawab', 'type' => 'policy', 'updated' => '4 September 2026', 'title' => 'Syarat: batasan tanggung jawab',
            'kw' => ['batasan tanggung jawab', 'gangguan penerbit', 'server penerbit', 'perantara', 'pihak ketiga'],
            'body' => 'ALIGO adalah perantara antara pelanggan dan penyedia layanan pihak ketiga. ALIGO tidak bertanggung jawab atas gangguan dari sistem pihak ketiga di luar kendali, seperti keterlambatan, gangguan server penerbit game, atau perubahan kebijakan penerbit, tetapi berupaya menginformasikan dan membantu penyelesaian sewajarnya.'],

        // ---------------------------------------------------------------- Kebijakan Privasi
        ['id' => 'privasi-data', 'type' => 'policy', 'updated' => '17 Oktober 2026', 'title' => 'Privasi: data yang dikumpulkan dan dipakai',
            'kw' => ['privasi', 'data pribadi', 'data apa', 'dikumpulkan', 'dijual', 'keamanan data', 'kebijakan privasi'],
            'body' => 'Data yang dikumpulkan: data akun (nama, username, email, nomor WhatsApp), data transaksi (ID tujuan, layanan, status), data pembayaran berupa metode dan status (detail kartu, rekening, atau kredensial e-wallet tidak disimpan), serta data teknis seperti IP dan waktu akses untuk keamanan. Data tidak dipakai untuk pemasaran pihak ketiga dan tidak diperjualbelikan.'],

        ['id' => 'privasi-hak', 'type' => 'policy', 'updated' => '17 Oktober 2026', 'title' => 'Privasi: hak pelanggan atas data',
            'kw' => ['hapus akun', 'hapus data', 'ubah data', 'perbarui data', 'hak data', 'data saya'],
            'body' => 'Pelanggan dapat melihat dan memperbarui data akun lewat halaman Profil di dashboard, dan meminta penghapusan akun atau data lewat WhatsApp admin, kecuali data yang wajib disimpan untuk kepatuhan hukum seperti catatan transaksi untuk pembukuan.'],

        ['id' => 'privasi-chat', 'type' => 'policy', 'updated' => '17 Oktober 2026', 'title' => 'Privasi: live chat dan asisten',
            'kw' => ['privasi chat', 'data chat', 'percakapan', 'chat disimpan', 'keamanan chat', 'asisten'],
            'body' => 'Pesan live chat diproses oleh penyedia model bahasa agar dapat dijawab. Email, nomor telepon, dan angka panjang pada pesan disamarkan sebelum dikirim ke penyedia model. Isi percakapan tidak disimpan di server ALIGO; yang dicatat hanya statistik teknis tanpa isi pesan. Agar pelanggan tidak perlu mengulang informasi, riwayat chat bertahan sementara di tab browser pelanggan sendiri (maksimal 30 menit tanpa aktivitas, hilang saat tab ditutup). Pengecekan pesanan lewat chat hanya memakai kode transaksi. Pelanggan sebaiknya tidak mengirim kata sandi atau data sensitif lain di chat.'],

        // ---------------------------------------------------------------- Kontak
        ['id' => 'kontak', 'type' => 'faq', 'updated' => '22 September 2026', 'title' => 'Kontak dan bantuan',
            'kw' => ['kontak', 'hubungi', 'whatsapp', 'wa admin', 'nomor cs', 'bantuan', 'customer service'],
            'body' => 'Bantuan pesanan dan pembayaran paling cepat lewat WhatsApp admin, aktif 24 jam. Sebelum menghubungi, siapkan nomor referensi pesanan (bisa dicek di halaman Cek Transaksi) dan jelaskan kendala secara singkat.'],

        // ================================================================ SOP CS (skenario)
        ['id' => 'sop-pesanan-belum-masuk', 'type' => 'sop', 'scenario' => 'pesanan_belum_masuk', 'title' => 'SOP: pesanan belum masuk',
            'kw' => ['pesanan belum masuk', 'belum masuk'],
            'body' => "Sapa dengan empati, lalu panduan: 1) Minta kode transaksi (ALG). Jika pelanggan tidak punya kodenya, arahkan langsung ke WhatsApp CS (asisten tidak dapat mencari pesanan lewat email atau nama). 2) Cek status dengan alat, sebut HANYA fakta dari hasilnya. 3) Pembayaran otomatis: sistem butuh sekitar 2 menit; pembayaran manual: pastikan bukti sudah dikirim dan tunggu verifikasi admin. 4) Status Diproses tidak berarti gagal; produk bisa saja sudah masuk, jadi sarankan memeriksa akun tujuan. 5) Jika sudah lewat waktu wajar atau status Gagal, arahkan ke WhatsApp CS dengan menyiapkan kode transaksi dan bukti pembayaran. Jangan menjanjikan waktu atau hasil."],

        ['id' => 'sop-salah-id', 'type' => 'sop', 'scenario' => 'salah_id', 'title' => 'SOP: salah ID atau nomor tujuan',
            'kw' => ['salah id', 'salah nomor'],
            'body' => 'Tunjukkan empati tanpa menyalahkan. Jelaskan jujur: pesanan yang sudah berhasil terkirim ke akun tujuan tidak dapat dibatalkan, dan kesalahan data sendiri tidak termasuk kondisi refund. Bila pesanan belum dibayar, sarankan membuat pesanan baru dengan data yang benar. Bila sudah diproses, arahkan ke WhatsApp CS agar kasusnya diperiksa (tanpa menjanjikan pengembalian). Ingatkan gunakan fitur cek ID di pesanan berikutnya.'],

        ['id' => 'sop-pembayaran-kedaluwarsa', 'type' => 'sop', 'scenario' => 'pembayaran_kedaluwarsa', 'title' => 'SOP: pembayaran kedaluwarsa',
            'kw' => ['pembayaran kedaluwarsa', 'tagihan kedaluwarsa'],
            'body' => 'Jelaskan bahwa tagihan yang tidak dibayar sampai batas waktu otomatis dibatalkan dan tidak ada dana yang terpotong. Panduan: buat pesanan baru dari halaman produk. Jika pelanggan merasa sudah membayar tepat waktu, minta kode transaksi, cek statusnya dengan alat, dan bila data tidak cocok arahkan ke WhatsApp CS. Jangan menjanjikan hasil.'],

        ['id' => 'sop-minta-refund', 'type' => 'sop', 'scenario' => 'minta_refund', 'title' => 'SOP: permintaan refund',
            'kw' => ['minta refund', 'refund'],
            'body' => 'Dengarkan dulu, lalu cocokkan dengan kebijakan resmi lewat search_policy (refund). Jangan menjanjikan refund; keputusan ada pada verifikasi tim. Jika kasus tampak memenuhi syarat (gagal karena gangguan sistem, dibayar tetapi tidak diproses, produk tidak sesuai, pesanan ganda), minta kode transaksi, cek status dengan alat, ingatkan batas pengaduan 7x24 jam, dan arahkan ke WhatsApp CS untuk pengajuan (sertakan kode transaksi dan bukti). Jika tidak memenuhi syarat, jelaskan alasannya dengan sopan sesuai kebijakan.'],

        ['id' => 'sop-pembayaran-manual', 'type' => 'sop', 'scenario' => 'pembayaran_manual', 'title' => 'SOP: pembayaran manual (transfer dan QRIS manual)',
            'kw' => ['transfer manual', 'qris manual', 'upload bukti', 'bukti transfer'],
            'body' => 'Pastikan jenis pembayarannya manual lewat hasil alat. Panduan: kirim atau konfirmasi bukti sesuai petunjuk di halaman pembayaran (halaman Konfirmasi Pembayaran memakai nomor referensi), lalu tunggu verifikasi admin, biasanya sekitar 1 sampai 15 menit. Bukti yang masuk sedikit setelah batas waktu masih bisa diperiksa dalam masa tenggang. Jika bukti ditolak, arahkan ke email penolakan dan WhatsApp CS. Jangan menjanjikan hasil verifikasi.'],

        ['id' => 'sop-akun-login', 'type' => 'sop', 'scenario' => 'akun_login', 'title' => 'SOP: kendala akun dan login',
            'kw' => ['tidak bisa login', 'lupa password', 'lupa kata sandi', 'verifikasi email'],
            'body' => 'Asisten tidak dapat mengubah akun. Panduan: gunakan fitur lupa kata sandi di halaman login, periksa folder spam untuk email kode verifikasi, dan pastikan satu email atau nomor hanya untuk satu akun. Jangan pernah meminta kata sandi. Bila masih gagal, arahkan ke WhatsApp CS.'],

        ['id' => 'sop-produk-tidak-sesuai', 'type' => 'sop', 'scenario' => 'produk_tidak_sesuai', 'title' => 'SOP: produk diterima tidak sesuai',
            'kw' => ['tidak sesuai', 'nominal beda', 'produk salah'],
            'body' => 'Minta maaf atas ketidaknyamanan, minta kode transaksi, cek statusnya dengan alat, dan minta pelanggan menyiapkan tangkapan layar nominal yang diterima. Jelaskan bahwa kasus produk tidak sesuai akibat kesalahan sistem termasuk kondisi yang dapat diganti atau di-refund setelah diverifikasi. Arahkan ke WhatsApp CS dengan kode transaksi dan tangkapan layar; jangan menjanjikan hasil.'],

        ['id' => 'sop-lainnya', 'type' => 'sop', 'scenario' => 'lainnya', 'title' => 'SOP: kendala lain',
            'kw' => ['kendala lain'],
            'body' => 'Pahami masalahnya dengan satu pertanyaan klarifikasi bila perlu. Jawab dari kebijakan resmi (search_policy) dan data aktual (alat). Jika tidak ada jawaban pasti atau pelanggan meminta tindak lanjut manusia, arahkan ke WhatsApp CS. Jangan menebak.'],
    ],
];
