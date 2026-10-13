# Audit Dashboard User ALIGO — 2026-10-13

> Tahap audit saja. Tidak ada kode, database, route, checkout, payment, atau logika transaksi yang diubah. Tidak ada commit/push. `/var/www/kawaltransaksi` tidak disentuh.
>
> **Revisi 1 (requirement tambahan):** dashboard harus jadi area aplikasi tersendiri dengan sidebar sebagai navigasi utama, user login bisa order dari dashboard, card tanpa aksen tebal di kiri, dan avatar karakter ilustrasi. Rekomendasi awal "hapus sidebar, ganti tab horizontal" **dibatalkan**; Bagian 4 dan seterusnya sudah ditulis ulang. Temuan di Bagian 1-3 tetap berlaku.

**Metode.** Membaca Blade/CSS/JS/route/controller, lalu merender view dashboard **asli** dengan data palsu (tanpa DB, di luar repo) dan menangkap layar di Chrome. Desktop 1536px; mobile 390px lewat iframe (media query mengikuti lebar iframe). Semua angka ukuran di bawah diukur dari DOM, bukan perkiraan.

Screenshot "sebelum" ada di `docs/audit-dashboard-user-assets/`:

| Berkas | Isi |
|---|---|
| `01-desktop-dashboard.jpg` | Dashboard desktop |
| `02-desktop-account-dropdown.jpg` | Dropdown akun di navbar |
| `03-mobile-dashboard-history-profile.jpg` | Mobile: dashboard, riwayat, profil |
| `04-desktop-history-table-overflow.jpg` | Tabel riwayat, scroll horizontal |
| `05-desktop-history-empty.jpg` | Empty state riwayat |

Keterbatasan: DB lokal tidak tersedia dan `.env` bertanda production, jadi tidak ada data nyata. Drawer mobile, loading overlay, dan hover/focus tidak diuji visual (hanya dibaca dari kode). Halaman Laporan dan Profil di desktop tidak di-screenshot (strukturnya sama dengan yang lain; Profil terlihat di screenshot 03).

---

## 1. Kondisi desain saat ini

Dashboard pelanggan = halaman storefront biasa (`store.layouts.app`) yang diberi sidebar kiri.
Susunan vertikal di desktop: **ticker (±36px) → navbar publik (±106px) → sidebar + konten**. Jadi dashboard dibungkus dua lapis navigasi: navbar situs (Top Up, Informasi, Lainnya, Cek Transaksi, Konfirmasi Bayar, pencarian, dropdown akun) **dan** sidebar dashboard (Dashboard, Transaksi, Laporan, Profil, Keluar). Dropdown akun di navbar berisi lagi menu akun yang sama. Di mobile ada tiga lapis: hamburger drawer, strip tab horizontal, dan bottom bar.

Identitas visual (tema gelap navy, aksen kuning/lime, font Chakra Petch + Barlow) sudah konsisten dan layak dipertahankan. Masalahnya ada di **struktur navigasi, tabel, dan detail responsif**, bukan di palet warna.

## 2. Halaman & komponen yang diperiksa

| Area | File |
|---|---|
| Shell dashboard | `resources/views/store/dashboard/layout.blade.php` |
| Sidebar | `.../dashboard/partials/sidebar.blade.php` |
| Ringkasan | `.../dashboard/index.blade.php` |
| Riwayat transaksi | `.../dashboard/history.blade.php`, `partials/transaction-table.blade.php` |
| Laporan | `.../dashboard/report.blade.php` |
| Profil + sandi | `.../dashboard/profile.blade.php` |
| Navbar, dropdown akun, drawer | `store/partials/header.blade.php` |
| Bottom bar mobile | `store/partials/footer.blade.php` (`bottom_nav`) |
| Config menu | `config/storefront.php` (`account_menu`, `bottom_nav`, `nav`) |
| Status transaksi | `app/Support/CustomerOrderStatus.php` |
| Controller & route | `Store\DashboardController`, `routes/web.php` (grup `dashboard`) |
| CSS | `public/assets/css/aligo-ui.css` (§ DASHBOARD LAYOUT, TABLE, FILTER), `storefront.css` (§ J, J2, badge, stat) |

Tidak ada halaman **Saldo/Mutasi/Affiliate** maupun **Detail transaksi** di dashboard. Detail transaksi secara praktis adalah halaman publik `/pembayaran/{reference}` (`storefront.payment.show`), dan dashboard tidak menautkannya.

---

## 3. Masalah berdasarkan prioritas

### Kritis

**K1. Menu akun di navbar mengarah ke halaman yang tidak ada (404).**
`config/storefront.php:78-83` mendefinisikan `account_menu` dengan `/dashboard/mutation` ("Mutasi Saldo") dan `/dashboard/affiliate` ("Affiliate"). Tidak ada route untuk keduanya (`routes/web.php:196-206` hanya `index, history, report, profile`; komentar di `DashboardController` dan sidebar menyebut sengaja tidak dibuat). Menu ini tampil di dropdown desktop (screenshot 02) **dan** di drawer mobile bagian "AKUN SAYA". Pelanggan yang menekannya mendapat 404. Sementara itu dropdown tidak punya Laporan ataupun Profil.
*Sumber akar:* dua sumber kebenaran menu (config vs. sidebar Blade) yang tidak sinkron.

**K2. Kolom Status (info terpenting) tersembunyi di luar layar di desktop.**
Tabel transaksi punya `min-width: 560px`, `white-space: nowrap`, dan kolom Item/Tujuan panjang. Diukur di 1536px: lebar tabel **1196px** vs. wadah **938px**. Hasilnya kolom **Tanggal terpotong dan Status tidak terlihat** tanpa menggeser horizontal (screenshot 01, 04). Scrollbar-nya pun scrollbar putih bawaan browser di tema gelap. Pelanggan membuka halaman ini terutama untuk melihat status pesanan, dan itu justru yang tersembunyi. Di mobile lebih parah (1196px dalam ±358px).

### Tinggi

**T1. Header sticky setinggi ±142px menutupi sidebar.**
Sidebar `position: sticky; top: 76px`, tetapi header sebenarnya 142px (ticker + navbar). Saat di-scroll, item "Dashboard" tertutup header (terlihat di screenshot 04/05: yang tampak mulai dari "Transaksi"). `76px` adalah nilai lama sebelum ticker ada. Selain itu 142px = ±18% tinggi layar 770px terpakai hanya untuk chrome.

**T2. Strip tab mobile menyembunyikan "Profil" dan "Keluar" tanpa petunjuk.**
Sidebar di <900px dijadikan strip horizontal (`storefront.css` §J). Pada 390px hanya Dashboard/Transaksi/Laporan terlihat penuh; "Profil" terpotong di tepi, "Keluar" tak terlihat, dan tidak ada gradient/panah penanda bisa digeser (screenshot 03).

**T3. Navigasi berlapis dan berulang.**
Menu akun muncul di: sidebar, dropdown akun navbar, drawer mobile ("AKUN SAYA"), strip tab, dan bottom bar "Akun". "Keluar" ada di 3 tempat. Label tidak seragam untuk tujuan yang sama: "Transaksi" (sidebar) vs "Riwayat Order" (dropdown) vs "Riwayat Transaksi" (judul halaman).

**T4. "Transaksi" di bottom bar mengarah ke halaman lain dari "Transaksi" di dashboard.**
Bottom bar `Transaksi → /invoices` (halaman cek invoice untuk tamu), sedangkan dashboard `Transaksi → /dashboard/history`. Pelanggan login yang menekan tab "Transaksi" tidak mendapat riwayat miliknya.

**T5. Baris transaksi tidak bisa diklik; tidak ada jalan melanjutkan pembayaran atau melihat detail.**
Tabel (`transaction-table.blade.php`) hanya teks. Status "Menunggu Pembayaran" (satu-satunya status yang butuh tindakan, bahkan diberi catatan khusus di `CustomerOrderStatus`) tidak punya tombol "Bayar sekarang". Halaman `/pembayaran/{reference}` sudah ada dan publik, hanya belum ditautkan dari dashboard.

**T6. Widget chat asisten (FAB) menimpa konten di mobile.**
Tombol bulat biru melayang di atas kartu statistik dan field form (screenshot 03: menutupi kartu "Diproses" dan field sandi di Profil), berdekatan dengan tombol "+" Top Up di bottom bar.

### Sedang

- **S1. Hierarki halaman ganda/berulang.** Index memakai tiga lapis sapaan: `h1 "Halo, {nama}"` + subjudul + kartu profil yang mengulang nama lagi + tombol "Ubah profil" (menautkan ke Profil, yang sudah ada di sidebar). Kartu profil memakan ±80px di atas data yang dicari.
- **S2. "Transaksi hari ini" = bukan ringkasan yang berguna.** Seluruh statistik dan daftar dibatasi hari ini. Pengguna yang tidak order hari ini melihat nol semua dan tabel kosong ("Belum ada transaksi hari ini"), padahal pesanan kemarin yang masih diproses lebih relevan. (Ini soal produk/query; di tahap implementasi cukup diusulkan, perubahan query perlu persetujuan terpisah.)
- **S3. Dua grid statistik dengan gaya berbeda.** Grid 2 kolom (polos) dan 4 kolom (border kiri berwarna) tampil bertumpuk tanpa pemisah logis; label 11.5px kecil dan abu-abu di atas navy (kontras ±5:1, lolos tetapi tipis untuk teks sekecil itu).
- **S4a. Card dengan garis aksen tebal di kiri.** `.ag-stat-card--waiting/processing/success/failed` memakai `border-left: 3px solid` (`storefront.css:224-227`), satu-satunya card bergaya itu di storefront; kontras dengan card lain yang berborder tipis (screenshot 01). Lihat Bagian 8.
- **S4. Aksen warna tidak konsisten.** Item sidebar aktif: teks `#f1b715` (kuning) di atas latar `rgba(127,219,77,.13)` (hijau lime) — dua aksen berbeda dalam satu elemen. Badge sukses lime, tombol utama kuning.
- **S5. Filter riwayat besar dan selalu terbuka.** 5 field + baris aksi memakan ±250px di mobile sebelum satu pun transaksi terlihat; kontrol "10 baris/Reset/Terapkan" mengambang tanpa pengelompokan (screenshot 03, tengah). Tidak ada chip filter aktif.
- **S6. Profil: urutan field membingungkan.** "Kata sandi saat ini (wajib bila mengganti email)" disisipkan di tengah form sebelum "No. WhatsApp"; field sandi tanpa tombol tampilkan-sandi di form pertama, padahal form kedua punya. Dua form panjang bertumpuk tanpa anchor/tab.
- **S7. Pagination minimal.** Hanya Sebelumnya/Berikutnya (tombol disabled dibuat `<span class="ag-btn--outline">` tanpa `aria-disabled`).
- **S8. Tabel tanpa versi kartu di mobile** (lihat K2) dan tanpa `<caption>`/`scope="col"` pada `<th>`.
- **S9. Sidebar `<aside>` tanpa `<nav aria-label>`;** link aktif sudah `aria-current="page"` (bagus).
- **S10. Loading state hanya overlay global** (`data-loading-title`); tidak ada skeleton. Pada tabel kosong dan tabel berisi tidak ada beda status "sedang memuat".

### Rendah

- **R1.** Toast `session('status')` memakai komponen `ag-toast` yang sama dengan toast header; tidak ada `role="status"`/auto-dismiss (perlu dicek di JS).
- **R2.** `.ag-empty-state` hanya teks abu-abu; tanpa ikon/CTA ("Mulai top up").
- **R3.** Ukuran target sentuh: link sidebar 37px tinggi, tombol 38px, select baris 36px — di bawah ±44px yang disarankan untuk mobile.
- **R4.** Tanggal format `d/m/Y H:i` mentok di kolom (terpotong); tanpa zona waktu eksplisit.
- **R5.** Ticker "Order berjalan" ditampilkan juga di dalam area akun (bukan konteks akun; menambah tinggi header).
- **R6.** Footer dengan wave besar dan banyak inline-style menambah panjang halaman dashboard yang kosong (screenshot 05).
- **R7.** Teks sangat panjang (nama item, tujuan 21 digit) tidak punya `text-overflow`/wrap; lihat baris Genshin di screenshot 04.

### Yang sudah baik (pertahankan)

- Query dikunci ke `customer_id`; tidak ada akses lintas pelanggan.
- Filter pakai GET (bisa di-bookmark), bahasa status ramah pelanggan (`CustomerOrderStatus`).
- `focus-visible` global untuk link/tombol/input sudah ada (`aligo-ui.css:201`), `prefers-reduced-motion` ditangani.
- Error bag terpisah di Profil, `aria-current` di sidebar, `aria-label` pada tombol ikon.
- Satu sumber CSS token (`--ag-*`) memudahkan restyle.

---


## 4. Pemisahan pengalaman: tamu vs. user login

### 4.1 Kondisi sekarang (hasil audit route/middleware/layout)

