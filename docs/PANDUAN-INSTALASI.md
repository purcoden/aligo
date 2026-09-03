# Modul Produk + Integrasi WooCommerce

Modul ini menambahkan tiga menu baru (Produk, Kategori Produk, Atribut Produk) ke aplikasi Mamijekz, lengkap dengan sinkronisasi dua arah ke toko WooCommerce yang sudah berjalan.

---

## 1. Salin berkas

Salin seluruh isi folder ini ke root project Laravel, dengan struktur yang sama:

```
app/Models/Product.php
app/Models/ProductCategory.php
app/Models/ProductAttribute.php
app/Models/ProductAttributeValue.php
app/Models/ProductAttributeItem.php
app/Models/ProductImage.php
app/Models/ProductVariation.php
app/Models/WooSyncLog.php

app/Services/ImageService.php
app/Services/WooCommerce/WooCommerceClient.php
app/Services/WooCommerce/WooCategoryService.php
app/Services/WooCommerce/WooAttributeService.php
app/Services/WooCommerce/WooProductService.php

app/Http/Controllers/ProductController.php
app/Http/Controllers/ProductCategoryController.php
app/Http/Controllers/ProductAttributeController.php
app/Http/Controllers/WooSyncController.php

app/Console/Commands/WooSyncCommand.php

config/woocommerce.php

database/migrations/2026_08_12_000001_create_product_master_tables.php
database/migrations/2026_08_12_000002_create_products_tables.php
database/migrations/2026_08_12_000003_create_woo_sync_logs_table.php

resources/views/products/index.blade.php
resources/views/products/modals.blade.php
resources/views/products/show.blade.php
resources/views/product-categories/index.blade.php
resources/views/product-attributes/index.blade.php
```

Dua berkas berikut **menimpa** berkas yang sudah ada — bandingkan dulu bila Anda punya perubahan lain di sana:

- `routes/web.php` — sudah berisi rute lama (users, roles) plus rute produk.
- `resources/views/layouts/sidebar.blade.php` — sidebar lama plus menu Produk.

---

## 2. Isi kredensial di `.env`

```env
# Alamat toko, tanpa garis miring di akhir
WOOCOMMERCE_URL=https://tokoanda.com
WOOCOMMERCE_KEY=ck_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
WOOCOMMERCE_SECRET=cs_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx

# Opsional
WOOCOMMERCE_VERSION=wc/v3
WOOCOMMERCE_TIMEOUT=60
WOOCOMMERCE_VERIFY_SSL=true
WOOCOMMERCE_QUERY_STRING_AUTH=false

# Application Password WordPress, untuk mengunggah gambar
WP_APP_USER=admin
WP_APP_PASSWORD=xxxx xxxx xxxx xxxx xxxx xxxx

# Ukuran gambar produk (rasio 1:1)
PRODUCT_IMAGE_SIZE=1200
PRODUCT_IMAGE_THUMB=400
PRODUCT_IMAGE_QUALITY=85
```

**Cara membuat consumer key:** WooCommerce → Settings → Advanced → REST API → Add key, pilih Permissions **Read/Write**.

**Cara membuat Application Password:** WP Admin → Users → Profile → Application Passwords. Kredensial ini terpisah dari consumer key Woo, dan hanya dipakai untuk unggah gambar ke Media Library.

Bila `WP_APP_USER`/`WP_APP_PASSWORD` dikosongkan, aplikasi tetap bisa mengirim gambar dengan cara memberi WooCommerce alamat URL gambar. Cara ini hanya berhasil bila `APP_URL` aplikasi bisa diakses dari internet.

---

## 3. Jalankan migrasi dan siapkan storage

```bash
php artisan migrate
php artisan storage:link      # wajib, agar gambar bisa dibuka lewat /storage/...
php artisan optimize:clear
```

Pastikan ekstensi PHP **GD** aktif (`php -m | grep gd`), karena pemotongan gambar 1:1 memakainya.

---

## 4. Daftarkan modul dan beri hak akses

