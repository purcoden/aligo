# Kirim Ulang Transaksi yang Gagal Terkirim (Saldo Habis dkk)

Menjawab skenario nyata: pelanggan sudah bayar lunas lewat Midtrans, tapi
VIP Reseller **menolak** order-nya — paling sering karena saldo Anda habis
saat itu. Sebelum paket ini, satu-satunya jalan admin adalah membuatkan
pesanan manual baru untuk pelanggan yang sama, yang berarti transaksi asli
tertinggal permanen berstatus `error` dan riwayatnya ganda.

**Tanpa refund otomatis** — sesuai keputusan Anda. VIP Reseller tidak pernah
memotong saldo saat menolak order, jadi tidak ada dana provider yang perlu
dikembalikan. Yang diselesaikan di sini murni sisi pengiriman pesanan.

---

## Kenapa ini aman dipanggil berulang

`OrderService::fulfill()` sudah, sejak awal dibangun, punya guard di baris
pertamanya:

```php
if ($transaction->trx_id !== null) {
    return $transaction; // sudah pernah terkirim, tidak dikirim ulang
}
```

Guard ini berbasis `trx_id`, bukan `status`. Artinya transaksi yang gagal
(`status: error`, `trx_id: null`) **lolos** guard dan akan dicoba kirim
lagi — persis yang dibutuhkan. Transaksi yang **sudah** berhasil tidak
mungkin terkirim dobel meski tombol retry ditekan berkali-kali, karena
`trx_id`-nya sudah terisi dari percobaan pertama.

Saya tidak menulis method baru untuk logika pengiriman — `retry()` di
controller hanya lapisan validasi dan penguncian di atas `fulfill()` yang
sudah ada.

---

## Salin berkas

```
app/Http/Controllers/VipTransactionController.php   (menimpa — tambah method retry())
routes/web.php                                        (menimpa — tambah 1 baris route)
```

`resources/views/transactions/retry-button-snippet.blade.php` bukan berkas
yang ditimpa langsung — itu **snippet** yang perlu Anda tempel manual ke
`resources/views/transactions/index.blade.php`. Saya tidak menimpa view itu
karena tidak pernah ikut dalam paket manapun sebelumnya (kemungkinan besar
sudah Anda modifikasi sendiri), jadi menimpanya penuh berisiko menghapus
perubahan Anda.

---

## Validasi di server (`retry()`)

Tiga lapis penolakan sebelum `fulfill()` dipanggil ulang:

1. **`trx_id !== null`** → 422 "sudah pernah berhasil". Mencegah klik tombol
   pada transaksi yang sebenarnya sudah sukses.
2. **`payment_status` bukan `paid` atau `manual`** → 422. Transaksi yang
   masih `unpaid` tidak boleh dipaksa kirim — pelanggan belum bayar.
3. **`Cache::lock`** per `transaction->id`, 15 detik → 429 kalau ada
   percobaan kedua yang tumpang tindih (klik ganda, dua tab browser).

Setelah lolos ketiganya, `$orders->fulfill($vipTransaction)` dipanggil —
persis logika yang sama dengan pengiriman pertama kali, termasuk
`assertOrderable()` (menolak bila layanan sedang nonaktif atau kosong di
sisi provider) dan notifikasi email yang sudah ada dari paket sebelumnya.

---

## Efek samping yang perlu Anda tahu

Karena `retry()` memanggil `fulfill()` yang sama persis, **notifikasi email
"Lunas & Diproses" atau "‼️ Perlu Tindakan" dari paket sebelumnya akan
terpicu lagi** bila transaksinya berkanal web. Ini disengaja — bukan bug:

- Retry **berhasil** → pelanggan dan admin menerima email konfirmasi kedua.
  Wajar, karena ini memang kabar baru yang belum pernah mereka terima
  (percobaan pertama gagal, tidak ada email "berhasil" yang terkirim saat
  itu).
- Retry **gagal lagi** (saldo ternyata masih kurang) → email "‼️ Perlu
  Tindakan" terkirim lagi ke admin. Ini juga wajar — admin perlu tahu
  percobaan retry-nya belum menyelesaikan masalah.

---

## Menempelkan tombol ke UI

Buka `resources/views/transactions/index.blade.php`, cari fungsi yang
merender kolom Aksi tabel (kemungkinan `actionsHtml()` mengikuti pola
modul lain), lalu:

1. Salin fungsi `retryButtonHtml(row)` dan `retryTransaction(id)` dari
   `retry-button-snippet.blade.php` ke dalam `<script>` view Anda.
2. Panggil `retryButtonHtml(row)` di tempat yang sama dengan tombol
   "Refresh Status" yang sudah ada — tombolnya otomatis hanya muncul untuk
   baris yang memenuhi syarat (`trx_id` kosong, `status: error`,
   `payment_status` lunas/manual), baris lain tidak menampilkan apa pun.
3. Sesuaikan base URL AJAX (`window.vipRoutes.item` atau `routes.item`)
   dengan pola variabel routes yang sudah dipakai view Anda — cek definisi
   route object di bagian atas script view untuk tahu nama variabelnya.

Endpoint: `POST /transactions/{id}/retry`, permission
`checkAccess:transactions,edit` — sama dengan izin yang dipakai tombol
Refresh Status, jadi operator yang sudah bisa refresh otomatis juga bisa
retry.

---

## Uji coba

1. Buat transaksi via checkout storefront, bayar sampai lunas di sandbox
   Midtrans.
2. Sebelum saldo VIP Reseller Anda mencukupi (atau nonaktifkan sementara
   kredensial API di `.env` untuk mensimulasikan penolakan), biarkan
   `fulfill()` gagal secara alami lewat webhook — transaksi akan berstatus
   `error`, `trx_id` kosong.
3. Cek email "‼️ Perlu Tindakan" masuk ke `purcode.net@gmail.com`.
4. Perbaiki penyebabnya (isi saldo / benarkan kredensial).
5. Buka panel Transaksi, tombol kirim ulang harus muncul di baris itu.
   Klik, konfirmasi, tunggu — transaksi harus berpindah ke status
   `waiting`/`processing`/`success` dan `trx_id` terisi.
6. Klik tombol yang sama sekali lagi pada baris yang sama — sekarang harus
   menampilkan "sudah pernah berhasil diteruskan ke provider" (422), bukan
   mengirim order kedua.