| Aspek | Fakta di kode |
|---|---|
| Layout | Semua halaman (publik, auth, dashboard, pembayaran) memakai satu `store.layouts.app`: ticker + navbar publik + footer + bottom bar + widget asisten. Dashboard hanya mengisi `@section('dashboard')` di dalamnya (`dashboard/layout.blade.php`). |
| Auth | Guard `customer` terpisah dari `web` (admin). `auth.customer` (`RedirectCustomersToLogin`) melindungi grup `/dashboard`. `guest:customer` melindungi `/masuk`, `/daftar`, dst. `AuthenticateCustomerSession` global (web group) menutup sesi saat sandi berubah. |
| Setelah login/daftar | `AuthController` mengarahkan ke `storefront.home` (baris 37, 88 `intended`, 94, 134, 144), bukan ke dashboard. |
| Halaman publik saat login | Beranda, `/produk/{slug}`, `/invoices`, `/pembayaran/{ref}` tampil sama untuk tamu dan user; hanya tombol Masuk/Daftar berubah jadi dropdown akun. |
| Checkout | `POST /checkout` (`storefront.checkout`) → `Api\CheckoutController::store`, tanpa middleware auth; membaca `auth('customer')` dan menautkan pesanan ke akun. Untuk user login, field nama/email/telepon opsional (baris 98-100). |
| Nama route | `storefront.dashboard.*` sengaja diberi prefix agar tidak bentrok dengan `route('dashboard')` milik panel admin `/admin/dashboard`. |

### 4.2 Rekomendasi arsitektur

**Dua shell layout, satu sistem auth (tanpa perubahan auth).**

| | Publik (tamu, dan user login saat mengunjungi situs) | Dashboard (user login, `/dashboard/*`) |
|---|---|---|
| Layout | `store.layouts.app` (tidak diubah) | **Baru:** `store.layouts.dashboard` (app shell) |
| Chrome | Ticker, navbar marketing, pencarian, footer wave, bottom bar publik | Sidebar + topbar ringkas; **tanpa** ticker, footer marketing, dan nav marketing |
| Tujuan | Menemukan produk, SEO, order sebagai tamu | Order cepat, pantau transaksi, kelola akun |
| Identitas | Marketing, banner, banyak visual | Fungsional, padat, tenang |

Aturan perpindahan:
1. **Tamu**: tidak ada perubahan. `/`, `/produk/*`, `/invoices`, checkout publik, pembayaran publik tetap berjalan.
2. **Login / daftar berhasil → `/dashboard`** (bukan beranda). `redirect()->intended()` tetap diprioritaskan, jadi tamu yang diarahkan dari `/dashboard/history` kembali ke tujuannya. *Ini mengubah tujuan redirect, bukan logika auth; butuh persetujuan.*
3. **User login di situs publik**: **tidak dipaksa redirect** dari `/` atau `/produk/*` (menjaga tautan yang dibagikan, SEO, dan kebiasaan belanja). Tombol akun di navbar publik diganti **"Dashboard"** yang menonjol, dan dropdown akun hanya berisi tautan valid.
4. **Dari dashboard ke situs**: link "Lihat situs" di sidebar bagian bawah.
5. **Halaman pembayaran** (`/pembayaran/{ref}`) tetap di layout publik pada tahap awal, tidak diubah (di luar batas: payment). Ditambah link "Kembali ke dashboard" hanya bila user login. Membungkusnya dengan layout dashboard adalah opsi tahap akhir dan perlu persetujuan terpisah karena menyentuh view payment.

Yang harus dijaga: grup `/dashboard` tetap `auth.customer`; guard admin tidak disentuh; nama route lama (`storefront.dashboard.index|history|report|profile|...`) dipertahankan; `noindex` dashboard tetap ada; CSP `script-src 'self'` berarti seluruh JS baru harus berkas eksternal (tanpa inline).

## 5. Order langsung dari dashboard

### 5.1 Yang sudah ada dan bisa dipakai ulang

| Komponen | Lokasi | Catatan |
|---|---|---|
| Daftar katalog + filter/tab | `StorefrontController::catalogTabs()` (privat), partial `category-card`, pencarian `GET /katalog/cari` | Tab dikelola admin lewat `CatalogFilter`; kartu sudah menangani badge Flash Sale |
| Halaman beli per produk | `GET /produk/{category:slug}` → `product()`, view `store/product.blade.php` | Menyaring kategori nonaktif/`is_blocked_from_sale` (404) |
| Data panel beli | `purchasePayload()` + `accountFieldsPayload()` + `nominalGroups()` (privat) | Satu JSON `#product-data`: field akun auto-detect, nominal, harga, Flash Sale, metode pembayaran, dan `customer` (nama/email/telepon bila login) |
| UI panel beli | `public/assets/js/purchase-panel.js` (1924 baris) + CSS `pp-*` (`storefront.css`, `payment.css`) | Merender 5 langkah ke `[data-role="pp-*-step"]`: akun/tujuan → nominal → jumlah → metode bayar → kontak. Sudah mengenali user login (kontak otomatis, catatan "bukti dikirim ke email") |
| Cek ID/nickname | `POST /produk/{slug}/cek-id` (throttle) | Publik |
| Checkout | `POST /checkout` → `CheckoutController::store` | Tidak diubah; sudah menautkan `customer_id` dari sesi |
| Setelah checkout | `redirect_url` → `/pembayaran/{reference}` | Tidak diubah |

Tidak ada saldo/wallet di database (tidak ada kolom/tabel; komentar `DashboardController` menegaskan hal yang sama). Semua order dibayar lewat gateway/transfer manual yang ada, jadi tidak ada alur pembayaran baru.

### 5.2 Rancangan alur (3 layar, route dan checkout yang sama)

```
Dashboard ──► [Order] ─────────────► Pilih game/produk ──► Form beli ──► (checkout) ──► /pembayaran/{ref}
 (CTA "Top Up      (/dashboard/order)   tab kategori +      (/dashboard/order/{slug})   POST /checkout      (halaman yang ada)
  Sekarang",                            pencarian            tujuan → nominal → harga    tidak diubah
  "Beli lagi")                                               → metode → ringkasan
```

1. **Pilih produk** (`/dashboard/order`): grid kartu kategori dengan tab (dari `catalogTabs()`), kolom cari di atas, dan (bila memungkinkan, lihat risiko) baris **"Terakhir dibeli"**. Kartu menautkan ke `/dashboard/order/{slug}`.
2. **Form beli** (`/dashboard/order/{slug}`): panel yang sama dengan `/produk/{slug}`, di dalam shell dashboard. Header produk ringkas (gambar game, nama, penerbit, badge "Proses otomatis") menggantikan banner hero 340px. Dua kolom di desktop (form kiri, ringkasan pesanan sticky kanan), satu kolom di mobile dengan bar CTA sticky. Kontak tidak ditanyakan (diambil dari akun).
3. **Checkout** tetap `POST /checkout`; setelah sukses ke `/pembayaran/{ref}` + link kembali ke dashboard.
4. **Entry point lain:** CTA "Top Up Sekarang" di Ringkasan, "Beli lagi" di baris transaksi sukses, "Bayar" di baris menunggu pembayaran (→ `/pembayaran/{ref}`).

### 5.3 Pendekatan teknis yang disarankan

- **Satu sumber data**: pindahkan pembuatan `$detail` (`purchasePayload` dst.) dan daftar kategori ke service/trait yang dipakai `StorefrontController` **dan** controller dashboard order baru. Refactor murni tanpa perubahan perilaku; diuji dengan snapshot `#product-data` sebelum dan sesudah.
- **Satu panel**: ekstrak badan `store/product.blade.php` (blok `#product-data` + `.product-panel`) menjadi partial `store.partials.purchase-panel` yang dipakai kedua halaman; `purchase-panel.js` **tidak diubah**. Penyesuaian hanya CSS/variabel.
- **Penyesuaian CSS yang pasti dibutuhkan:** `top: calc(var(--ag-header) + 88px)` pada `.pp-sidebar` (sticky) dan offset bar CTA mobile terhadap `--ag-bottombar` mengandaikan header publik; di shell dashboard nilainya lewat variabel baru (mis. `--ag-shell-top`, `--ag-shell-bottom`). Di mobile bar CTA menggantikan bottom bar dashboard di halaman order.
- **Route baru (hanya halaman):** `GET /dashboard/order`, `GET /dashboard/order/{category:slug}` di grup `auth.customer`; nama `storefront.dashboard.order.*`. Pemeriksaan 404 (`is_active`, `is_blocked_from_sale`, layanan kosong) disalin persis.

### 5.4 Risiko dan hal yang perlu diputuskan

1. **"Terakhir dibeli" → kategori**: pencarian migrasi/model tidak menemukan `service_category_id` di `vip_transactions` (yang terlihat hanya `service_name`); belum diverifikasi penuh. Bila tidak ada, fitur ini ditunda; tidak memblokir sisanya.
2. **Autofill ID game** butuh penyimpanan data baru → **tidak termasuk** tahap ini (tidak mengubah DB).
3. **Flash Sale**: payload sudah menghitung harga/kuota per IP; dipakai ulang apa adanya. Dibuktikan lewat uji harga dashboard = harga halaman publik.
4. **Halaman pembayaran keluar dari shell dashboard**: diterima untuk tahap awal (lihat 4.2 poin 5).
5. **SEO/duplikat**: `/dashboard/order/*` harus `noindex` dan tidak masuk sitemap; halaman produk publik tidak berubah.

## 6. Sidebar sebagai pusat navigasi (berdasarkan fitur nyata)

Fitur yang benar-benar ada: ringkasan, order/katalog, riwayat, laporan, profil + sandi, konfirmasi pembayaran (`storefront.payment-confirmation`), bantuan WhatsApp/FAQ. **Tidak ada** saldo/mutasi/affiliate; menu itu **tidak ditambahkan**. Menu Saldo baru ditambah bila modul saldo benar-benar dibuat.

```
[logo ALIGO]
UTAMA
  Dashboard               /dashboard
  Order / Top Up          /dashboard/order        (item menonjol)
AKUN
  Riwayat Transaksi       /dashboard/history
  Laporan                 /dashboard/report
  Profil & Keamanan       /dashboard/profile      (ubah profil + ubah kata sandi)
BANTUAN
  Konfirmasi Pembayaran   (halaman konfirmasi transfer yang ada)
  Chat Admin              WhatsApp
  Lihat Situs             /
-------------
[avatar] Achmad G.   [Keluar]
```

- Satu sumber menu (array/config tunggal) untuk sidebar, drawer, dan dropdown akun navbar publik → tidak ada lagi tautan 404 (K1, T3). "Mutasi Saldo" dan "Affiliate" dihapus dari `account_menu`.
- Satu istilah: "Riwayat Transaksi" di menu, judul, dan breadcrumb.
- "Keluar" satu kali (footer sidebar), tetap POST + CSRF.
- Badge hitung kecil di "Riwayat Transaksi" untuk jumlah "menunggu pembayaran" bila ada (data sudah ada di query Ringkasan).

### Perilaku
- **Desktop ≥1024px:** sidebar 248px, `position: sticky; top: 0; height: 100dvh`; tidak lagi berebut dengan header publik karena shell sendiri. Opsional: ciut ke rail ikon 72px, status di `localStorage` lewat JS eksternal (CSP). Kandidat tahap akhir.
- **Tablet 768-1023px:** rail ikon 72px, label sebagai tooltip + `aria-label`.
- **Mobile <768px:** topbar 56px (hamburger, logo, avatar) + **drawer** dari kiri berisi seluruh menu (pola `inert`/backdrop/Escape yang sudah dipakai `ag-drawer`). Bottom bar 4 tab untuk aksi tersering: Dashboard · **Order (tengah, menonjol)** · Transaksi · Profil; hamburger membuka drawer untuk sisanya. Bottom bar disembunyikan di halaman form beli (diganti bar CTA sticky). Satu lapis navigasi aktif, bukan tiga seperti sekarang.
- **Aksesibilitas:** `<nav aria-label="Menu dashboard">`, `aria-current="page"`, fokus terlihat, target sentuh ≥44px, `aria-expanded`/`aria-controls` pada tombol drawer, Escape menutup dan fokus kembali ke pemicu, skip-link "Lewati ke konten".

## 7. Konsep layout (publik vs. dashboard, desktop vs. mobile)

### Desktop (≥1024px)
```
┌──────────┬────────────────────────────────────────────────┐
│ Sidebar  │ Topbar: judul halaman            [cari] [avatar▾]│
│ 248px    ├────────────────────────────────────────────────┤
│          │ Halo, Achmad               [+ Top Up Sekarang]   │
│          │ [Menunggu][Diproses][Selesai][Gagal]  (1 grid)   │
│          │ Perlu tindakan: 1 pesanan menunggu bayar [Bayar] │
│          │ Transaksi terbaru (tabel penuh, Status terlihat) │
└──────────┴────────────────────────────────────────────────┘
```
Dengan sidebar 248px dan konten maksimum ±1120px, kolom Item di-truncate dan Status selalu terlihat (menyelesaikan K2).

### Mobile (<768px)
```
┌ ☰  [logo]                (avatar) ┐
│ Halo, Achmad                      │
│ [+ Top Up Sekarang]               │
│ Statistik 2x2                     │
│ Perlu tindakan (bila ada)         │
│ Transaksi sebagai KARTU           │
├───────────────────────────────────┤
│ Dashboard │ +Order │ Transaksi │ Profil │
└───────────────────────────────────┘
```

### Konsistensi komponen
Satu header halaman (judul + deskripsi 1 baris + aksi utama di kanan), satu grid statistik, satu pola tabel→kartu, satu empty state (ikon + teks + CTA), satu pola filter lipat dengan chip aktif, satu gaya badge status (titik/ikon + teks).