Modul dibuat otomatis dari nama rute. Jalankan sekali lewat tinker:

```bash
php artisan tinker
>>> App\Models\Module::syncFromRoutes();
```

Akan muncul tiga modul baru: `products`, `product-categories`, `product-attributes`.

Setelah itu buka menu **Config → Role Permission**, centang hak akses (Read/Write/Edit/Delete) untuk role yang berhak, lalu simpan. Menu Produk baru akan tampil di sidebar setelah hak akses diberikan.

---

## 5. Sinkronisasi pertama kali

Toko Anda sudah berisi data, jadi mulailah dengan menarik data ke aplikasi:

1. Buka **Produk → Cek Koneksi** untuk memastikan kredensial benar. Akan muncul nama toko, mata uang, dan versi WooCommerce.
2. Klik **Tarik dari Woo**. Kategori dan atribut ditarik lebih dulu, lalu produk.
3. Centang **Unduh gambar** hanya bila jumlah produk sedikit. Untuk katalog besar, jalankan dari terminal:

```bash
php artisan woo:sync pull --images
```

Perintah lain yang tersedia:

```bash
php artisan woo:sync pull                      # tarik semua tanpa gambar
php artisan woo:sync pull --only=categories    # kategori saja
php artisan woo:sync pull --status=publish     # produk publish saja
php artisan woo:sync pull --modified-after=2026-08-01
php artisan woo:sync push                      # kirim produk yang belum tersinkron
```

Untuk sinkronisasi berkala, tambahkan di `routes/console.php`:

```php
Schedule::command('woo:sync pull --modified-after=' . now()->subDay()->toDateString())
    ->hourly()
    ->withoutOverlapping();
```

---

## 6. Cara kerja pencocokan data

| Arah | Aturan |
|---|---|
| Tarik (pull) | Produk dicocokkan berdasarkan `woo_id`, lalu `sku`. Bila tidak ketemu, dibuat baru. |
| Kirim (push) | Produk dengan `woo_id` akan di-*update*, tanpa `woo_id` akan dibuat baru. |
| Kategori & atribut | Bila produk memakai kategori atau atribut yang belum ada di Woo, keduanya dikirim otomatis lebih dulu. |

Kolom `sync_status` menandai kondisi tiap baris:

- `draft` — belum pernah dikirim
- `pending` — data lokal berubah setelah sinkronisasi terakhir
- `synced` — sudah sama dengan toko
- `failed` — pengiriman terakhir gagal, alasannya tersimpan di `sync_message` dan tampil di halaman detail

Seluruh percobaan sinkronisasi dicatat di tabel `woo_sync_logs` dan bisa dilihat di bagian bawah halaman detail produk.

---

## 7. Gambar rasio 1:1

Setiap gambar yang diunggah diproses `App\Services\ImageService`:

1. Orientasi diperbaiki berdasarkan data EXIF (foto dari ponsel tidak miring).
2. Dipotong persegi dari bagian tengah — sisi terpendek jadi patokan.
3. Disimpan sebagai JPEG `1200×1200` di `storage/app/public/products/`, plus thumbnail `400×400` di `storage/app/public/products/thumb/`.

Karena hasilnya selalu persegi, tampilan galeri di aplikasi maupun di toko tidak akan terpotong tidak rata. Ukuran bisa diubah lewat `.env`.

---

## 8. Filter yang tersedia di halaman Produk

Baris utama: kata kunci (nama/SKU/slug), kategori, status.

Filter lanjutan (tombol ikon slider): tipe produk, status stok, status sinkronisasi, produk unggulan, ketersediaan gambar, urutan tampil, atribut, nilai atribut, rentang harga, rentang stok, dan rentang tanggal dibuat.

Semua filter diproses di sisi server lewat `Product::scopeFilter()`, sehingga tetap ringan meski jumlah produk banyak. Filter aktif ditampilkan sebagai chip di atas tabel.

---

## 9. Catatan penting

