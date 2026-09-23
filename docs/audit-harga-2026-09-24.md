# Audit Harga Produk & Payment Fee ALIGO

Tanggal audit: **2026-09-24** (data VIPayment & Tripay dibaca pagi hari sekitar 04.30–05.00 WIB).
Sifat: **read-only**. Tidak ada perubahan kode, database, harga, transaksi, commit, maupun push. Tidak ada credential/API key yang dibaca atau disalin.

Data lengkap per produk (4.291 baris) ada di:
- `docs/audit-harga-2026-09-24/rekomendasi_harga_produk.csv` — Pulsa & PPOB + Game & Streaming (3.478 baris)
- `docs/audit-harga-2026-09-24/rekomendasi_harga_sosmed.csv` — Sosmed (813 baris)

---

## 1. Ringkasan

| Item | Jumlah |
|---|---|
| Pulsa & PPOB (104 kategori/sub-brand) | 1.524 produk |
| Game & Streaming (100 game/brand) | 1.954 produk |
| Sosmed (46 kategori, tanpa "Z - Test API") | 813 layanan |
| **Total dipetakan** | **4.291** |
| Status Pulsa & PPOB | Tersedia 966, Empty 539, Cut Off 19 |
| Status Game & Sosmed | semua Tersedia |
| Baris game yang diblok ALIGO (via login / joki) | 16 |

### Temuan utama (urut prioritas)

1. **Fee Virtual Account di kode ALIGO lebih kecil dari fee Tripay sebenarnya.** Default kode: Rp2.000; Tripay: Rp4.250 (BCA Rp5.500). Bila nilai di DB sama dengan default, tiap transaksi VA nombok Rp2.250 (BCA Rp3.500).
2. **Fee e-wallet di kode ALIGO 2% tanpa minimum; Tripay 3% dengan minimum Rp1.000.** Tekor terutama di nominal kecil (Rp5.000: ditagih Rp100, dibayar Rp1.000).
3. **Fee Alfamart di kode Rp6.000, Tripay Rp3.500** (kelebihan Rp2.500 dari pelanggan). Indomaret sama (Rp3.500).
4. **QRIS sudah sesuai** (Rp750 + 0,7%).
5. **Margin default ALIGO 5% (env) terlalu tinggi untuk PPOB** (mis. DANA 50.000 → ±Rp52.900, pasar ±Rp50.750–51.500) **dan cukup tepat/terlalu mahal untuk game populer.**
6. **Produk nominal kecil (harga ≤ Rp10.000) didominasi fixed fee:** 260 produk punya fee gateway >7,5% dari harga. Total bayar pelanggan jadi jauh di atas harga pasar.
7. **Genshin Impact dan sebagian PUBG: HPP VIPayment ≥ harga pasar** — tidak bisa kompetitif di margin berapa pun.
8. **Sosmed:** 128 layanan pada kuantitas acuan bernilai order kecil sehingga fee QRIS >10% harga → butuh minimum order.

---

## 2. Mapping harga VIPayment

Sumber: `https://vip-reseller.co.id/page/product` (halaman daftar harga, login yang sudah ada). Dibaca lewat dropdown tiap kategori → subkategori dan tabel hasil dimuat (endpoint internal `library/ajax/price-list`).

### Struktur kolom asli
| Kategori | Kolom |
|---|---|
| Pulsa & PPOB | kode, produk, catatan, harga Member, harga Reseller, status |
| Game & Streaming | kode, produk(nominal), harga Member, Reseller, H2H, status |
| Sosmed | id, produk, min, max, harga/1000 Member, harga/1000 Reseller, status |

### Cakupan crawl
- Pulsa Reguler (7 brand), Pulsa Internasional (3), Token PLN (1), Saldo E-Money (5), Streaming & TV (2), Kategori Lainnya (8 brand, 249 baris di Telkomsel).
- Paket Internet & Paket Telepon/SMS memiliki **level ke-3 (subkategori)**; sudah di-crawl 78 subkategori (849 baris).
- Game: 101 opsi dropdown → 100 kunci + Voucher Garena Shell (diambil ulang manual, 4 baris).
- Sosmed: 48 opsi (termasuk "Z - Test API" yang dikecualikan).

