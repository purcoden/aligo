# Modul Customer, Checkout Midtrans, dan API Storefront

Menambahkan akun pelanggan storefront, pembayaran Midtrans Snap per transaksi,
guest checkout, dan pemilihan pelanggan pada pesanan manual admin.

---

## 1. Perubahan mendasar pada alur order

Sebelum ini `OrderService::place()` langsung menembak VIP Reseller begitu
transaksi dibuat — saldo terpotong seketika. Itu tidak bisa dipakai bersama
payment gateway, karena pesanan akan terkirim sebelum pembeli membayar.

`OrderService` sekarang terbagi tiga:

| Method | Kegunaan |
|---|---|
| `draft()` | Buat baris transaksi. Provider tidak disentuh sama sekali. |
| `fulfill()` | Kirim ke provider. Idempoten — baris yang sudah punya `trx_id` dilewati. |
| `place()` | `draft()` + `fulfill()`. Jalur input manual admin. |

Alur storefront menjadi: `draft()` → terbitkan Snap → pembeli bayar →
webhook Midtrans → `fulfill()`.

**Konsekuensi yang perlu disadari:** saldo VIP Reseller baru terpotong setelah
uang masuk, tetapi kalau `fulfill()` gagal (layanan mendadak kosong, saldo
provider habis), uang pembeli sudah diterima sementara pesanan tidak terkirim.
`PaymentService` sengaja tidak membatalkan status lunas pada kasus ini —
kegagalannya dicatat lewat `report()` dan transaksi tertinggal berstatus
`pending`, menunggu penanganan manual. Refund otomatis tidak diimplementasikan.

---

## 2. Salin berkas

Berkas baru:

```
config/midtrans.php

app/Models/Customer.php
app/Models/MidtransNotification.php

app/Services/Midtrans/MidtransClient.php
app/Services/Midtrans/PaymentService.php

app/Http/Controllers/CustomerController.php
app/Http/Controllers/Api/AuthController.php
app/Http/Controllers/Api/CheckoutController.php
app/Http/Controllers/Api/TransactionController.php
app/Http/Controllers/Webhooks/MidtransWebhookController.php

database/migrations/2026_08_22_000300_create_customers_table.php
database/migrations/2026_08_22_000400_add_customer_and_payment_to_vip_transactions.php

resources/views/customers/index.blade.php
resources/views/customers/partials/modals.blade.php

routes/api.php
```

Berkas yang menimpa:

| Berkas | Perubahan |
|---|---|
| `app/Models/VipTransaction.php` | Kolom pelanggan & pembayaran, konstanta status, relasi `customer()` |
| `app/Services/Vipayment/OrderService.php` | Dipecah jadi `draft()` / `fulfill()` / `place()` |
| `app/Http/Controllers/VipTransactionController.php` | Terima `customer_id` dan kontak tamu, filter baru |
| `routes/web.php` | Rute modul `customers` + webhook Midtrans |
| `resources/views/layouts/sidebar.blade.php` | Menu Customer |
| `resources/views/services/index.blade.php` | Daftarkan endpoint pencarian pelanggan |
| `resources/views/vipayment/partials/order-modal.blade.php` | Blok pemilih pelanggan |
| `resources/views/vipayment/partials/order-script.blade.php` | Logika pemilih pelanggan |

---

## 3. Pasang Sanctum dan API

```bash
php artisan install:api          # membuat routes/api.php + memasang Sanctum
composer require laravel/sanctum # bila belum ikut terpasang
php artisan migrate
php artisan optimize:clear
```

`install:api` akan membuat `routes/api.php` sendiri — timpa dengan berkas dari
paket ini setelah perintah itu selesai.

Tambahkan guard pelanggan di `config/auth.php`:

```php
'guards' => [
    // ...
    'customer' => [
        'driver'   => 'session',
        'provider' => 'customers',
    ],
],

'providers' => [
    // ...
    'customers' => [
        'driver' => 'eloquent',
        'model'  => App\Models\Customer::class,
    ],
],
```

