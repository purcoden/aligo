# Ringkasan Keputusan — Validasi Registrasi ALIGO (2026-10-14)

> Dasar: `docs/audit-validasi-registrasi-2026-10-14.md`. **Belum ada kode, database, migrasi, Composer, konfigurasi, atau UI yang diubah.** Tidak ada konfigurasi production yang diasumsikan: yang belum terverifikasi ditandai **[BUTUH INFO]**.
> Cara menjawab: balas dengan nomor keputusan dan pilihan (mis. "1A, 2A, 3A, …"). Untuk yang bertanda [BUTUH INFO], sertakan datanya.

## A. Keputusan kebijakan (bisa dijawab sekarang)

| # | Keputusan | Pilihan | **Rekomendasi** | Konsekuensi singkat |
|---|---|---|---|---|
| 1 | Kebijakan email | **A. hybrid** · B. allowlist · C. blocklist | **A. hybrid** | Gmail/Outlook/Hotmail/Yahoo/iCloud dkk. lolos tanpa gesekan; domain lain boleh bila bukan disposable dan punya MX; disposable ditolak. OTP tetap wajib. B memblokir pengguna sah (email kantor/kampus); C terlalu longgar. |
| 2 | Akun lama | **A. wajib verifikasi ulang saat login berikutnya** · B. pengecualian akun yang punya transaksi sukses | **A**, dengan flag konfigurasi agar B bisa dinyalakan bila jumlah akun terlalu besar | A paling aman (email lama tidak pernah terbukti dan invoice dikirim ke sana), risikonya sebagian pengguna lama tertahan; ditutup dengan bantuan admin. B mengurangi gesekan tetapi mempertahankan email yang mungkin salah. |
| 3 | Nomor telepon | **A. seluler Indonesia saja** · B. internasional | **A** (wilayah bawaan ID, jenis seluler) | Sesuai pasar dan dukungan WhatsApp; menutup nomor asing yang sekarang dirusak jadi "62…". Format simpan tetap `62…`. B bisa dibuka nanti lewat konfigurasi. |
| 4 | Pesan "sudah terdaftar" saat daftar | A. spesifik · **B. generik** | **A untuk form daftar** (tetap dibatasi laju per IP/email); **B untuk login, kirim ulang kode, dan lupa password** | A menjaga kejelasan pengguna tetapi memungkinkan pengecekan email terdaftar (dibatasi laju); B murni anti-enumerasi tetapi butuh email "kamu sudah punya akun" dan membingungkan pengguna. Bisa ditinjau ulang bila terlihat penyalahgunaan. |
| 5 | Persetujuan migrasi | **A. setuju** `email_verified_at` + tabel `customer_email_verifications` · B. tanpa tabel (kode di cache) | **A** | Cooldown dan audit tetap ada walau cache dibersihkan; B lebih ringan tetapi lemah untuk fitur keamanan. Kolom `email_canonical` **tidak** termasuk sekarang. Migrasi memakai `Schema::hasColumn` karena skema `customers` tidak berasal dari migrasi. |
| 6 | Halaman OTP (UI) | A. setuju membuat | **A**, desain mengikuti layout autentikasi yang ada (tanpa mengubah tampilan login/daftar yang sekarang selain tujuan redirect) | Saya akan tunjukkan rancangan halaman terlebih dulu; tidak ada UI yang dipasang sebelum Anda menyetujuinya. |
| 7 | Kanonisasi alias Gmail (`email_canonical`) | A. sekarang · **B. fase berikutnya** | **B** | Butuh kolom + isi ulang data + aturan duplikasi yang bisa salah-blokir; OTP dan batas laju sudah menahan penyalahgunaan awal. Aktifkan bila terlihat satu orang membuat banyak akun lewat alias. |
| 8 | Cloudflare Turnstile di form daftar | A. sekarang · **B. fase berikutnya (siap diaktifkan bila ada bot)** | **B** | Menambah dependensi dan kunci; batas laju per IP/email + OTP sudah menutup spam awal. Jika setelah rilis terlihat pendaftaran massal/email bombing, aktifkan Turnstile. |