## 8. Desain card (tanpa garis aksen tebal di kiri)

**Temuan:** satu-satunya card dengan garis tebal kiri adalah `.ag-stat-card--waiting|processing|success|failed` (`storefront.css:224-227`, `border-left: 3px solid`). `border-left` di `.ag-article__body blockquote` (`storefront.css:632`) adalah kutipan artikel, bukan card; dipertahankan. `box-shadow: inset 2px 0 0` di `aligo-theme-override.css:140` milik panel admin (`.app-nav`), di luar lingkup.

**Spesifikasi yang direkomendasikan** (memakai token yang ada):

| Properti | Nilai |
|---|---|
| Latar | `var(--ag-panel)` (`#14263a`), polos tanpa gradient |
| Border | `1px solid rgba(255,255,255,.07)` (netral; `.12` saat hover bila bisa diklik) |
| Radius | konsisten: `var(--ag-r)` = 14px untuk card, 10px untuk elemen di dalamnya (input, kotak ikon) |
| Padding | 20px (24px ≥1024px); jarak antar-card 16px (24px desktop) |
| Shadow | tidak ada, atau `0 1px 2px rgba(0,0,0,.18)`; tanpa glow |
| Tipografi | label 12.5px `--ag-muted` (naik dari 11.5px); angka 24-26px display; sub-teks 12.5px |
| Status | badge pill kecil (11.5-12px) dengan titik warna + teks di dalam card, bukan garis di sisi card |

**Kartu statistik:** kotak ikon 32px `rgba(warna,.12)` radius 10px · label · angka besar · (opsional) sublabel. Warna hanya di ikon dan badge: kuning = menunggu bayar, biru = diproses, lime = selesai, pink = gagal. Kartu "Menunggu Pembayaran" dengan nilai >0 bisa menautkan ke riwayat terfilter.

**Kartu transaksi (mobile):** baris 1 nama item + badge status; baris 2 tujuan; baris 3 harga · tanggal · aksi. Pemisah cukup border tipis.

**Hindari:** garis kiri/atas berwarna, gradient border, shadow besar, radius campuran, card berborder di dalam card berborder.

## 9. Avatar karakter (rekomendasi konsep)

### 9.1 Kondisi sekarang
Avatar = kotak gradient kuning→biru berisi inisial (`.ag-avatar` di `aligo-ui.css:740`, 24px; `--lg` 48px di `storefront.css:240`), dirender di dua tempat: tombol akun navbar (`header.blade.php:123`) dan kartu profil Ringkasan (`dashboard/index.blade.php:12`). **Tidak ada penyimpanan avatar**: pencarian `avatar` di migrasi dan model tidak menemukan apa pun, dan `Customer::$fillable` hanya name, username, email, phone, password, is_active. Maskot ALIGO yang ada (logo): robot kecil bulat bergaya astronot dengan visor biru, kilau bintang, dan cincin orbit, palet biru + kuning.

### 9.2 Konsep: "Alibot Crew" — keluarga maskot original turunan robot ALIGO
Satu karakter dasar (robot visor bulat, ramah, profesional) dalam **8-12 varian** yang konsisten, memakai bahasa visual logo yang ada sehingga terasa satu brand dan **bukan** karakter milik game/brand lain.

- **Bentuk:** kepala bulat besar (±70% tinggi), badan hanya bahu; siluet jelas di 24-32px; visor gelap berisi mata/ekspresi sederhana; satu aksesoris pembeda per varian.
- **Gaya:** flat/semi-flat modern, 2-3 nada per warna, outline tipis sewarna (bukan hitam), tanpa gradient rumit dan detail kecil yang hilang saat di-resize.
- **Palet:** inti biru ALIGO + aksen kuning `#f1b715` + satu warna sekunder per varian (lime, pink, cyan, jingga, ungu) dari token CSS yang ada, kontras terhadap latar navy `#0b1622`.
- **Varian aksesoris (contoh):** headset gaming, bando antena, visor kacamata, kacamata hitam, baret, earmuff, helm mini, topi kupluk. Tanpa referensi ke karakter, senjata, atau logo game/brand tertentu; hindari ciri khas yang menyerupai maskot terkenal.
- **Nada:** ramah dan percaya diri, tidak kekanak-kanakan; tanpa ekspresi marah/sedih agar cocok untuk konteks transaksi uang.
- **Tahap lanjut (opsional):** ilustrasi ekspresi "sukses" untuk momen pesanan berhasil/empty state; bukan untuk avatar.

### 9.3 Default, fallback, dan pemilihan
1. **Default user baru (tanpa penyimpanan baru):** varian dipilih **deterministik** dari identitas akun, mis. `id % jumlah_varian`; konsisten antar sesi dan perangkat, tanpa kolom DB.
2. **Pilihan user (butuh DB, perlu persetujuan):** kolom `avatar_key` (mis. `crew-07`) di `customers` + pemilih di Profil. Tanpa unggah foto bebas pada tahap ini (menghindari moderasi, penyimpanan, risiko upload). Foto sendiri = fitur terpisah (lihat memori arsitektur gambar/R2).
3. **Fallback bila gagal dimuat:** `onerror` inline tidak bisa dipakai (CSP `script-src 'self'`). Pilihan: karakter sebagai `background-image` di atas kotak inisial yang sudah ada (inisial tetap di bawah dan terlihat bila gambar gagal), atau satu berkas JS eksternal kecil dengan listener `error`. Rekomendasi: opsi CSS (tanpa JS).
4. **Format & performa:** satu **SVG sprite** (`<symbol>` per varian, di `public/assets/images/avatars/`) atau SVG individual ≈1-3 KB; tajam di semua ukuran, mudah di-recolor; cache dengan `?v=mtime` seperti aset lain. Hindari raster kecuali ilustrasi detail diperlukan.
5. **Ukuran:** 24px (navbar), 36-40px (topbar/sidebar), 48-56px (kartu profil), 96px (halaman Profil/pemilih). Keterbacaan diuji di 24px sebelum desain disetujui.
6. **Aksesibilitas:** `alt=""` bila dekoratif dan nama tampil di sebelahnya; kontras avatar terhadap latar ≥3:1.

### 9.4 Proses saat implementasi
1. Buat 3 usulan karakter dasar untuk dipilih; uji di 24/48/96px pada latar gelap.
2. Setelah disetujui, turunkan 8-12 varian dengan sistem warna dan aksesoris yang sama.
3. Cek keaslian (tidak mirip karakter berhak cipta), gabungkan ke sprite.
4. Integrasi lewat komponen Blade tunggal `<x-ag-avatar :customer="$customer" size="md">` (menggantikan dua tempat inisial; mengikuti pola `x-ag-icon`).

## 10. File yang kemungkinan perlu diubah/dibuat (revisi)

| Kelompok | File | Perubahan |
|---|---|---|
| Layout baru | `resources/views/store/layouts/dashboard.blade.php` (baru) | App shell: sidebar, topbar, drawer mobile; tanpa ticker/footer marketing |
| Dashboard views | `store/dashboard/layout.blade.php`, `index`, `history`, `report`, `profile`, `partials/sidebar` → `partials/nav`, `partials/transaction-table` | Pakai layout baru; tabel→kartu; hapus kartu profil; stat card baru |
| Order baru | `store/dashboard/order/index.blade.php`, `order/show.blade.php` (baru) | Pilih produk; form beli |
| Partial bersama | `store/partials/purchase-panel.blade.php` (ekstrak dari `product.blade.php`), `product.blade.php` | Hanya ekstraksi, perilaku sama |
| Controller | `Store\DashboardController` (atau `Store\DashboardOrderController` baru), `Store\StorefrontController` | Method halaman order; ekstrak pembuat payload ke service bersama (tanpa perubahan perilaku) |
| Route | `routes/web.php` (grup `dashboard`) | Tambah `order`, `order/{category:slug}`; tidak menyentuh `/checkout`, `/pembayaran/*` |
| Auth redirect | `Store\AuthController` | Tujuan default login/daftar → `/dashboard` (perlu persetujuan) |
| Config menu | `config/storefront.php` | Buang `mutation`/`affiliate`; satu sumber menu dashboard; target tab "Transaksi" untuk user login |
| Navbar publik | `store/partials/header.blade.php` | Tombol "Dashboard" untuk user login |
| Komponen | `components/ag-avatar.blade.php` (baru), `components/ag-icon.blade.php` | Avatar karakter; ikon tambahan |
| Aset | `public/assets/images/avatars/*` (baru) | Sprite/SVG avatar |
| CSS | `public/assets/css/aligo-ui.css`, `storefront.css`, (baru) `dashboard.css` | Shell, sidebar, card baru, tabel/kartu, variabel offset order; hapus §J/§J2 dan `border-left` stat card |
| JS | `public/assets/js/dashboard-shell.js` (baru, eksternal) | Drawer, rail ciut (opsional) |
| Build | `public/assets/dist/storefront.min.*` | Jalankan `scripts/build-storefront-assets.sh` |
| DB (hanya bila disetujui) | migrasi `customers.avatar_key` | Pilihan avatar user |

**Tidak disentuh:** `Api\CheckoutController`, `OrderService`, `Payment*`, webhook, model transaksi, flash sale, KawalTransaksi.

## 11. Tahapan implementasi (revisi)

0. **Perbaikan aman, satu commit kecil:** hapus menu 404 dari `account_menu` (K1). Berdiri sendiri.
1. **Shell dashboard:** layout baru + sidebar/drawer/bottom bar; halaman Ringkasan/Riwayat/Laporan/Profil diadaptasi. Belum ada order.
2. **Sistem card & tabel:** token card baru, hapus `border-left`, tabel penuh lebar + kartu mobile, tautan Bayar/Detail.
3. **Order di dashboard:** ekstraksi payload/partial (uji snapshot), halaman pilih produk, form beli, penyesuaian offset CSS, CTA di Ringkasan.
4. **Avatar:** konsep disetujui → desain karakter → komponen → default deterministik. (Pilihan user + kolom DB = tahap terpisah bila disetujui.)
5. **Redirect login → dashboard**, tombol "Dashboard" di navbar publik, polish aksesibilitas, build `dist`.

Satu commit per tahap, masing-masing bisa di-rollback.

## 12. Skenario pengujian (revisi)

**Pemisahan tamu/login**
- Tamu: `/`, `/produk/{slug}`, `/invoices`, checkout publik, `/pembayaran/{ref}` identik dengan sebelumnya; `/dashboard*` → `/masuk` dengan `intended` benar.
- Login: diarahkan ke `/dashboard`; `intended` dihormati; `/` dan `/produk/*` tetap bisa dibuka; logout (POST) kembali ke halaman publik; ganti sandi di perangkat A mengeluarkan sesi perangkat B (`AuthenticateCustomerSession`).
- Admin `/admin/*` tidak terpengaruh; `route('dashboard')` admin tidak bentrok.

**Order dari dashboard**
- Tiap jenis produk: game ber-server/zone (ML), game ID saja, voucher, prepaid, sosmed berkuantitas, akun premium; cek ID sukses/gagal; nominal habis tidak bisa dipilih.
- Harga di dashboard = harga halaman publik (termasuk Flash Sale dan kuota/IP); `is_blocked_from_sale`/nonaktif → 404.
- Checkout dari dashboard menghasilkan transaksi dengan `customer_id` terisi, kontak dari akun, lalu `/pembayaran/{ref}`; muncul di Riwayat; Menunggu Pembayaran punya tombol Bayar.
- Metode pembayaran (QRIS, VA, e-wallet, minimarket, transfer manual) tampil sama; rate limit `/checkout` dan cek-id tidak berubah.

**Sidebar & responsif**
- Viewport 1440/1280/1024/768/390/320; tidak ada scroll horizontal di `document`; sticky/offset benar di halaman order; bar CTA tidak menimpa bottom bar atau FAB asisten.
- Keyboard penuh (Tab, Enter, Escape menutup drawer, fokus kembali), `nav`/`aria-current` terbaca, target ≥44px, zoom 200%, `prefers-reduced-motion`.
- Tidak ada tautan 404 (crawl semua tautan sidebar/drawer/bottom bar/dropdown).

**Card & data ekstrem**
- Tidak ada `border-left` aksen pada card (cek CSS terkompilasi `dist`); kontras teks ≥4.5:1; nama item/tujuan panjang ter-truncate dengan `title`; data kosong (user baru), 1000+ transaksi, semua status `CustomerOrderStatus`.

**Avatar**
- Terbaca di 24/48/96px; fallback inisial muncul bila SVG gagal dimuat (blokir request di DevTools); deterministik (user sama selalu varian sama); tanpa inline handler (konsol CSP bersih); tanpa request tambahan per avatar.

**Regresi umum:** `php artisan test`, `dist` ter-update, tidak ada perubahan tabel/kolom kecuali migrasi avatar yang disetujui.

---

## Rekomendasi final (menggantikan versi sebelumnya)

