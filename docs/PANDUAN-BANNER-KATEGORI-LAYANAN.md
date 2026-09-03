# Modul Banner Promotion & Kategori Layanan

Dua modul baru untuk aplikasi ALIGO, mengikuti konvensi modul Layanan
(server-side DataTable, modal iOS, `checkAccess:{slug},{permission}`, `LogHelper`).

---

## 1. Salin berkas

Berkas baru:

```
config/media.php

app/Models/Banner.php
app/Models/ServiceCategory.php
app/Services/ImageUploadService.php
app/Http/Controllers/BannerController.php
app/Http/Controllers/ServiceCategoryController.php

database/migrations/2026_08_22_000100_create_banners_table.php
database/migrations/2026_08_22_000200_create_service_categories_table.php

resources/views/partials/media-field-styles.blade.php
resources/views/partials/media-field-script.blade.php
resources/views/banners/index.blade.php
resources/views/banners/partials/modals.blade.php
resources/views/service-categories/index.blade.php
resources/views/service-categories/partials/modals.blade.php
```

Berkas yang **menimpa** yang sudah ada — bandingkan dulu bila Anda punya
perubahan lain di sana:

| Berkas | Perubahan |
|---|---|
| `routes/web.php` | Tambah grup rute `service-categories` dan `banners` |
| `resources/views/layouts/sidebar.blade.php` | Tambah menu Kategori Layanan (3 submenu) dan Banner Promotion |
| `app/Models/VipService.php` | Tambah `service_category_id` ke `$fillable` + relasi `serviceCategory()` |
| `app/Services/Vipayment/ServiceCatalogSync.php` | Setelah sinkronisasi, kategori baru dibuat & ditautkan otomatis |

---

## 2. Migrasi & storage

```bash
php artisan migrate
php artisan storage:link      # wajib, gambar diakses lewat /storage/...
php artisan optimize:clear
```

Migrasi kedua menambahkan kolom `vip_services.service_category_id`
(nullable, `nullOnDelete`) — katalog lama tidak terganggu.

Ekstensi PHP **GD** hanya dipakai untuk membuat thumbnail. Bila GD mati,
unggahan tetap berhasil, hanya thumbnail tidak dibuat dan tabel memakai
gambar ukuran penuh.

---

## 3. Daftarkan modul & hak akses

```bash
php artisan tinker
>>> App\Models\Module::syncFromRoutes();
```

Muncul dua modul baru: `banners` dan `service-categories`.

Lalu buka **Config → Role Permission**, centang View/Create/Edit/Delete untuk
role yang berhak. Menu di sidebar baru muncul setelah hak akses diberikan.

---

## 4. Isi kategori pertama kali

1. Pastikan katalog layanan sudah disinkronkan (**Layanan → Sinkronisasi**).
2. Buka **Kategori Layanan → Game & Streaming**, klik **Tarik dari Layanan**.
   Kategori dibuat dari nilai kolom `category` milik provider, lalu seluruh
   layanan ditautkan ke kategorinya.
3. Ulangi untuk katalog Prepaid dan Sosial Media.

Setelah ini, setiap **Sinkronisasi** di modul Layanan otomatis membuat dan
menautkan kategori baru — tombol *Tarik dari Layanan* hanya perlu dipakai
untuk data yang sudah terlanjur ada sebelum modul ini dipasang.

---

## 5. Cara kerja penautan

| Kolom | Peran |
|---|---|
| `service_categories.name` | Nilai mentah `vip_services.category` dari provider. **Kunci pencocokan**, read-only saat edit. |
| `service_categories.label` | Nama tampil untuk etalase. Bebas diubah. |
| `vip_services.service_category_id` | Diisi otomatis oleh `ServiceCategory::relink($kind)`. |

Alasan pemisahan `name` dan `label`: bila nama tampil ikut dipakai sebagai
kunci, sekali kategori di-*rename* (mis. "Mobile Legends" → "MLBB") seluruh
layanan akan lepas tautan pada sinkronisasi berikutnya.

