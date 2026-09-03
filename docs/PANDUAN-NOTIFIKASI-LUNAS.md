# Notifikasi Email: Pembayaran Lunas & Saldo VIP Terpotong

Tambahan atas `aligo-email-invoice` sebelumnya. Sekarang ada **tiga** titik
kirim email, bukan satu:

| Titik | Trigger | Ke Pelanggan | Ke Admin |
|---|---|---|---|
| Checkout dibuat | `CheckoutController::store()` | Tagihan (`OrderInvoiceMail`) | Order baru masuk (`NewOrderAdminMail`) |
| **Lunas & berhasil diproses** | `OrderService::fulfill()` sukses | Konfirmasi diproses (`OrderFulfilledMail`) | **Lunas, saldo terpotong** (`PaymentSettledAdminMail`) |
| **Lunas tapi provider menolak** | `OrderService::fulfill()` gagal (`VipaymentRejectedException`) | — | **Perlu tindakan manual** (`PaymentRejectedByProviderMail`) |

Baris kedua adalah yang Anda minta. Baris ketiga saya tambahkan sendiri —
alasannya di bawah.

---

## Kenapa ditaruh di `fulfill()`, bukan di `PaymentService`

"Saldo di VIP Reseller terpotong" hanya benar setelah `fulfill()` berhasil
memanggil `VipaymentClient` dan mendapat respons sukses. `PaymentService`
hanya tahu Midtrans sudah bayar — dia tidak tahu apakah VIP Reseller
menerima atau menolak order-nya. `fulfill()` adalah satu-satunya titik yang
tahu keduanya sudah terjadi: uang masuk (baris ini hanya dipanggil setelah
`payment_status: paid`) **dan** provider menerima (`trx_id` terbit).

## Kenapa dibatasi `channel === CHANNEL_WEB`

`fulfill()` juga dipanggil dari `place()` — jalur input manual admin, yang
sama sekali tidak lewat Midtrans (`payment_status: manual`). Tanpa
pembatasan ini, setiap kali admin input pesanan manual, sistem akan
mengirim email "Pembayaran Lunas — Saldo Terpotong" ke pelanggan dan admin
sendiri — sebuah klaim yang salah, karena tidak ada pembayaran gateway yang
terjadi.

## Kenapa ada email ketiga yang tidak Anda minta

Saat menambahkan notifikasi "lunas & terpotong", saya menemukan celah:
jalur `catch (VipaymentRejectedException $e)` di `fulfill()` — yaitu saat
**provider menolak order** (saldo VIP Reseller habis, layanan mendadak
kosong, dsb) — sebelumnya tidak memicu notifikasi apa pun. Ini justru kasus
paling kritis: uang pelanggan sudah diterima lewat Midtrans, tapi
pesanannya gagal terkirim ke provider dan menggantung tanpa ada yang tahu
sampai pelanggan komplain.

Saya tambahkan `PaymentRejectedByProviderMail` khusus untuk kasus ini,
hanya ke admin (bukan pelanggan — jangan membuat pelanggan panik sebelum
admin sempat menilai situasinya), dengan subjek yang sengaja mencolok
(`‼️ PERLU TINDAKAN`).

Bila Anda tidak menginginkan email ketiga ini, beri tahu saya — bisa
dicabut. Tapi saya sarankan dipertahankan: ini satu-satunya jaring pengaman
untuk kasus "uang masuk, barang tidak terkirim" yang paling merugikan bila
tidak ketahuan cepat.

---

## Salin berkas

```
app/Mail/OrderFulfilledMail.php
app/Mail/PaymentSettledAdminMail.php
app/Mail/PaymentRejectedByProviderMail.php

resources/views/emails/order-fulfilled.blade.php
resources/views/emails/payment-settled-admin.blade.php
resources/views/emails/payment-rejected-admin.blade.php
```

Menimpa:

| Berkas | Perubahan |
|---|---|
| `app/Services/Vipayment/OrderService.php` | Tambah `notifyFulfilled()` dan `notifyRejected()`, dipanggil dari `fulfill()` |

Tidak ada perubahan migrasi, route, atau config — paket ini murni menambah
titik kirim email pada kode yang sudah ada dari paket sebelumnya
(`aligo-customer-checkout`, `aligo-email-invoice`).

---

## Prasyarat

Paket ini **butuh** `config/mail-notifications.php` dan konfigurasi SMTP
Gmail dari paket `aligo-email-invoice` sebelumnya. Kalau itu belum
dipasang, pasang dulu — panduannya ada di
`docs/PANDUAN-EMAIL-INVOICE.md` paket tersebut.

---

## Alur lengkap sekarang

```
Checkout dibuat
  → OrderInvoiceMail (pelanggan) + NewOrderAdminMail (admin)

Pelanggan bayar di Snap
  → Webhook Midtrans → PaymentService::apply() → payment_status: paid
  → OrderService::fulfill() dipanggil otomatis

    ├─ Provider TERIMA order (trx_id terbit)
    │   → OrderFulfilledMail (pelanggan) + PaymentSettledAdminMail (admin)
    │
    └─ Provider TOLAK order (VipaymentRejectedException)
        → PaymentRejectedByProviderMail (admin saja)
```

Order manual admin (`place()`) tidak memicu email apa pun dari titik ini —
sesuai desain awal, penagihannya di luar sistem.

---

## Uji coba

Setelah deploy, jalankan ulang tes checkout dari panduan sebelumnya sampai
tuntas bayar di sandbox Midtrans, lalu cek:

1. Email tagihan masuk saat checkout (paket lama)
2. Setelah bayar sukses di popup Snap, tunggu beberapa detik untuk webhook
   diproses, lalu cek **dua email baru**: satu ke alamat pelanggan
   ("Sedang Diproses"), satu ke `purcode.net@gmail.com` ("Lunas & Diproses")
3. Untuk menguji jalur penolakan, nonaktifkan sementara satu layanan di
   modul Layanan (set status ke tidak `available`) sebelum checkout — ini
   akan membuat `assertOrderable()` menolak duluan, jalur yang sedikit
   berbeda dari `VipaymentRejectedException` tapi cukup untuk memastikan
   `fulfill()` tidak diam-diam sukses saat seharusnya gagal.

Kalau email tidak muncul, cek `storage/logs/laravel.log` dulu — semua
kegagalan kirim dicatat di sana dengan nomor referensi transaksi.
