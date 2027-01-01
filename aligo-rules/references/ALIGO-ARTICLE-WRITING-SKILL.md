# ALIGO — Article Writing, Editorial, SEO & Publishing Standard

Panduan permanen dan reusable untuk seluruh pembuatan, revisi, dan publikasi artikel di platform ALIGO (`https://aligo.id/informasi`). Aturan ini berlaku untuk seluruh artikel yang sudah terbit, seluruh draft, serta seluruh artikel baru dan revisi berikutnya.

---

## 1. Prinsip Utama & Referensi Resmi

Seluruh standar editorial ALIGO mengacu pada pedoman resmi Google Search Central dan Bing Webmaster:
- Google Helpful, Reliable, People-First Content: https://developers.google.com/search/docs/fundamentals/creating-helpful-content
- Google SEO Starter Guide: https://developers.google.com/search/docs/fundamentals/seo-starter-guide
- Google Crawlable Links Best Practices: https://developers.google.com/search/docs/crawling-indexing/links-crawlable
- Google Search Essentials: https://developers.google.com/search/docs/essentials
- Google Spam Policies: https://developers.google.com/search/docs/essentials/spam-policies
- Google Changes to HowTo and FAQ Rich Results (Agustus 2023): https://developers.google.com/search/blog/2023/08/howto-faq-changes
- Bing Webmaster Guidelines: https://www.bing.com/webmasters/help/webmaster-guidelines-30fba23a

> **Penegasan Penting:** Tidak ada format artikel, jumlah kata tertentu, bagian FAQ, structured data/schema, maupun teknik optimasi apa pun yang menjamin peringkat (*ranking*) atau pengindeksan di mesin pencari. Fokus utama artikel ALIGO adalah kegunaan nyata bagi pembaca (*people-first*), akurasi fakta, dan kejelasan informasi.

---

## 2. Riset & Verifikasi Sumber Resmi

1. **Prioritas sumber (berurutan):**
   - Situs resmi publisher/developer, patch notes, developer notes, dan halaman store resmi (Steam, PlayStation, HoYoverse, Netmarble, Garena, Nexon, Shift Up/Level Infinite, MOONTON, dll.).
   - Akun media sosial dan kanal video (YouTube PV/trailer) resmi publisher.
   - Media game atau dokumentasi esports tepercaya (mis. Liquipedia, Anime News Network, Siliconera) hanya sebagai pendukung yang dapat diverifikasi silang.
2. **Pemisahan status informasi (wajib tegas):**
   - **Resmi / Live:** Sudah diumumkan final dan/atau sudah berjalan.
   - **Direncanakan / Roadmap:** Masuk developer note atau pengumuman awal, tetapi tanggal rilis atau angka final belum diumumkan — wajib dinyatakan belum final.
   - **Beta / Pengujian:** Open Beta, Closed Beta, Technical Test — wajib ditegaskan bukan versi rilis penuh dan dapat berubah.
   - **Rumor / Spekulasi:** Hindari bila tidak diperlukan; jika disebut, wajib diberi label spekulasi dan tidak disajikan sebagai fakta.
3. **Batas wilayah & zona waktu:**
   - Wajib membedakan konten/event global (dapat diikuti pemain Indonesia) dengan promo/kolaborasi fisik atau server khusus wilayah lain (mis. khusus AS, JP, KR, atau perbedaan server Garena ID vs Global).
   - Wajib mencantumkan konversi zona waktu Indonesia (**WIB / WITA / WIT**) untuk jadwal berbasis UTC/PST/server.
4. **Larangan mengarang:** Dilarang mengarang jadwal, tanggal, hadiah, nominal, mekanik, kode redeem, URL produk, atau klaim promosi tanpa bukti.

---

## 3. Standar Penulisan & Jumlah Kata

- **Panjang konten utama:** Minimum **800 kata**, maksimum **1.500 kata**, dengan target ideal **1.000–1.250 kata**.
- **Cara hitung:** Hanya menghitung isi utama artikel (`body`), bukan judul H1, meta title, meta description, navigasi, sidebar, related articles, atau footer.
- **Gaya bahasa:** Bahasa Indonesia natural, informatif, langsung ke inti sejak paragraf pembuka (*inverted pyramid*), enak dibaca, tidak kaku seperti terjemahan mesin.
- **Struktur heading:**
  - `H1` tunggal berasal dari template Blade (`show.blade.php`) — **dilarang** menaruh tag `<h1>` di dalam `body`.
  - Gunakan `H2` dan `H3` secara logis, proporsional, dan membantu pemindaian cepat (*scannability*).
  - Gunakan tabel atau daftar poin bila memperjelas jadwal, komparasi, atau rincian hadiah.