Arahkan guard `sanctum` ke provider `customers` bila token hanya dipakai
pelanggan — atau biarkan bawaannya bila panel admin kelak juga memakai token.

Kecualikan kedua webhook dari CSRF di `bootstrap/app.php`:

```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->validateCsrfTokens(except: [
        'webhooks/vipayment',
        'webhooks/midtrans',
    ]);
})
```

---

## 4. Kredensial Midtrans

```env
MIDTRANS_SERVER_KEY=SB-Mid-server-xxxxxxxxxxxxxxxx
MIDTRANS_CLIENT_KEY=SB-Mid-client-xxxxxxxxxxxxxxxx
MIDTRANS_IS_PRODUCTION=false

MIDTRANS_EXPIRY_MINUTES=60
MIDTRANS_FINISH_URL=https://aligo.id/checkout/selesai
MIDTRANS_ENABLED_PAYMENTS="qris,gopay,shopeepay,bca_va,bni_va,permata_va"
```

Di dashboard Midtrans → Settings → Configuration, isi **Payment Notification
URL** dengan `https://domain-anda.com/webhooks/midtrans`.

Server key sandbox dan production berbeda. Salah pasang menghasilkan
`Access denied due to unauthorized transaction`.

---

## 5. Daftarkan modul dan hak akses

```bash
php artisan tinker --execute="App\Models\Module::syncFromRoutes();"
```

Muncul modul `customers`. Beri hak akses di **Config → Role Permission**.

Pemilih pelanggan pada modal order memakai izin `transactions.create`, bukan
`customers.view` — operator yang boleh memesan otomatis boleh mencari
pelanggan, tanpa harus diberi akses ke seluruh modul Customer.

---

## 6. API storefront

Base URL: `/api/v1`. Token dikirim sebagai `Authorization: Bearer <token>`.

| Method | Endpoint | Auth | Keterangan |
|---|---|---|---|
| POST | `/auth/register` | — | Daftar akun. Balas token. |
| POST | `/auth/login` | — | Login pakai username / email / nomor WhatsApp. |
| GET | `/auth/me` | Wajib | Profil. |
| PUT | `/auth/me` | Wajib | Ubah profil. |
| PUT | `/auth/password` | Wajib | Ganti kata sandi. |
| POST | `/auth/logout` | Wajib | Cabut token yang sedang dipakai. |
| POST | `/checkout` | Opsional | Buat pesanan + terbitkan Snap. |
| GET | `/transactions` | Wajib | Riwayat pelanggan. |
| GET | `/transactions/{reference}` | Opsional | Lacak satu pesanan. |

### Guest checkout

`/checkout` tidak memakai middleware auth. Bila Bearer token dikirim,
controller membacanya lewat guard `sanctum` dan pesanan tertaut ke akun.
Bila tidak, `name`, `email`, dan `phone` menjadi wajib.

### Melacak pesanan tamu

Pesanan tamu tidak punya sesi, jadi nomor invoice saja tidak cukup — siapa pun
yang menebak nomor bisa membaca data pembeli lain. `/transactions/{reference}`
karena itu mensyaratkan query `?contact=` berisi email atau nomor WhatsApp
yang dipakai saat checkout.

### Contoh checkout

```
POST /api/v1/checkout
{
  "service_id": 12,
  "target": "136216325",
  "zone": "2685",
  "name": "Budi",
  "email": "budi@example.com",
  "phone": "081234567890"
}
```

Balasan:

```json
{
  "data": {
    "reference": "ALG260822104512ABCD",
    "amount": 195695,
    "snap_token": "bffb82ff-...",
    "redirect_url": "https://app.sandbox.midtrans.com/snap/v4/redirection/...",
    "expired_at": "2026-08-22T11:45:12+07:00",
    "client_key": "SB-Mid-client-...",
    "is_production": false
  }
}
```

Storefront membuka popup dengan `snap.pay(snap_token)`.

---

## 7. Cara status pembayaran ditentukan