### Cara membaca HPP
- **Basis HPP yang dipakai ALIGO:** `VIPAYMENT_PRICE_TIER=basic`. Diasumsikan `basic` = kolom **Member** (urutan kolom dan nilai konsisten: Member ≥ Reseller ≥ H2H). Ini asumsi, tidak diverifikasi di dokumentasi API.
- Semua perhitungan memakai **Member** (paling konservatif). Reseller & H2H ada di CSV. Rata-rata Member→H2H turun ±1,26% (game), sehingga memakai H2H memberi ruang profit tambahan bila akun/API memang dikenai harga itu (tidak dapat diverifikasi).
- **Sosmed:** harga yang tampil adalah **per 1000 unit**, bukan harga transaksi.
  `HPP transaksi = harga_per_1000 × qty / 1000`.
  Contoh: Facebook Group Member (id 909) Rp4.696/1000 → order 1.000 = Rp4.696; order 10 = Rp47.
  Kuantitas dibatasi min/max per layanan (kolom `min`/`max`).

### Contoh HPP nyata (Member / Reseller / H2H)
| Produk | Member | Reseller | H2H |
|---|---|---|---|
| Mobile Legends A – 85 Diamonds (MLA85-S13) | 24.726 | 24.605 | 24.485 |
| Free Fire – 70 Diamonds (FF70-S13) | 8.513 | 8.471 | 8.430 |
| PUBG ID – 325 UC (PUBGMINDO325-S13) | 77.890 | 77.510 | 77.130 |
| Genshin – 300+30 (GI330-S13) | 90.640 | 90.200 | 89.760 |
| Valorant 475 VP | 53.336 | 53.076 | 52.816 |
| Telkomsel 10.000 (SP10) | 10.400 | 10.375 | – |
| PLN 100.000 | 101.375 | 101.350 | – |
| DANA 50.000 | 50.350 | 50.325 | – |

### Tidak dapat diverifikasi / celah
- **Pulsa Transfer**: dropdown brand kosong, tidak ada produk terbaca.
- **Kategori Lainnya**: bila memiliki subkategori tersembunyi, hanya baris default yang terbaca.
- 539 produk PPOB berstatus **Empty** dan 19 **Cut Off**: tetap dihitung di CSV (kolom `status`), jangan dijual.

---

## 3. Mapping fee Tripay

Sumber: `https://dashboard.tripay.co.id/merchant/T52862` → tab "Metode Pembayaran" (merchant ALIGO). Tab "Pengaturan API" tidak dibuka.

Semua fee **dibebankan ke Merchant** (ALIGO). ALIGO lalu meneruskannya ke pelanggan lewat `PaymentSetting` (lihat §4).

| Metode | Fee Tripay | Catatan |
|---|---|---|
| Virtual Account: Permata, BNI, BRI, Mandiri, Muamalat, CIMB Niaga, BSI, OCBC NISP, Danamon, Other Bank | **Rp4.250** flat | |
| BCA Virtual Account | **Rp5.500** flat | kliring fixed H+3 |
| Alfamart / Indomaret / Alfamidi | **Rp3.500** flat | + Rp3.000 dibayar pelanggan langsung di kasir (bukan pendapatan/biaya ALIGO); kliring H+3 |
| QRIS, QRIS by ShopeePay | **Rp750 + 0,70%** | |
| OVO, DANA, ShopeePay | **3,00%**, min. **Rp1.000** | |
| QRIS Custom by ShopeePay | Rp750 + 0,70% | belum aktif (butuh transaksi Rp10 juta, sifatnya pengajuan) |

- Maybank VA dan Sinarmas VA (ada di `config/payment_channels.php`) **tidak aktif** di akun Tripay → otomatis tersembunyi di storefront (perilaku kode).
- Alfamidi aktif di Tripay tetapi tidak ada di katalog ALIGO.

### Tidak dapat diverifikasi
- **Biaya penarikan (withdraw):** halaman Penarikan kosong (belum ada riwayat), nominal biaya tidak terlihat. Ambang penarikan minimum: Rp500.000.
- Apakah persentase Tripay dihitung dari total tagihan (harga+fee) atau harga saja. Dampaknya kecil (<Rp10 pada nominal umum).
- Nilai aktual `payment_settings` di database produksi (hanya default di kode yang bisa dibaca).

### Yang tidak dimasukkan ke pricing
Rp3.000 kasir Alfamart/Indomaret (dibayar pelanggan ke toko), fee QRIS Custom (belum aktif).