1. **Dua shell, satu auth:** storefront publik tetap untuk tamu; bangun **`layouts/dashboard`** (sidebar + topbar, drawer + bottom bar di mobile) khusus `/dashboard/*`. Login/daftar diarahkan ke dashboard; situs publik tetap terbuka untuk user login.
2. **Order dari dashboard** lewat dua halaman baru (`/dashboard/order`, `/dashboard/order/{slug}`) yang **memakai ulang** payload, `purchase-panel.js`, `POST /checkout`, dan `/pembayaran/{ref}` tanpa mengubahnya. Risiko utama: ekstraksi payload dan offset CSS, keduanya diuji snapshot.
3. **Sidebar** hanya berisi fitur nyata: Dashboard, Order/Top Up, Riwayat Transaksi, Laporan, Profil & Keamanan, Bantuan, Lihat Situs, Keluar. Tanpa Saldo/Affiliate sampai modulnya ada.
4. **Card** minimalis: border 1px netral, radius 14px, padding lega, tanpa/hampir tanpa shadow, tanpa garis aksen kiri; status lewat badge kecil.
5. **Avatar "Alibot Crew"**: keluarga maskot robot original turunan logo ALIGO, SVG, default deterministik tanpa DB, fallback inisial; pilihan avatar oleh user opsional (butuh kolom `avatar_key`).

### Keputusan yang perlu persetujuan sebelum implementasi
1. Login/daftar default ke `/dashboard` (user login tetap bebas membuka situs publik, tanpa redirect paksa)?
2. Halaman `/pembayaran/{ref}` tetap di layout publik dulu (+ link kembali ke dashboard)?
3. Refactor `purchasePayload` ke service bersama + ekstraksi partial panel beli, dengan uji snapshot?
4. "Terakhir dibeli" / autofill ID game ditunda (butuh data/DB baru)?
5. Sidebar ciut ke rail ikon (opsional) dimasukkan atau ditunda?
6. Avatar: setuju konsep "Alibot Crew"; pilihan user (kolom `avatar_key`) sekarang atau nanti?
7. "Konfirmasi Pembayaran" masuk sidebar?
8. Mulai dari Tahap 0 saja (hapus menu 404) atau langsung berurutan?

---

# REVISI 2 (2026-10-14): Referensi VIPReseller + katalog dashboard berbasis data production

> Revisi ini menambah Bagian 13-20. Yang berubah dari revisi sebelumnya: **alur order di dashboard sekarang dimulai dari kategori** (bukan langsung daftar produk), mengikuti pola VIPReseller. Bagian 4 (pemisahan tamu/login), 6 (sidebar), 8 (card), dan 9 (avatar) tetap berlaku. Bagian 5.2 (rancangan 3 layar) digantikan Bagian 16. Bagian 11 dan "Rekomendasi final" digantikan Bagian 19-20.
>
> Tetap audit saja: tidak ada kode, database, harga, checkout, payment, atau perilaku order yang diubah; tidak ada commit/push; `/var/www/kawaltransaksi` tidak disentuh. Di VIPReseller gua hanya membaca dan membuka halaman order tanpa mengirim apa pun. Lampiran screenshot referensi yang disebut di pesan **tidak terlihat oleh gua** (tidak ada gambar terlampir di percakapan), jadi analisis memakai halaman yang gua buka langsung.

## 13. Studi referensi: VIPReseller (dibuka langsung lewat Claude in Chrome)

Screenshot: `docs/audit-dashboard-user-assets/06`-`10`. Catatan: sesi browser sedang login ke akun VIPayment milik user; saldo/level di layar sengaja tidak dicatat di laporan.

### 13.1 Homepage `/` (06)
- **Shell:** sidebar kiri ungu (±260px) dengan grup "MENU UTAMA" (Papan Peringkat, Riwayat, Deposit, Update Layanan, Daftar Harga, Laporan Transaksi; sebagian dengan submenu chevron) dan "PUSAT BANTUAN"; topbar putih berisi layar-penuh, lonceng, avatar.
- **Isi:** banner carousel, kartu Saldo + Level, lalu **grid 4 kolom ikon kategori** (12 slot: Pulsa Reguler, Pulsa Transfer, Pulsa Internasional, Paket Internet, Paket SMS/Telpon, Token PLN, Saldo E-Money, Streaming & TV, Game & Streaming, Voucher, Social Media). Ikon bulat bergradient ungu dengan gambar 3D semi-flat, label di bawah. Kolom kanan "Informasi Terbaru" (feed).
- **Yang baik:** kategori adalah isi utama halaman awal, satu ketukan menuju katalog; ikon seragam dan mudah dikenali; sidebar jelas dikelompokkan.
- **Kelemahan yang perlu dihindari:** slot ke-12 berupa lingkaran kosong abu-abu (tile rusak/tanpa isi); di mobile label terpotong ("Pulsa Interna…", "Paket SMS / T…", "Game & Strea…"); menu sidebar sangat banyak (khusus reseller/H2H) dan ikon sidebar generik.

### 13.2 `/order/game` (07, 08)
- **Struktur:** pop-up sapaan "Hai {nama}" + banner → **tab "Games / Streaming / Voucher"** (garis bawah ungu) → seksi **"Game Populer"** (5 tile) → **"Top Up Game"** (urut abjad, 5 kolom) → seksi tambahan "Games Vilog". Total 77 gambar tile pada halaman.
- **Tile:** gambar 100×100px, radius 10px, nama di bawah (maks 2 baris), tanpa harga/badge. Gambar adalah art resmi game (ikon aplikasi).
- **Layout desktop:** seluruh isi **terpusat dalam kolom ±540px**; sisi kiri-kanan kosong lebar di layar 1536px (ruang terbuang).
- **Tidak ada pencarian dan tidak ada filter** (0 `<input>` di halaman). Pada daftar 70+ game ini jadi pekerjaan scroll panjang.
- **Tile bukan tautan `<a>`:** tidak ada `href` di tile (klik ditangani skrip), jadi tidak bisa dibuka di tab baru/di-bookmark dari katalog dan kemungkinan tidak fokus lewat keyboard (tidak diuji penuh).

### 13.3 Halaman order `/order/game/{slug}` (09)
- Tautan "Kembali ke Halaman Sebelumnya", dua banner info (kuning/ungu), lalu **kartu bernomor**: "① Masukan Data Tujuan" (field User ID, teks petunjuk + contoh, tombol "Save ID") dan "② Pilih Produk" (grid 3 kolom tile berborder: nama kiri, harga kanan).
- Pola satu-kolom bertahap ini sederhana dan jelas. Kelemahan: ikon judul tampil sebagai kotak kosong (font ikon gagal dimuat), banyak tile bergaya outline ungu yang sama sehingga hierarki harga lemah, dan model pembayarannya saldo (deposit) khusus reseller, **bukan** model ALIGO (gateway/transfer manual).

### 13.4 Mobile (10, iframe 390px)
Topbar: hamburger (buka sidebar) · lonceng · avatar. **Bottom bar 5 item:** Home · Riwayat · **Deposit (tombol bulat besar di tengah)** · Mutasi · Profile. Grid ikon tetap 4 kolom (label terpotong), katalog game 3 kolom, form order satu kolom. Tombol chat melayang menimpa konten (masalah yang sama dengan ALIGO, T6).

### 13.5 Apa yang dipakai dan apa yang tidak
| Ambil | Jangan ambil |
|---|---|
| Kategori sebagai isi utama halaman awal (grid ikon) | Slot kosong, label terpotong |
| Katalog per-kategori dengan tab antar-kategori + seksi "Populer" | Kolom konten sempit terpusat; tidak ada pencarian |
| Tile ringkas bergambar + nama | Tile non-tautan (tidak bisa di-bookmark/dibuka tab baru) |
| Step bernomor di halaman order | Tombol "Save ID" dan model saldo/deposit |
| Bottom bar dengan aksi utama di tengah | Warna/branding ungu, nama "VIPayment", gambar milik mereka |

Aset visual VIPReseller (ikon, banner, logo) **tidak boleh disalin**; yang diambil hanya pola layout/UX.

## 14. Kategori nyata di ALIGO production

**Metode:** katalog dibaca dari storefront publik production `https://aligo.id/` (tab katalog di DOM) dan indeks pencarian publik `GET /katalog/cari` (read-only, di-cache server 10 menit). Indeks ini dibangun dari `ServiceCategory::storefront()`, yaitu aturan yang sama dengan beranda. Tidak ada akses DB/SSH production. Snapshot: **2026-10-14**.

| Tab/filter (label sekarang) | Key | Jumlah kategori aktif | Isi |
|---|---|---|---|
| **Game** | `game` | **48** | Valorant, Mobile Legends ID, Free Fire, Free Fire Max, PUBG Global, PUBG Mobile ID, PUBG New State, Arena Breakout (+Infinite PC), Call of Duty Mobile, Honor of Kings Global, Zenless Zone Zero, Genshin Impact, Honkai Impact 3, Marvel Rivals, EA Sports FC Mobile, Magic Chess, Blood Strike, dan seterusnya sampai 48 judul |
| **Voucher** | `voucher` | **9** | Alfamart Voucher, Indomaret, Razer Gold, Voucher Razer Gold, Voucher Garena Shell, Steam Wallet Code, Voucher Roblox, Voucher PSN, Voucher Valorant |
| **Paket Internet** | `paket-internet` | **7** | AXIS, BY.U, TRI, TELKOMSEL, INDOSAT, SMARTFREN, XL |
| **E-Wallet** | `streaming` (!) | **4** | DANA, GOPAY, LINKAJA, OVO |
| **Token PLN** | `token-pln` | **1** | Token Listrik |
| **Total** | | **69** | Flash Sale aktif saat snapshot: 0 |

Temuan penting:
1. **Tidak ada** di production saat ini: Pulsa Reguler/Transfer/Internasional, Paket SMS/Telpon, Streaming & TV, Social Media, Voucher "Lainnya". Kategori itu **tidak boleh** muncul di dashboard. "Saldo E-Money" milik referensi = **E-Wallet** di ALIGO (4 penyedia).
2. **Key vs label tidak cocok:** filter berkey `streaming` kini berlabel "E-Wallet" (admin mengganti label). Apa pun yang memetakan ikon/tautan berdasarkan `key` bisa salah bila admin mengubah lagi. Detailnya di Bagian 15 dan risiko R-1.
3. Filter ditentukan **admin** lewat tabel `catalog_filters` (`catalog_filter_id` di `service_categories`), bukan lagi `config/catalog_groups.php`. Catatan memori lama sudah gua koreksi.
4. Halaman beranda memuat 18 kartu per halaman (`CATALOG_PAGE_SIZE`) lalu "Tampilkan lainnya": 30 dari 48 game tersembunyi di DOM awal.

### 14.1 Aturan "aktif dan tersedia" yang harus dipakai ulang tanpa diubah
Seluruhnya sudah ada; dashboard **harus memanggil kode yang sama**, tidak menyalin ulang:

| Lapisan | Aturan | Lokasi |
|---|---|---|
| Kategori tampil di katalog | `is_active = true`; id tidak di `config('vipayment.not_sellable')`; nama tidak mengandung "vilog"; punya minimal satu layanan `listable()` | `ServiceCategory::scopeStorefront()` |
| Filter/tab tampil | filter `is_active`; filter fallback selalu ada sebagai bucket tetapi tidak dirender bila kosong | `catalogTabs()` + `CatalogFilter` |
| Halaman produk | 404 bila `!is_active`, `is_blocked_from_sale` (daftar `not_sellable` atau pola "via login"), atau tidak ada layanan `listable()` | `StorefrontController::product()` |
| Nominal | layanan `listable()`; yang habis tampil "Habis" dan tidak bisa dipilih; harga & Flash Sale dari `purchasePayload()` | `purchasePayload()`, `nominalGroups()` |
| Cek ID, checkout | throttle dan validasi di `checkId()` dan `CheckoutController::store()` | tidak diubah |

Kesimpulan: **tidak perlu aturan filter baru**; satu-satunya yang perlu dipastikan adalah tidak ada jalur dashboard yang menampilkan kategori/produk tanpa melewati `scopeStorefront()` dan tanpa pemeriksaan 404 yang sama.

## 15. Rekomendasi kategori dashboard (berdasarkan data, bukan daftar referensi)

**Prinsip:** kategori dashboard = filter katalog **aktif** yang punya minimal satu kategori storefront, dibaca dinamis dari `catalogTabs()` (urutan `sort_order` admin). Tidak ada daftar yang ditulis tangan; bila admin menambah/menyembunyikan filter, dashboard ikut.

Untuk snapshot sekarang, dashboard menampilkan **5 tile**:

| Urutan | Tile | Isi | Perilaku saat diketuk | Ikon (Bagian 17) |
|---|---|---|---|---|
| 1 | **Game** | 48 judul | Katalog game (grid + pencarian + "Populer") | gamepad |
| 2 | **Voucher** | 9 | Katalog voucher | ticket |
| 3 | **E-Wallet** | 4 (DANA, GoPay, LinkAja, OVO) | Katalog kecil (4 tile) | wallet |
| 4 | **Paket Internet** | 7 operator | Katalog operator | signal/wifi |
| 5 | **Token PLN** | 1 | **Langsung ke form beli** (hanya satu kategori; hindari halaman katalog berisi satu tile) | bolt |

