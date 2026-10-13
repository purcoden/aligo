# Checklist Staging & Register Risiko — Dashboard User ALIGO (2026-10-14)

> Dasar: hasil final review dashboard. **Belum ada commit/push/deploy.** Dokumen ini adalah gerbang sebelum production: semua kotak "Wajib" harus tercentang dan dicatat hasilnya.
> Batasan yang tetap berlaku: `/var/www/kawaltransaksi` tidak disentuh; checkout, pembayaran, fulfillment, dan alur guest tidak diubah (dijaga tes paritas); fitur avatar pilihan, "Terakhir dibeli", dan kartu katalog publik kompak **tidak dikerjakan tanpa persetujuan**.

## 1. Status hasil review (dipertahankan)

| Item | Hasil |
|---|---|
| Suite penuh | 1.066 tes, 13.706 assertion; **0 kegagalan baru** |
| 10 tes `Auth/*` yang error | **Sudah ada sebelum perubahan**: identik pada arsip HEAD murni (migrasi `2026_08_29_000100_add_unique_slug_to_service_categories_table` gagal di SQLite) |
| Perubahan di area terlarang | Tidak ada (Checkout, `Services/*`, `Webhooks/*`, `Models/*`, migrasi, `bootstrap/`, `composer.*`, `package.*`) |
| Halaman publik | Detail produk publik identik dengan HEAD (HTML ternormalisasi, 3 jenis produk); banner beranda identik (0/1/3 banner) |
| Paritas order | Guest vs user login: sama di tiap tahap (checkout → bayar → callback → order provider tepat sekali) |
| Responsif | Tanpa overflow horizontal di 7 halaman dashboard × 7 lebar (320–1440px); production publik 12 halaman × 5 lebar bersih |
| Aset build | `dist/storefront.min.css` dibangun ulang dengan esbuild lokal 0.27.2 yang terbukti byte-identik dengan dist HEAD dari sumber HEAD; selisih hanya blok target sentuh ≤767px |

## 2. Register risiko yang belum terselesaikan

| # | Risiko | Tingkat | Tindakan / pemilik |
|---|---|---|---|
| R1 | Komponen publik `product-help` memuat "aktif 24 jam" dan tampil di detail produk dashboard (harus identik dengan guest) | Sedang (klaim tanpa dasar data) | Pemilik putuskan: biarkan / hilangkan khusus dashboard |
| R2 | Semua tes memakai SQLite; kueri ringkasan (`SUM(CASE…)`, binding tanggal) belum dicocokkan dengan MySQL production | Sedang | Staging butir 6 |
| R3 | Performa beranda dashboard (±10 kueri: katalog, artikel, ringkasan, banner, transaksi, Flash Sale) belum diukur dengan data nyata | Sedang | Staging butir 9 |
| R4 | `/pembayaran/{ref}` tetap di layout publik (tanpa tautan "kembali ke dashboard") | Rendah | Disetujui sementara; tahap lanjut perlu persetujuan |
| R5 | Tamu membuka slug order yang tidak ada → 404, bukan redirect login (binding sebelum middleware); tidak ada kebocoran data | Rendah | Opsional diperbaiki nanti |
| R6 | `CatalogFilter::ensureDefaults()` menulis ke DB pada GET (sama dengan beranda publik) | Rendah | Perilaku lama, dicatat |
| R7 | Container queries / `<dialog>` butuh Chrome ≥105, Safari ≥16, Firefox ≥110; browser lebih lama jatuh ke daftar kartu / tautan biasa | Rendah | Uji perangkat nyata (butir 10) |
| R8 | CSS cetak dialog Detail belum diuji di perangkat nyata | Rendah | Staging butir 11 |
| R9 | Aset dashboard tidak masuk bundel `dist` (request tambahan: `dashboard.css`, `avatar.css`, 3 JS, `alibot.svg`) | Rendah | Cache nginx 30 hari + `?v=mtime`; verifikasi header (butir 3) |
| R10 | Perubahan publik kecil yang disengaja: redirect login/daftar → `/dashboard`, tombol "Dashboard" + avatar di navbar, `avatar.css` untuk user login, target sentuh ≤767px, partial `hero-banner`/`product-detail`, 3 method `StorefrontController` menjadi `protected` | Rendah–sedang | Dicakup uji regresi; verifikasi ulang butir 4 dan 12 |
| R11 | Kopling pewarisan: `DashboardController` dan `DashboardOrderController` mewarisi `StorefrontController` | Rendah | Perubahan di `StorefrontController` ke depan harus ikut menguji dashboard |
| R12 | Belum dikerjakan (butuh persetujuan): avatar pilihan (kolom DB), "Terakhir dibeli", kartu katalog publik kompak | — | Tidak dikerjakan |