---

## 4. Kondisi pricing ALIGO saat ini (dari kode)

| Aspek | Temuan | Lokasi |
|---|---|---|
| Harga modal | `price_basic/premium/special` disimpan dari sync VIP; tier `basic` | `app/Models/VipService.php`, `config/vipayment.php` |
| Harga jual | `sell_price = HPP × (1 + margin%)` atau `HPP + margin flat`, lalu dibulatkan ke atas | `VipService::calculateSellPrice()` |
| Margin | Default 5% (`VIPAYMENT_MARGIN_TYPE=percent`, `VALUE=5`), pembulatan **Rp100**; bisa dioverride per layanan/kategori (nilai di DB tidak dapat diverifikasi) | `.env`, `ServiceCatalogSync` |
| Fee gateway | Ditambahkan **di atas** harga jual, dihitung di `PaymentService::quote()` → `PaymentSetting::feeFor()`: `flat + ceil(harga × persen/100)` | `app/Services/Payment/PaymentService.php`, `app/Models/PaymentSetting.php` |
| Harga tampil ke pelanggan | **Belum termasuk fee.** Total = `sell_price + fee`; fee tampil terpisah saat memilih metode ("Biaya Layanan" jadi baris tersendiri di tagihan Tripay) | `CheckoutController`, `orderItems()` |
| Manual (transfer bank, QRIS manual) | Fee 0 (QRIS manual bisa diatur admin) | `PaymentService::quote()` |
| Biaya lain | Kode unik 1–999 pada transfer/QRIS manual ditambahkan ke nominal | `chargeManualWithUniqueCode()` |

### Default fee ALIGO vs Tripay aktual (harus dicek di admin → Pengaturan Pembayaran)
| Metode | Default kode | Tripay | Selisih tiap transaksi |
|---|---|---|---|
| VA (non-BCA) | Rp2.000 | Rp4.250 | **−Rp2.250** (ALIGO nombok) |
| VA BCA | Rp2.000 | Rp5.500 | **−Rp3.500** |
| VA/Gerai: minimum transaksi | Rp200.000 | – | VA hanya tampil untuk ≥ Rp200.000 |
| Alfamart | Rp6.000 | Rp3.500 | +Rp2.500 (lebih besar dari biaya) |
| Indomaret | Rp3.500 | Rp3.500 | 0 |
| QRIS | Rp750 + 0,7% | Rp750 + 0,7% | ≈ 0 |
| E-wallet | 2%, tanpa minimum | 3%, min Rp1.000 | Rp5.000: −Rp900 · Rp20.000: −Rp600 · Rp50.000: −Rp500 · Rp100.000: −Rp1.000 · Rp500.000: −Rp5.000 |

> Nilai "Default kode" adalah `PaymentSetting::DEFAULTS`. Jika admin sudah mengubahnya di DB, selisih di atas berbeda. Belum dapat diverifikasi.

---

## 5. Perhitungan HPP + fee

```
Total Cost   = HPP (Member) + Fee gateway termurah
Fee termurah = min(QRIS, VA)    → QRIS untuk harga < ±Rp500.000, VA di atasnya
Profit bersih (fee diteruskan ke pelanggan) = Harga Jual − HPP
Profit bila fee ditanggung ALIGO           = Harga Jual − HPP − Fee
Total bayar pelanggan (QRIS)               = Harga Jual + Fee QRIS
```

Karena ALIGO meneruskan fee ke pelanggan, profit bersih = margin harga jual selama fee di pengaturan **sama** dengan fee Tripay. Bila tidak sama (lihat §4), selisihnya langsung memotong profit.

### Skenario margin (di atas HPP Member, dibulatkan naik ke Rp100)
| Kelompok | Rendah | Normal | Aman |
|---|---|---|---|
| PPOB/Pulsa/PLN/e-money | max(Rp200; 0,5%) | max(Rp500; 1%) | max(Rp800; 2%) |
| Game/Voucher | max(Rp300; 1,5%) | max(Rp500; 3%) | max(Rp800; 5%) |
| Aplikasi premium | max(Rp1.000; 3%) | max(Rp1.500; 6%) | max(Rp2.500; 10%) |
| Sosmed (per 1000) | +30% | +60% | +100% |

