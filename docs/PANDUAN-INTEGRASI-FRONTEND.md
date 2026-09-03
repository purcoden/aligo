# Integrasi Frontend Storefront + Pemindahan Admin ke /admin

Mengaktifkan `aligo.purcode.id/` sebagai storefront publik dan
`aligo.purcode.id/admin` sebagai panel admin — satu domain, satu aplikasi
Laravel. Mencakup: beranda dengan katalog game dari database (bukan JSON
statis), serta login/register pelanggan sungguhan.

**Baca bagian "Kondisi aligo-static.zip yang Anda kirim" dan "Yang belum
dikerjakan" sebelum deploy** — beberapa keterbatasan penting di bawah bukan
kelalaian, tapi batas scope yang disengaja untuk tahap ini.

---

## 1. Kondisi `aligo-static.zip` yang Anda kirim

Sebelum menulis kode apa pun, saya periksa seluruh isi zip. Temuan pentingnya:

- **Halaman produk (`/produk/{slug}/`) tidak ada di zip.** `purchase-panel.js`
  jelas ditulis untuk merender halaman itu, tapi filenya sendiri tidak
  ter-include, begitu juga `templates/CONTRACT.md` yang dirujuk berulang
  di komentar kode. Konsekuensinya: link "lihat produk" di beranda
  (`href="/produk/{slug}"`) untuk sekarang mengarah ke halaman yang **belum
  dibuat** — akan 404 sampai halaman produk dibangun di paket berikutnya.
- **Checkout tidak pernah terhubung ke mana pun** di kode aslinya — tombol
  order hanya `showToast('Fitur pembayaran belum tersedia.')`.
- **Auth lama 100% dummy** — cookie kosong, kredensial `admin`/`admin123`
  hardcode. Sudah diganti total di paket ini (lihat bagian 4).
- **`games.json`/`game-details.json` adalah data contoh**, bukan hasil sync
  VIP Reseller — nama produk, kategori, dan harga di dalamnya tidak
  merepresentasikan katalog Anda yang sebenarnya.
- Beberapa sisa brand demo asli ("kinzstore") masih ada di komentar kode
  sumber (tidak berdampak fungsional, sekadar catatan asal-usul template).

---

## 2. Bug yang saya temukan di file asli dan perbaiki sekaligus

Bukan diminta, tapi ditemukan saat menelusuri kode untuk integrasi ini —
dua kelas bug nyata:

### a) Path hardcode yang akan putus setelah admin pindah ke `/admin`

| Berkas | Baris bermasalah | Perbaikan |
|---|---|---|
| `resources/views/transactions/index.blade.php` | `url('/transactions')` | `route('transactions.index')` |
| `resources/views/services/index.blade.php` | `url('/services/item')` (2×) | `route('services.item-base')` — named route baru, ditambahkan di `routes/web.php` |

Tanpa perbaikan ini, AJAX di halaman Layanan dan Transaksi akan diam-diam
menembak `/transactions` dan `/services/item` yang setelah pemindahan
prefix **tidak ada lagi** (sekarang di bawah `/admin/*`).

### b) Header storefront lama hardcode nama "admin"

Sisa sistem auth dummy: avatar dropdown akun memakai
`ui-avatars.com/api/?name=admin` dan teks "Telah masuk sebagai **admin**"
literal — tidak peduli siapa yang sebenarnya login. Diperbaiki jadi dinamis
dari `auth('customer')->user()->name`.

### c) Tombol logout tidak benar-benar logout

Dua tombol `data-role="logout-btn"` (dropdown desktop + drawer mobile)
adalah `<button type="button">` yang di-handle `window.Auth.logout()` —
fungsi client-side dummy yang cuma menghapus cookie palsu. Diganti jadi
`<form method="POST" action="{{ route('storefront.logout') }}">` sungguhan.

### d) Carousel hero akan menimpa banner statis dengan data dummy

`carousel.js` fetch `assets/data/hero-banners.json` sendiri untuk
menentukan berapa banyak slide yang aktif, terlepas dari berapa banyak
`<div class="carousel-slide">` yang benar-benar ada di HTML. Karena
beranda ini hanya menampilkan satu banner statis, `carousel.js` sengaja
**tidak dimuat** — lihat bagian 6 untuk rencana menyambungkannya ke modul
Banner Promotion yang sudah ada di admin panel.