- **Anti-spam & anti-filler:** Hindari clickbait, keyword stuffing, pengulangan paragraf, serta kalimat pengisi semata untuk mengejar target kata.

---

## 4. Kebijakan FAQ (Non-Wajib & Tanpa FAQPage Schema)

- **FAQ bukan persyaratan SEO Google** dan **bukan format wajib** artikel ALIGO (mengacu pada pembaruan Google Agustus 2023 mengenai FAQ rich results).
- Artikel ALIGO **tidak perlu menggunakan bagian FAQ khusus** kecuali terdapat alasan editorial yang benar-benar kuat dan tak dapat disajikan lebih baik melalui subjudul pembahasan biasa. Jangan pernah membuat FAQ hanya demi SEO.
- Pada revisi artikel lama yang memiliki bagian FAQ khusus:
  - Hapus format/heading FAQ khusus.
  - Pindahkan seluruh fakta, panduan, atau jawaban bernilai yang belum ada di isi utama ke subjudul atau paragraf pembahasan yang sesuai agar tidak ada informasi penting yang hilang.
- **Structured Data:** Artikel ALIGO **tidak boleh** menggunakan `FAQPage` schema, `Product` schema, maupun rating/review palsu. Pertahankan hanya **`Article`** dan **`BreadcrumbList`** JSON-LD yang valid. (Halaman/fitur FAQ non-artikel di luar blog tidak termasuk cakupan aturan ini.)

---

## 5. Standar CTA Penutup Wajib (Kontekstual & Faktual)

Setiap artikel ALIGO **wajib** memiliki satu paragraf **CTA (Call to Action) kontekstual** di bagian penutup:
1. **Jika game/produk tersedia di katalog aktif ALIGO:**
   - Arahkan langsung ke URL produk top-up aktual yang terverifikasi aktif (`HTTP 200`) di database `service_categories` (contoh: `https://aligo.id/produk/mobile-legends`, `https://aligo.id/produk/free-fire`, `https://aligo.id/produk/pubg-mobile`, `https://aligo.id/produk/delta-force-indonesia`, `https://aligo.id/produk/zenless-zone-zero`).
2. **Jika game/produk belum tersedia di katalog ALIGO:**
   - Arahkan ke halaman utama **`https://aligo.id`** dan ajak pembaca menemukan produk top-up game serta layanan digital yang tersedia di ALIGO secara natural.
3. **Aturan ketat CTA:**
   - **Dilarang** mengarang URL produk, SKU, ketersediaan katalog, diskon, atau klaim promosi tanpa bukti.
   - Variasikan kalimat secara natural sesuai konteks topik artikel agar tidak terasa template berulang (*boilerplate*).

---

## 6. Standar Internal Linking, SEO, GEO/AEO & Metadata

### A. Contextual Product Linking
- Tautkan ke halaman produk ALIGO di dalam isi artikel ketika pembahasan memang secara langsung menyinggung kebutuhan top-up, mata uang dalam game, banner, atau item musiman pada game tersebut.
- Pastikan tautan membantu navigasi pembaca secara natural dan relevan dengan konteks paragraf, bukan disisipkan secara paksa.

### B. Related Product Linking
- Tautan ke game lain hanya boleh ditambahkan bila benar-benar relevan dan bermanfaat bagi pembaca (misalnya game lain dari **publisher atau ekosistem yang sama**, seperti *Genshin Impact* dan *Honkai: Star Rail* pada artikel *Zenless Zone Zero* dari HoYoverse).
- **Dilarang** menautkan halaman produk game dari publisher atau genre yang tidak relevan hanya demi menambah jumlah internal link.

### C. Mandatory Closing CTA
- Setiap artikel tetap **wajib** ditutup dengan CTA kontekstual yang mengarah langsung ke URL produk aktual ALIGO (jika game tersedia di katalog) atau ke `https://aligo.id` (jika game belum tersedia).
- Kemunculan kembali URL produk pada CTA penutup setelah sebelumnya muncul secara kontekstual di isi artikel **diperbolehkan dan bermanfaat** bagi pembaca.

### D. Natural Anchor Text
- Gunakan anchor text yang deskriptif, jelas, dan menyatu secara alami dengan kalimat (hindari anchor generik seperti *"klik di sini"* dan hindari keyword stuffing).
- Bila URL yang sama muncul lebih dari sekali (misalnya di isi artikel dan di CTA penutup), variasikan anchor text secara natural agar tidak terasa mekanis.

