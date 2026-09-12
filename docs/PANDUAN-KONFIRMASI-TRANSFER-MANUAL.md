# Konfirmasi Transfer Manual, Cronjob Status, & Notifikasi Email

Melengkapi `PANDUAN-CUSTOMER-CHECKOUT.md` dan `PANDUAN-NOTIFIKASI-LUNAS.md`.

---

## 1. Apa yang sebenarnya berubah

Alur transfer manual di kode lama sudah ada, tapi tiga lubang membuatnya tidak
bisa dipakai produksi:

| Lubang | Akibat nyata |
|---|---|
| Form konfirmasi cuma upload gambar | Admin punya struk tapi tidak punya nama pengirim/nominal/tanggal untuk dicocokkan dengan mutasi rekening |
| Tamu tidak punya jalan kembali | Tab checkout ditutup = pesanan hangus, karena satu-satunya tautan ke halaman pembayaran ada di email |
| `OrderStatusUpdatedMail` tidak pernah dipanggil | Catatan provider (kode voucher, alasan gagal) hanya tersimpan di database, tidak pernah sampai ke pembeli |

Ditambah `midtrans:reconcile` yang sudah ada sejak lama tapi **tidak pernah
dijadwalkan**, dan transfer manual yang tidak punya expiry sama sekali.

---

## 2. Migrasi database

```bash
php artisan migrate
```

Menambah 5 kolom pada `vip_transactions`:

| Kolom | Guna |
|---|---|
| `transfer_sender_name` | Nama pemilik rekening pengirim |
| `transfer_sender_bank` | Bank / e-wallet pengirim |
| `transfer_amount` | Nominal yang **benar-benar** ditransfer menurut pelanggan |
| `transferred_at` | Tanggal transfer menurut pelanggan |
| `transfer_note` | Catatan bebas pelanggan (opsional) |

`transfer_amount` sengaja **tidak** menimpa `payment_amount`. `payment_amount`
adalah tagihan resmi kita; `transfer_amount` adalah klaim pelanggan. Selisih
keduanya justru informasi paling berguna bagi admin — ditampilkan sebagai
peringatan kuning di modal verifikasi dan di email notifikasi admin.

---

## 3. Alur konfirmasi (frontend)

### Dua pintu masuk

1. **Langsung setelah checkout** — `/pembayaran/{reference}`, sama seperti
   sebelumnya, ditambah link dari email tagihan.
2. **Menu "Konfirmasi Bayar"** — `/konfirmasi-pembayaran`. Baru. Pelanggan
   memasukkan nomor referensi lalu diarahkan ke halaman pembayarannya.
   Publik, tanpa login, jadi tamu dan member memakai jalur yang sama.

Menu ditambahkan lewat `config/storefront.php` → `nav`, sehingga otomatis
tampil di header desktop maupun drawer mobile tanpa menyunting Blade. Bottom
bar mobile **tidak** ditambahi: lima kolomnya sudah penuh, dan drawer sudah
memuat menu ini.

### Form konfirmasi

`resources/views/store/payment/partials/confirm-form.blade.php` — satu partial,
dipakai dua kali:

- sebagai form utama saat `payment_status = unpaid`
- di dalam `<details>` "kirim ulang konfirmasi" saat `awaiting_verification`,
  supaya pelanggan yang salah unggah tidak perlu menghubungi admin

Field: nama pengirim, bank/e-wallet (dengan `<datalist>` bank populer), nominal,
tanggal transfer, bukti transfer (wajib), catatan (opsional).

Responsif tanpa framework tambahan: grid satu kolom di bawah 560px, dua kolom
di atasnya. `font-size: 15px` pada input bukan kebetulan — di bawah 16px Safari
iOS melakukan auto-zoom saat field difokus.

JavaScript-nya progressive enhancement murni; form tetap berfungsi penuh tanpa
JS. Yang ditangani klien hanya tiga hal: pemisah ribuan saat mengetik nominal
(dikembalikan ke integer murni sebelum submit), pratinjau gambar, dan
penguncian tombol agar konfirmasi tidak terkirim ganda.

### Validasi server

Di `Store\PaymentController::confirm()`. Yang perlu diperhatikan:

- `transferred_at` dibatasi `after_or_equal` H-1 tanggal pesanan dan
  `before_or_equal` hari ini — mustahil transfer sebelum pesanan dibuat, dan
  tanggal masa depan selalu salah ketik.
- `PaymentService::submitManualTransferProof()` menolak transaksi yang sudah
  lunas, sudah ditolak, atau sudah lewat `payment_expired_at`. Halaman boleh
  saja terbuka di tab lama; keputusannya tetap di server.

---

## 4. Verifikasi di panel admin

**Tidak ada menu baru.** Verifikasi tetap di modul **Transaksi**, karena yang
diverifikasi adalah transaksi — bukan entitas terpisah.

Cara kerjanya:

1. Admin → **Transaksi** → filter **Status Bayar: Menunggu Verifikasi**.
2. Klik baris → modal detail.
3. Blok **Konfirmasi dari Pelanggan** menampilkan nama pengirim, bank, nominal,
   tanggal, dan catatan. Bila nominalnya beda dari tagihan, muncul peringatan
   kuning dengan selisihnya.