Aturan perilaku:
- **Tile hanya muncul bila isinya ≥1.** Tab kosong tidak dirender (perilaku `catalogTabs()` yang sama).
- **Satu kategori saja → lompat langsung ke form beli.** Dengan data sekarang berlaku untuk Token PLN.
- **Jumlah di tile** ("48 game") membantu orientasi; bukan klaim stok.
- **Jangan menambah** kategori fiktif "Pulsa", "Streaming", "Sosial Media". Bila nanti produknya benar-benar ada dan dipetakan admin, tile muncul sendiri.
- **Label mengikuti label filter admin** (bukan key). Ikon dipilih lewat peta `key → ikon` dengan **fallback ikon generik** agar filter baru tidak rusak; peta ditinjau saat key/label berubah (R-1).

## 16. Alur order di dashboard (pengganti Bagian 5.2)

```
Dashboard (/dashboard)
  ├─ Grid kategori (5 tile dinamis) ─► Katalog kategori ─► Form beli ─► POST /checkout ─► /pembayaran/{ref}
  │      /dashboard/order/{filterKey}       /dashboard/order/{filterKey}/{slug}      (tidak diubah)
  └─ "Beli lagi" / "Bayar" dari riwayat ─────────────────────────────────────────────────┘
```

**Layar 1 — Dashboard (awal setelah login).** Susunan atas ke bawah: sapaan singkat; **grid kategori** (isi utama, seperti homepage VIPReseller); strip "Perlu tindakan" (pesanan menunggu pembayaran, bila ada); satu baris statistik ringkas; Transaksi terbaru. Opsional: carousel banner dari model `Banner` yang sudah ada dan strip Flash Sale (`FlashSalePricing`), keduanya data yang sudah dipakai beranda. Kolom kanan seperti "Informasi Terbaru" dapat memakai `Article::published()` yang sudah ada (tanpa fitur baru).

**Layar 2 — Katalog kategori** (pola `/order/game`, ditingkatkan):
- Tab antar-kategori (Game · Voucher · E-Wallet · Paket Internet · Token PLN) di bagian atas, sehingga pindah kategori tanpa kembali ke dashboard.
- **Kolom pencarian** (tidak ada di referensi) menyaring di tempat; daftar ≤48 per kategori, jadi cukup disaring di klien dari data yang sudah dimuat halaman.
- Seksi **"Populer"** hanya pada kategori yang punya data populer (`popularCategories()` sudah ada di beranda), lalu daftar lengkap (urut `sort_order` admin, bukan paksaan abjad).
- Tile berupa **`<a>` sungguhan** (bisa dibuka tab baru, bookmark, fokus keyboard). Memakai gambar `display_image` yang sudah ada; badge harga Flash Sale kecil seperti `category-card` sekarang.
- Tidak memuat per 18 + "Tampilkan lainnya" seperti beranda: halaman dashboard sudah di dalam konteks "mau beli", jadi tampilkan semua (≤48 tile ringan) dengan `loading="lazy"`.

**Layar 3 — Form beli.** Panel yang sama dengan halaman produk publik (`purchase-panel.js` + `#product-data`), di dalam shell dashboard; header produk ringkas; breadcrumb "Order › Game › Mobile Legends"; tombol kembali ke katalog kategori. Kontak otomatis dari akun. Setelah checkout → `/pembayaran/{ref}` seperti sekarang.

**Route (halaman saja):**
| Route | Fungsi | Catatan |
|---|---|---|
| `GET /dashboard` | Dashboard + grid kategori | sudah ada, isi diubah |
| `GET /dashboard/order/{filterKey}` | Katalog kategori | 404 bila filter tidak aktif/kosong; satu kategori → redirect ke form |
| `GET /dashboard/order/{filterKey}/{category:slug}` | Form beli | `filterKey` hanya untuk breadcrumb; bila tidak cocok → redirect ke yang benar; aturan 404 produk disalin persis |
| `POST /checkout`, `/produk/{slug}/cek-id`, `/pembayaran/*` | tidak diubah | |

## 17. Ikon & aset

**Kondisi:** ikon sistem ALIGO = path SVG stroke 24px di `config('storefront.icons')` (bolt, wallet, receipt, grid, user, coins, dll.) lewat `<x-ag-icon>`. Tersedia: `bolt`, `wallet`, `coins`, `grid`, `receipt`, `tag`, `news`, `trophy`, `calculator`. **Belum ada:** `gamepad`, `ticket`, `signal/wifi`.

**Rekomendasi (identitas ALIGO, gaya mendekati referensi: ikon dalam bulatan/kotak berwarna):**
- **Tile kategori:** kotak membulat 56px (mobile) / 64px (desktop), radius 18px, latar gradient lembut satu warna (nada 18-28% opasitas di atas navy `#14263a`), ikon stroke 28px berwarna terang. Beda dari referensi: tidak ungu, tidak 3D; konsisten dengan palet ALIGO dan gaya ikon yang sudah dipakai di navbar/sidebar.
- **Warna per kategori** (dari token ALIGO, bukan hex baru):
  | Kategori | Ikon | Aksen |
  |---|---|---|
  | Game | gamepad | biru `--ag-blue` |
  | Voucher | ticket | kuning `#f1b715` |
  | E-Wallet | wallet (sudah ada) | lime `--ag-lime` |
  | Paket Internet | signal/wifi | cyan |
  | Token PLN | bolt (sudah ada) | jingga/kuning hangat |
  | Fallback (filter baru) | grid (sudah ada) | netral |
- **Tambahan ikon:** 3 path baru (`gamepad-2`, `ticket`, `wifi`/`signal`) bergaya sama (24px, stroke 2, round). Sumber yang disarankan: set ikon open-source berlisensi permisif (Lucide, ISC) atau digambar sendiri; wajib cek lisensi/atribusi sebelum implementasi. Ditambahkan ke `config/storefront.icons` (tanpa font ikon baru, tanpa request tambahan; lolos CSP).
- **Gambar produk di tile katalog:** memakai `display_image`/thumb yang sudah ada (R2, `image.aligo.id`), bukan art dari VIPReseller. Rasio karya ALIGO portrait 4:6 (`config/media.service_category`); jangan dipaksa persegi (akan terpotong). Untuk grid padat, pakai kartu portrait kecil (±120-150px lebar).
- **Aset yang tidak boleh dipakai:** semua ikon/banner/logo VIPReseller/VIPayment.
- Tile Token PLN/E-Wallet yang gambarnya mungkin logo penyedia: cek apakah `display_image` terbaca baik di ukuran kecil; bila tidak, pakai ikon kategori sebagai fallback.

## 18. Desktop & mobile (katalog)

**Desktop ≥1024px (sidebar 248px + konten):**
- Grid kategori dashboard: 5 tile dalam satu baris (kartu 1/5 lebar), bukan kolom sempit terpusat seperti referensi.
- Katalog: 6 kolom kartu portrait (±140px) pada konten ±1100px; pencarian melebar di atas; tab kategori sticky di bawah topbar.
- Form beli: dua kolom (form + ringkasan sticky), seperti Bagian 5.3.

**Tablet 768-1023px:** sidebar jadi rail ikon; katalog 4 kolom.

**Mobile <768px:**
- Grid kategori 2 kolom (bukan 4 seperti referensi, agar label tidak terpotong: "Paket Internet" harus utuh) atau 3 kolom dengan label 2 baris; target sentuh ≥44px.
- Katalog 3 kolom (±110px) dengan nama maks 2 baris; tab kategori sebagai strip scroll horizontal dengan fade di tepi.
- Bottom bar: Dashboard · **Order (tengah)** · Transaksi · Profil; hamburger/drawer berisi sisa menu. Ini sejajar pola referensi (aksi utama di tengah), tetapi aksinya "Order", bukan "Deposit".
- Bar CTA sticky di form beli menggantikan bottom bar; FAB asisten digeser agar tidak menimpa CTA.

## 19. Pemetaan fitur yang bisa dipakai ulang

| Kebutuhan | Dipakai ulang | Perubahan yang diperlukan |
|---|---|---|
| Daftar kategori aktif & tab | `StorefrontController::catalogTabs()`, `CatalogFilter`, `ServiceCategory::storefront()` | Ekstrak ke service bersama (refactor tanpa ubah perilaku); beranda tetap memanggil yang sama |
| Kartu katalog | `store/partials/category-card.blade.php` | Varian ringkas (CSS) atau parameter ukuran |
| Pencarian | Indeks `GET /katalog/cari` (`storefront.search`) | Dashboard menyaring di klien dari data halaman; bila memakai indeks, tautan `url` menunjuk `/produk/…` sehingga perlu penulisan ulang ke `/dashboard/order/…` (atau endpoint dashboard baru, read-only; keputusan) |
| Populer | `popularCategories()` | Hanya dipanggil dari controller dashboard |
| Banner, artikel, Flash Sale | `Banner`, `Article`, `FlashSalePricing` | Opsional untuk beranda dashboard |
| Payload panel beli | `purchasePayload()` dkk. | Ekstrak ke service bersama (Bagian 5.3); snapshot test |
| UI panel beli | `purchase-panel.js`, partial yang diekstrak dari `product.blade.php`, CSS `pp-*` | Variabel offset shell (Bagian 5.3); JS tidak diubah |
| Cek ID | `POST /produk/{slug}/cek-id` | Tidak diubah |
| Checkout & pembayaran | `POST /checkout`, `/pembayaran/*`, `OrderService`, webhook | **Tidak disentuh** |
| Riwayat/Laporan/Profil | `Store\DashboardController` | Masuk shell baru |
| Ikon | `config('storefront.icons')`, `<x-ag-icon>` | +3 ikon |

## 20. Risiko, tahapan, pengujian, dan rekomendasi final (Revisi 2)

### Risiko
- **R-1 Key vs label filter.** `streaming` berlabel "E-Wallet". Mitigasi: label selalu diambil dari DB; ikon lewat peta `key` dengan fallback `grid`; uji dengan filter yang diganti label. Opsi bersih (butuh DB, jangan sekarang): kolom `icon` di `catalog_filters`.
- **R-2 Dua jalur yang bisa menyimpang.** Bila dashboard menyalin logika filter, katalog dashboard bisa menampilkan produk yang tidak tampil di storefront. Mitigasi: satu service bersama, uji paritas (daftar slug dashboard = daftar slug beranda untuk setiap filter).
- **R-3 Cache indeks 10 menit.** Pencarian/daftar dari indeks bisa sedikit basi; produk yang baru dinonaktifkan tetap dilindungi 404 di halaman produk. Dashboard sebaiknya membaca daftar dari query langsung (bukan cache indeks) atau menerima kebasian yang sama dengan beranda; tentukan.
- **R-4 Gambar portrait di grid padat.** Pastikan nama tidak terpotong dan thumb cukup tajam; ukur LCP/ukuran gambar untuk 48 tile.
- **R-5 Ekstraksi payload & offset CSS** (Bagian 5.4) tetap risiko utama order.
- **R-6 Halaman pembayaran di luar shell dashboard** (Bagian 4.2) diterima untuk tahap awal.
- **R-7 Data production** hanya dibaca lewat endpoint publik pada 2026-10-14; jumlah dan nama dapat berubah (sync provider, admin). Tidak ada angka di kode yang boleh di-hardcode.

### Tahapan implementasi (menggantikan Bagian 11)
0. **Perbaikan aman:** hapus menu 404 (`mutation`, `affiliate`) dari `account_menu`.
1. **Shell dashboard** (layout, sidebar, drawer, bottom bar) + adaptasi Ringkasan/Riwayat/Laporan/Profil.
2. **Card & tabel** (Bagian 8) dan tautan Bayar/Detail.
3. **Layanan bersama:** ekstrak katalog (kategori+filter) dan `purchasePayload`; uji snapshot + uji paritas dengan beranda. Tanpa perubahan perilaku.
4. **Grid kategori di dashboard + katalog kategori** (route `/dashboard/order/{filterKey}`), ikon baru, pencarian, populer.
5. **Form beli di shell** (`/dashboard/order/{filterKey}/{slug}`), offset CSS, kembali ke katalog.
6. **Avatar** (Bagian 9) dan **redirect login → dashboard**, polish aksesibilitas, build `dist`.

Satu commit per tahap.

### Skenario pengujian tambahan
- **Paritas katalog:** untuk setiap filter, set slug di dashboard = set slug di beranda (fixture dan production-like); kategori vilog, `not_sellable`, nonaktif, dan tanpa layanan listable **tidak muncul** dan URL langsungnya 404 di dashboard maupun publik.
- **Dinamis:** nonaktifkan satu filter → tile hilang; filter kosong → tidak dirender; satu kategori → redirect ke form; filter baru tanpa peta ikon → ikon fallback; ganti label filter → label ikut.
- **Katalog:** 48 tile (Game) dan 1 tile (PLN) tampil benar; pencarian (huruf besar/kecil, spasi, tanpa hasil → empty state); tab kategori; tile bisa dibuka tab baru; fokus keyboard.
- **Order end-to-end** untuk satu produk tiap kategori (Game dengan zone, Voucher, E-Wallet, Paket Internet, PLN) di staging: harga sama dengan halaman publik, transaksi tertaut `customer_id`.
- **Tamu tidak berubah:** semua alur tamu (beranda → produk → checkout → pembayaran) identik sebelum/sesudah.
- **Responsif:** 1440/1280/1024/768/390/320; label tile tidak terpotong; tidak ada scroll horizontal; bottom bar vs CTA vs FAB tidak saling menimpa.