- **Produk variable**: aplikasi menyimpan dan mengirim varian, tetapi form pembuatan varian belum ada di antarmuka. Varian yang ditarik dari Woo tetap tampil di halaman detail dan ikut terkirim saat push. Bila butuh editor varian, itu bisa ditambahkan sebagai tahap berikutnya.
- **Menghapus produk** di aplikasi tidak ikut menghapusnya di WooCommerce, kecuali dikirim parameter `delete_on_woo`. Ini disengaja supaya tidak ada data toko yang hilang karena salah klik.
- **Batas waktu**: menarik ribuan produk lewat antarmuka web bisa melebihi batas waktu PHP. Untuk katalog besar, gunakan perintah artisan.
- Bila muncul pesan *consumer key is missing* padahal kredensial benar, setel `WOOCOMMERCE_QUERY_STRING_AUTH=true`.

---

## 10. Mengatasi "Maximum execution time exceeded"

Menarik seluruh katalog dalam satu request akan menabrak batas waktu PHP (biasanya 300 detik), apalagi bila opsi unduh gambar dinyalakan. Modul ini menanganinya dengan tiga cara.

### a. Penarikan bertahap (sudah otomatis)

Tombol **Tarik dari Woo** kini bekerja per batch. Halaman memanggil `products.pull_batch` berulang kali: kategori dulu, lalu atribut, kemudian produk beberapa baris sekaligus. Setiap request hanya berjalan beberapa detik, sehingga batas waktu tidak pernah tersentuh.

Begitu proses dimulai, modal form tertutup dan digantikan modal progres bergaya iOS (`iosConfig`) yang menampilkan tahap yang sedang berjalan, bar progres, hitungan `40 / 350 produk`, rincian baru/diperbarui/dilewati, daftar produk yang gagal, serta tombol **Hentikan**. Modal ini tidak bisa ditutup dengan klik di luar atau tombol Esc supaya proses tidak terputus tidak sengaja.

Pilihan **Produk per batch** ada di modal yang sama:

| Kondisi | Saran |
|---|---|
| Unduh gambar dinyalakan | 5 |
| Hosting biasa / shared | 10 (bawaan) |
| VPS atau server sendiri | 25–50 |

Bila proses tetap terputus di tengah, turunkan angkanya. Data yang sudah masuk tidak akan terduplikasi saat diulang, karena pencocokan memakai `woo_id` dan SKU — jadi aman menekan **Mulai Tarik** lagi dari awal.

### b. Lewat terminal, untuk katalog besar

Perintah artisan tidak punya batas waktu sama sekali dan jauh lebih cepat karena tanpa overhead HTTP:

```bash
php artisan woo:sync pull --images
```

Ini cara yang paling dianjurkan untuk impor pertama kali bila produk Anda lebih dari beberapa ratus.

### c. Menaikkan batas waktu server

Bila Anda tetap ingin memakai penarikan sekali jalan, naikkan batasnya. Di `php.ini`:

```ini
max_execution_time = 1800
max_input_time = 1800
memory_limit = 512M
```

Lalu restart Apache/Nginx. Untuk Nginx, tambahkan juga di blok server:

```nginx
fastcgi_read_timeout 1800;
```

Controller sinkronisasi sudah memanggil `set_time_limit(0)`, tetapi panggilan itu tidak berpengaruh bila PHP berjalan dalam mode aman atau bila timeout dipicu oleh web server, bukan oleh PHP.

### d. Kalau yang lambat adalah tokonya

Gejala: batch kecil pun tetap lama. Penyebab tersering:

- Produk bertipe *variable* — tiap produk butuh satu permintaan tambahan untuk mengambil varian.
- Unduh gambar — tiap gambar adalah satu unduhan tersendiri. Tarik dulu tanpa gambar, baru jalankan `php artisan woo:sync pull --images` di belakang layar.
- Naikkan `WOOCOMMERCE_TIMEOUT` di `.env` bila toko sering lambat merespons, misalnya menjadi `120`.