Yang menentukan **hanya** HTTP notification dan Get Status API. Callback
`onSuccess` dari popup Snap berjalan di browser dan bisa dipalsukan pembeli —
jangan pernah dipakai untuk menandai lunas.

`PaymentService::handleNotification()` bekerja berlapis:

1. Payload disimpan mentah ke `midtrans_notifications` sebelum apa pun diproses.
2. Tanda tangan diverifikasi: `SHA512(order_id + status_code + gross_amount + serverKey)`, dibandingkan dengan `hash_equals`.
3. Khusus status lunas, status ditanya ulang langsung ke API Midtrans. Notifikasi yang lolos tanda tangan tetap tidak dipercaya sendirian.
4. Baris dikunci `lockForUpdate()`, lalu status diterapkan. Transaksi yang sudah lunas tidak bisa dimundurkan oleh notifikasi lama yang tiba belakangan.
5. `fulfill()` dijalankan di luar transaksi database supaya panggilan HTTP ke VIP Reseller tidak menahan kunci baris.

Pemetaan status:

| Midtrans | Lokal |
|---|---|
| `settlement` | `paid` → pesanan diteruskan ke provider |
| `capture` + `fraud_status: accept` | `paid` |
| `capture` + fraud lain | diabaikan |
| `pending` | diabaikan (belum final) |
| `deny`, `cancel`, `failure` | `failed` |
| `expire` | `expired` |
| `refund`, `partial_refund` | `refund` |

### Tagihan ulang

Midtrans menolak `order_id` yang pernah dipakai. Tagihan ulang setelah
kedaluwarsa karena itu memakai sufiks percobaan: `payment_reference` berisi
`{reference}-{attempt}`, sementara `reference` tetap utuh sebagai identitas
pesanan yang dilihat pembeli.

---

## 8. Status transaksi

Kolom `status` (provider) dan `payment_status` (uang) sengaja dipisah — satu
kolom gabungan akan kehilangan informasi begitu pembayaran berhasil tetapi
pengiriman gagal.

| `status` | Arti |
|---|---|
| `unpaid` | Menunggu pembayaran, provider belum disentuh |
| `pending` | Sudah dibayar, menunggu jawaban provider |
| `waiting` / `processing` | Sedang diproses provider |
| `success` / `error` | Final dari provider |
| `canceled` | Pembayaran gagal / kedaluwarsa sebelum diteruskan |

| `payment_status` | Arti |
|---|---|
| `manual` | Input admin, penagihan di luar sistem |
| `unpaid` | Tagihan terbit, belum dibayar |
| `paid` | Lunas terverifikasi |
| `failed` / `expired` / `refund` | Sesuai namanya |

Transaksi lama otomatis bernilai `manual` karena itu default kolomnya —
memang begitu adanya, semuanya dibuat admin sebelum gateway ada.

---

## 9. Pesanan manual oleh admin

Modal order kini punya blok **Pelanggan**: ketik minimal dua karakter untuk
mencari akun, atau biarkan kosong dan isi kontak pembeli sebagai pesanan tamu.
Pesanan lewat jalur ini `channel = admin` dan `payment_status = manual` —
langsung diteruskan ke provider tanpa melalui Midtrans, karena penagihannya
diurus di luar sistem.

---

## 10. Yang belum dikerjakan

Disebutkan supaya tidak dikira ada:

- **Refund otomatis** saat `fulfill()` gagal setelah pembayaran masuk. Perlu ditangani manual lewat dashboard Midtrans.
- **Verifikasi email dan reset kata sandi** pelanggan. `AuthController` belum punya jalur lupa kata sandi.
- **API katalog** (daftar layanan, kategori, banner untuk storefront). Storefront masih perlu endpoint ini; belum ada di paket.
- **Perintah penutup tagihan kedaluwarsa.** Saat ini bergantung penuh pada notifikasi `expire` dari Midtrans. Kalau notifikasi tidak pernah tiba, baris tertinggal `unpaid` selamanya.
- **Rate limit per akun** pada checkout. Yang ada baru throttle per IP.
