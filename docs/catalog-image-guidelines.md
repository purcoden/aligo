# Panduan Resmi Pembuatan Image Katalog ALIGO

Dokumen ini merupakan **satu-satunya acuan permanen** untuk pembuatan, revisi, dan quality control (QC) seluruh artwork katalog produk ALIGO (Game, E-Wallet, Internet & Pulsa, PLN, dan layanan digital lainnya).

---

## 1. Spesifikasi Teknis Wajib

| Parameter | Standar Final |
|---|---|
| **Dimensi** | `1005 × 1350 px` (portrait, rasio 3:4) |
| **Format** | `WebP` (kualitas 88–90, terkompresi optimal tanpa artefak) |
| **Lokasi Lokal / Git** | `public/assets/images/catalog/<slug>-<versi>.webp` |
| **Distribusi Production** | Cloudflare R2 (`https://image.aligo.id/assets/images/catalog/...`) dengan header `Cache-Control: public, max-age=31536000, immutable` |
| **Database** | Wajib memperbarui **kedua** kolom `service_categories.image_path` dan `service_categories.image_thumb` secara bersamaan |

---

## 2. Sistem Desain Template ALIGO

1. **Area Atas (Visual Utama):**
   - Background bernuansa gelap sinematik dengan grid halus khas ALIGO atau atmosfer warna yang sesuai identitas produk.
   - Karakter/objek utama harus **besar, penuh, dominan, tajam**, dan tidak terpotong buruk di bagian wajah/elemen kunci.
2. **Pemisah Tengah:**
   - Pemisah putih melengkung konsisten dengan katalog existing.
   - **Emblem resmi ALIGO** berada tepat di tengah pemisah.
3. **Area Bawah (Identitas Produk):**
   - Panel biru muda bertekstur halus khas ALIGO.
   - **Logo resmi produk** di tengah panel bawah, terbaca jelas pada ukuran kartu desktop maupun mobile.
   - Jangan menambahkan nominal harga, badge promo, teks tambahan yang tidak perlu, atau branding legacy.

---

## 3. Aturan per Kategori

- **Game:**
  - **Wajib riset internet terlebih dahulu** (website resmi developer/publisher, press kit, Riot Data Dragon/Valorant API, Steam CDN, App Store resmi).
  - Bandingkan minimal beberapa kandidat karakter/key art resmi sebelum memilih yang paling ikonik dan cocok untuk komposisi portrait.
  - Gunakan karakter resmi dari game tersebut (jangan karakter game lain, jangan desain voucher pita putih, jangan kotak singkatan generik, jangan karakter AI yang identitasnya meragukan).
- **Non-Game (E-Wallet, Pulsa, Paket Data, PLN):**
  - Gunakan identitas visual & logo resmi masing-masing layanan dalam warna native.
  - Jangan memaksakan karakter game pada produk non-game.
  - Khusus layanan voucher/PLN Pascabayar, gunakan template voucher ALIGO dengan pita melengkung, branding vertikal `ALIGO TOP UP`, dan logo resmi layanan.

---

## 4. Quality Control (QC) Wajib Sebelum Deploy

Sebelum artwork dianggap final dan di-deploy ke production:
1. Periksa dimensi tepat `1005 × 1350 px` dan format `WebP`.
2. Buat **contact sheet before–after** (atau perbandingan berdampingan dengan katalog existing) untuk memeriksa keselarasan template, skala karakter, posisi emblem, dan keterbacaan logo.
3. Pastikan tidak ada logo ganda, UI gameplay yang bocor, tepi putih sisa crop, atau gambar pecah.
4. Setelah upload ke Cloudflare R2, verifikasi `HTTP/2 200` dan `Content-Type: image/webp`.
5. Setelah deploy, pastikan `0` broken image dan `0` horizontal overflow pada Desktop (`1366×900`) dan Mobile (`390×844`).
6. Hapus file versi lama (`v1`, `v2`, dll.) dari local, Git, dan R2 setelah versi final terverifikasi aktif agar storage tetap bersih.