4. Blok **Bukti Transfer** menampilkan gambarnya (klik untuk memperbesar).
5. Tombol **Setujui** atau **Tolak**.

Keduanya butuh permission `transactions.edit` (`checkAccess:transactions,edit`).

### Yang terjadi setelah Setujui

`PaymentService::approveManualTransfer()`:

1. Kunci baris (`lockForUpdate`), batalkan bila ternyata sudah lunas.
2. Set `payment_status = paid`, `paid_at`, `payment_verified_by/at`.
3. Di luar transaksi database, panggil `OrderService::fulfill()` → order
   diteruskan ke VIP Reseller, `trx_id` terbit.
4. `fulfill()` mengirim `OrderFulfilledMail` ke pelanggan dan
   `PaymentSettledAdminMail` ke admin.

Panggilan HTTP ke provider sengaja di luar transaksi database supaya tidak
menahan kunci baris, dan kegagalannya tidak membatalkan status lunas — uangnya
sudah masuk. Bila provider menolak (saldo habis), admin memakai tombol
**Kirim Ulang** yang sudah ada.

### Yang terjadi setelah Tolak

Admin wajib mengisi alasan; alasan itu dikirim apa adanya ke pelanggan lewat
`ManualTransferRejectedMail` dan tampil di halaman pembayaran.

---

## 5. Cronjob

Semua jadwal ada di `routes/console.php`. Server hanya butuh **satu** entri
cron:

```cron
* * * * * cd /home/u3325099/public_html && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```

Sesuaikan path PHP-nya; di cPanel biasanya `/usr/local/bin/php` atau
`/opt/alt/php83/usr/bin/php`. Cek dengan `which php` di SSH.

Jadwal yang aktif:

| Perintah | Jeda | Guna |
|---|---|---|
| `vipayment:sync-services` | 1 jam | Sinkron harga & stok katalog |
| `vipayment:reconcile` | 5 menit | **Tarik status pesanan dari provider.** Ini yang memicu email hasil akhir + catatan provider |
| `midtrans:reconcile` | 5 menit | **BARU dijadwalkan.** Tarik status pembayaran gateway bila webhook gagal sampai |
| `payments:expire-unpaid` | 15 menit | **Baru.** Tutup transfer manual yang lewat batas waktu |
| `queue:work --stop-when-empty` | 5 menit | Menguras antrean email |

### Kenapa `queue:work` ikut dijadwalkan

`.env` memakai `QUEUE_CONNECTION=database` dan semua Mailable memakai trait
`Queueable`. Tanpa worker, email masuk tabel `jobs` dan berhenti di situ.
Shared hosting tidak menyediakan supervisor, jadi dipakai
`--stop-when-empty`: satu proses jalan, menghabiskan antrean, lalu mati.
`--max-time=240` mencegah proses menumpuk bila antreannya panjang.

Kalau Anda ingin email terkirim seketika (bukan menunggu maksimal 5 menit),
set `QUEUE_CONNECTION=sync`. Konsekuensinya: checkout ikut menunggu SMTP, jadi
storefront terasa lebih lambat dan gangguan SMTP jadi gangguan checkout.

### `payments:expire-unpaid`

```bash
php artisan payments:expire-unpaid --dry-run   # lihat dulu, tanpa mengubah
php artisan payments:expire-unpaid
```

Yang **tidak** disentuh, disengaja:

- `awaiting_verification` — pelanggan sudah transfer; uangnya mungkin benar
  benar masuk. Hanya admin yang boleh memutuskan.
- Transaksi yang sudah punya `trx_id` — sudah terlanjur diteruskan ke provider.

Batas waktunya dari `MIDTRANS_MANUAL_TRANSFER_EXPIRY_MINUTES` (default 1440 =
24 jam), disetel saat checkout di `beginManualTransfer()`.

---

## 6. Email

### Alamat & logo

`config/mail-notifications.php`:

```php
'admin_email' => env('MAIL_ADMIN_ADDRESS', 'halo.aligo@gmail.com'),
'logo_url'    => env('MAIL_LOGO_URL', 'https://aligo.id/assets/images/general/logo.webp'),
```

`logo_url` **wajib URL absolut publik**. Klien email (Gmail, Outlook) mengunduh
gambarnya sendiri dari internet, bukan lewat server yang me-render Blade —
`asset()` dengan `APP_URL` lokal menghasilkan gambar rusak di inbox.

Logo dirender oleh `resources/views/vendor/mail/html/header.blade.php`. Kalau
komponen mail bawaan Laravel belum pernah di-publish di server Anda, jalankan:

```bash
php artisan vendor:publish --tag=laravel-mail
```

lalu **timpa** `html/header.blade.php` dan `html/footer.blade.php` dengan versi
dari paket ini. Tema warnanya sudah ada di
`resources/views/vendor/mail/html/themes/default.css` (pink `#ec008c`), kini
ditambah kelas `.logo`, `.badge-*`, `.bank-box`, `.amount-due`,
`.provider-note`, dan media query untuk layar ≤600px — tanpa itu lebar
`inner-body` bawaan Laravel dipatok 570px dan email terpotong di ponsel.

