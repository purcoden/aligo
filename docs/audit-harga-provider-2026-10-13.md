# Audit Harga Provider ALIGO: VIPReseller vs Digiflazz

Tanggal audit: 2026-10-13. Audit saja: tidak ada perubahan harga, konfigurasi, database, produk, checkout, payment, maupun kode ALIGO.
Berkas pasangan: `docs/audit-harga-provider-2026-10-13.xlsx` (sheet Ringkasan, Produk Game, Data Internet, PLN, Voucher, Tidak Cocok-Belum Tersedia).

## Metode

- **VIPReseller** (https://vip-reseller.co.id/page/product), dibuka lewat Claude in Chrome. Dropdown kategori dipilih satu per satu (Paket Internet, Token Listrik/PLN, Kategori Lainnya, dan 100 kategori di tab Game & Streaming), termasuk dropdown merek dan subkategori. Data dibaca dari tabel halaman. Level harga Member dan Reseller tersedia di tab Pulsa & PPOB; Member, Reseller, dan H2H di tab Game & Streaming.
- **Digiflazz** (https://id.digiflazz.com/daftar-harga) dikerjakan agent terpisah yang berjalan paralel dan membaca tabel di tab Data, Games, Voucher, dan PLN.
- **Waktu pengambilan**: VIPReseller pada 2026-10-13, selesai sebelum 20:02 WIB (waktu transfer berkas). Digiflazz 2026-10-13 20:00 WIB.
- **Pencocokan**: nama dan nominal dinormalisasi (huruf kecil, pemisah ribuan, tanda baca, bentuk jamak, kata umum seperti "voucher", keterangan bonus dalam kurung). Produk dianggap setara bila brand yang dipetakan sama, region/sub Digiflazz cocok, dan teks yang tersisa identik. Produk dengan tambahan kata (promo, "2x bonus", region lain) tidak dipasangkan.
- **Keyakinan "Tinggi"**: brand dan region sama eksplisit. **"Sedang"**: brand sama tetapi region/server tidak dinyatakan di salah satu sisi (mis. VIP "Mobile Legends A/B" vs Digiflazz "Umum"). Baris "Sedang" perlu diverifikasi manual.
- **Varian VIP**: satu produk sering punya beberapa kode/server. Dipakai varian berstatus Tersedia dengan harga Reseller terendah. Bila semua varian Empty, produk tidak dihitung (masuk sheet Tidak Cocok).
- **Rumus**: Selisih = harga VIP − harga Digiflazz; Persentase = selisih ÷ harga VIP. Positif berarti Digiflazz lebih murah. Level Member, Reseller, dan H2H dihitung terpisah.
- **Dua basis harga Digiflazz**: "Harga Terbaik" (termurah dari seller terdaftar, sumber utama) dan "Harga Terbaik (FP)" bila terisi (pembanding kedua).

## Ringkasan hasil

Produk yang berhasil dibandingkan: **704 pasang** (dari 971 padanan; 267 padanan hanya punya varian VIP berstatus Empty sehingga belum bisa dibandingkan).

Pemenang menurut level Reseller VIP vs Digiflazz "Harga Terbaik":

| Kategori | Dibandingkan | Digiflazz lebih murah | VIP lebih murah | Median selisih | Keyakinan Tinggi / Sedang |
|---|---|---|---|---|---|
| Produk Game | 364 | 335 | 29 | 9,9% | 258 / 106 |
| Data Internet | 285 | 272 | 13 | 16,0% | 285 / 0 |
| PLN | 8 | 8 | 0 | 3,8% | 8 / 0 |
| Voucher | 47 | 46 | 1 | 3,0% | 34 / 13 |
| **Total** | **704** | **661** | **43** | | |

Level lain: Member (Game 342 vs 22, Internet 272 vs 13, PLN 8 vs 0, Voucher 46 vs 1 untuk Digiflazz vs VIP) dan H2H (Game 331 vs 33, Voucher 28 vs 2) menunjukkan pola serupa. Rinciannya ada di sheet Ringkasan.

Pembanding kedua, Digiflazz "Harga Terbaik (FP)" (hanya untuk produk yang kolom FP-nya terisi, 178 pasang):

| Kategori | n | Digiflazz lebih murah | VIP lebih murah | Median selisih Reseller |
|---|---|---|---|---|
| Produk Game | 63 | 22 | 41 | −1,4% |
| Data Internet | 101 | 63 | 38 | +1,4% |
| PLN | 5 | 2 | 3 | −0,7% |
| Voucher | 9 | 8 | 1 | +0,4% |

## Temuan penting

1. Terhadap "Harga Terbaik", Digiflazz lebih murah di sebagian besar pasangan. Namun "Harga Terbaik" adalah harga termurah dari seller terdaftar, bukan harga yang pasti didapat. Terhadap harga FP, hasilnya berbalik untuk Game (VIP lebih murah di 41 dari 63). Jadi kesimpulan "provider termurah" bergantung pada basis harga.
2. Contoh tervalidasi: Free Fire 200 Diamond, Digiflazz "Harga Terbaik" Rp 13.000 dan FP Rp 23.727, VIP Reseller Rp 23.582 (Member Rp 23.698, H2H Rp 23.467). Dengan basis FP, VIP sedikit lebih murah.
3. PLN: Digiflazz "Harga Terbaik" lebih murah di 8 nominal (median 3,8%), tetapi dengan FP (5 nominal) hasilnya campuran.
4. Sebanyak 96 pasangan (sebagian besar Data Internet) memiliki selisih > 40% sebelum penyaringan status (ditandai di kolom Catatan). Penyebab tidak bisa dipastikan dari halaman (kemungkinan beda ketentuan, promo, atau seller). Perlu verifikasi sebelum dipakai untuk keputusan.
5. Banyak produk VIP berstatus Empty (mis. Telkomsel Data Maxstream 50 GB / 30 Hari), sehingga tidak dihitung.

## Validasi sampel (dibaca ulang dari halaman provider)

| Produk | VIPReseller (ulang) | Digiflazz (ulang) | Sesuai data |
|---|---|---|---|
| Free Fire 200 Diamonds | Member 23.698, Reseller 23.582, H2H 23.467, Tersedia | Terbaik 13.000, FP 23.727 | Ya |
| PLN 50.000 | Member 51.037, Reseller 51.012, Tersedia | Terbaik 49.025, FP 51.985 | Ya |
| Telkomsel Data Maxstream 50 GB / 30 Hari | Member 90.978, Reseller 90.887, **Empty** | Terbaik 87.901, FP kosong | Ya |

Pencocokan 3 sampel di atas benar. Ini hanya sampel kecil; pasangan lain tidak diperiksa satu per satu.

## Keterbatasan

- **Cakupan pencocokan**: 3.195 produk VIP relevan dan 10.487 produk Digiflazz diambil, tetapi hanya 971 padanan ditemukan (704 bisa dibandingkan). Sisanya masuk sheet "Tidak Cocok-Belum Tersedia" (1.817 baris VIP tak berpasangan, 267 baris VIP Empty, dan ringkasan Digiflazz per brand). Hasil audit **tidak** mencerminkan seluruh katalog; produk tak berpasangan belum dibandingkan.
- Pencocokan bersifat otomatis (normalisasi nama), bukan pemeriksaan manual per produk. Baris keyakinan "Sedang" (119 baris Game dan Voucher) belum terverifikasi region/server-nya.
- Digiflazz: halaman tidak menampilkan SKU maupun status per produk; status "normal" hanya berarti produk tampil. Brand/sub di grup Game dan Voucher diparse dari judul tabel, sehingga beberapa sub bisa bergeser.
- Tab Voucher Digiflazz juga memuat pulsa/data operator; produk operator dipakai sebagai pembanding Data Internet. Digiflazz PLN hanya prabayar.
- VIPReseller: kategori "Kategori Lainnya" (paket operator) dimasukkan ke Data Internet; ALFAMART, INDOMARET, RAZER GOLD ke Voucher. Kategori di luar 4 fokus (pulsa, telepon/SMS, e-money, streaming & TV, sosmed) tidak diaudit. Beberapa dropdown subkategori VIP terisi ulang secara asinkron; data diduplikasi per kode produk untuk menghindari baris ganda dari daftar subkategori usang.
- Harga Digiflazz bergantung pada seller dan dapat berubah sewaktu-waktu; level harga Digiflazz tidak dijelaskan di halaman.
- Kendala proses: transfer data dari browser memakai listener lokal sementara (127.0.0.1:8765, hanya POST ke `docs/_tmp_audit`), sudah dimatikan; file sementara dihapus.

## Rekomendasi (berdasarkan data yang ditemukan)

1. Jangan menyimpulkan satu provider termurah untuk seluruh katalog. Untuk 704 produk yang terbandingkan, Digiflazz lebih murah menurut "Harga Terbaik", tetapi basis FP menunjukkan selisih tipis atau berbalik untuk Game.
2. Sebelum mengganti provider produk apa pun, uji harga nyata (bukan "Harga Terbaik") dan ketersediaan stok per produk, terutama pasangan dengan selisih > 40%.
3. Verifikasi manual baris keyakinan "Sedang" (mis. Mobile Legends, PUBG, Honor of Kings) sebelum memakainya.
4. Pertimbangkan sumber ganda: VIP yang Empty tidak bisa dipakai, dan Digiflazz tidak menampilkan status per produk.
5. Untuk audit lanjutan, perluas pencocokan manual pada kategori yang tak berpasangan (Mobile Legends region lain, Free Fire region, paket data bernama beda).