---

## 3. Salin berkas

Berkas baru:

```
app/Http/Controllers/Store/StorefrontController.php
app/Http/Controllers/Store/AuthController.php

resources/views/store/home.blade.php
resources/views/store/partials/header.blade.php
resources/views/store/partials/footer.blade.php
resources/views/store/auth/login.blade.php
resources/views/store/auth/register.blade.php

public/assets/**  (css, images, seo, js — lihat bagian 7 untuk daftar lengkap)
public/favicon.ico
```

Berkas yang **menimpa**:

| Berkas | Perubahan |
|---|---|
| `routes/web.php` | Seluruh panel admin dibungkus `Route::prefix('admin')`; root `/` dan rute storefront ditambahkan |
| `config/auth.php` | Tambah guard `customer` + provider `customers` |
| `resources/views/transactions/index.blade.php` | Perbaikan bug (a) |
| `resources/views/services/index.blade.php` | Perbaikan bug (a) |

---

## 4. Dua sistem auth yang hidup berdampingan

Anda sekarang punya **tiga** guard, masing-masing untuk kebutuhan berbeda:

| Guard | Driver | Provider | Dipakai untuk |
|---|---|---|---|
| `web` | session | `users` (`App\Models\User`) | Panel admin, `/admin/*` — tidak berubah dari sebelumnya |
| `customer` | session | `customers` (`App\Models\Customer`) | Halaman storefront `/masuk`, `/daftar` — **baru** di paket ini |
| `sanctum` | token | `customers` | API `/api/v1/*` — sudah ada dari paket sebelumnya, tidak berubah |

`Customer` model memakai `HasApiTokens` (untuk Sanctum) **dan** bisa login
lewat guard session `customer` sekaligus — dua jalur independen ke akun
yang sama. Logout dari satu tidak memengaruhi yang lain: pelanggan yang
login di web lewat `/masuk` lalu (di aplikasi lain) API lewat
`/api/v1/auth/login`, kedua sesi itu terpisah.

`Store\AuthController` (session, halaman Blade) sengaja memvalidasi input
**persis sama** dengan `Api\AuthController` (Sanctum token) yang sudah ada
— supaya akun yang didaftarkan lewat web dan lewat API tunduk pada aturan
yang identik.

---

## 5. Definisi "game tersedia" yang dipakai beranda

Sesuai jawaban Anda: query ke `service_categories` dengan `kind = 'game'`,
`is_active = true`, **dan** punya minimal satu `VipService` yang lolos
`scopeSellable()` (`is_active = true` DAN `status = 'available'`):

```php
ServiceCategory::kind(VipService::KIND_GAME)
    ->where('is_active', true)
    ->whereHas('services', fn ($q) => $q->sellable())
    ->ordered()
    ->get();
```

Kategori yang aktif tapi **semua** layanannya kosong/nonaktif tidak muncul
di beranda — mencegah pelanggan mengklik game yang ternyata tidak bisa
dibeli.

### Gambar default

`ServiceCategory::thumb_url` dipakai kalau ada (`image_thumb` atau
`image_path`, sesuai model yang sudah ada). Kalau kategori belum diberi
gambar sama sekali di admin panel, jatuh ke placeholder SVG lokal:

```
public/assets/images/general/category-placeholder.svg
```

Placeholder ini murni gambar tempat — bukan diambil dari layanan pihak
ketiga (mis. `ui-avatars.com`), supaya beranda tidak bergantung pada
layanan luar yang bisa lambat atau mati. Ganti file SVG ini kapan saja
untuk menyesuaikan visual, tidak perlu ubah kode.

---

## 6. Yang belum dikerjakan — batas scope yang disengaja

Disebutkan eksplisit supaya tidak dikira lupa:

- **Halaman produk (`/produk/{slug}`).** Link ke sana sudah ada di beranda,
  tapi halamannya sendiri belum dibangun — filenya memang tidak pernah ada
  di `aligo-static.zip`. Ini pekerjaan besar tersendiri: perlu dirancang
  dari nol berdasarkan kontrak tersirat di `purchase-panel.js` (step akun,
  nominal, kuantitas, pembayaran, kontak), disambungkan ke
  `VipService`/`ServiceCategory` per game, dan ke `/api/v1/checkout` yang
  sudah ada.
- **Checkout dari storefront.** Backend-nya (`/api/v1/checkout`,
  Midtrans, email invoice) sudah lengkap dari paket-paket sebelumnya —
  yang belum ada adalah UI yang memanggilnya. Ini menyatu dengan halaman
  produk di atas.
- **Search box mengembalikan data dummy.** `main.js` masih fetch
  `assets/data/games.json` untuk fitur cari — file itu saya biarkan ada
  (supaya search box tidak error total) tapi isinya **bukan** dari
  database Anda. Perlu endpoint AJAX baru yang query `ServiceCategory`
  supaya hasil pencarian konsisten dengan yang tampil di beranda.
- **Section "Populer Sekarang" dan tab Voucher** di desain asli sengaja
  tidak ditampilkan — keduanya bersumber dari `popular.json`/`vouchers.json`
  (data contoh), bukan dari katalog `kind = 'prepaid'`/`social`
  sungguhan. Bisa disambungkan kalau Anda mau, tapi query dan definisi
  "populer" perlu didiskusikan dulu (populer = paling banyak terjual?
  paling banyak dilihat? manual dipilih admin?).
- **Carousel hero terhubung ke modul Banner Promotion.** Saat ini hero
  hanya satu gambar statis (`hero-banner.webp`). Modul `BannerController`
  di admin panel sudah ada dari paket sebelumnya (`aligo-modul-banner-kategori`)
  — menyambungkannya ke carousel storefront perlu: endpoint publik yang
  mengembalikan banner aktif terurut, dan `carousel.js` diarahkan ke situ
  alih-alih `hero-banners.json` statis.
- **Dashboard pelanggan** (`/dashboard/*` — riwayat, mutasi, laporan,
  afiliasi). Link ke sana masih ada di dropdown akun header (mengarah ke
  `/dashboard`, path storefront lama), tapi halamannya belum dibangun ulang
  — akan 404 sampai dikerjakan.
- **Reset password pelanggan.** `config/auth.php` sudah disiapkan
  (`'passwords' => ['customers' => [...]]`) tapi controller dan view-nya
  belum ada.
- **Verifikasi email pelanggan.** Tidak ada langkah verifikasi setelah
  registrasi — akun langsung aktif begitu dibuat, mengikuti
  `Api\AuthController` yang sudah ada.

---

## 7. Assets yang disalin ke `public/`

Hanya yang relevan untuk beranda + login + register + search box saat ini:

```
public/assets/css/style.css
public/assets/images/**       (games, general, payment, vouchers — ikon & foto)
public/assets/seo/**          (favicon berbagai ukuran)
public/assets/js/main.js      (header, search box, dropdown — tidak diubah)
public/assets/js/carousel.js  (disalin tapi TIDAK dimuat — lihat bug (d))
public/assets/js/auth.js      (DITULIS ULANG TOTAL — lihat bagian 8)
public/assets/data/games.json     (dummy — dipakai search box, lihat bagian 6)
public/assets/data/vouchers.json  (dummy — dipakai search box, lihat bagian 6)
public/favicon.ico
```

**Sengaja tidak disalin**: `assets/data/game-details.json`,
`game-details.slim.json`, `dashboard-data.json`, `payment-groups.json`,
`popular.json`, `hero-banners.json` — semuanya data contoh yang tidak
dipakai oleh halaman yang dibangun di paket ini.

---

## 8. `auth.js` ditulis ulang total

Versi lama menyimpan status login di cookie yang bisa dipalsukan lewat
DevTools browser mana pun — bukan sistem keamanan sungguhan, sekadar
penanda visual. Versi baru:

```js
window.Auth = {
  isLoggedIn: function () {
    return Boolean(window.__CUSTOMER_AUTH__ && window.__CUSTOMER_AUTH__.loggedIn);
  },
  login: function () {},   // no-op — login sungguhan lewat POST /masuk
  logout: function () {},  // no-op — logout sungguhan lewat POST /keluar
};
```