### E. Repetition Audit
- Tidak ada kuota jumlah internal link atau aturan kaku bahwa satu URL hanya boleh muncul sekali.
- Fokus audit pengulangan adalah menghilangkan: (1) URL sama yang berulang dalam satu paragraf tanpa kebutuhan, (2) anchor text identik yang diulang berlebihan, (3) link produk yang tidak relevan dengan topik, dan (4) link yang hanya mengejar kepadatan keyword.
- Seluruh URL internal wajib sesuai katalog aktual dan terverifikasi **`HTTP 200`**.

### F. Metadata, External Linking & GEO/AEO
- **Judul & Slug:** Jelas, deskriptif, spesifik, singkat, unik, dan sesuai isi artikel.
- **SEO Meta Title:** Natural, informatif, maksimal **70 karakter** (target 50–65 karakter).
- **Meta Description:** Merangkum nilai utama artikel secara akurat, maksimal **160 karakter**.
- **Excerpt:** Ringkas dan informatif, maksimal **300 karakter**.
- **External Linking:** Sertakan tautan menuju sumber resmi publisher/developer yang mendasari klaim utama (`target="_blank" rel="noopener noreferrer"`).
- **GEO / AEO Readiness:** Jawaban utama jelas di awal, entitas (nama game, versi, tanggal, zona waktu, wilayah, publisher) ditulis eksplisit dan konsisten, serta konten yang disajikan ke pengunjung identik dengan yang diterima crawler.

---

## 7. Gambar Artikel, Hak Penggunaan & Pipeline WebP

- **Bukan gambar hasil AI:** Artikel berita game wajib menggunakan **artwork resmi publisher/developer** (press kit resmi, portal berita resmi publisher, media storefront Steam/PlayStation resmi, atau thumbnail PV resmi kanal publisher) atau aset editorial yang izin penggunaannya jelas.
- **Kredit & Lisensi:** Catat URL sumber asli, kredit hak cipta publisher, dan konteks penggunaan editorial. Jika status izin tidak jelas atau gambar berwatermark media pihak ketiga, **jangan digunakan**.
- **Optimasi WebP melalui pipeline ALIGO (`ImageUploadService`):**
  - Hero / gambar utama: tepat **`1280×800` WebP** (komposisi tanpa memotong karakter, logo, atau teks penting).
  - OG Image: tepat **`1200×630` WebP**.
  - Thumbnail: otomatis `480×300` WebP (`16:10`).
  - Metadata EXIF/ICC dihapus, tanpa menyimpan duplikat JPG/PNG mentah di R2.
- **Tampilan Responsif:** Gambar harus tampil utuh (`ratio 1.6000` / `0%` crop), tidak gepeng, tidak pecah, `0` broken image, dan `0` horizontal overflow pada Desktop (`1440px`), Mobile (`390px`), dan Mobile kecil (`360px`).

---

## 8. Alur Operasional: Backup, Draft-First, Review, Publish & Indeksasi

1. **Backup sebelum perubahan database Production:** Buat dump tabel `articles` terkompresi (`gzip -t` + SHA-256) di `/home/cloudra/backups/`.
2. **Draft-First (`is_active = false`):** Setiap artikel baru dibuat melalui Admin Dashboard (`https://aligo.id/admin/articles`) sebagai **DRAFT** dengan tanggal aktual (jangan memalsukan tanggal publikasi dan jangan membuat duplikat).
3. **Final Editorial Review sebelum Publish:** Verifikasi ulang fakta, tanggal, kode redeem, zona waktu, batas wilayah, jumlah kata (800–1.500), ketiadaan FAQ/duplikat, CTA penutup sesuai katalog aktual, tautan valid, dan tampilan gambar Desktop/Mobile.
4. **Tanggal Publikasi saat Revisi:** Saat merevisi artikel yang sudah terbit, **pertahankan `published_at` dan `created_at` asli**; biarkan hanya `updated_at` (`dateModified`) yang memperbarui waktu revisi aktual.
5. **Pasca-Publish:**
   - Verifikasi URL publik `HTTP 200` tanpa login, canonical tepat, `Article` & `BreadcrumbList` JSON-LD valid, `0` broken image, `0` overflow di `1440px` / `390px` / `360px`, dan tampil di `/informasi`.
   - Jalankan `php artisan seo:generate` untuk memperbarui `public/sitemap.xml`.
   - Kirim notifikasi **IndexNow** (`https://api.indexnow.org/indexnow`) untuk URL yang dipublikasikan atau direvisi.
   - Jalankan pengujian `php artisan test --filter=Article`.