### Rekomendasi final (Revisi 2)
1. Dashboard login = **app shell dengan sidebar**; beranda dashboard menampilkan **grid kategori dinamis** (saat ini **Game 48 · Voucher 9 · E-Wallet 4 · Paket Internet 7 · Token PLN 1**, bukan daftar referensi) di atas ringkasan akun.
2. **Katalog per kategori** dengan tab antar-kategori, pencarian, "Populer", dan tile `<a>` sungguhan; satu-kategori lompat langsung ke form.
3. **Form beli** memakai ulang panel, payload, aturan aktif, `POST /checkout`, dan `/pembayaran/*` yang ada, tanpa mengubah satu pun.
4. **Ikon** gaya stroke ALIGO dalam kotak berwarna (3 ikon baru), **tanpa aset VIPReseller**.
5. Tamu tetap persis seperti sekarang.

### Keputusan yang perlu persetujuan (tambahan)
1. Setuju alur kategori → katalog → form dengan route `/dashboard/order/{filterKey}[/{slug}]`?
2. Katalog dashboard menampilkan semua tile sekaligus (tanpa "Tampilkan lainnya")?
3. Sumber daftar: query langsung lewat service bersama (disarankan) atau indeks cache `/katalog/cari`?
4. Beranda dashboard menyertakan banner/Flash Sale/artikel (opsional) atau hanya kategori + ringkasan?
5. Ikon baru: gambar sendiri atau set ikon berlisensi permisif (Lucide)?
6. Peta ikon lewat `key` + fallback (tanpa DB), atau tambah kolom `icon` di `catalog_filters` kelak?
7. Plus 8 keputusan lama di Bagian "Rekomendasi final" sebelumnya.

---

# REVISI 3 (2026-10-14): Banner + Panel Informasi mengikuti referensi VIPReseller

> Revisi ini menambah Bagian 21-26 dan **menggantikan "Layar 1 — Dashboard" di Bagian 16** serta tahap 4 di Bagian 20. Hanya berlaku untuk dashboard user login. Storefront publik, alur order tamu, `POST /checkout`, dan `/pembayaran/*` tidak berubah. Tetap audit saja: tidak ada kode/DB yang diubah, tidak ada commit/push, `/var/www/kawaltransaksi` tidak disentuh. Screenshot baru: `docs/audit-dashboard-user-assets/11` (referensi, panel informasi) dan `12` (banner ALIGO production).

## 21. Anatomi aktual homepage VIPReseller (diukur langsung di Chrome, 1536px)

Area konten: x=277, lebar 1227px, di kanan sidebar ±260px.

| Elemen | Hasil pengukuran |
|---|---|
| Susunan | **Dua kolom sama lebar**: kiri 586px, kanan 586px, celah ±27px, mulai y≈132 |
| Banner (kiri) | **586 × 229px**, rasio ≈ **2,56 : 1**, sudut membulat, carousel **3 slide** dengan garis indikator di dalam banner |
| Kartu bawah banner (kiri) | Lebar 554px × tinggi 44px, menempel di bawah banner (sedikit lebih sempit dari banner), dua sel: Saldo · Level |
| Grid ikon (kiri, di bawah kartu) | 4 kolom × 3 baris; ikon bulat ±44px, label 13-14px di bawahnya |
| Judul panel (kanan) | "INFORMASI TERBARU" kapital kecil di kiri, tautan **"LIHAT SEMUA"** di kanan, sejajar tepi atas banner |
| Panel informasi (kanan) | Kartu putih **586 × 625px**; tinggi panel ≈ tinggi kolom kiri (banner+kartu+grid), sehingga kedua kolom berakhir hampir sejajar |
| Perilaku panel | Isi **bisa di-scroll di dalam kartu**: tinggi konten 935px dalam kotak 625px (**±1,5× tinggi kotak**), scrollbar tipis di dalam kartu |
| Isi panel | **4 entri** (NEWS, INFO, INFO, UPDATE), dipisah garis tipis; total ±144 kata / ±920 karakter |
| Struktur satu entri | Badge pil berwarna (NEWS/INFO/UPDATE) → tanggal + jam WIB kecil abu-abu → judul tebal (diawali emoji) → 1-3 paragraf pendek atau daftar bullet → opsional tautan |
| Kepadatan | Panjang entri **16, 38, 46, 47 kata**; font 14px, line-height 23px; jarak antar-paragraf ±12-16px, antar-entri ±24px dengan garis pemisah |
| Mobile | Satu kolom: banner → kartu Saldo/Level → grid ikon 4 kolom → "Informasi Terbaru" (panel di bawah grid) |

Poin yang akan diikuti: **dua kolom sama lebar, rasio banner ≈ 2,5:1, panel setinggi kolom kiri dengan scroll internal, ≥4 entri berbadge dengan tanggal, 16-47 kata per entri, tautan "Lihat semua"**. Yang tidak diikuti: warna ungu, tipografi, gradient ikon 3D, bentuk bulatan ikon identik, emoji sebagai satu-satunya penanda, nama/isi/branding VIPayment.

Catatan kecil: banner production ALIGO sekarang 1200×471 di beranda (rasio ≈ 2,55:1) dan sumber aslinya 1974×797 (≈2,48:1, `config/media.banner`). Rasionya hampir sama dengan referensi, jadi **banner admin yang sudah ada bisa dipakai tanpa dipotong**.

## 22. Rancangan beranda dashboard (menggantikan Layar 1, Bagian 16)

Urutan sesuai permintaan: **banner + panel informasi dulu, lalu kategori produk**.

```
Dashboard (≥1024px, konten ±1100-1200px di kanan sidebar 248px)
┌─────────────────────────────┬──────────────────────────────┐
│ [Banner carousel 2,5:1]      │ INFORMASI TERBARU  LIHAT SEMUA│
│  (Banner admin, apa adanya)  │ ┌──────────────────────────┐ │
│ ┌─────────────────────────┐ │ │ [PENTING] ...            │ │
│ │ Pesanan aktif | Total   │ │ │ ───────────────────────  │ │
│ │ belanja (kartu ringkas) │ │ │ [PROMO] ...              │ │
│ └─────────────────────────┘ │ │ ───────────────────────  │ │
│ Perlu tindakan (bila ada)    │ │ [INFO] ... (scroll di    │ │
│                             │ │  dalam kartu, ≥4 entri)  │ │
└─────────────────────────────┴──────────────────────────────┘
Kategori produk  (5 tile dinamis: Game 48 · Voucher 9 · E-Wallet 4 · Paket Internet 7 · Token PLN 1)
Transaksi terbaru
```

Aturan proporsi (mengikuti referensi):
- Dua kolom **50/50** dengan celah 24-28px; tinggi panel informasi **disamakan dengan kolom kiri** (CSS grid `align-items: stretch` + `min-height: 0` + `overflow-y: auto` di dalam kartu panel), sehingga kedua kolom berakhir sejajar.
- Banner: rasio mengikuti aset admin (≈2,5:1), `border-radius` 14px (token ALIGO), tidak dipotong; indikator/panah hanya bila slide >1 (produksi sekarang 1 banner; `hero-carousel.js` sudah mengabaikan satu slide).
- Kartu di bawah banner **bukan Saldo/Level** (ALIGO tidak punya saldo atau level). Diganti dua angka nyata dari data akun: **Pesanan aktif** (menunggu bayar + diproses) dan **Total belanja** (transaksi lunas), memakai query yang sudah ada di `DashboardController::index()`; tidak ada angka baru yang dikarang.
- **Kategori produk dipindahkan ke bawah baris banner+informasi, selebar penuh** (di referensi kategori berada di kolom kiri). Itu sesuai permintaan "setelah panel banner dan informasi"; dengan 5 tile, satu baris penuh lebih rapi daripada 4+1 di kolom 586px.
- Grid kategori: 5 kolom desktop (otomatis menyesuaikan jumlah tile), 3 kolom tablet, **2-3 kolom mobile** (label "Paket Internet" harus utuh, tidak terpotong seperti referensi).

### Mobile
Satu kolom: banner → kartu ringkas → **panel informasi dengan tinggi maksimum ±360px dan scroll internal** → kategori produk → transaksi terbaru. Panel tidak dipotong menjadi 2-3 entri; ia tetap memuat semua entri, hanya tingginya dibatasi agar kategori tetap terjangkau tanpa scroll panjang. *(Alternatif untuk diputuskan: kategori lebih dulu di mobile karena aksi utama adalah order; lihat keputusan 2.)*

## 23. Isi panel informasi: hanya informasi yang benar

**Prinsip:** setiap entri harus punya **sumber data nyata** dan **kondisi tampil**. Tidak ada promo, harga, jam layanan, atau klaim yang ditulis tangan di Blade tanpa persetujuan pemilik. Entri tanpa sumber tidak dibuat. Panjang dan struktur mengikuti referensi (≥4 entri, 16-47 kata per entri, badge, tanggal, judul, 1-3 baris).

### 23.1 Sumber yang sudah ada di ALIGO (diverifikasi di kode/production)

| # | Entri | Badge | Sumber data | Kondisi tampil | Tanggal |
|---|---|---|---|---|---|
| 1 | **Pesanan menunggu pembayaran** ("Kamu punya N pesanan menunggu pembayaran. [Lihat/Bayar]") | PENTING | transaksi milik user, status `unpaid` (query yang sudah ada) | hanya bila N>0 | waktu transaksi tertua yang belum dibayar |
| 2 | **Flash Sale berjalan** (nama kategori + harga promo + batas waktu dari data) | PROMO | `FlashSalePricing::homepageItems()` / `bestByCategory()` (data dan harga yang sama dengan beranda publik) | hanya bila ada item Flash Sale aktif; saat snapshot production: **tidak ada**, jadi entri tidak tampil | `ends_at` sebenarnya |
| 3 | **Metode pembayaran yang tersedia saat ini** (daftar kanal aktif: QRIS, e-wallet, virtual account, minimarket, transfer manual sesuai pengaturan) | INFO | `PaymentSetting` (kanal `*_enabled`) dan konfigurasi gateway yang sama dengan halaman produk | selalu, daftar mengikuti pengaturan admin | "Saat ini" (bukan tanggal buatan) |
| 4 | **Bantuan & kontak** (WhatsApp admin, email, Instagram) | INFO | `config('storefront.whatsapp')`, `email`, `instagram` | selalu | "Saat ini" |
| 5 | **Cek status pesanan & refund** (cara cek di Riwayat Transaksi + tautan ke halaman Refund Policy/FAQ yang sudah ada) | INFO | tautan ke `/refund-policy`, `/faq`; teks ringkas disetujui pemilik, berdasar isi halaman tersebut | selalu | "Saat ini" |
| 6-9 | **Berita/artikel terbaru** (3-4 artikel: judul, 1 kalimat dari `excerpt`, tanggal terbit) | BERITA | `Article::published()->latestPublished()` (production: ≥12 artikel terbit, terbaru 6 Okt 2026, topik esports/gaming) | selalu bila ada artikel | `published_at` sebenarnya |
| + | **Pengumuman layanan** (mis. perubahan layanan, gangguan) | INFO/PENTING | `Article` berkategori khusus (kolom `category` bebas, max 60 karakter; admin dapat membuat kategori "Pengumuman" **tanpa perubahan database**) | hanya bila admin menerbitkan | `published_at` |

Ringkas: dengan entri 1-5 + 3-4 artikel, panel biasanya berisi **±6-9 entri** (≥4 selalu terpenuhi: entri 3, 4, 5 + artikel), cukup untuk meniru kepadatan referensi (±150-250 kata, tinggi konten ≈1,3-1,6× tinggi kotak sehingga scroll internal muncul).

### 23.2 Klaim yang perlu dikonfirmasi pemilik sebelum dipakai
Frasa berikut sudah ada di situs publik (meta description, ticker, banner, tagline), tetapi **belum ada sumber data operasional** yang menjamin kebenarannya setiap saat. Untuk dashboard: **jangan diulang di panel kecuali pemilik mengonfirmasi dan menyetujui teksnya**.
- "Buka/Bantuan **24 jam**", "pesanan diproses otomatis / dalam hitungan detik", "**legal 100%**" (di gambar banner), "termurah".
- Estimasi waktu proses refund, jam operasional admin WhatsApp.
- Perbandingan harga dengan penyedia lain (hasil audit harga terpisah **tidak** dipakai di panel).

Bila pemilik menyetujui klaim tertentu, simpan sebagai teks yang disetujui di satu tempat (config/lang), bukan tersebar di Blade, dengan tanggal terakhir diverifikasi.

### 23.3 Opsi tahap lanjut (butuh persetujuan, mengubah DB)
Referensi memuat pengumuman operasional yang ditulis admin (mis. nomor admin pindah, nama kategori berubah). ALIGO tidak punya modul pengumuman. Dua jalur:
- **Tanpa DB (disarankan dulu):** admin menulis pengumuman sebagai `Article` berkategori "Pengumuman" lewat panel admin yang sudah ada; panel memprioritaskan kategori itu di urutan atas.
- **Dengan DB (opsional):** tabel `announcements` (judul, isi pendek, tipe/badge, tanggal tampil/kedaluwarsa, aktif) + CRUD admin. Lebih rapi tetapi merupakan fitur baru, tidak masuk tahap ini kecuali disetujui.