### Peta lengkap email

| Peristiwa | Pemicu | Ke pelanggan/tamu | Ke admin |
|---|---|---|---|
| Checkout dibuat | `CheckoutController::store()` | `OrderInvoiceMail` | `NewOrderAdminMail` |
| Konfirmasi transfer dikirim | `PaymentService::submitManualTransferProof()` | **`ManualTransferProofReceivedMail`** (baru) | `ManualTransferProofSubmittedMail` |
| Admin menolak bukti | `rejectManualTransfer()` | `ManualTransferRejectedMail` | — |
| Lunas & diteruskan ke provider | `OrderService::fulfill()` | `OrderFulfilledMail` | `PaymentSettledAdminMail` |
| Provider menolak order | `fulfill()` gagal | — | `PaymentRejectedByProviderMail` |
| Saldo VIP Reseller habis | `fulfill()` gagal | — | `ProviderBalanceShortageMail` |
| **Status akhir provider (success/error)** | `TransactionUpdater::apply()` | **`OrderStatusUpdatedMail`** (baru dipasang) | — |

`OrderInvoiceMail` kini bercabang: untuk transfer manual isinya rekening
tujuan, nominal besar, batas waktu, dan tombol **Konfirmasi Pembayaran**;
untuk kanal gateway isinya seperti sebelumnya.

### Catatan provider ke pelanggan

Ini permintaan nomor 4 Anda. `OrderStatusUpdatedMail` dikirim dari
`TransactionUpdater::apply()` — satu-satunya tempat status transaksi berubah,
sehingga berlaku sama untuk webhook VIP Reseller maupun polling
`vipayment:reconcile`, untuk pesanan storefront maupun input admin.

`$transaction->note` dikirim apa adanya, tanpa diringkas atau diterjemahkan:
untuk produk voucher/kode, isinya adalah barang yang dibeli pelanggan.

Idempotensi dijaga oleh penjaga yang sudah ada: `apply()` memulangkan lebih
awal bila `is_final`, dan `lockForUpdate` menahan dua proses yang tiba
bersamaan. Jadi transisi ke status final hanya terjadi sekali, dan emailnya
ikut sekali — tanpa penanda tambahan di `meta`.

`STATUS_CANCELED` ikut `FINAL_STATUSES` tapi **tidak** memicu email ini:
pembatalan itu keputusan kita (bayar gagal/kedaluwarsa), bukan jawaban
provider, dan sudah punya emailnya sendiri.

---

## 7. Catatan & batas yang diketahui

- **Kemungkinan dua email berurutan.** Bila VIP Reseller mengembalikan status
  `success` langsung pada response order (bukan lewat callback), pelanggan
  menerima `OrderFulfilledMail` ("sedang diproses") dan `OrderStatusUpdatedMail`
  ("berhasil" + catatan) dalam hitungan detik. Tidak salah, hanya berurutan
  rapat. Untuk sebagian besar layanan VIP Reseller response awalnya `pending`
  atau `processing`, jadi ini jarang terjadi. Kalau mengganggu, tekan
  `notifyFulfilled()` agar dilewati ketika `$fulfilled->is_final` sudah true.
- **Bukti transfer disimpan di disk `public`.** Pastikan
  `php artisan storage:link` sudah pernah dijalankan, jika belum gambar tidak
  tampil baik di halaman pelanggan maupun modal admin.
- **Tidak ada pembacaan mutasi rekening otomatis.** Verifikasi tetap manual
  by design; kolom-kolom baru hanya mempercepat pencocokannya.
- **File `public/assets/css/payment.css` dan `payment-page.js` tidak ikut
  dalam paket ini** karena tidak ada di zip yang dikirim. Gaya untuk elemen
  baru ditaruh terpisah di `store/partials/payment-confirm-styles.blade.php`
  supaya tidak menabrak isi berkas tersebut.

---

## 8. Urutan deploy

```bash
# 1. lokal dulu, sesuai kebiasaan kerja Anda
php artisan migrate
php artisan config:clear && php artisan view:clear
php artisan payments:expire-unpaid --dry-run

# 2. uji manual
#    - checkout dengan metode transfer manual
#    - cek inbox: tagihan berisi rekening + tombol konfirmasi, logo tampil
#    - buka /konfirmasi-pembayaran, masukkan referensi
#    - isi form, unggah bukti -> cek 2 email (pelanggan & halo.aligo@gmail.com)
#    - panel admin -> Setujui -> pesanan masuk VIP Reseller
#    - php artisan vipayment:reconcile -> cek email catatan provider

# 3. baru ke aligo.id
php artisan migrate --force
php artisan config:cache && php artisan view:cache
```

`MAIL_MAILER` di `.env` masih `log`. Selama belum diganti ke SMTP sungguhan,
seluruh email di atas hanya menumpuk di `storage/logs/laravel.log`.
