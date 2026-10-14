# OTP Registrasi — Panduan Operasional

Tanggal: 2026-10-14. Sumber keputusan: `docs/keputusan-registrasi-2026-10-14.md`, audit: `docs/audit-validasi-registrasi-2026-10-14.md`.

## 1. Ringkasan perilaku

- Akun baru **tidak** mendapat sesi login sebelum email terverifikasi (sesi "tertunda" terpisah, sehingga checkout tetap memperlakukannya sebagai tamu).
- Kode 6 digit, berlaku 10 menit, disimpan sebagai HMAC (bukan kode asli), 5 percobaan per kode, kunci 30 menit setelah 5 kode habis dalam 1 jam.
- Cooldown kirim ulang 60 → 120 → 300 detik. Halaman OTP **tidak** pernah mengirim kode saat dimuat; hanya tombol kirim ulang.
- Akun lama (belum punya `email_verified_at`) diminta verifikasi saat login berikutnya.
- Pesan spesifik hanya saat daftar; login, kirim ulang, dan lupa password memakai pesan generik.
- Fitur dikendalikan flag `REGISTRATION_OTP_ENABLED` (**bawaan: false**). Dengan flag mati, alur lama berjalan.

## 2. Variabel lingkungan

| Variabel | Bawaan | Keterangan |
|---|---|---|
| `REGISTRATION_OTP_ENABLED` | `false` | Aktifkan OTP. Jangan aktifkan sebelum bagian 4–5 selesai. |
| `REGISTRATION_OTP_SINCE` | kosong | Waktu rilis (mis. `2026-10-20 08:00:00`). Hanya akun dibuat SETELAH ini yang boleh diganti/dihapus bila tidak terverifikasi. Kosong = tidak ada akun yang pernah dihapus. **Wajib diisi saat rilis.** |
| `REGISTRATION_OTP_GLOBAL_HOURLY` / `_DAILY` | 60 / 300 | Plafon pengiriman OTP seluruh situs (pemanasan, bagian 3). |
| `REGISTRATION_EMAIL_POLICY` | `hybrid` | `hybrid`, `allowlist`, atau `blocklist`. |
| `REGISTRATION_MX_CHECK` | `true` | Periksa MX untuk domain tidak dikenal. |
| `MAIL_FROM_ADDRESS`, `REGISTRATION_MAIL_FROM_NAME`, `REGISTRATION_MAIL_REPLY_TO` | lihat config | Pengirim konsisten (brand ALIGO) dan alamat balasan yang valid. |
| `REGISTRATION_MAIL_DOMAIN`, `REGISTRATION_DKIM_SELECTORS` | `aligo.id`, `mail,default` | Dipakai `registration:check-mail-dns`. |
| `TRUSTED_PROXIES` | **tidak diketahui** | Bila production di belakang Cloudflare/proxy, WAJIB diisi; jika tidak semua pengguna terlihat satu IP dan batas per-IP saling bertabrakan. |

**Tidak diketahui (harus dicek operator di server production):** `MAIL_MAILER` & kredensial penyedia, apakah queue worker berjalan (OTP dikirim sinkron sehingga tidak bergantung), `TRUSTED_PROXIES`, versi PHP production (kode butuh PHP ≥ 8.2), penyedia pengirim email yang sebenarnya.

## 3. Pemanasan volume (jangan agresif)

Domain pengirim baru perlu reputasi. Naikkan plafon bertahap; hentikan kenaikan bila ada bounce/keluhan.

| Hari | `GLOBAL_HOURLY` | `GLOBAL_DAILY` |
|---|---|---|
| 1–3 | 10 | 40 |
| 4–7 | 20 | 100 |
| 8–14 | 40 | 200 |
| 15+ | 60 | 300 (naikkan hanya bila metrik sehat) |

Saat plafon tercapai, pengguna melihat pesan "coba lagi nanti"; pendaftaran tidak rusak.

## 4. Pemeriksaan DNS sebelum production (baca saja)

```
php artisan registration:check-mail-dns --domain=aligo.id
```

Hasil pemeriksaan 2026-10-14 (DNS publik, hanya baca):

- SPF: ada, softfail `~all` — OK untuk masa pemanasan.
- DMARC: ada, `p=none` — **peringatan**; naikkan ke `quarantine` bertahap setelah laporan agregat bersih.
- DKIM: selector `mail` ada.
- MX: ada.

**Tidak dapat diverifikasi dari sini:** apakah server/penyedia benar-benar menandatangani DKIM, IP pengirim tercantum di SPF, PTR/reverse DNS, daftar blokir IP, reputasi domain. Cara memastikan: kirim email uji (bagian 5) lalu baca header `Authentication-Results` (harus `spf=pass`, `dkim=pass`, `dmarc=pass`).

Tidak ada perubahan DNS atau pembelian layanan yang dilakukan. Perubahan DNS dilakukan manual oleh pemilik domain.

## 5. Uji keterkiriman multi-penyedia

```
php artisan registration:send-test-mail uji1@gmail.com uji2@outlook.com uji3@yahoo.com uji4@icloud.com   # maks 6 penerima
```

