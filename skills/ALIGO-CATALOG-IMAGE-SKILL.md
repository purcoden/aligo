# ALIGO Catalog Image Creation Skill

**Status:** **Single Source of Truth** untuk seluruh proses pembuatan, revisi, quality control (QC), deployment, dan cleanup image katalog produk ALIGO.
**Berlaku untuk:** Antigravity, Claude Code, dan seluruh agent/contributor yang mengerjakan artwork katalog ALIGO (`public/assets/images/catalog/` & Cloudflare R2 `https://image.aligo.id/assets/images/catalog/`).

---

## 1. Standar Artwork Final (Wajib)

- **Resolusi:** Tepat **`1005 × 1350 px`** (portrait, rasio 3:4).
- **Format:** **`WebP`** berkualitas tinggi (quality 88–90, terkompresi optimal tanpa artefak).
- **Struktur Template ALIGO:**
  - **Area Atas:** Background gelap sinematik dengan grid halus khas ALIGO atau atmosfer warna resmi produk.
  - **Pemisah Tengah:** Pemisah putih melengkung konsisten dengan katalog production + **emblem resmi ALIGO** di tengah pemisah.
  - **Area Bawah:** Panel biru bertekstur halus khas ALIGO + **logo resmi produk** di tengah panel.
- **Branding Resmi:**
  - Gunakan hanya emblem resmi ALIGO dari aset project. Dilarang membuat ulang, mengubah warna, atau mendistorsi emblem.
  - Dilarang menampilkan branding legacy (`NT`, `NESSTA`, `NESSTA TOPUP`).
  - Khusus template voucher (non-game seperti PLN Pascabayar), vertical strip wajib bertuliskan **`ALIGO TOP UP`**.
- **Larangan Tegas:**
  - Dilarang menambahkan nominal harga, badge promo, teks tambahan yang tidak perlu, frame HP/mockup, atau watermark.
  - Dilarang meregangkan (stretch) logo atau karakter; pertahankan rasio aspek asli.
  - **Garena Shell sudah dihapus permanen dari katalog ALIGO** — jangan pernah membuat atau memasukkan kembali artwork Garena Shell.

---

## 2. Aturan Karakter & Objek Utama

### A. Produk Game
- **Wajib riset internet terlebih dahulu** sebelum membuat artwork: cari aset resmi dari website developer/publisher, press kit, Riot Data Dragon / Valorant API, Steam CDN, atau App Store resmi.
- Bandingkan minimal beberapa kandidat karakter/key art resmi, lalu pilih yang paling ikonik, tajam, dan cocok untuk komposisi portrait.
- Karakter **wajib berasal dari game terkait** — dilarang menggunakan karakter game lain, karakter generik, atau karakter AI yang identitasnya tidak terverifikasi.
- **Dilarang menggunakan desain voucher pita putih atau kotak singkatan generik** untuk produk game.
- Karakter utama harus **besar, penuh, dominan, dan mudah dikenali** (bukan kecil di tengah ruang kosong).
- Jaga proporsi kepala, wajah, tubuh, dan ruang aman dari cropping; pastikan tidak menutupi emblem ALIGO atau logo produk di panel bawah.

### B. Produk Non-Game (E-Wallet, Pulsa, Paket Data, PLN, Layanan Digital)
- Gunakan objek, logo, dan identitas visual resmi masing-masing layanan dalam warna native.
- Jangan memaksakan karakter game pada produk non-game.
- Komposisi harus setara kualitasnya dengan kartu game: bersih, tajam, seimbang, tidak terlalu kecil/kosong, dan tidak berlebihan.

---

## 3. Aturan Revisi Image

- **Audit terlebih dahulu** sebelum memutuskan revisi; jangan mengubah artwork yang sudah lolos QC dan tampil baik di production hanya demi membuat versi baru.
- Revisi hanya bagian yang bermasalah berdasarkan feedback pengguna atau temuan QC.
- Pertahankan konsistensi visual antarproduk dalam katalog.
- Setelah versi final disetujui dan live, **wajib hapus** file percobaan dan versi lama (`v1`, `v2`, `v3`, dst.) dari local, Git, VPS, dan R2 agar tidak terjadi penumpukan.