Harga rekomendasi = skenario **Normal**, dibatasi ke **median harga pasar** bila pembanding ada, dan tidak lebih rendah dari skenario Rendah. Threshold ini adalah **asumsi saya** (bukan angka pasar); ubah di `analyze.js` bila kebijakan bisnis berbeda.

### Sensitivitas fee
- **Nominal kecil:** fee QRIS Rp750+ pada harga Rp5.000–10.000 = 8–16% dari harga. FF 5 diamond: harga rekomendasi Rp1.100 + fee Rp758 → pelanggan bayar Rp1.858 vs pasar Rp912.
- **Nominal besar (>Rp500.000):** VA Rp4.250 flat lebih murah dari QRIS.
- Fee e-wallet 3% menjadi yang termahal di nominal besar.

---

## 6. Perbandingan harga pasar

Semua data publik tanpa login, diambil 2026-09-24. Beberapa halaman (Takapedia, Bangjeff) mengembalikan 403; Codashop PUBG 404 → **tidak dipakai**. Nilai dari WebFetch diringkas otomatis dan **belum diverifikasi manual per angka**.

| Sumber | Produk | Catatan |
|---|---|---|
| Codashop | Mobile Legends, Free Fire, Genshin, Valorant | ML: harga "mulai dari" (promo). FF & Genshin tampil **pra-PPN 11%** (angka jadi bulat setelah ×1,11: 9.009→10.000; 14.865→16.500), sudah dikoreksi ×1,11 — ini **inferensi**. |
| Lapakgaming | Mobile Legends, Free Fire, PUBG Mobile, Genshin | Harga akhir; Genshin identik dengan Codashop ×1,11 |
| TopUpGim | Mobile Legends | Varian "Global" dikeluarkan |
| Flashpulsa (Reguler), Ahlipulsa (Umum) | Pulsa Telkomsel | Harga umum konter online, bukan harga reseller |
| KonterKu (Reguler), Ahlipulsa (Umum) | Token PLN | KonterKu diambil kode termurah |
| Raja Iklan, Sribu, artikel Undrctrl (hasil pencarian, ringkasan snippet) | Sosmed | Lihat §8 |

Yang **tidak** diperoleh (tidak ada di hasil): DANA/e-money, pulsa selain Telkomsel, Free Fire Max, Steam/PSN/Roblox voucher, PUBG selain Lapakgaming, streaming/premium apps, harga sosmed per layanan. Hanya **113 dari 3.478** produk non-sosmed yang punya pembanding; sisanya **"data belum cukup"**.

Karena hanya 1–3 sumber per produk, median dipakai sebagai patokan (bukan satu kompetitor). Sifatnya indikatif.

---

## 7. Rekomendasi harga (produk berpembanding)

HPP = Member. Profit = Harga Jual − HPP (fee diteruskan ke pelanggan). Fee = fee termurah pada harga tsb. "Harga ALIGO saat ini" = **asumsi** HPP×1,05 dibulatkan Rp100 (margin default env; nilai aktual per produk di DB tidak diketahui).