`window.__CUSTOMER_AUTH__` di-inject oleh `store/partials/header.blade.php`
lewat `auth('customer')->check()` — sumber kebenarannya tetap **server**
(session HttpOnly), bukan client. `main.js` tidak perlu diubah sama sekali
karena kontrak `window.Auth.isLoggedIn()`/`.logout()` tetap sama persis,
hanya isinya yang sekarang jujur.

`initLoginForm`/`initRegisterForm` di `main.js` (yang dulu menangani
`data-js="login-form"`/`"register-form"` dengan kredensial hardcode) tidak
lagi terpicu — halaman login/register baru tidak menyertakan atribut
`data-js` itu, jadi fungsi lama itu mati dengan sendirinya tanpa perlu
dihapus dari `main.js`.

---

## 9. Struktur routing final

```
GET  /                      -> storefront beranda (publik)
GET  /masuk                 -> form login pelanggan (guest:customer)
POST /masuk                 -> proses login pelanggan
GET  /daftar                -> form register pelanggan (guest:customer)
POST /daftar                -> proses register pelanggan
POST /keluar                -> logout pelanggan (auth:customer)

GET  /admin/dashboard        -> dashboard admin (auth:web, sama seperti sebelumnya)
GET  /admin/login            -> login admin (nama route: 'login', tidak berubah)
...  /admin/{semua modul}    -> users, roles, services, service-categories,
                                 banners, customers, transactions — semua
                                 nama route SAMA PERSIS, hanya prefix fisik
                                 URL yang berubah

POST /webhooks/vipayment     -> tidak berubah, di luar /admin
POST /webhooks/midtrans      -> tidak berubah, di luar /admin
```

**Nama route admin tidak berubah** (`route('login')`, `route('dashboard')`,
`route('services.index', 'game')`, dst) — karena `Route::prefix('admin')`
hanya mengubah URL fisik, bukan nama route. Setiap `redirect()->route(...)`
dan `{{ route(...) }}` di seluruh view Blade admin otomatis mengikuti tanpa
perlu disunting satu per satu. Saya sudah audit seluruh `resources/views/`
untuk pola `href="/dashboard"`, `href="/login"`, dst dan **tidak menemukan
hardcode** — semuanya konsisten memakai `route()`.

---

## 10. Langkah deploy

```bash
php artisan optimize:clear
php artisan route:list | grep -E "storefront|admin\."
```

Verifikasi manual setelah deploy:

1. Buka `https://aligo.purcode.id/` → harus tampil beranda storefront
   dengan grid game (bukan redirect ke login admin).
2. Buka `https://aligo.purcode.id/admin` → harus redirect ke
   `https://aligo.purcode.id/admin/login` (bukan 404).
3. Login sebagai admin seperti biasa → pastikan semua menu sidebar dan
   AJAX (terutama halaman **Layanan** dan **Transaksi**, tempat bug (a)
   ditemukan) berfungsi normal.
4. Di beranda storefront, klik **Daftar** → isi form → submit → harus
   redirect ke beranda dengan pesan "Pendaftaran berhasil" dan dropdown
   akun di header menampilkan nama yang baru didaftarkan (bukan "admin").
5. Klik **Keluar** → harus kembali ke tampilan tamu (tombol Masuk/Daftar
   muncul lagi).
6. Login ulang dengan akun yang baru dibuat via `/masuk` → coba salah
   password → harus muncul pesan error, bukan diam saja.

Kalau beranda menampilkan "Belum ada game yang tersedia saat ini" padahal
Anda yakin ada layanan game aktif, jalankan:

```bash
php artisan tinker --execute="
echo App\Models\ServiceCategory::where('kind','game')
    ->where('is_active', true)
    ->whereHas('services', fn(\$q) => \$q->sellable())
    ->count();
"
```

Kalau hasilnya 0, cek apakah kategori punya layanan yang `is_active` DAN
`status = 'available'` — kategori aktif dengan layanan yang semuanya
nonaktif/kosong memang sengaja tidak dihitung (lihat bagian 5).