---

## 4. Workflow Wajib (11 Langkah Berurutan)

1. **Audit:** Periksa daftar produk aktif dan `image_path` / `image_thumb` existing di database & katalog publik.
2. **Riset Resmi:** Cari dan bandingkan referensi resmi produk melalui internet; catat sumber URL, nama karakter/objek, dan publisher.
3. **Seleksi Visual:** Pilih karakter atau objek utama yang paling kuat, akurat, dan sesuai komposisi portrait.
4. **Komposisi Template:** Susun artwork pada canvas `1005 × 1350 px` menggunakan template ALIGO (area atas gelap/karakter dominan + pemisah putih melengkung + emblem ALIGO + panel biru bawah + logo resmi).
5. **Export & Optimasi:** Simpan sebagai `WebP` (`public/assets/images/catalog/<slug>-<versi>.webp`) dengan ukuran optimal tanpa merusak ketajaman.
6. **Quality Control (QC):** Periksa resolusi (`1005×1350`), ketepatan karakter/logo, ukuran objek, cropping, kebersihan tepi (tanpa UI gameplay bocor/sisa crop putih), dan konsistensi dengan kartu production.
7. **Contact Sheet:** Wajib buat contact sheet perbandingan (before–after atau berdampingan dengan katalog existing) jika mengerjakan beberapa artwork sekaligus.
8. **Perbaikan Terarah:** Revisi hanya artwork yang gagal QC.
9. **Deploy & Sinkronisasi:** Upload artwork final ke Cloudflare R2 (`Cache-Control: public, max-age=31536000, immutable`), perbarui **kedua** kolom `service_categories.image_path` dan `service_categories.image_thumb` melalui seeder idempotent, lalu clear cache Laravel (`cache:clear`, `view:clear`).
10. **Verifikasi Live:** Pastikan seluruh URL artwork aktif mengembalikan `HTTP 200` (`Content-Type: image/webp`), `0` broken image, `0` horizontal overflow, dan `0` JS console error pada Desktop (`1366×900`) dan Mobile (`390×844`).
11. **Cleanup:** Hapus seluruh file percobaan, scratch, dan artwork versi lama yang tidak lagi direferensikan di database, source code, VPS, maupun R2.

---

## 5. Integrasi, Keamanan & Cleanup

- **Sinkronisasi Penuh:** Database (`image_path` & `image_thumb`), seeder, source code, dan Cloudflare R2 wajib selalu sinkron.
- **Pertahankan Aset Bersama:** Jangan pernah menghapus aset template bersama (emblem ALIGO, template dasar di `public/assets/aligo/products/`, dll.) yang masih dibutuhkan untuk pembuatan image berikutnya.
- **Audit Sebelum Hapus:** Dilarang menghapus artwork aktif atau aset sumber tanpa audit referensi database terlebih dahulu.
- **Batasan Perubahan:** Pekerjaan artwork tidak boleh mengubah SKU, harga, seller, slug, input pelanggan, checkout, Duitku, fulfillment, atau histori transaksi.
- **Perlindungan Backup:** Jangan pernah menghapus backup database production (`/home/cloudra/backups/aligo_prod_*.sql.gz`), file `.env`, kredensial, atau backup keamanan dalam proses cleanup artwork.

---

## 6. Format Laporan Penyelesaian

Setiap tugas pembuatan/revisi artwork wajib melaporkan:
1. Daftar produk & nama karakter/objek resmi yang dipilih beserta URL sumbernya.
2. Dimensi, format, ukuran file, dan URL CDN R2 (`HTTP 200`).
3. Contact sheet before–after (untuk batch/revisi).
4. Hasil verifikasi Desktop & Mobile (`0` broken image, `0` overflow, `0` console error).
5. Status cleanup file lama & commit hash (jika di-deploy).