## B. Keputusan yang membutuhkan informasi dari Anda **[BUTUH INFO]**

| # | Yang perlu diketahui | Mengapa penting | Cara mengecek | Jika belum diketahui |
|---|---|---|---|---|
| 9 | **Penyedia email transaksional** yang akan dipakai (SMTP/API) dan alamat pengirim (`halo@aligo.id` atau `no-reply@aligo.id`) | OTP tidak boleh bergantung pada `sendmail` (di `.env` repo `MAIL_MAILER=sendmail`; konfigurasi production **tidak diverifikasi**). Menentukan deliverability ke Gmail/Outlook/Yahoo/iCloud. | Konfirmasi MAILER production dan penyedia pilihan Anda | Pilih salah satu kandidat (Cloudflare Email Service, Amazon SES, Brevo, Mailgun, Postmark); kandidat harus diverifikasi ketersediaan, biaya, dan batas kirimnya sebelum dipilih. Implementasi tahap 1 tetap bisa jalan dengan mailer `log` di staging. |
| 10 | **Status SPF/DKIM/DMARC** untuk `aligo.id` | Tanpa itu email OTP rawan masuk spam atau ditolak | Cek DNS `aligo.id` di panel DNS (Cloudflare?) | Dijadwalkan sebagai pekerjaan DNS sebelum tahap 6 |
| 11 | **Worker antrean production** berjalan atau tidak (`QUEUE_CONNECTION=database` di `.env` repo; production tidak diverifikasi) | Menentukan kirim OTP sinkron (aman tanpa worker) atau diantrekan | Cek proses `queue:work`/supervisor di server dan tabel `jobs` | **Default: kirim sinkron** dengan batas waktu pendek, sama seperti email invoice sekarang |
| 12 | **Jumlah akun customer lama** di production (`SELECT COUNT(*) FROM customers WHERE deleted_at IS NULL`, dan berapa yang punya transaksi sukses) | Mengukur dampak keputusan 2 (dump repo hanya berisi 1 akun contoh) | Jalankan kueri di DB production (baca saja) | Keputusan 2 tetap A dengan flag; ukuran dampak dicek sebelum aktivasi |
| 13 | **Versi PHP production** dan apakah `ext-intl`/ekstensi yang dibutuhkan paket tersedia | `composer.json` hanya mensyaratkan `^8.2`; paket nomor telepon (v6.0.3) dan disposable harus kompatibel | `php -v` dan `php -m` di server; `composer require --dry-run` di staging | Verifikasi di staging sebelum tahap 2 |
| 14 | **Kunci Turnstile** (jika keputusan 8 = sekarang) | Butuh site key dan secret key dari akun Cloudflare | Dashboard Cloudflare | Tidak diperlukan bila 8 = fase berikutnya |

## C. Paket keputusan yang direkomendasikan (paling aman dan realistis)

**"1A, 2A, 3A, 4A (daftar) + 4B (login/kirim ulang/reset), 5A, 6A, 7B, 8B"**, ditambah jawaban Anda untuk butir 9–13. Dengan paket ini:
- Tidak ada perubahan pada checkout/pembayaran/fulfillment atau alur guest; akun belum terverifikasi tidak punya sesi login sehingga diperlakukan sebagai tamu.
- Migrasi minimal (1 kolom + 1 tabel), 2 paket Composer, 1 layanan email.
- Fitur yang berisiko dan belum perlu (kanonisasi alias, Turnstile) ditunda dengan syarat aktivasi yang jelas.

## D. Urutan setelah persetujuan (tidak dimulai sebelum Anda menyetujui)
1. Anda menjawab butir A dan B di atas.
2. Saya menunjukkan rancangan halaman OTP (tanpa memasangnya).
3. Anda menyetujui migrasi dan desain; implementasi bertahap (flag `registration.otp_enabled` mati secara bawaan), uji di staging dengan email nyata, lalu aktivasi bertahap.