## 3. Checklist staging (wajib sebelum production)

Catat tanggal, penguji, dan hasil di samping tiap butir.

**Persiapan & deploy**
- [ ] 1. Deploy ke staging dari working tree ini. Pastikan ikut terkirim: `dist/storefront.min.css`, `public/assets/css/{dashboard,avatar}.css`, `public/assets/js/dashboard-{shell,catalog,history}.js`, `public/assets/images/avatars/alibot.svg`, view/komponen baru.
- [ ] 2. `php artisan config:clear && php artisan route:list --path=dashboard && php artisan view:clear`; route dashboard muncul (termasuk `order`, `order.catalog`, `order.product`).
- [ ] 3. Nginx: aset baru terlayani (`200`), SVG bertipe `image/svg+xml`, header cache sesuai `deploy/nginx-aligo-static.conf`; konsol browser **tanpa pelanggaran CSP** di `/dashboard`, `/dashboard/order/{key}`, `/dashboard/order/{key}/{slug}`, `/dashboard/history`, `/dashboard/profile`.

**Fungsional guest & user**
- [ ] 4. **Guest:** beranda, katalog, halaman produk, checkout tamu sampai halaman bayar; `/dashboard` redirect ke `/masuk`; tampilan identik dengan production (header tanpa tombol Dashboard/avatar).
- [ ] 5. **User login:** login → `/dashboard`; login dari `/dashboard/history` kembali ke riwayat; daftar akun baru → dashboard; logout kembali ke beranda publik; **login akun lama** berfungsi; lupa password berfungsi.
- [ ] 6. Cocokkan angka: "Pesanan aktif", "Total belanja (30 hari)", dan daftar kategori dengan SQL manual di MySQL staging (definisi di `app/Support/CustomerOrderSummary.php`); katalog dashboard = katalog beranda publik per filter.
- [ ] 7. **Order nyata sebagai user login** (produk uji murah): pilih kategori → produk → isi data → checkout → halaman bayar → bayar (QRIS **dan** VA **dan** transfer manual) → callback → fulfillment → status "berhasil" di Riwayat; pesanan tertaut ke akun dan email invoice terkirim. Ulangi sekali sebagai tamu dan bandingkan hasil.
- [ ] 8. **Flash Sale aktif:** harga/kuota di dashboard = halaman publik; entri "Flash Sale" di Informasi Terbaru benar; setelah berakhir entri hilang. **Banner:** uji 0, 1, dan 3 banner aktif.
- [ ] 9. Ukur `/dashboard`: jumlah kueri dan waktu respons dengan data staging yang realistis (target: tanpa N+1; catat angka).

**Perangkat & aksesibilitas**
- [ ] 10. Perangkat nyata: iPhone Safari, Android Chrome, tablet, desktop; uji beranda, katalog, form order (sticky CTA vs bottom bar vs tombol bantuan), riwayat, dialog Detail, drawer menu; tanpa elemen terpotong/overflow.
- [ ] 11. Dialog Detail: buka/tutup, Escape, fokus kembali ke tombol, salin tujuan, **Cetak** (pratinjau cetak hanya memuat isi dialog); isi dialog tidak memuat ID transaksi provider, kode layanan, atau harga modal.
- [ ] 12. Keyboard: Tab melalui sidebar/drawer/bottom bar/riwayat; skip-link "Lewati ke konten"; fokus terlihat; pembaca layar membaca nav dan region Informasi Terbaru.

**Konten & kebijakan**
- [ ] 13. Pemilik meninjau teks Informasi Terbaru (panduan, pembayaran, keamanan, refund, kontak) terhadap FAQ/Refund Policy terbaru; nomor admin tampil sesuai `config/storefront.php`.
- [ ] 14. Putuskan R1 (klaim "24 jam" di detail produk dashboard).

**Penutupan**
- [ ] 15. Rencana rollback: tidak ada migrasi; rollback = kembalikan set berkas (termasuk `dist/storefront.min.css`) dan `php artisan view:clear`.
- [ ] 16. Setelah semua lolos: pemilik menyetujui; barulah commit/deploy production (di luar cakupan sesi ini).

## 4. Cara menjalankan tes lokal
`php -d extension=pdo_sqlite -d extension=sqlite3 -d memory_limit=-1 vendor/bin/phpunit` (ekstensi `pdo_sqlite` tidak aktif di `php.ini` mesin ini). Hasil acuan: 1.066 tes, hanya 10 error lama di `tests/Feature/Auth/*`.