| Kategori | Produk | HPP | Fee | Total Cost | Harga Pasar (min / median) | Harga Jual ALIGO | Profit Bersih | Margin | Saat ini (asumsi) | Klasifikasi |
|---|---|---|---|---|---|---|---|---|---|---|
| Pulsa | Telkomsel 5.000 (SP5) | 5.365 | 790 | 6.155 | 5.255 / 5.503 | 5.600 | 235 | 4,2% | 5.700 | margin terlalu tipis · terlalu mahal |
| Pulsa | Telkomsel 10.000 (SP10) | 10.400 | 827 | 11.227 | 10.750 / 11.200 | 10.900 | 500 | 4,6% | 11.000 | margin aman · kompetitif |
| Pulsa | Telkomsel 25.000 (SM25) | 24.809 | 928 | 25.737 | 25.250 / 25.613 | 25.400 | 591 | 2,3% | 26.100 | margin aman · kompetitif |
| Pulsa | Telkomsel 50.000 (SM50) | 50.100 | 1.103 | 51.203 | 49.750 / 50.063 | 50.400 | 300 | 0,6% | 52.700 | margin terlalu tipis · terlalu mahal |
| Pulsa | Telkomsel 100.000 (SP100) | 97.200 | 1.438 | 98.638 | 97.750 / 98.775 | 98.200 | 1.000 | 1,0% | 102.100 | margin aman · kompetitif |
| PPOB | PLN 20.000 | 22.170 | 907 | 23.077 | 21.240 / 21.870 | 22.400 | 230 | 1,0% | 23.300 | margin terlalu tipis · HPP > pasar |
| PPOB | PLN 50.000 | 52.185 | 1.118 | 53.303 | 51.595 / 52.048 | 52.500 | 315 | 0,6% | 54.800 | margin terlalu tipis · terlalu mahal |
| PPOB | PLN 100.000 | 101.375 | 1.464 | 102.839 | 101.595 / 102.048 | 102.000 | 625 | 0,6% | 106.500 | margin aman · kompetitif |
| PPOB | PLN 200.000 | 201.830 | 2.171 | 204.001 | 201.425 / 201.425 | 202.900 | 1.070 | 0,5% | 212.000 | margin terlalu tipis · HPP > pasar |
| Game | Mobile Legends A – 28 Dmd | 8.091 | 811 | 8.902 | 8.602 / 8.900 | 8.600 | 509 | 5,9% | 8.500 | aman · kompetitif |
| Game | Mobile Legends A – 85 Dmd | 24.726 | 929 | 25.655 | 24.730 / 25.580 | 25.500 | 774 | 3,0% | 26.000 | aman · kompetitif |
| Game | Mobile Legends A – 170 Dmd | 48.927 | 1.103 | 50.030 | 49.459 / 51.160 | 50.400 | 1.473 | 2,9% | 51.400 | aman · kompetitif |
| Game | Mobile Legends A – 240 Dmd | 73.920 | 1.276 | 75.196 | 69.888 / 71.313 | 75.100 | 1.180 | 1,6% | 77.700 | aman · **terlalu mahal (HPP > pasar)** |
| Game | Mobile Legends A – 568 Dmd | 159.979 | 1.902 | 161.881 | 161.280 / 164.519 | 164.500 | 4.521 | 2,7% | 168.000 | aman · kompetitif (dibatasi pasar) |
| Game | Mobile Legends A – 2010 Dmd | 536.599 | 4.250 | 540.849 | 537.600 / 555.248 | 552.700 | 16.101 | 2,9% | 563.500 | aman · kompetitif |
| Game | Free Fire – 5 Dmd | 781 | 758 | 1.539 | 912 / 956 | 1.100 | 319 | 29% | 900 | fee > harga · terlalu mahal (total bayar) |
| Game | Free Fire – 70 Dmd | 8.513 | 814 | 9.327 | 9.603 / 9.802 | 9.100 | 587 | 6,5% | 9.000 | aman · kompetitif |
| Game | Free Fire – 140 Dmd | 17.025 | 874 | 17.899 | 20.000 / 20.000 | 17.600 | 575 | 3,3% | 17.900 | aman · kompetitif (ada ruang naik) |
| Game | Free Fire – 355 Dmd | 42.563 | 1.058 | 43.621 | 48.221 / 49.111 | 43.900 | 1.337 | 3,1% | 44.700 | aman · kompetitif (ada ruang naik) |
| Game | Free Fire – 720 Dmd | 85.101 | 1.364 | 86.465 | 96.443 / 98.222 | 87.700 | 2.599 | 3,0% | 89.400 | aman · kompetitif (ada ruang naik) |
| Game | PUBG ID – 60 UC (S13) | 16.571 | 869 | 17.440 | 16.700 / 16.700 | 16.900 | 329 | 1,9% | 17.400 | margin tipis · terlalu mahal |
| Game | PUBG ID – 325 UC (S13) | 77.890 | 1.310 | 79.200 | 80.000 / 80.000 | 80.000 | 2.110 | 2,6% | 81.800 | aman · kompetitif (dibatasi pasar) |
| Game | PUBG ID – 660 UC (S13) | 169.082 | 1.952 | 171.034 | 161.000 / 161.000 | 171.700 | 2.618 | 1,5% | 177.600 | aman · **terlalu mahal (HPP > pasar)** |
| Game | Genshin – 60 GC | 18.540 | 883 | 19.423 | 16.500 / 16.500 | 18.900 | 360 | 1,9% | 19.500 | **HPP > pasar, tidak kompetitif** |
| Game | Genshin – 300+30 | 90.640 | 1.394 | 92.034 | 81.000 / 81.000 | 92.000 | 1.360 | 1,5% | 95.200 | **HPP > pasar** |
| Game | Genshin – 980+110 | 288.400 | 2.800 | 291.200 | 255.000 / 255.000 | 292.800 | 4.400 | 1,5% | 302.900 | **HPP > pasar** |
| Game | Valorant 475 VP | 53.336 | 1.135 | 54.471 | 56.000 / 56.000 | 55.000 | 1.664 | 3,0% | 56.100 | aman · kompetitif |
| Game | Valorant 1000 VP | 106.672 | 1.520 | 108.192 | 112.000 / 112.000 | 109.900 | 3.228 | 2,9% | 112.100 | aman · kompetitif |
| Game | Valorant 2050 VP | 213.345 | 2.289 | 215.634 | 224.000 / 224.000 | 219.800 | 6.455 | 2,9% | 224.100 | aman · kompetitif |