### 23.4 Gaya entri (identitas ALIGO, struktur referensi)
- Kartu panel: latar `--ag-panel` navy, border 1px netral, radius 14px, **tanpa aksen kiri** (Bagian 8). Bukan kartu putih seperti referensi.
- Satu entri: **badge pil** (PENTING = kuning/amber, PROMO = kuning-lime, INFO = biru, BERITA = netral) dengan **ikon kecil dari set ALIGO** di dalam badge: `flame`/`tag` (promo), `info` (info), `news` (berita), `clock` (penting/menunggu), `wallet` (pembayaran), `headset`/`whatsapp` (bantuan), `receipt` (pesanan/refund). Semuanya sudah ada di `config('storefront.icons')`; tidak perlu emoji sebagai ikon. → tanggal/jam WIB 12-12.5px `--ag-muted` → judul 14.5px tebal → 1-3 baris isi 13.5-14px, line-height ±1,6 → pemisah garis tipis, jarak antar-entri 20-24px.
- Scrollbar tipis bertema gelap (`scrollbar-color`), fokus keyboard pada area scroll (`tabindex="0"`, `role="region"`, `aria-label="Informasi terbaru"`).
- Tautan dalam entri bergaya tautan ALIGO (kuning), target sentuh ≥44px pada mobile.

## 24. Ikon: konsisten dengan fungsi

- **Kategori produk** (Bagian 17): gamepad (Game), ticket (Voucher), wallet (E-Wallet), signal/wifi (Paket Internet), bolt (Token PLN), grid (cadangan). Tiga ikon baru: gamepad, ticket, signal/wifi; lainnya sudah ada.
- **Entri informasi:** memakai ikon yang sudah ada (di atas), jadi **tidak ada tambahan** untuk panel.
- **Kartu ringkas di bawah banner:** `clock` (pesanan aktif), `coins`/`wallet` (total belanja).
- Semua ikon: stroke 2, sudut membulat, 24px, `currentColor`, sama dengan navbar/sidebar ALIGO. Bukan gradient 3D, bukan aset VIPReseller.

## 25. Pemetaan file dan pemakaian ulang (tambahan)

| Kebutuhan | Dipakai ulang | Perubahan |
|---|---|---|
| Banner | `Banner` (aktif, `priority`), markup `store/home.blade.php` (`ag-banner`, `hero-carousel.js`) | Ekstrak ke partial `store.partials.hero-banner` yang dipakai beranda publik **dan** dashboard; beranda publik tidak berubah secara visual |
| Kartu ringkas | Query di `DashboardController::index()` | Hanya mengambil angka yang sudah dihitung |
| Panel informasi | `Article`, `FlashSalePricing`, `PaymentSetting`, `config('storefront')`, query transaksi user | **Service baru read-only** (mis. `DashboardInfoFeed`) yang merakit daftar entri `{badge, icon, date, title, body, link}` dari sumber di atas; satu pengujian per sumber; tidak menulis apa pun |
| Panel (UI) | `<x-ag-icon>`, token CSS | Partial `store/dashboard/partials/info-panel.blade.php` + CSS di `dashboard.css` |
| Kategori | Bagian 15-16 | Tidak berubah |
| Aset | `public/assets/images/*` | Tidak ada gambar baru untuk panel |

File baru/ubah tambahan: `app/Support/DashboardInfoFeed.php` (atau `app/Services/...`), `store/partials/hero-banner.blade.php`, `store/dashboard/partials/info-panel.blade.php`, `store/dashboard/partials/summary-card.blade.php`, `store/dashboard/index.blade.php`, `dashboard.css`, `Store\DashboardController::index()` (menambah data feed), bila disetujui `config/dashboard.php` (teks info yang disetujui + peta ikon). **Tidak** menyentuh: `CheckoutController`, `OrderService`, payment, webhook, model transaksi, DB.

## 26. Rencana implementasi (diperbarui) dan pengujian

### Tahapan (menggantikan daftar di Bagian 20)
0. Menu 404 dihapus dari `account_menu`.
1. Shell dashboard (layout, sidebar, drawer, bottom bar) + Riwayat/Laporan/Profil.
2. Card & tabel (Bagian 8), tautan Bayar/Detail.
3. Layanan bersama: katalog/filter dan `purchasePayload`; ekstrak partial banner dari beranda (uji: beranda publik identik piksel-per-piksel/DOM).
4. **Beranda dashboard:** baris banner + panel informasi (`DashboardInfoFeed`), kartu ringkas, lalu **grid kategori dinamis** (Bagian 15), responsif.
5. Katalog kategori + form beli di shell (Bagian 16, layar 2-3).
6. Avatar, redirect login → dashboard, aksesibilitas, build `dist`.

Satu commit per tahap.

### Skenario pengujian khusus fitur ini
- **Proporsi:** pada viewport konten 1100-1200px, dua kolom sama lebar, tinggi panel = tinggi kolom kiri (selisih ≤2px), panel scroll internal; kolom berakhir sejajar. Pada 1024px dan di bawahnya perilaku turun ke satu kolom tanpa tumpang tindih.
- **Banner:** 0, 1, dan 3 banner aktif (0 → blok disembunyikan, tidak ada kotak kosong; 1 → tanpa indikator; 3 → autoplay, jeda saat fokus/hover, `prefers-reduced-motion`); gambar tidak terpotong.
- **Panel informasi (isi benar):**
  - Entri 1 hanya ada bila user punya pesanan `unpaid`; jumlah = hitungan di Riwayat.
  - Entri 2 hanya ada bila ada Flash Sale aktif; harga/waktu = persis beranda publik; berakhir/habis → hilang.
  - Entri 3 mengikuti `PaymentSetting` (nonaktifkan satu kanal di staging → hilang dari daftar).
  - Artikel: hanya `Article::published()` (draf/terjadwal masa depan tidak muncul); judul panjang terpotong rapi.
  - Tidak ada tanggal untuk entri yang tidak punya tanggal sungguhan; tidak ada teks promo/harga hard-coded di Blade (cari di hasil render).
  - Minimal 4 entri tampil pada akun baru tanpa pesanan dan tanpa Flash Sale (entri 3, 4, 5 + artikel).
- **Kepadatan:** tiap entri 16-47 kata (kecuali judul-artikel + 1 kalimat), panel memuat ≥1,3× tinggi kotak sehingga scroll muncul pada data uji; bila konten sedikit, tinggi kotak tetap konsisten (tidak mengecil jadi 2-3 baris).
- **Aksesibilitas:** area scroll dapat difokus keyboard dan dibaca pembaca layar (`role="region"` + `aria-label`); badge tidak hanya warna (ada teks + ikon); kontras ≥4.5:1 di latar navy.
- **Tamu tidak berubah:** `/` (publik) tetap identik; `/dashboard` untuk tamu → `/masuk`; checkout tamu dan `/pembayaran/*` tidak berubah.
- **Regresi:** `php artisan test`, tidak ada query baru yang menulis, jumlah query beranda dashboard dicatat (target: tidak ada N+1; feed dapat di-cache pendek untuk bagian non-personal).

### Risiko tambahan
- **R-8 Klaim tak terverifikasi** di panel (24 jam, "legal 100%"): dicegah dengan aturan 23.2.
- **R-9 Konten panel monoton** bila admin tidak menerbitkan pengumuman/artikel: entri sistem (3-5) menjamin minimal 4 entri; tidak diisi teks karangan.
- **R-10 Tinggi panel sama dengan kolom kiri** bergantung isi kolom kiri; gunakan batas tinggi minimum/maksimum agar tidak melar atau menciut ekstrem.
- **R-11 Ekstraksi partial banner** dari `store/home.blade.php`: risiko regresi beranda publik; mitigasi dengan uji snapshot DOM beranda sebelum/sesudah.
- **R-12 Cache:** feed bagian non-personal (artikel/pembayaran) boleh di-cache singkat; bagian personal (pesanan user) dan Flash Sale tidak di-cache lintas user.

### Rekomendasi final (Revisi 3)
1. Beranda dashboard = **banner (2,5:1) kiri + panel "Informasi Terbaru" kanan, dua kolom sama lebar dengan tinggi sejajar dan scroll internal**, lalu **kategori produk dinamis** (saat ini 5), lalu transaksi terbaru, mengikuti referensi untuk struktur dan proporsi, dengan warna, tipografi, ikon, dan branding ALIGO.
2. Panel informasi berisi **≥4 entri** (target 6-9) dari **sumber data nyata** (pesanan user, Flash Sale aktif, kanal pembayaran aktif, kontak, kebijakan, artikel/pengumuman). **Tidak ada** promo, harga, atau klaim buatan; klaim "24 jam" dan sejenisnya hanya dengan persetujuan pemilik.
3. Hanya dashboard login yang berubah; storefront publik dan order tamu tidak disentuh.

### Keputusan yang perlu persetujuan (tambahan)
1. Setuju kartu di bawah banner diisi "Pesanan aktif" dan "Total belanja" (bukan Saldo/Level)?
2. Mobile: urutan banner → info → kategori (sesuai permintaan, panel dibatasi ±360px) atau kategori lebih dulu?
3. Pengumuman operasional: lewat `Article` berkategori "Pengumuman" (tanpa DB, disarankan) atau tabel `announcements` baru nanti?
4. Teks entri 4-5 (bantuan, cek status/refund) ditulis dan disetujui pemilik; apakah klaim "24 jam" boleh dipakai di dashboard, atau dihilangkan?
5. Berapa artikel di panel (disarankan 3-4) dan apakah topik esports/gaming relevan untuk pelanggan top up, atau hanya kategori tertentu?
6. Ekstrak partial banner dari beranda publik (dengan uji snapshot) disetujui?


---

# IMPLEMENTASI — hasil dan catatan (2026-10-14)

> Status: **belum ada commit/push**. Semua perubahan ada di working tree (lihat `git status --short` di bagian 6). `/var/www/kawaltransaksi` tidak disentuh. Checkout, pembayaran, fulfillment, webhook, dan model transaksi **tidak diubah**.

## 1. Status per tahap

| Tahap | Status | Isi utama | Dijaga tes |
|---|---|---|---|
| 0 | Selesai | Menu 404 (`/dashboard/mutation`, `/dashboard/affiliate`) dihapus. Menu akun navbar kini dari satu sumber `config/dashboard.php` lewat `App\Support\DashboardNav`; `config/storefront.php` tidak lagi punya `account_menu`. | `StorefrontAccountMenuTest` |
| 1 | Selesai | Shell dashboard terpisah: `layouts/dashboard` (sidebar, rail ikon, topbar, drawer mobile, bottom bar 5 tab), `partials/nav`, `public/assets/css/dashboard.css`, `js/dashboard-shell.js` (fokus drawer). Halaman publik tetap `layouts/app`. | `CustomerDashboardShellTest` |
| 2 | Selesai | Kartu/tabel/stat/empty state satu bahasa (border 1px netral, tanpa garis aksen kiri). Daftar transaksi: tabel (≥940px lebar wadah, container query) / kartu (lebih sempit). `CustomerOrderStatus::needsPayment()` dan `iconFor()` ditambah. | `CustomerDashboardTransactionsTest` |
| 3 | Selesai | Pemakaian ulang logika: method `catalogTabs()`, `popularCategories()`, `purchasePayload()` jadi `protected`, plus `sellableServices()` (aturan 404 produk) diekstrak dari `StorefrontController::product()`. Partial `store/partials/hero-banner` diekstrak dari beranda publik. | `HeroBannerPartialTest` + bukti identik (bagian 2) |
| 4 | Selesai | Beranda dashboard: banner, ringkasan akun, kategori produk dinamis (`DashboardCategoryTiles`), Informasi Terbaru (`DashboardInfoFeed`), transaksi terbaru. | `CustomerDashboardHomeTest` |
| 5 | Selesai | Order dari dashboard: `/dashboard/order`, `/dashboard/order/{filterKey}`, `/dashboard/order/{filterKey}/{slug}` (`DashboardOrderController`), katalog kompak + pencarian klien (`dashboard-catalog.js`). Checkout tetap `POST /checkout`. | `CustomerDashboardOrderTest`, `Payment/DashboardOrderParityTest` |
| 6 | Selesai sebagian | Avatar maskot, redirect login → dashboard, tombol "Dashboard" di navbar publik, polish aksesibilitas/target sentuh, build `dist`. Pilihan avatar oleh user (kolom DB) **tidak** dikerjakan. | `CustomerAvatarTest`, `CustomerLoginRedirectTest` |

Tambahan di luar nomor tahap: Riwayat Transaksi bergaya referensi VIPReseller (`history.blade.php`, `transaction-table.blade.php`, `CustomerTransactionDetail`, `js/dashboard-history.js`) dan audit responsif.

## 2. Penyimpangan / penyesuaian dari rencana audit