Di production tambahkan `--force`. Email berisi kode palsu `000000`. Periksa tiap penyedia: Inbox, Spam/Junk, Promotions, waktu tiba, dan header autentikasi. **Tidak ada jaminan masuk Inbox**; catat hasilnya sebelum rilis.

## 6. Pemantauan

- `php artisan registration:otp-stats --hours=24` — terkirim, gagal kirim, diverifikasi, kunci, per domain (tanpa kode).
- Kegagalan kirim: tabel `customer_email_verifications` (`delivery_status=failed`, `delivery_error` sudah dibersihkan) dan log aplikasi (hanya domain, tanpa kode/email lengkap).
- Bounce, penolakan, keluhan spam: lihat dasbor penyedia email, laporan DMARC agregat (`rua=`), dan Google Postmaster Tools / Microsoft SNDS bila tersedia. Aplikasi tidak menerima webhook bounce (belum ada; tindak lanjut).
- Jadwal: `disposable:update` 03:10 dan `customers:purge-unverified` 03:30 (butuh scheduler berjalan: `schedule:run` tiap menit — **belum diketahui apakah aktif di production**).

## 7. Troubleshooting email terlambat / masuk Spam

1. Minta pengguna memeriksa Spam/Junk, tab Promotions, dan memastikan alamat email benar (ditampilkan di halaman OTP).
2. Tunggu countdown, lalu kirim ulang (cooldown 60/120/300 detik; jangan menekan berulang).
3. Cek `registration:otp-stats`: bila banyak gagal kirim → periksa kredensial/SMTP penyedia dan `storage/logs`.
4. Cek header email uji: SPF/DKIM/DMARC pass? Bila gagal, perbaiki DNS/penyedia (manual).
5. Bila plafon global tercapai, naikkan bertahap sesuai bagian 3 — bukan sekaligus.
6. Akun bermasalah (email salah/tidak aktif, akun lama bertransaksi): `php artisan customers:verify {id|email|username}`. Massal akun lama bertransaksi sukses: `customers:verify --legacy-with-orders` (dry-run) lalu `--apply` — keputusan operator, tidak otomatis.
7. Mengganti email di profil membutuhkan sandi saat ini dan kode ke email baru; email lama tetap berlaku sampai terverifikasi.

## 8. Langkah rilis (staging → production)

1. Staging: jalankan migrasi (`2026_10_14_000100`, `2026_10_14_000200`), `php artisan disposable:update`.
2. Cek DNS (bagian 4) dan kirim email uji (bagian 5).
3. Uji manual: daftar → OTP → login; salah kode; kirim ulang; akun lama login; ganti email profil; checkout tamu dan checkout login tetap normal.
4. Production: set `TRUSTED_PROXIES` bila perlu, plafon pemanasan (bagian 3), `REGISTRATION_OTP_SINCE` = waktu rilis, lalu `REGISTRATION_OTP_ENABLED=true`.
5. Pantau 24–48 jam pertama dengan `registration:otp-stats`.
6. Rollback: `REGISTRATION_OTP_ENABLED=false` (akun yang sudah terdaftar tetap ada; migrasi aman dibiarkan).

## 9. Anti-abuse yang diterapkan

Batas per IP (IPv6 dikelompokkan /64; IP dari `$request->ip()` + trusted proxies, header klien tidak dipercaya), per email, per nomor, per perangkat (cookie `ag_dev`, pelengkap saja), per akun; setiap submit pendaftaran dihitung (termasuk yang gagal validasi) untuk menahan pemindaian email/nomor; batas tebakan OTP per akun, per IP, per perangkat; cooldown + plafon kirim ulang per email/akun/global; kunci setelah kode habis; pesan generik di login/kirim ulang; input non-string/ukuran besar ditolak tanpa error 500; log tanpa kode, sandi, atau email lengkap. Tes: `tests/Feature/Registration/*`.

## 10. Ditunda

Kanonikalisasi alias Gmail, Cloudflare Turnstile, webhook bounce/complaint.

## Email/nomor akun yang sudah dihapus admin

Hapus di panel admin = **soft delete**. Email, username, dan nomor akun itu **tetap dianggap terpakai**
(indeks unik database ikut menghitung baris terhapus, dan kode registrasi sengaja memeriksa `withTrashed()`),
sehingga pendaftaran ulang dijawab "Email sudah dipakai." Ini kebijakan yang disengaja.

Untuk melepas email/nomor akun uji (atau permintaan hapus data yang sah), pakai perintah berikut di server
(jalankan manual; tidak terjadwal):

```
php artisan customers:purge --email=demo@gmail.com --dry-run      # pratinjau: data akun, relasi, apa yang ikut terhapus
php artisan customers:purge --email=demo@gmail.com                # minta ketik ulang email untuk konfirmasi
php artisan customers:purge --id=12 --confirm=demo@gmail.com      # tanpa prompt (skrip)
```

Aturan: tepat satu dari `--id` / `--email`; **ditolak** bila ada transaksi dengan `customer_id` akun itu
(FK `vip_transactions.customer_id` bersifat `ON DELETE SET NULL`, jadi hapus permanen akan memutus riwayat)
atau transaksi tamu dengan email/nomor yang sama. Yang ikut terhapus hanya token API (Sanctum) dan riwayat kode
OTP akun itu. Tanpa cascade; berjalan dalam satu transaksi database.