> Genshin, PUBG 660 dan ML 240 tetap dihitung dengan harga minimum skenario Rendah, tetapi statusnya **berpotensi terlalu mahal**: modal VIP sudah ≥ harga pasar. Keputusan bisnis: jual tipis/rugi tipis sebagai pemikat, atau tidak menjual/menyembunyikan nominal itu.

### Ringkasan klasifikasi (3.478 produk non-sosmed, basis harga rekomendasi)
| Klasifikasi | Jumlah |
|---|---|
| Margin aman | 3.470 |
| Margin terlalu tipis | 8 (Telkomsel SP5/SM5/SM50/SM100, PLN 20/50/100/200) |
| Berpembanding: kompetitif | 58 (44 + 14 dibatasi pasar) |
| Berpembanding: harga berpotensi terlalu mahal | 55 (HPP ≥ pasar atau harga minimum > median) |
| **Data pasar belum cukup** | **3.365** |
| Harga ALIGO saat ini (asumsi 5%) dibanding pasar, dari 113 produk | 61 di atas pasar (>2%), 52 dalam rentang |

### Contoh lain di CSV
Kolom di `rekomendasi_harga_produk.csv`: `kelompok, sub, kode, produk, status, hpp_member, hpp_reseller, hpp_h2h, fee_qris, fee_va, fee_ewallet, fee_min, total_cost, harga_pasar_min, harga_pasar_median, sumber_pasar, jual_low, jual_normal, jual_safe, harga_jual_rekomendasi, profit_bersih, margin_persen, profit_jika_fee_ditanggung_aligo, total_bayar_customer_qris, harga_aligo_saat_ini_asumsi5persen, kelas_harga_saat_ini, kelas_margin, kelas_pasar, catatan`.

Contoh e-money (tidak ada pembanding, klasifikasi "data belum cukup"):

| Produk | HPP | Fee QRIS | Harga Jual | Total Bayar | ALIGO saat ini (asumsi) |
|---|---|---|---|---|---|
| DANA 10.000 | 10.350 | 827 | 10.900 | 11.727 | 10.900 |
| DANA 50.000 | 50.350 | 1.107 | 50.900 | 52.007 | **52.900** |
| DANA 100.000 | 100.350 | 1.460 | 101.400 | 102.860 | **105.400** |

---

## 8. Sosmed (harga per 1000)

Per-1000 HPP Member: min Rp37, median Rp28.525, maks Rp10.459.386 (rentang sangat lebar; cek outlier di CSV sebelum dijual).

Rumus rekomendasi: `harga jual per 1000 = ceil100(HPP/1000 × 1,6)` (normal); rendah ×1,3; aman ×2,0. Harga transaksi `= ceil100(harga_per_1000 × qty / 1000)`. Kuantitas acuan = 1.000 (dibatasi min/max layanan). Fee QRIS dihitung pada harga transaksi.