Menghapus kategori **tidak** menghapus layanan — kolom `service_category_id`
layanan terkait hanya dikosongkan. Kategori bawaan provider akan muncul lagi
pada sinkronisasi berikutnya.

---

## 6. Ukuran gambar

Semua angka ada di `config/media.php` dan dipakai bersama oleh aturan
validasi server (`dimensions:`), teks bantuan di modal, dan pengecekan
dimensi di sisi klien.

| Modul | Ukuran wajib | Maks | Wajib diisi |
|---|---|---|---|
| Banner Promotion | 1974 × 797 px | 4 MB | Ya |
| Kategori Layanan | 256 × 341 px | 1 MB | Tidak |

Format: JPG, PNG, WEBP. Berkas asli disimpan apa adanya (ukuran sudah dikunci
validasi), thumbnail dibuat terpisah di subfolder `thumb/`. Transparansi
PNG/WebP dipertahankan.

Untuk mengubah ukuran, cukup sunting `config/media.php` lalu
`php artisan optimize:clear`.

---

## 7. Prioritas banner

Kolom `priority` selalu dirapikan menjadi `1..n` tanpa celah maupun nilai
kembar oleh `Banner::resequence()`, sehingga tombol naik/turun di tabel cukup
menukar nilai dengan tetangga terdekat.

- Angka **1** tampil paling depan.
- Mengisi prioritas di form akan **menggeser** banner lain, bukan menimpanya.
- Urutan tabel dikunci ke `priority` (`ordering: false`) — kalau kolom lain
  bisa di-sort, arah tombol naik/turun jadi tidak punya makna yang jelas.

---

## 8. Endpoint

### Banner (`slug modul: banners`)

| Method | URL | Keterangan |
|---|---|---|
| GET | `/banners` | Halaman + payload DataTables (`Accept: application/json`) |
| POST | `/banners` | Tambah (multipart) |
| GET | `/banners/{id}` | Detail JSON |
| PUT | `/banners/{id}` | Ubah (multipart + `_method=PUT`) |
| PATCH | `/banners/{id}/toggle` | Aktif / nonaktif |
| PATCH | `/banners/{id}/move` | Body `direction=up\|down` |
| DELETE | `/banners/{id}` | Hapus + buang berkas gambar |

### Kategori Layanan (`slug modul: service-categories`)

| Method | URL | Keterangan |
|---|---|---|
| GET | `/service-categories/{kind}` | Halaman + payload DataTables |
| POST | `/service-categories/{kind}` | Tambah (multipart) |
| POST | `/service-categories/{kind}/generate` | Tarik kategori dari katalog layanan |
| GET | `/service-categories/item/{id}` | Detail JSON |
| PUT | `/service-categories/item/{id}` | Ubah (multipart + `_method=PUT`, `remove_image=1` untuk hapus gambar) |
| PATCH | `/service-categories/item/{id}/toggle` | Aktif / nonaktif |
| DELETE | `/service-categories/item/{id}` | Hapus kategori |

`{kind}` = `game`, `prepaid`, atau `social`.

---

## 9. Catatan

- **Filter kategori di halaman Layanan belum ter-preselect.** Angka "Layanan"
  di tabel kategori mengarah ke `/services/{kind}?category=...`, tetapi
  halaman Layanan mengelola filternya lewat JavaScript dan belum membaca
  query string. Bila ingin berfungsi, tambahkan di `$(document).ready()`
  pada `resources/views/services/index.blade.php`, **sebelum** `initTable()`:

  ```js
  const preset = new URLSearchParams(location.search).get('category');
  if (preset) $('#filterCategory').val(preset);
  ```

- **Link banner bersifat opsional** (`nullable|url`). Bila di kebutuhan Anda
  link wajib diisi, ubah `'link' => 'nullable|url|max:2048'` menjadi
  `'required|url|max:2048'` di `BannerController::rules()`.

- **Menghapus banner ikut menghapus berkas gambarnya** dari
  `storage/app/public/banners/`. Tidak ada soft delete.

- Validasi dimensi dijalankan dua kali: di browser (agar pengguna tahu
  sebelum unggah) dan di server lewat aturan `dimensions:`. Yang mengikat
  tetap yang di server.
