# Email Tagihan Checkout & Notifikasi Admin

Mengirim email tagihan ke pelanggan dan notifikasi order baru ke admin,
segera setelah checkout dibuat — **sebelum** pembayaran dikonfirmasi.

---

## 1. Kenapa "tagihan", bukan "invoice lunas"

Anda memilih mengirim di titik checkout, bukan setelah pembayaran sukses.
Konsekuensinya: pelanggan bisa saja menerima email ini lalu tidak jadi bayar,
tagihannya kedaluwarsa, atau batal. Karena itu:

- Subjek dan isi email **sengaja tidak memakai kata "lunas", "sukses", atau
  "diterima"** — hanya "tagihan" dan tombol "Selesaikan Pembayaran".
- Email ini **bukan pengganti** konfirmasi pembayaran. Bila Anda nanti ingin
  email kedua saat pembayaran benar-benar lunas, itu perlu ditambahkan
  terpisah di `PaymentService::apply()` — belum ada di paket ini.
- Emailnya dikirim tepat setelah `PaymentService::issue()` berhasil menerbitkan
  Snap token, di dalam `CheckoutController::store()`.

---

## 2. Salin berkas

```
app/Mail/OrderInvoiceMail.php
app/Mail/NewOrderAdminMail.php

resources/views/emails/order-invoice.blade.php
resources/views/emails/new-order-admin.blade.php

config/mail-notifications.php
```

Berkas yang **menimpa**:

| Berkas | Perubahan |
|---|---|
| `app/Http/Controllers/Api/CheckoutController.php` | Tambah method `notify()`, dipanggil setelah `payments->issue()` sukses |

---

## 3. Konfigurasi Gmail SMTP

Gmail **tidak lagi menerima password akun biasa** untuk SMTP sejak Google
menghentikan dukungan "less secure apps". Wajib pakai **App Password**.

### Buat App Password

1. Masuk ke akun `purcode.net@gmail.com` di [myaccount.google.com](https://myaccount.google.com).
2. **Security** → aktifkan **2-Step Verification** dulu (App Password tidak
   muncul sebelum ini aktif).
3. Buka [myaccount.google.com/apppasswords](https://myaccount.google.com/apppasswords).
4. Pilih app **Mail**, device **Other** → beri nama misalnya "ALIGO Server".
5. Klik **Generate** — salin kode 16 karakter yang muncul (tanpa spasi).

### Isi `.env`

```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=purcode.net@gmail.com
MAIL_PASSWORD=xxxxxxxxxxxxxxxx
MAIL_ENCRYPTION=tls

MAIL_FROM_ADDRESS=purcode.net@gmail.com
MAIL_FROM_NAME="ALIGO"

MAIL_ADMIN_ADDRESS=purcode.net@gmail.com
MAIL_ADMIN_NAME="Admin ALIGO"
```

`MAIL_PASSWORD` adalah App Password 16 karakter — **bukan** password login
Gmail biasa. Jangan pakai tanda kutip di sekitar nilainya.

`MAIL_ADMIN_ADDRESS` dan `MAIL_ADMIN_NAME` dibaca oleh
`config/mail-notifications.php`. Karena sama dengan `MAIL_FROM_ADDRESS`,
notifikasi admin akan tampak sebagai email kirim-ke-diri-sendiri — ini
normal dan tidak masalah bagi Gmail.

```bash
php artisan config:clear
```

---

## 4. Kirim uji coba

```bash
php artisan tinker --execute="
Mail::raw('Tes SMTP dari ALIGO.', function (\$m) {
    \$m->to('purcode.net@gmail.com')->subject('Tes SMTP');
});
"
```

Kalau gagal dengan `535 Authentication unsuccessful` atau
`Username and Password not accepted`, App Password-nya salah ketik atau
2-Step Verification belum aktif — bukan masalah di kode Laravel.

Setelah tes ini sukses, uji ulang endpoint checkout dari langkah sebelumnya
dan cek dua hal: email masuk ke alamat yang didaftarkan pelanggan, dan email
kedua masuk ke `purcode.net@gmail.com`.

---

## 5. Batas Gmail yang perlu diketahui

Gmail SMTP membatasi **500 email/hari** untuk akun personal (2.000/hari untuk
Google Workspace). Ini cukup untuk tahap awal, tapi begitu volume order naik,
pindah ke layanan transaksional (Mailgun, SES, Postmark, Resend) — cukup
ganti `MAIL_MAILER` dan kredensial di `.env`, kode `Mail::to()->send()` di
`CheckoutController` tidak perlu diubah.

Gmail juga bisa memblokir sementara kalau volume kirim melonjak tiba-tiba
dari IP server yang belum pernah dipakai — ini yang paling mungkin terjadi
di shared hosting `aligo.purcode.id`, karena IP-nya dipakai bersama tenant
lain. Kalau email tiba-tiba berhenti terkirim tanpa error di log Laravel,
cek folder Spam si penerima dan status akun Gmail pengirim dulu.

---

## 6. Kegagalan email tidak membatalkan checkout

`notify()` dibungkus try-catch terpisah untuk tiap email dan hanya menulis
ke log (`storage/logs/laravel.log`) bila gagal. Checkout tetap dianggap
sukses dan `snap_token` tetap dikembalikan ke storefront — pelanggan bisa
langsung bayar dari respons API meski emailnya gagal terkirim.

Ini keputusan sengaja: gagal kirim email bukan alasan untuk membatalkan
tagihan yang sudah sah terbit di Midtrans.

---

## 7. Yang belum dikerjakan

- **Antrian (queue).** `Mail::send()` saat ini sinkron — pengiriman email
  menunda respons HTTP checkout beberapa ratus milidetik hingga beberapa
  detik tergantung kecepatan SMTP. Untuk volume tinggi, ubah
  `OrderInvoiceMail` dan `NewOrderAdminMail` agar `implements ShouldQueue`,
  lalu jalankan `php artisan queue:work`. Belum diaktifkan karena queue
  butuh worker yang jalan terus — di shared hosting biasa itu butuh cron
  job terjadwal (`* * * * * php artisan queue:work --stop-when-empty`),
  bukan proses background.
- **Email konfirmasi pembayaran lunas.** Disebutkan di bagian 1 — perlu
  ditambahkan terpisah bila Anda mau.
- **Lampiran PDF invoice.** Email saat ini hanya berisi ringkasan di badan
  email, tidak ada lampiran PDF.