| Rencana audit | Yang dikerjakan | Alasan |
|---|---|---|
| Sidebar penuh ≥1024px (Bagian 6) | Sidebar penuh **mulai 1280px**; rail ikon 72px di 768–1279px; drawer + bottom bar <768px | Halaman order dua kolom di viewport ≥1024px butuh lebar konten cukup; dengan sidebar 248px di 1024–1279px form terlalu sempit |
| Service/trait bersama untuk katalog & payload (Bagian 5.3) | `DashboardController` dan `DashboardOrderController` **mewarisi `StorefrontController`** dan memakai method `protected` | Perubahan paling kecil dan tanpa menyalin logika; semua tes lama yang memanggil method itu lewat Reflection tetap berlaku. Konsekuensi: kedua controller ikut mewarisi action publik induk (tidak diroute) |
| Ekstrak partial panel beli dari `product.blade.php` | Seluruh isi halaman (hero + `#product-data` + panel beli) diekstrak ke `store/partials/product-detail`, dipakai halaman publik **dan** dashboard. Dibuat sebagai partial bersama, bukan salinan | Permintaan: detail produk dashboard harus sama persis dengan guest. Bukti: HTML publik `/produk/{slug}` versi HEAD vs sesudah ekstraksi **identik** (ternormalisasi) untuk 3 jenis produk; di tes `CustomerDashboardOrderTest` fragmen dashboard = fragmen publik + satu `</div>` pembungkus |
| Partial banner | `hero-banner` diekstrak; HTML identik dengan versi inline HEAD untuk 0/1/3 banner | Satu markup untuk beranda publik dan dashboard |
| Route order | Hanya 3 route GET baru; **tidak ada route POST baru** di bawah `/dashboard` | Tes `DashboardOrderParityTest` memastikan itu; alur guest vs login terbukti sama dari checkout sampai callback lunas (order ke provider tepat sekali walau callback ganda) |
| Urutan beranda | Banner + ringkasan akun → Kategori produk → Informasi Terbaru dan Transaksi terbaru (berdampingan di desktop, bertumpuk di mobile) | Permintaan terbaru; DOM berurutan sama di semua ukuran, `grid-template-areas` hanya mengatur desktop |
| Informasi Terbaru dari data nyata saja | Entri **statis** dari isi FAQ/Refund Policy yang sudah terbit (panduan top up, cek ID, keamanan, sudah bayar belum masuk, refund, kontak) + entri **dinamis** (pesanan belum dibayar, pengumuman/artikel, metode pembayaran aktif, katalog, flash sale bila aktif, artikel relevan). Kontak admin dari `config('storefront')`, divalidasi (format +62, tautan `wa.me`, email) dan **dihilangkan** bila tidak valid | Permintaan: konten statis relevan. Klaim "aktif 24 jam" tidak dipakai di panel |
| Warna | Palet status semantik `--st-success/warning/info/danger/neutral` di `dashboard.css`; kuning merek `#f1b715` hanya untuk aksi/penanda aktif/promo; badge publik (`.ag-badge--*`) di-override hanya di dalam dashboard; tile kategori satu warna netral | Permintaan: satu arti per warna |
| Avatar | Maskot **"Alibot"** (sprite SVG original `public/assets/images/avatars/alibot.svg`, 8 varian, varian = `id % 8`, inisial sebagai fallback di bawah gambar), komponen `<x-ag-avatar>`, CSS `avatar.css`. Dipakai di dashboard **dan** di navbar publik untuk user login (`avatar.css` dimuat hanya `@auth('customer')`). Tanpa kolom DB | Avatar = foto profil user (menggantikan huruf depan username) |
| Logo | Logo ALIGO dihapus dari area dashboard (sidebar, topbar, drawer); logo storefront publik tidak berubah (diuji) | Permintaan |
| Riwayat Transaksi | Struktur referensi: legenda status (dapat ditutup), toolbar "Tampilkan N data / Cari", tabel Tanggal · Layanan (ikon status, invoice, harga) · Tujuan (kotak + tombol salin) · Detail, "Menampilkan x sampai y dari z data", pagination angka. Tombol Detail membuka `<dialog>` "Detail Pesanan" (tutup, halaman pesanan, bayar bila perlu, cetak). Isi detail hanya kolom milik user; **tanpa** ID transaksi provider, kode layanan, harga modal, catatan provider, IP | Permintaan; filter lanjutan ALIGO (status, pembayaran, tanggal) dipertahankan di "Filter lainnya" |
| Redirect auth | Login/daftar sukses → `/dashboard`; `intended` tetap diprioritaskan; logout tetap ke beranda. Tombol "Dashboard" di navbar publik untuk user login | Tahap 6 rencana |
| Bundel publik | `public/assets/css/storefront.css` + `public/assets/dist/storefront.min.css` ditambah blok ±25 baris khusus **≤767px** (tautan footer, ikon sosial, tombol ikon header, `.pp-tab`, `.pp-input` ≥44px). `dist` dibangun ulang dengan esbuild lokal 0.27.2, yang sebelumnya terbukti menghasilkan `dist` **byte-identik** dari sumber HEAD (CSS dan JS); hanya CSS yang berubah (89.208 → ±89.454 byte) | Permintaan terbaru: seluruh komponen mobile-friendly |
| File lama | `partials/sidebar.blade.php` dihapus (diganti `partials/nav`); `order-help` sempat dibuat lalu dihapus | Tidak terpakai |

## 3. Definisi final angka beranda (`App\Support\CustomerOrderSummary`)

**"Pesanan aktif"** = pesanan yang belum final dan masih berjalan, gabungan:
- *menunggu pembayaran*: status `unpaid`, `payment_status` kosong/`unpaid`, dan belum kedaluwarsa (`payment_expired_at` kosong atau masih di depan), sama dengan `CustomerOrderStatus::needsPayment()`;
- *menunggu verifikasi*: status `unpaid` + `payment_status` `awaiting_verification` (bukti transfer sudah diunggah, menunggu admin);
- *sedang diproses*: status `pending`, `waiting`, atau `processing`.

Tidak dihitung: `success`, `error`, `canceled`, dan pesanan `unpaid` yang sudah kedaluwarsa/gagal bayar.

**"Total belanja"** = jumlah `sell_price` pesanan yang sudah dibayar (`payment_status` `paid` atau `manual`, definisi yang sama dengan halaman Laporan) pada **30 hari terakhir** (termasuk hari ini; rentang bawaan Laporan). Pesanan `refund` atau belum dibayar tidak dihitung.

Semua angka dari tabel `vip_transactions` milik user itu sendiri (`customer_id`); tidak ada tabel/kolom/migrasi baru.

## 4. Hasil uji

Cara menjalankan lokal (ekstensi `pdo_sqlite` tidak aktif di `php.ini`, memori default tidak cukup):

```
php -d extension=pdo_sqlite -d extension=sqlite3 -d memory_limit=-1 vendor/bin/phpunit
```

| | Tes | Error | Kegagalan |
|---|---|---|---|
| Baseline sebelum perubahan | 972 | 10 (semua `tests/Feature/Auth/*`: migrasi SQLite gagal di tabel `service_categories`; tidak terkait pekerjaan ini) | 0 |
| Terakhir | 1039 | **10, sama persis** | **0 baru** |

Tes baru: `StorefrontAccountMenuTest`, `CustomerDashboardShellTest`, `CustomerDashboardTransactionsTest`, `CustomerDashboardHomeTest`, `CustomerDashboardOrderTest`, `Payment/DashboardOrderParityTest`, `HeroBannerPartialTest`, `CustomerLoginRedirectTest`, `CustomerAvatarTest`, trait `BuildsDashboardFixtures`.

Audit responsif (iframe di Chrome, data uji tanpa DB produksi):
- **Tidak ada overflow horizontal** pada 7 halaman dashboard (beranda, riwayat, katalog besar, katalog kecil, form order, profil, laporan) di lebar 320/360/390/768/1024/1280/1440. Halaman publik production (12 halaman, 5 lebar) juga tanpa overflow.
- Temuan target sentuh <40px dan perbaikannya: tautan teks `.ag-link-more`/breadcrumb/reset filter (±15px → min 40px), tombol `.ag-btn--sm` dan tombol di Profil/Laporan (34–38px → 44px di ≤1023px), tombol tampil/sembunyi kata sandi (26px → 44px), tautan "Lihat situs" (31px → 40px), label bottom bar/pil/label menu (10–11px → 11,5px), padding kartu di ≤360px; di publik (≤767px): tautan footer, ikon sosial, tombol ikon header, `.pp-tab`, `.pp-input`.
- Sisa yang disengaja: tautan breadcrumb pendek (lebar ~32px, tinggi 40px) dan tombol nominal di grid produk (komponen publik).

## 5. Risiko dan hal terbuka (butuh keputusan/verifikasi pemilik)

1. **Klaim "aktif 24 jam"** masih muncul di komponen publik `product-help` dan badge hero produk, ikut tampil di detail produk dashboard karena halaman itu harus identik dengan guest. Tidak dipakai di panel Informasi Terbaru. Pemilik perlu menyetujui atau mengubahnya (sekaligus di situs publik).
2. `/pembayaran/{ref}` tetap di layout publik; hanya tidak ada tautan "Kembali ke dashboard" (view payment tidak disentuh).
3. **Pilihan avatar oleh user** (kolom `customers.avatar_key`) ditunda karena butuh migrasi.
4. **"Terakhir dibeli" / autofill ID game** ditunda. Catatan: `vip_transactions.vip_service_id` → `vip_services.service_category_id` sebenarnya sudah memungkinkan pemetaan ke kategori tanpa DB baru; belum dikerjakan.
5. `guest:customer` mengarahkan user login yang membuka `/masuk` atau `/daftar` ke beranda (perilaku lama, dikunci tes, tidak diubah); cabang di `AuthController` untuk kasus itu praktis tidak terjangkau.
6. **Kartu kompak untuk katalog publik** belum diubah (hanya katalog dashboard) menunggu konfirmasi, karena batasan awal melarang mengubah storefront publik.
7. CSS lama `.ag-dashboard*` di `aligo-ui.css` kini tak terpakai (sengaja tidak dibersihkan agar bundel publik minim perubahan).
8. `DashboardController` dan `DashboardOrderController` mewarisi `StorefrontController` (lihat bagian 2); bila nanti ingin dipisah, ekstrak ke service.
9. Verifikasi yang masih perlu di staging/production: checkout nyata dari dashboard sampai fulfillment, Flash Sale aktif (entri promo + harga di katalog), banner 3 slide nyata, entri panel dari artikel kategori "Pengumuman"/"Panduan" (production saat ini hanya punya artikel esports/olahraga sehingga entri artikel tidak tampil), gambar produk nyata di katalog kompak (tes memakai placeholder), dan cetak (`window.print`) dari dialog detail.
10. Isi statis panel (FAQ/Refund) harus diperbarui bila kedua halaman itu berubah.
11. Catatan keselamatan: data pesanan di dialog dimasukkan lewat `textContent` (bukan `innerHTML`); JSON di atribut `data-detail` memakai flag HEX (diuji tidak bisa keluar dari atribut).

## 6. Daftar file (dibuat / diubah)

**Diubah (M) / dihapus (D)**

| Area | File |
|---|---|
| Controller & route | `app/Http/Controllers/Store/AuthController.php`, `DashboardController.php`, `StorefrontController.php`, `routes/web.php` |
| Support | `app/Support/CustomerOrderStatus.php` |
| Config | `config/storefront.php` |
| View publik | `resources/views/store/home.blade.php`, `layouts/app.blade.php`, `partials/header.blade.php`, `product.blade.php` |
| View dashboard | `store/dashboard/history.blade.php`, `index.blade.php`, `layout.blade.php`, `profile.blade.php`, `report.blade.php`, `partials/transaction-table.blade.php`; **D** `partials/sidebar.blade.php` |
| Aset publik | `public/assets/css/storefront.css`, `public/assets/dist/storefront.min.css` |

**Baru (??)**

| Area | File |
|---|---|
| Controller | `app/Http/Controllers/Store/DashboardOrderController.php` |
| Support | `app/Support/CustomerOrderSummary.php`, `CustomerTransactionDetail.php`, `DashboardCategoryTiles.php`, `DashboardInfoFeed.php`, `DashboardNav.php` |
| Config | `config/dashboard.php` |
| Layout & komponen | `resources/views/store/layouts/dashboard.blade.php`, `resources/views/components/ag-avatar.blade.php`, `store/partials/hero-banner.blade.php`, `store/partials/product-detail.blade.php` |
| View dashboard | `store/dashboard/order/` (`catalog`, `show`), `partials/` (`nav`, `summary`, `info-panel`, `category-tiles`, `recent-list`, `stat`, `catalog-card`) |
| CSS/JS/aset | `public/assets/css/dashboard.css`, `avatar.css`; `public/assets/js/dashboard-shell.js`, `dashboard-catalog.js`, `dashboard-history.js`; `public/assets/images/avatars/alibot.svg` |
| Tes | `tests/Concerns/BuildsDashboardFixtures.php`, `tests/Feature/StorefrontAccountMenuTest.php`, `CustomerDashboardShellTest.php`, `CustomerDashboardTransactionsTest.php`, `CustomerDashboardHomeTest.php`, `CustomerDashboardOrderTest.php`, `CustomerLoginRedirectTest.php`, `CustomerAvatarTest.php`, `HeroBannerPartialTest.php`, `Payment/DashboardOrderParityTest.php` |
| Dokumen | `docs/audit-dashboard-user-2026-10-13.md`, `docs/audit-dashboard-user-assets/` |

Tidak ada migrasi, tabel, atau kolom baru. `git status --short` juga memuat dua berkas `docs/audit-harga-provider-2026-10-13.*` yang sudah ada sebelum pekerjaan ini.

> Catatan konsistensi dokumen: Bagian 6 (sidebar ≥1024px), 5.2/16 (route tanpa `order-help`), dan "Rekomendasi final" versi lama digantikan oleh bagian 2 di atas.