| Contoh layanan | Min–Maks | HPP/1000 (M / R) | Qty | HPP aktual | Fee | Jual/1000 (normal) | Jual qty | Profit | Margin |
|---|---|---|---|---|---|---|---|---|---|
| Facebook Group Member (id 909) | 10–50.000 | 4.696 / 4.650 | 1.000 | 4.696 | 804 | 7.600 | 7.600 | 2.904 | 38,2% |
| Facebook Post Likes S2 (id 504) | 10–1.000.000 | 14.137 / 14.000 | 1.000 | 14.137 | 909 | 22.700 | 22.700 | 8.563 | 37,7% |
| Instagram Followers Asing S2 (id 16) | 10–1.000.000 | 140.371 / 120.318 | 1.000 | 140.371 | 2.323 | 224.600 | 224.600 | 84.229 | 37,5% |
| Telegram Reactions (id 28) | 15–1.000.000 | 7.777 / 6.666 | 1.000 | 7.777 | 838 | 12.500 | 12.500 | 4.723 | 37,8% |
| Youtube Likes (id 562) | 10–5.000.000 | 103.954 / 102.945 | 1.000 | 103.954 | 1.915 | 166.400 | 166.400 | 62.446 | 37,5% |

- **368 layanan** memiliki minimum ≤ 10 unit: order sekecil itu hampir gratis (mis. 10 unit = Rp47) sementara fee gateway ≥ Rp750. **Wajib set minimum nilai order** (mis. ≥ Rp10.000) atau minimum kuantitas di storefront.
- 128 layanan: fee QRIS > 10% dari harga transaksi pada qty acuan.
- Pembanding pasar (sumber sekunder, hasil pencarian, **belum diverifikasi per layanan**): Raja Iklan IG followers Indonesia ±Rp100.000/1000, TikTok ±Rp50.000/1000; Sribu 1.000 followers mulai Rp99.000; artikel Undrctrl menyebut SMM panel Rp15.000–80.000/1000. Karena tidak ada pembanding per layanan → status **"data belum cukup"**; margin "aman" berdasarkan skenario di atas saja. Kategori followers Indonesia perlu dicek manual ke pasar sebelum menerapkan +60%.

---

## 9. Rekomendasi tindak lanjut (belum dilakukan)

1. **Cek nilai aktual `payment_settings` di database produksi** dan samakan dengan tabel Tripay (§3): VA Rp4.250 (BCA Rp5.500), e-wallet 3% min Rp1.000, Alfamart Rp3.500, QRIS Rp750 + 0,7%. Ini kebocoran margin paling pasti.
2. **Turunkan margin default PPOB** dari 5% ke skema flat/pembulatan kecil (skenario di §5); pertahankan margin persen untuk game.
3. **Hilangkan/naikkan nominal kecil** (≤ Rp10.000) untuk metode Tripay, atau tawarkan QRIS Manual (fee 0) untuk nominal kecil.
4. **Set minimum order sosmed** dan minimum kuantitas.
5. **Nominal dengan HPP ≥ pasar** (Genshin, PUBG 660, ML 240): sembunyikan atau terima margin tipis sebagai keputusan bisnis.
6. **Nominal dengan ruang naik** (FF 140/355/720: pasar ±Rp2.000–11.000 lebih tinggi): boleh naikkan sampai median pasar.
7. Pertimbangkan memakai **harga H2H** bila akun API memang dikenai tier itu (belum terverifikasi).

---

## 10. Asumsi dan keterbatasan

- HPP = kolom **Member** (asumsi `basic`=Member). Reseller/H2H tersedia di CSV.
- Fee dihitung dari harga jual (bukan total tagihan); selisih diabaikan.
- Kanal referensi: fee termurah antara QRIS dan VA. Gerai retail dan e-wallet tersedia di CSV (`fee_va`, `fee_ewallet`) tetapi tidak dipakai sebagai referensi.
- "Harga ALIGO saat ini" hanya **asumsi** dari default env (5% + pembulatan Rp100). Margin per layanan/kategori di DB tidak dibaca.
- Threshold skenario margin (§5) adalah asumsi analisis, bukan standar pasar.
- Harga pasar dari WebFetch/WebSearch, hanya 1–3 sumber per produk, Codashop ML memakai harga promo "mulai dari"; koreksi PPN ×1,11 untuk Codashop FF/Genshin adalah inferensi.
- VIPayment: Pulsa Transfer tidak terbaca; harga VIP bisa berubah sewaktu-waktu (mis. XLP20 tampil Rp22.040 dengan status Empty).
- Tidak ada: transaksi, perubahan DB/kode, commit, push. Berkas ini dan CSV di `docs/audit-harga-2026-09-24/` adalah satu-satunya perubahan pada project (belum di-commit).
