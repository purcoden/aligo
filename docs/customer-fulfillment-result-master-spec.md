# Customer Fulfillment Result — Master Specification

| | |
|---|---|
| Status | **Draft untuk review** (belum ada implementasi) |
| Tanggal | 2026-09-26 |
| Cakupan | Produk `game` dan `prepaid` ALIGO yang aktif |
| Perubahan repo | Hanya dokumen ini. Tidak ada PHP, JS, Blade, config, migration, DB write, commit, maupun push. |

Dokumen ini menetapkan **apa yang dilihat customer setelah pembayaran berhasil dan fulfillment selesai**, untuk setiap SKU aktif, serta rancangan teknis yang berlaku untuk seluruh produk (bukan solusi khusus satu produk).

Rantai sumber kebenaran:

```
SKU → Product Profile → Form/Input → Fulfillment → Result Parser → Customer Result → Frontend + Email
```

---

## 1. Scope

### 1.1 Yang masuk dan yang dikeluarkan

| | |
|---|---|
| Masuk | `kind = game` dan `kind = prepaid` (PPOB, pulsa, paket, e-wallet, TV, PLN, voucher, streaming/aplikasi digital) |
| Dikeluarkan | Social Media (`kind = social`), Joki (`meta.joki`), Via Login (kategori #45, #58, #67, #118), SKU `MLVILOG*` (inactive), kategori uji (#230), dan kategori yang tidak aktif di ALIGO |

### 1.2 Basis populasi SKU aktif (penting)

Sesi penyusunan spec ini **tidak punya akses ke VPS/database produksi**. Populasi "SKU aktif" diturunkan dari sumber terbaik yang ada di repo, lalu dicocokkan per `kode`:

| Sumber | Peran |
|---|---|
| `docs/audit-harga-2026-09-24/rekomendasi_harga_produk.csv` (pembacaan daftar produk VIP Reseller, 24 Sep 2026 ±04.30 WIB) | Daftar SKU yang ada di provider beserta status |
| `database/aligo.sql` (8 Sep 2026) | Kategori, `input_type`, deskripsi provider, `meta.type` per kode |
| `database/data/data_tujuan_category_mappings.php`, `config/vipayment.php`, kode aplikasi | Form/input, alur request |
| Sampel dan keputusan produk dari pemilik (enam sampel produksi + daftar produk di brief tugas) | Bukti tingkat produksi |

| Langkah populasi | Jumlah SKU |
|---|---|
| Daftar provider 24 Sep (Game & Streaming 1.954 + Pulsa & PPOB 1.524) | 3.478 |
| dikurangi Roblox Via Login (#118, ditandai "DIBLOK di ALIGO" pada CSV) | −16 |
| dikurangi kategori nonaktif di ALIGO (Dragonheir Silent Gods #9: 53; Alight Motion #21: 1) | −54 |
| **SKU aktif dalam scope yang dipetakan** | **3.408** (89 kategori game + 22 kategori prepaid = 111 kategori) |

Catatan:
- 73 SKU baru pada daftar 24 Sep tidak ada di dump lokal (Voucher Roblox 41, Delta Force (Steam) 21, State of Survival 9, Netflix 2). Kategorinya ditetapkan dari nama provider (Delta Force (Steam) → #39). Ini asumsi yang harus dicek pada ekspor produksi.
- Status provider pada populasi: Tersedia 2850, Empty 539, Cut Off 19. SKU `Empty`/`Cut Off` tetap dipetakan karena bisa kembali tersedia dan tetap tampil "Habis" di storefront bila `is_active`.
- Tidak ada SKU `MLVILOG*` pada daftar 24 Sep. Kode aplikasi tetap **tidak** punya penjaga tingkat SKU untuk pola itu (lihat bug BUG-13).

### 1.3 Pemetaan adalah fungsi total

Setiap SKU (termasuk SKU baru di masa depan) di-resolve oleh aturan pada §3.3–3.4 ke tepat satu profil. Mapping ini karena itu **tetap berlaku bila populasi produksi berbeda dari populasi di atas**. Prosedur validasi terhadap produksi ada di Lampiran C.

### 1.4 Definisi Confidence

Hanya tiga nilai yang dipakai:

| Nilai | Arti | Contoh |
|---|---|---|
| `CONFIRMED` | Ada sampel produksi dari keluarga produk yang sama (dilaporkan pemilik), atau keluarga produk itu disebut eksplisit oleh pemilik sebagai hasil validasi | PLN (token), Canva Anggota (link), CapCut (akses), Netflix (akses), Mobile Legends (status), Telkomsel (status), DANA (status), voucher Steam/PSN/Garena/Megaxus/Razer/PB/Alfamart/Indomaret (kode) |
| `INFERRED_FROM_PRODUCT` | Disimpulkan dari sifat produk: kategori, bentuk form, nama SKU | Topup game selain yang disebut, Apple/Fortnite/Google Play (kode), Gemini Anggota (link) |
| `INFERRED_FROM_PROVIDER` | Disimpulkan dari data provider: `meta.type`, deskripsi produk, alur order | Pulsa/paket per `meta.type`, ML Gift ("wajib berteman"), Spotify/YouTube per pola kode |

Dua batasan: (1) `CONFIRMED` di sini berarti dilaporkan pemilik, bukan diverifikasi ulang pada sesi ini; (2) **format `note` untuk CODE belum punya sampel** pada bahan yang saya terima, sehingga parser CODE wajib melewati fase shadow (§16) sebelum tampil ke customer.

---

## 2. Final Result Modes

Enam mode. Progress/processing/pending/error adalah **state**, bukan mode (§11).

| Mode | Result type | Kapan | Yang dilihat customer | Sumber data | Akses |
|---|---|---|---|---|---|
| `STATUS_ONLY` | `status` | Produk masuk otomatis ke akun/nomor/ID tujuan | "Berhasil dikirim" + ringkasan aman (produk, tujuan dimasker, waktu) | Status transaksi + snapshot profil. **`note` tidak dibaca sama sekali.** | Status: reference cukup |
| `TOKEN` | `token` | Customer harus memasukkan token sendiri (PLN) | Token besar terkelompok, Salin, info pendukung aman | Parser `pln_token` atas `note` final | Bukti kepemilikan |
| `CODE` | `code` | Customer harus menukar kode/voucher | Kode (satu atau banyak), Salin, cara pakai dari profil | Parser `code` atas `note` final | Bukti kepemilikan |
| `LINK` | `link` | Customer harus membuka undangan/link | Tombol Buka, Salin Link, langkah singkat | Parser `url_https` atas `note` final | Bukti kepemilikan |
| `ACCESS` | `access` | Customer menerima akun/akses login | Baris label:nilai, password disembunyikan, ketentuan pakai | Parser `access_fields` atas `note` final | Bukti kepemilikan |
| `ASSISTED` | `instruction` | Perlu tindakan customer/admin setelah order | Langkah berikutnya (teks milik ALIGO dari profil) + bantuan WhatsApp | Profil (teks statis). Bukan dari `note`. | Status: reference cukup (tidak ada rahasia) |

Ringkasan jumlah SKU:

| Result Mode | Result Type | Jumlah SKU | Game | Prepaid |
|---|---|---|---|---|
| STATUS_ONLY | status | 3068 | 1569 | 1499 |
| TOKEN | token | 8 | 0 | 8 |
| CODE | code | 280 | 263 | 17 |
| LINK | link | 7 | 7 | 0 |
| ACCESS | access | 24 | 24 | 0 |
| ASSISTED | instruction | 21 | 21 | 0 |
| **TOTAL** |  | 3408 | 1884 | 1524 |

Aturan pembeda yang dipakai (bukan substring nama):
- Kata "Voucher" **tidak** berarti `CODE`. Voucher operator (Telkomsel/XL/Smart/Axis/Indosat) tetap `STATUS_ONLY`. Yang menentukan: kategori, `meta.type`, pola kode SKU, dan bentuk form (`voucher_no_target`).
- Mata uang dalam game ("40 Vouchers" Arena of Valor, "99 Voucher" Dynasty Heroes) adalah `STATUS_ONLY`.
- Produk yang membutuhkan tindakan customer setelah hasil diterima (memasukkan token, menukar kode, membuka link, login) selalu masuk mode delivery. Produk yang hanya menunggu proses di sisi provider selalu `STATUS_ONLY`.

---

## 3. Final SKU Mapping

### 3.1 Ringkasan

**Per Form/Input**

| Form/Input | Jumlah SKU | STATUS_ONLY | TOKEN | CODE | LINK | ACCESS | ASSISTED |
|---|---|---|---|---|---|---|---|
| phone | 1452 | 1447 |  |  |  | 5 |  |
| game_id | 929 | 929 |  |  |  |  |  |
| game_id_zone | 396 | 375 |  |  |  |  | 21 |
| voucher_no_target | 280 |  |  | 280 |  |  |  |
| game_id_server | 157 | 157 |  |  |  |  |  |
| game_id_server_text | 92 | 92 |  |  |  |  |  |
| customer_id | 52 | 52 |  |  |  |  |  |
| email | 20 |  |  |  | 7 | 13 |  |
| payment_link | 16 | 16 |  |  |  |  |  |
| pln | 8 |  | 8 |  |  |  |  |
| email_profile | 4 |  |  |  |  | 4 |  |
| device_type | 2 |  |  |  |  | 2 |  |
| **TOTAL** | 3408 | 3068 | 8 | 280 | 7 | 24 | 21 |

**Per Confidence**

| Confidence | Jumlah SKU |
|---|---|
| CONFIRMED | 1622 |
| INFERRED_FROM_PRODUCT | 973 |
| INFERRED_FROM_PROVIDER | 813 |

### 3.2 Mapping per kategori (111 kategori, 3.408 SKU)

Kolom Form dan Result Mode menampilkan sebaran bila satu kategori memuat lebih dari satu pola. Conf: C = CONFIRMED, P = INFERRED_FROM_PRODUCT, V = INFERRED_FROM_PROVIDER. Rule merujuk §3.3.

| Kind | ID | Category | SKU | Form | Result Mode (jml SKU) | Rule | Conf (C/P/V) |
|---|---|---|---|---|---|---|---|
| game | 1 | Mobile Legends | 359 | game_id_zone | STATUS_ONLY 338, ASSISTED 21 | G01 G02 G30 | C335/V24 |
| game | 4 | Voucher Roblox | 41 | voucher_no_target | CODE 41 | G07 G08 | C30/V11 |
| game | 5 | PUBG Mobile (GLOBAL) | 10 | game_id (6), voucher_no_target (4) | STATUS_ONLY 6, CODE 4 | G03 G30 | C6/P4 |
| game | 6 | Call of Duty Mobile (Indonesia) | 12 | game_id | STATUS_ONLY 12 | G30 | P12 |
| game | 7 | Arena Breakout | 23 | game_id | STATUS_ONLY 23 | G30 | P23 |
| game | 10 | PUBG Mobile (ID) | 31 | game_id | STATUS_ONLY 31 | G30 | C31 |
| game | 11 | Honor of Kings Global | 20 | game_id | STATUS_ONLY 20 | G30 | P20 |
| game | 13 | Zenless Zone Zero (ZZZ) | 1 | game_id_server | STATUS_ONLY 1 | G30 | P1 |
| game | 14 | King of Avalon | 7 | game_id | STATUS_ONLY 7 | G30 | P7 |
| game | 15 | Magic Chess: Go Go | 20 | game_id_zone | STATUS_ONLY 20 | G30 | P20 |
| game | 16 | Marvel Rivals | 12 | game_id | STATUS_ONLY 12 | G30 | P12 |
| game | 17 | Arena Breakout: Infinite (PC) | 6 | game_id | STATUS_ONLY 6 | G30 | P6 |
| game | 18 | Ace Racer | 12 | game_id_server | STATUS_ONLY 12 | G30 | P12 |
| game | 19 | AFK Journey | 6 | game_id | STATUS_ONLY 6 | G30 | P6 |
| game | 20 | Astral Guardians: Cyber Fantasy | 7 | game_id_server_text | STATUS_ONLY 7 | G30 | P7 |
| game | 22 | Amazon Prime Video | 2 | email_profile | ACCESS 2 | G24 | C2 |
| game | 23 | Age of Empires Mobile | 15 | game_id_server_text | STATUS_ONLY 15 | G30 | P15 |
| game | 24 | Arena of Valor | 28 | game_id | STATUS_ONLY 28 | G30 | P28 |
| game | 27 | Bstation Premium | 3 | email | ACCESS 3 | G24 | C3 |
| game | 28 | Blood Strike | 26 | game_id_server | STATUS_ONLY 26 | G30 | P26 |
| game | 29 | Be The King | 13 | game_id_server_text | STATUS_ONLY 13 | G30 | P13 |
| game | 31 | Canva Pro | 4 | email | LINK 4 | G10 | C2/V2 |
| game | 32 | CapCut Pro | 2 | phone | ACCESS 2 | G13 | C2 |
| game | 33 | Castle Duels | 15 | game_id_server | STATUS_ONLY 15 | G30 | P15 |
| game | 38 | Delta Force (Garena) | 15 | game_id | STATUS_ONLY 15 | G30 | P15 |
| game | 39 | Delta Force | 21 | game_id | STATUS_ONLY 21 | G30 | P21 |
| game | 42 | Dragon Raja | 17 | game_id | STATUS_ONLY 17 | G30 | P17 |
| game | 43 | Dynasty Heroes | 14 | game_id_server_text | STATUS_ONLY 14 | G30 | P14 |
| game | 44 | Dynasty Warriors: Overlords | 9 | game_id | STATUS_ONLY 9 | G30 | P9 |
| game | 46 | Eggy Party | 7 | game_id_server | STATUS_ONLY 7 | G30 | P7 |
| game | 52 | EA SPORTS FC Mobile | 14 | game_id | STATUS_ONLY 14 | G30 | P14 |
| game | 53 | Free Fire | 119 | game_id | STATUS_ONLY 119 | G30 | C119 |
| game | 54 | Free Fire Global | 8 | game_id | STATUS_ONLY 8 | G30 | C8 |
| game | 55 | Free Fire Max | 114 | game_id | STATUS_ONLY 114 | G30 | C114 |
| game | 56 | Free Fire Max Global | 5 | game_id | STATUS_ONLY 5 | G30 | C5 |
| game | 59 | Farlight 84 | 14 | game_id | STATUS_ONLY 14 | G30 | P14 |
| game | 60 | Football Master 2 | 8 | game_id | STATUS_ONLY 8 | G30 | P8 |
| game | 63 | Gemini | 6 | email | LINK 3, ACCESS 3 | G11 G12 | P6 |
| game | 65 | Genshin Impact | 14 | game_id_server | STATUS_ONLY 14 | G30 | P14 |
| game | 66 | Voucher Garena Shell | 4 | voucher_no_target | CODE 4 | G09 | C4 |
| game | 68 | Growtopia | 11 | game_id | STATUS_ONLY 11 | G30 | C11 |
| game | 69 | Garena Undawn | 32 | game_id | STATUS_ONLY 32 | G30 | P32 |
| game | 70 | Honkai Star Rail | 7 | game_id_server | STATUS_ONLY 7 | G30 | P7 |
| game | 71 | Honkai Impact 3 | 29 | game_id | STATUS_ONLY 29 | G30 | P29 |
| game | 72 | Infinite Borders | 9 | game_id | STATUS_ONLY 9 | G30 | P9 |
| game | 73 | Identity V | 19 | game_id_server | STATUS_ONLY 19 | G30 | P19 |
| game | 74 | iQIYI Premium | 1 | email | ACCESS 1 | G24 | C1 |
| game | 76 | LifeAfter | 8 | game_id_server | STATUS_ONLY 8 | G30 | P8 |
| game | 77 | Likee | 14 | game_id | STATUS_ONLY 14 | G30 | P14 |
| game | 78 | Lita | 12 | game_id | STATUS_ONLY 12 | G30 | P12 |
| game | 79 | Lords Mobile | 10 | game_id | STATUS_ONLY 10 | G30 | P10 |
| game | 80 | Love and Deepspace | 8 | game_id_server | STATUS_ONLY 8 | G30 | P8 |
| game | 81 | League of Legends | 6 | game_id | STATUS_ONLY 6 | G30 | P6 |
| game | 83 | Light of Thel: New Era | 13 | game_id | STATUS_ONLY 13 | G30 | P13 |
| game | 84 | Magic Chess: Go Go (Global) | 17 | game_id_zone | STATUS_ONLY 17 | G30 | P17 |
| game | 85 | Voucher Megaxus | 6 | voucher_no_target | CODE 6 | G09 | C6 |
| game | 99 | Steam Wallet Code | 84 | voucher_no_target | CODE 84 | G09 | C84 |
| game | 102 | Metal Slug Awakening | 51 | game_id | STATUS_ONLY 51 | G30 | P51 |
| game | 104 | NBA Infinite (Europe) | 8 | game_id_server | STATUS_ONLY 8 | G30 | P8 |
| game | 105 | PUBG : New State Mobile | 6 | game_id | STATUS_ONLY 6 | G30 | P6 |
| game | 106 | Netflix Premium | 2 | device_type | ACCESS 2 | G14 | C2 |
| game | 108 | One Punch Man | 11 | game_id_server_text | STATUS_ONLY 11 | G30 | P11 |
| game | 109 | Point Blank (ID) | 7 | game_id (6), voucher_no_target (1) | STATUS_ONLY 6, CODE 1 | G04 G30 | C6/P1 |
| game | 117 | Ragnarok M Eternal Love (SEA) | 13 | game_id_server | STATUS_ONLY 13 | G30 | P13 |
| game | 119 | Ragnarok Origin Classic | 16 | payment_link | STATUS_ONLY 16 | G30 | P16 |
| game | 121 | RagnaroK X Next Generation | 24 | game_id_server_text | STATUS_ONLY 24 | G30 | P24 |
| game | 124 | Rush Royale | 16 | game_id | STATUS_ONLY 16 | G30 | P16 |
| game | 125 | Revelation Infinite Journey | 84 | game_id | STATUS_ONLY 84 | G30 | P84 |
| game | 126 | Voucher Razer Gold | 7 | voucher_no_target | CODE 7 | G09 | C7 |
| game | 127 | Sausage Man | 8 | game_id | STATUS_ONLY 8 | G30 | P8 |
| game | 128 | State of Survival: Zombie War | 27 | game_id | STATUS_ONLY 27 | G30 | P27 |
| game | 129 | Spotify Premium | 2 | email_profile | ACCESS 2 | G18 | C2 |
| game | 130 | Super Sus | 5 | game_id | STATUS_ONLY 5 | G30 | P5 |
| game | 133 | Youtube Premium | 2 | email | ACCESS 2 | G21 | V2 |
| game | 135 | Tom and Jerry Chase | 8 | game_id_server | STATUS_ONLY 8 | G30 | P8 |
| game | 138 | Valorant | 22 | game_id | STATUS_ONLY 22 | G30 | C22 |
| game | 139 | Voucher PB Zepetto | 7 | voucher_no_target | CODE 7 | G09 | C7 |
| game | 141 | Vidio Premier | 2 | email | ACCESS 2 | G24 | C2 |
| game | 142 | Vision Plus | 1 | phone | ACCESS 1 | G24 | C1 |
| game | 143 | Viu Premium | 2 | phone | ACCESS 2 | G24 | C2 |
| game | 144 | Voucher PSN | 104 | voucher_no_target | CODE 104 | G09 | C104 |
| game | 146 | Voucher Valorant | 20 | game_id (16), voucher_no_target (4) | STATUS_ONLY 16, CODE 4 | G05 G06 | C4/P16 |
| game | 147 | WeTV Premium | 2 | email | ACCESS 2 | G24 | C2 |
| game | 148 | Watcher Of Realms | 8 | game_id_server_text | STATUS_ONLY 8 | G30 | P8 |
| game | 149 | War Robots | 5 | game_id_server | STATUS_ONLY 5 | G30 | P5 |
| game | 150 | Whiteout Survival | 21 | game_id | STATUS_ONLY 21 | G30 | P21 |
| game | 151 | Zepeto | 36 | game_id | STATUS_ONLY 36 | G30 | P36 |
| game | 152 | Zenless Zone Zero | 6 | game_id_server | STATUS_ONLY 6 | G30 | P6 |
| game | 252 | Google Play Us Region | 1 | voucher_no_target | CODE 1 | G09 | P1 |
| prepaid | 153 | AXIS | 107 | phone | STATUS_ONLY 107 | P09 P10 | V107 |
| prepaid | 156 | BY.U | 54 | phone | STATUS_ONLY 54 | P10 | V54 |
| prepaid | 159 | DANA | 23 | phone | STATUS_ONLY 23 | P04 | C23 |
| prepaid | 161 | TRI | 154 | phone | STATUS_ONLY 154 | P10 | V154 |
| prepaid | 162 | SMART | 58 | phone | STATUS_ONLY 58 | P09 P10 | V58 |
| prepaid | 164 | TELKOMSEL | 650 | phone | STATUS_ONLY 650 | P09 P10 | C650 |
| prepaid | 165 | GO PAY | 25 | phone | STATUS_ONLY 25 | P04 | V25 |
| prepaid | 169 | INDOSAT | 193 | phone | STATUS_ONLY 193 | P09 P10 | V193 |
| prepaid | 171 | K-VISION DAN GOL | 35 | customer_id | STATUS_ONLY 35 | P05 | P35 |
| prepaid | 173 | LINKAJA | 17 | phone | STATUS_ONLY 17 | P04 | V17 |
| prepaid | 178 | NEX PARABOLA | 17 | customer_id | STATUS_ONLY 17 | P05 | P17 |
| prepaid | 180 | OVO | 24 | phone | STATUS_ONLY 24 | P04 | V24 |
| prepaid | 182 | PLN | 8 | pln | TOKEN 8 | P01 | C8 |
| prepaid | 185 | SHOPEE PAY | 25 | phone | STATUS_ONLY 25 | P04 | V25 |
| prepaid | 187 | SMARTFREN | 5 | phone | STATUS_ONLY 5 | P10 | V5 |
| prepaid | 189 | STARHUB | 4 | phone | STATUS_ONLY 4 | P06 | V4 |
| prepaid | 190 | SUN TELECOM | 6 | phone | STATUS_ONLY 6 | P06 | V6 |
| prepaid | 196 | ALFAMART VOUCHER | 5 | voucher_no_target | CODE 5 | P02 | C5 |
| prepaid | 200 | INDOMARET | 5 | voucher_no_target | CODE 5 | P02 | C5 |
| prepaid | 202 | RAZER GOLD | 7 | voucher_no_target | CODE 7 | P02 | C7 |
| prepaid | 205 | XL | 94 | phone | STATUS_ONLY 94 | P09 P10 | V94 |
| prepaid | 208 | XOX | 8 | phone | STATUS_ONLY 8 | P06 | V8 |

### 3.3 Aturan (rule) yang menentukan mode

Setiap SKU cocok dengan **tepat satu** rule. Rule dievaluasi berurutan (§8.2). Mapping SKU-level lengkap = *default kategori* (§3.2) + *pengecualian tingkat SKU* yang didaftar eksplisit di Lampiran A (340 SKU bukan `STATUS_ONLY`) dan Lampiran B (21 SKU dengan override form).

| Rule | Nama | Kind | SKU | Mode | Type | Conf | Catatan/alasan |
|---|---|---|---|---|---|---|---|
| G01 | ML Gift skin | game | 21 | ASSISTED | instruction | V | Gift skin: wajib berteman dengan akun gift setelah order (deskripsi provider); estimasi 7-10 hari. |
| G02 | ML Gift non-skin | game | 3 | STATUS_ONLY | status | V | Gift Charisma: tanpa syarat berteman; estimasi 30-59 menit. |
| G03 | PUBG Voucher | game | 4 | CODE | code | P | Voucher PUBG Mobile (UC), berbeda dari UC instant. Form kategori meminta Player ID padahal produk kode. |
| G04 | PB Voucher | game | 1 | CODE | code | P | Voucher PB Cash (kode), berbeda dari PB Cash langsung (PBID*). |
| G05 | Valorant Gift Card | game | 4 | CODE | code | C | Valorant Gift Card (kode). |
| G06 | Valorant Riot Cash | game | 16 | STATUS_ONLY | status | P | Riot Cash langsung ke akun (keputusan produk). KONFLIK: form kategori voucher_no_target tidak meminta Riot ID; butuh form game_id. |
| G07 | Roblox Robux voucher | game | 11 | CODE | code | V | Robux di kategori tanpa target = kode Robux/gift card global (tidak ada field username). KONFLIK dengan "Robux = status" bila via login (di luar scope). |
| G08 | Roblox Gift Card | game | 30 | CODE | code | C | Roblox Gift Card (kode). |
| G09 | Voucher kategori | game | 213 | CODE | code | C/P | Kode voucher/gift card; kategori tanpa target (nomor HP kontak dikirim sebagai data_no). |
| G10 | Canva | game | 4 | LINK | link | C/V | Undangan tim Canva (contoh produksi: nama tim + Link Team). |
| G11 | Gemini Head | game | 3 | ACCESS | access | P | Head Invite: akun Google Gemini sudah berlangganan (deskripsi provider "Berupa Akun"). |
| G12 | Gemini Anggota | game | 3 | LINK | link | P | Gemini Anggota: undangan ke Gmail. Bila note tanpa URL, parser jatuh ke status aman. |
| G13 | CapCut | game | 2 | ACCESS | access | C | CapCut: contoh produksi "AKUN=... / KETENTUAN=...". |
| G14 | Netflix Sharing | game | 2 | ACCESS | access | C | Netflix Sharing "VIA LINK LOGIN": contoh produksi "username / Link Login Chat Admin / CARA LOGIN"; customer masih harus chat admin untuk login (instruksi ada di hasil). |
| G18 | Spotify Akun | game | 2 | ACCESS | access | C | Spotify akun (individu/admin). |
| G21 | YouTube Akun | game | 2 | ACCESS | access | V | YouTube akun (Gmail Admin/GSUITE). |
| G24 | Akun streaming | game | 13 | ACCESS | access | C | Akun langganan ("Akun Cek Riwayat Pesanan"): proses otomatis |
| G30 | Topup game | game | 1550 | STATUS_ONLY | status | C/P | Topup langsung ke akun game (ID + server). |
| P01 | PLN token | prepaid | 8 | TOKEN | token | C | Token PLN prabayar. Contoh produksi: token/nama/tarif/kWh dalam satu string. |
| P02 | Voucher prepaid | prepaid | 17 | CODE | code | C | Voucher belanja/gift card; kategori tanpa target. |
| P04 | E-wallet | prepaid | 114 | STATUS_ONLY | status | C/V | Saldo e-wallet otomatis ke nomor. DANA: note = kode provider. |
| P05 | TV | prepaid | 52 | STATUS_ONLY | status | P | Paket TV otomatis ke nomor pelanggan. |
| P06 | Pulsa intl | prepaid | 18 | STATUS_ONLY | status | V | Pulsa internasional otomatis. |
| P09 | Voucher operator | prepaid | 323 | STATUS_ONLY | status | C/V | Voucher operator di kategori nomor HP: otomatis ke nomor (keputusan produk; BUKAN kode). |
| P10 | Pulsa/paket | prepaid | 992 | STATUS_ONLY | status | C/V | Pulsa/paket otomatis ke nomor. Note provider = referensi (mis. API...), tidak ditampilkan. |

Kolom yang dibutuhkan per SKU (Kind, Category, SKU/Code, Product Name, Form, Input, Fulfillment, Result Mode, Result Type, Customer Action, Confidence, Notes) dihasilkan dari rule + tabel form di §4. Ekspor per-SKU 3.408 baris dihasilkan dari aturan ini dan diverifikasi oleh tes cakupan (§15, T-COV-01).

### 3.4 Aturan fallback untuk SKU di luar populasi

SKU baru dari sync (default `is_active = true`, ServiceCatalogSync:184) tidak boleh menghasilkan delivery secara tidak sengaja. Urutan resolusi (mekanisme di §8.2):

1. Override SKU eksplisit (DB) bila ada.
2. Rule SKU (kategori + pola kode / `meta.type`) pada §3.3.
3. Default kategori (§3.2).
4. Default `kind` + `meta.type` (prepaid): `token-pln`→`TOKEN`; `saldo-emoney`, `pulsa-*`, `paket-*`, `streaming-tv`, `voucher-game`→`STATUS_ONLY`.
5. **Default global: `STATUS_ONLY` + penanda `unprofiled`** (peringatan ke admin). Tidak pernah menjadi delivery. Customer tidak melihat `note`.

### 3.5 Pembeda produk mirip (ditetapkan berdasarkan SKU/provider, bukan nama)

| Pasangan | Yang `STATUS_ONLY` | Yang delivery | Pembeda yang dipakai |
|---|---|---|---|
| PUBG | UC instant (kategori #5, #10 kecuali `VPUBM*`) | **`VPUBM*`** "Voucher PUBG Mobile … UC" (`CODE`, 4 SKU) | Pola kode SKU |
| Point Blank | `PBID*` PB Cash langsung (#109) | **`VPB*`** "Voucher … PB Cash" (`CODE`, 1 SKU) dan kategori #139 `VCPB*` (`CODE`) | Pola kode + kategori |
| Valorant | #138 `VAL*` Points/VP; **`VRC*`** Riot Cash (#146, 16 SKU) | **`VVAL*`** Gift Card (#146, `CODE`, 4 SKU) | Pola kode |
| Roblox | – | #4 Gift Card IDR/USD/CAD/SAR/BRL (30 SKU) dan Robux `ROB\d+` (11 SKU); keduanya tanpa target = kode | Kategori tanpa target |
| Voucher operator | Telkomsel 249, Axis 38, Smart 16, Indosat 15, XL 5 (`meta.type = paket-lainnya`, kategori nomor HP) | – | `meta.type` + form `phone` |
| Mobile Legends | `ML*` topup dan Gift Charisma (24−21 = 3 SKU) | **ML Gift skin** (21 SKU, `ASSISTED`: wajib berteman dengan akun gift) | Kode `MLGIFT` + syarat "berteman" |
| Voucher dalam game | Arena of Valor "Vouchers", Dynasty Heroes "Voucher" | – | Kategori topup (`game_id*`) |

### 3.6 Konflik antar sumber dan keputusan

| ID | Konflik | Mapping dipilih | SKU | Alasan |
|---|---|---|---|---|
| K-01 | Deskripsi provider Indosat menyebut aktivasi "*556\*kode voucher#" untuk voucher operator, sementara keputusan produk: voucher operator otomatis | `STATUS_ONLY` | 323 | Keputusan produk + sampel produksi Telkomsel (`API…` = kode provider, bukan hasil). **Risiko tertinggi bila salah**: bila `note` produksi ternyata berisi kode aktivasi, customer tidak menerima barangnya. Diverifikasi di fase shadow (§16). |
| K-02 | Valorant Riot Cash (`VRC*`) `STATUS_ONLY` menurut keputusan produk, tetapi form kategori #146 adalah `voucher_no_target` (tidak meminta Riot ID; `data_no` = nomor HP) | `STATUS_ONLY` + **override form `game_id`** | 16 | Produk otomatis butuh ID tujuan. Bila produksi menunjukkan Riot Cash berupa kode, pindah ke `CODE` dan form tidak berubah. |
| K-03 | Keputusan produk "Roblox Robux ≠ Roblox Gift Card" vs SKU Robux di kategori tanpa target | Robux di #4 = `CODE` | 11 | Tanpa field username, top-up langsung tidak mungkin. Robux via login di luar scope. |
| K-04 | Deskripsi Garena Shell/Megaxus/Razer Gold/Google Play: "Instant Process. Masukan User ID dan Server (jika dibutuhkan)" vs komentar mapping repo: field nomor HP, kode ke Riwayat Pesanan | `CODE` | 18 | Komentar audit form VIP di repo + keputusan produk. |
| K-05 | ML Gift skin: status sukses dari provider vs syarat "wajib berteman dengan akun gift" | `ASSISTED` | 21 | Deskripsi provider. Sukses provider bukan berarti barang sudah sampai. |
| K-06 | Netflix Sharing: sampel `username \| Link Login Chat Admin \| CARA LOGIN` bisa dibaca ACCESS atau ASSISTED | `ACCESS` (instruksi ikut di hasil) | 2 | Sampel produksi berisi data akses nyata. |
| K-07 | Gemini Anggota: undangan ke Gmail, belum ada sampel bahwa `note` berisi URL | `LINK`; bila tanpa URL parser jatuh ke status aman | 3 | Keputusan produk (Gemini invite = link) + aturan default-deny. |
| K-08 | Canva Desainer/Education: hanya Anggota yang punya sampel | `LINK` | 2 | Alur order identik ("Masukan alamat email canva"). |
| K-09 | DANA dan paket data: `note` berupa kode panjang | `STATUS_ONLY`, kode tidak ditampilkan | 1.499 (prepaid) | Kode provider, bukan barang customer. |
| K-10 | 73 SKU tanpa deskripsi lokal | Dipetakan dari kategori + pola kode | 73 | Perlu cek pada ekspor produksi. |

---

## 4. Form/Input Mapping

Semua kategori memakai satu halaman: `resources/views/store/product.blade.php` + `public/assets/js/purchase-panel.js`. Payload dibangun `StorefrontController::purchasePayload()`. Teks preset di `config/vipayment.php` (`account_fields.presets`). Aturan validasi server di `App\Support\DataTujuanField::rules()` dan dipakai `Api\CheckoutController::store` dan `VipTransactionController::store`.

Fakta teknis yang berlaku untuk semua form:
- JS mengirim hanya `service_id`, `target`, `zone`, `quantity` (+ kontak, pembayaran). **`additional_data` tidak pernah dikirim storefront.**
- `target` → `data_no`. `zone` → `data_zone` (hanya jalur `game`; **prepaid tidak mengirim `zone`**, OrderService::dispatch).
- Form dipilih **per kategori** (`resolvedInputType`): override `vip_services.input_type` hanya berlaku bila *semua* SKU di kategori sepakat.
- Form `voucher_no_target`: tidak ada field; `data_no` diisi nomor HP kontak (OrderService::resolveTarget; CheckoutController:134).

| Form | Field & label | Wajib | Validasi existing | maps_to | SKU | Catatan mismatch |
|---|---|---|---|---|---|---|
| `game_id` | "User ID" | ya | `required\|string\|max:190` | `data_no` | 929 | Tidak ada cek format; cek ID hanya untuk keluarga game tertentu |
| `game_id_zone` | "User ID" + "Server" (numerik, auto-cek ≥ 4 digit) | keduanya | zone `required\|string\|max:64` | `data_no`, `data_zone` | 396 | Mobile Legends (359) dan Magic Chess (37) |
| `game_id_server` | "User ID" + "Server/Region" dropdown | keduanya | zone `required`; **tidak dicek ∈ `server_options`** | `data_no`, `data_zone` | 157 | – |
| `game_id_server_text` | "User ID" + "Server" teks | keduanya | sama | `data_no`, `data_zone` | 92 | – |
| `payment_link` | "Link Pembayaran" | ya | `max:255`, **tanpa cek URL** | `data_no` | 16 | Ragnarok Origin Classic (#119) |
| `phone` | "Nomor HP / Nomor Tujuan" | ya | generic; **tanpa cek digit atau normalisasi** | `data_no` | 1.452 | Dipakai juga CapCut, Viu, Vision+ (5 SKU akses) padahal data tidak dipakai untuk pengiriman |
| `customer_id` | "Nomor Pelanggan / Nomor Kartu" | ya | generic | `data_no` | 52 | K-Vision, Nex Parabola |
| `pln` | "Nomor Meter / ID Pelanggan" | ya | generic (hint "11–12 digit" hanya teks) | `data_no` | 8 | Tidak ada cek panjang/digit, tidak ada inquiry meter |
| `email` | "Email" | ya | generic (**bukan rule `email`**) | `data_no` | 20 | Salah ketik → undangan/akun terkirim ke alamat salah |
| `email_profile` | "Email" + "Nama Profil" | email ya; profil **opsional** | zone `max:64` (tidak ada di `ZONE_REQUIRED`) | `data_no`, `data_zone` | 4 | Amazon Prime (2), Spotify (2) |
| `device_type` | "Nama Device" + "Tipe Device" dropdown | keduanya | zone `required` | `data_no`, `data_zone` | 2 | Netflix |
| `voucher_no_target` | (tanpa field) | – | `nullable` | nomor HP kontak → `data_no` | 280 | Lihat override Lampiran B |
| `generic` | "Data Tujuan" | ya | generic | `data_no` | 0 pada populasi | Fallback untuk kategori tanpa `input_type` |

Total SKU per form: `phone` 1452, `game_id` 929, `game_id_zone` 396, `voucher_no_target` 280, `game_id_server` 157, `game_id_server_text` 92, `customer_id` 52, `email` 20, `payment_link` 16, `pln` 8, `email_profile` 4, `device_type` 2.

### 4.1 Override form tingkat SKU yang diperlukan

Form kategori tidak cocok untuk sebagian SKU di dalamnya (21 SKU). Daftar kode lengkap di Lampiran B.

| Category | Form kategori | Form SKU (override yang diperlukan) | Mode | SKU | Kode |
|---|---|---|---|---|---|
| #109 Point Blank (ID) | game_id | voucher_no_target | CODE | 1 | `VPB12000-S13` |
| #5 PUBG Mobile (GLOBAL) | game_id | voucher_no_target | CODE | 4 | `VPUBM60-S13, VPUBM325-S13, VPUBM660-S13, VPUBM1800-S13` |
| #146 Voucher Valorant | voucher_no_target | game_id | STATUS_ONLY | 16 | `VRC45-S22, VRC75-S22, VRC475-S130, VRC149K-S22, VRC950-S130, VRC149K-S130, VRC219K-S22, VRC219K-S130, VRC359K-S22, VRC1905-S130, VRC2380-S130, VRC359K-S130, VRC3330-S130, VRC739K-S22, VRC4760-S130, VRC9520-S130` |

### 4.2 Cek ID (nickname)

- Hanya `kind = game` yang cocok substring `config('vipayment.nickname')` terhadap `vip_services.category`: Mobile Legends, Genshin, Honkai Star Rail, Free Fire, PUBG, Valorant, Point Blank (`VipService::nicknameLookup`).
- Ditegakkan **hanya di JS** (`requireCheck`, purchase-panel.js:266,1499). `CheckoutController` tidak memanggil `gameNickname()`.
- Pada populasi, 13 kategori (722 SKU) terkena pencocokan ini. Dua di antaranya salah: **#146 Voucher Valorant** (20 SKU, produk tanpa target) dan **#105 PUBG : New State Mobile** (6 SKU, game berbeda dari `pubgm`). Lihat BUG-02 dan BUG-03.

---

## 5. Fulfillment Mapping

### 5.1 Alur dan payload provider (kode: `App\Services\Vipayment\*`)

```
Tripay lunas → PaymentService → OrderService::fulfill → sendToProvider → VipaymentClient::order*
   → applyOrderResponse (trx_id, status, note, price, balance, service)         [jalur A]
   → webhook /webhooks/vipayment | polling vipayment:reconcile
   → Reconciler::verifyAndApply → VipaymentClient::status() → TransactionUpdater::apply [jalur B]
```

| Flow | Endpoint | Payload (form-encoded; nilai kosong/null dibuang) | Kind |
|---|---|---|---|
| Order game | `POST {base}/game-feature` | `type=order`, `service`, `data_no`, `data_zone`, `post_additional_data`, `key`, `sign` | game |
| Order prepaid | `POST {base}/prepaid` | `type=order`, `service`, `data_no`, `key`, `sign` | prepaid |
| Status | `POST {base}/{game-feature\|prepaid}` | `type=status`, `trxid` | keduanya |
| Cek ID | `POST {base}/game-feature` | `type=get-nickname`, `code`, `target`, `additional_target` | game (subset) |
| Webhook | inbound | Header `X-Client-Signature = md5(api_id+api_key)`; payload hanya **pemicu**, status diverifikasi ulang lewat `status()` | keduanya |

### 5.2 Field response: disimpan vs dibuang

| Field provider | Disimpan di | Boleh ke customer? |
|---|---|---|
| `trxid` | `vip_transactions.trx_id` | **Tidak** (ID internal provider) |
| `status` | `status` (dinormalisasi) | Ya, lewat label |
| `note` | `note` (timpa; nilai kosong tidak menghapus nilai lama) | **Tidak mentah.** Hanya lewat parser sesuai mode. |
| `price` | `cost_price` | **Tidak** |
| `balance` | `meta.provider_balance` | **Tidak** |
| `service` | `meta.provider_service` | **Tidak** |
| `remain`, `count`, `zone` | `meta.remain/count/zone` | Tidak (tidak dipakai di scope) |
| Field lain (`data`, dll.) | Dibuang; payload mentah webhook tetap di `vip_webhook_logs.payload` | Tidak |

### 5.3 Fulfillment per mode

| Mode | Fulfillment | Kapan `success` | Isi `note` di produksi (bukti) |
|---|---|---|---|
| `STATUS_ONLY` | Otomatis ke akun/nomor/ID | Setelah provider mengonfirmasi | ML: `Success …`; Telkomsel: `API…`; DANA: kode panjang; pulsa: kosong (sampel/fixture). Tidak dipakai. |
| `TOKEN` | Customer delivery | Setelah token terbit | `1234-5678-9012-3456-7890/BUDI CONTOH/R1/900VA/161,5kwh` |
| `CODE` | Customer delivery | Setelah kode terbit | **Belum ada sampel** → fase shadow |
| `LINK` | Customer delivery | Setelah undangan dikirim | Canva: `Tim Contoh - … Link Team: https://www.canva.com/…` |
| `ACCESS` | Customer delivery | Setelah akun diserahkan | CapCut: `AKUN=… \| KETENTUAN=…`; Netflix: `username \| Link Login Chat Admin \| CARA LOGIN=…` |
| `ASSISTED` | Provider selesai, customer/admin masih bertindak | Sukses provider ≠ selesai bagi customer | ML Gift: "wajib berteman dengan akun gift setelah order" |

Titik "hasil siap": `note` final dan `status = success` ditulis dalam satu transaksi terkunci, baik di `applyOrderResponse` (jalur A) maupun `TransactionUpdater::apply` (jalur B). Spec ini menempatkan penulisan hasil tepat di titik itu (§8.4). Catatan: jalur A **tidak** memicu email hasil (BUG-09).

---

## 6. Result Parser Rules

### 6.1 Prinsip (wajib)

1. **Default-deny.** Hanya field yang didefinisikan parser untuk tipe itu yang keluar. Tidak ada jalur "tampilkan apa adanya".
2. **Input parser = `note` dari payload final provider** yang sedang diproses. Parser **tidak pernah** membaca `vip_transactions.note` yang tersimpan (nilai itu bisa tertimpa atau membawa sisa pesan internal: BUG-05).
3. Parser dipilih oleh **profil di snapshot transaksi**, bukan oleh isi teks.
4. **Tidak dikenali → status aman.** Bila mode profil adalah delivery tetapi parser tidak mengenali `note`: `result_state = unparsed`. Customer melihat layar "Pesanan berhasil" tanpa hasil (§9, state 3c). **Teks provider mentah tidak pernah ditampilkan.** Admin mendapat peringatan dan menyerahkan hasil lewat kanal manual dari `note` di panel admin.
5. `STATUS_ONLY` dan `ASSISTED` **tidak menjalankan parser**. Hasil mereka bersumber dari profil.
6. Semua nilai hasil di-escape, dipangkas, dan dibuang bila mengandung kontrol karakter. Tidak ada HTML/markdown yang dirender.
7. Parser murni (tanpa I/O), deterministik, versi tercatat (`profile.parser_v`).

### 6.2 Normalisasi bersama

Trim; ganti `\r\n` dan `\r` menjadi `\n`; buang karakter kontrol kecuali `\n`; batas 2.000 karakter total; pisahkan segmen pada `\n` dan pada pemisah ` | ` bila ada; tanda `=`/`:` sebagai pemisah key/value pertama.

### 6.3 Parser per tipe

| Parser | Mode | Aturan | Sampel produksi | Bila gagal |
|---|---|---|---|---|
| `pln_token` | `TOKEN` | Regex awal: `^(\d{4}-\d{4}-\d{4}-\d{4}-\d{4})/([^/]+)/([^/]+)/(\d+\s?VA)/([\d.,]+)\s?kwh$` (i). Hasil: `token` (20 digit, tanpa strip), `name`, `tariff`, `power`, `kwh`. Bila hanya token 20 digit (dengan/tanpa strip) valid, hasil `token` saja. | `1234-5678-9012-3456-7890/BUDI CONTOH/R1/900VA/161,5kwh` | `unparsed` |
| `code` | `CODE` | (a) Baris berlabel `kode\|code\|voucher\|serial\|sn\|pin\|redeem` diikuti nilai; atau (b) seluruh `note` = satu/lebih token tanpa spasi 6–64 karakter `[A-Za-z0-9-_]`, satu per baris. Hasil: `items[{code, label?}]`, maks 20 item. | **Belum ada.** Fase shadow menentukan bentuk akhir per kategori. | `unparsed` |
| `url_https` | `LINK` | Ekstrak semua `https://` valid (`FILTER_VALIDATE_URL`, tanpa userinfo, host di `host_allow` profil bila ada, mis. `canva.com`). Ambil URL pertama sebagai `url`; teks sekitar label (`Tim …`, `Link Team:`) menjadi `label` (maks 120 karakter). | `Tim Contoh - … Link Team: https://www.canva.com/…` | `unparsed` |
| `access_fields` | `ACCESS` | Pecah pada ` \| ` / newline; pasangan `KEY=VALUE` atau `KEY: VALUE`. Kunci diizinkan (case-insensitive, allow-list): `akun`, `username`, `user`, `email`, `password`, `pass`, `pin`, `profil`, `profile`, `link login`, `cara login`, `ketentuan`, `garansi`, `catatan`. Nilai `password`/`pass`/`pin` ditandai `secret`. Kunci di luar allow-list dibuang. Butuh minimal satu kunci identitas (`akun`/`username`/`email`) atau `link login`. | CapCut `AKUN=… \| KETENTUAN=…`; Netflix `username \| Link Login Chat Admin \| CARA LOGIN=…` | `unparsed` |
| `none` | `STATUS_ONLY`, `ASSISTED` | Tidak ada | – | – |

Catatan sampel Netflix: bagian pertama (`username`) tidak berlabel. Parser `access_fields` memperlakukan segmen pertama tanpa kunci sebagai `akun` **hanya bila** profilnya menyatakan `unlabeled_first = akun` (Netflix). Detail final ditetapkan pada fase shadow dari sampel nyata.

### 6.4 Yang tidak boleh masuk hasil (ringkas; lengkap di §7)

Kode `API…`/referensi provider, `trxid`, `price`, `balance`, `service`, pesan error provider, kunci di luar allow-list, dan seluruh isi `meta`.

---

## 7. Security Rules

| # | Aturan |
|---|---|
| S-01 | **`vip_transactions.note` mentah tidak pernah dikirim ke customer** (web, API, email, log klien). |
| S-02 | `meta.provider_balance`, `meta.provider_service`, `provider_dispatch`, `attention`, `fulfillment_block`, `refund`, `late_payment`, `cost_price`, `profit` tidak pernah tampil. |
| S-03 | Error provider (pesan penolakan, "Saldo Anda tidak cukup", HTTP/timeout) tidak pernah tampil. Customer melihat kalimat baku milik ALIGO. |
| S-04 | `trx_id` provider bukan hasil customer dan tidak ditampilkan. Customer memakai **Nomor Pesanan** (reference `ALG…`). |
| S-05 | Token/kode/link/akun hanya lewat **bukti kepemilikan** (§8.6). Reference saja hanya membuka **status**. |
| S-06 | Endpoint yang membawa hasil mengirim `Cache-Control: no-store, private`, `Pragma: no-cache`, `X-Robots-Tag: noindex`; halaman `noindex`. |
| S-07 | Endpoint polling status **tidak pernah** membawa hasil. |
| S-08 | Parser default-deny; tidak dikenali → status aman, bukan `note` (§6.1). |
| S-09 | Field `zone`/`additional_data` mentah tidak boleh dirender ke customer: gunakan accessor aman seperti `display_zone`. `zone` juga dipakai sebagai password pada produk joki/via login (di luar scope, tetapi aturan tetap berlaku). |
| S-10 | Hasil disimpan **terenkripsi** (`encrypted:array`). Log aplikasi memuat rule/outcome parsing, **tidak pernah nilai hasil**. |
| S-11 | `vip_webhook_logs.payload` menyimpan `note` mentah. Field `note` di-redaksi sebelum disimpan, atau baris dipangkas setelah N hari (usul 14 hari). |
| S-12 | Link hanya `https`, `rel="noopener noreferrer"`, tanpa userinfo, host sesuai allow-list profil bila ada. |
| S-13 | Password/PIN disembunyikan secara default (tampil saat diketuk) dan tidak masuk atribut HTML yang bisa diindeks. |
| S-14 | Percobaan verifikasi kepemilikan dibatasi laju per IP dan per reference; respons gagal seragam (tidak membedakan reference salah vs email salah). |
| S-15 | Email berisi hasil dikirim hanya ke `customer_email` transaksi; tidak ada CC ke admin. Notifikasi admin tidak memuat nilai hasil. |
| S-16 | Snapshot profil di transaksi bersifat immutable. Perubahan katalog tidak mengubah cara order lama ditampilkan. |

---

## 8. Backend Architecture

### 8.1 Satu sumber kebenaran

```
SKU ──▶ ProductProfileResolver ──▶ profile {form, fulfillment, mode, parser, guide, host_allow}
                                      │
              ┌───────────────────────┼─────────────────────────────┐
              ▼                       ▼                             ▼
     Form/Input (payload +      Fulfillment (dispatch,        Snapshot ke transaksi
     validasi server)           tidak berubah)                (result_profile, immutable)
                                                                    │
                          Finalize (status final) ── parser(note final) ──▶ result (terenkripsi)
                                                                    │
                                              CustomerOrderView (presenter tunggal)
                                                   │                       │
                                              Frontend (web/API)         Email
```

### 8.2 Di mana profil disimpan, dan fallback

- **`config/product_profiles.php`** (dikelola lewat kode, ber-versi `version`). Berisi: definisi profil, default kategori (id → profil), rule SKU, default `kind`+`meta.type`, dan default global. Sumber awal: §3.2–3.3.
- **Override DB opsional** mengikuti pola `input_type` yang sudah ada: `service_categories.result_profile` dan `vip_services.result_profile` (nullable, kunci profil). Diisi admin untuk kasus yang tidak bisa dijangkau rule.
- `ProductProfileResolver::resolve(VipService): Profile` bersifat murni. Urutan (pertama yang cocok menang):
  1. `vip_services.result_profile` (override SKU eksplisit)
  2. `sku_rules` di config: `category_id` + salah satu `code_prefix` / `code_regex` / `provider_category` / `meta.type`
  3. `service_categories.result_profile` (override kategori)
  4. Default kategori di config
  5. Default `kind` + `meta.type`
  6. Default global: `STATUS_ONLY` + `unprofiled = true`
- **Form dan hasil berasal dari profil yang sama.** `input_type` yang ada tetap dibaca sebagai masukan resolver selama masa transisi, lalu dipindahkan ke profil. Ini menutup mismatch form ↔ hasil pada satu titik.
- Pola pencocokan memakai atribut yang stabil dan tersimpan (`code`, `category` provider, `meta.type`), **bukan substring nama** yang bisa berubah.

### 8.3 Snapshot ke transaksi

Pada `OrderService::draft()` (satu-satunya pembuat transaksi web dan admin), resolver dipanggil dan hasilnya disimpan ke `vip_transactions.result_profile`:

```json
{"v":1,"rule":"G10","mode":"LINK","type":"link","parser":"url_https","parser_v":1,
 "form":"email","guide":"canva_invite","host_allow":["canva.com"],"resolved_from":"sku_rules"}
```

Presenter, parser, email, dan polling **hanya membaca snapshot**, tidak pernah katalog hidup. Transaksi tanpa snapshot (sebelum fitur) diperlakukan `STATUS_ONLY` tanpa hasil (tanpa backfill).

### 8.4 Penulisan hasil (satu titik)

`FulfillmentOutcome::finalize(VipTransaction $fresh, array $providerRow)` dipanggil **di dalam transaksi terkunci yang sama** yang menulis status final, dari kedua jalur:

- `TransactionUpdater::apply()` (webhook/polling)
- `OrderService::applyOrderResponse()` (order yang langsung `success`)

Perilaku:
1. Hanya berjalan pada transisi ke status final (`success` atau `error`) dan hanya sekali (`result_state` sudah terisi → keluar).
2. `success` + mode `STATUS_ONLY`/`ASSISTED` → `result_state = none`; `result` diisi dari profil (`ASSISTED`: langkah).
3. `success` + mode delivery → jalankan parser atas `$providerRow['note']` (**bukan** `$fresh->note`). Berhasil → `ready` + `result` terenkripsi. Gagal → `unparsed` + peringatan admin.
4. `error` → `result_state = none`; customer melihat status gagal baku.
5. Setelah commit, dispatch event `OrderFinalized` (sekali). Listener: email hasil (§10), peringatan `unparsed`/`unprofiled`.
6. Kolom `note` **tidak diubah** oleh langkah ini (tetap untuk admin).

Bentuk `result` (JSON terenkripsi):

| Tipe | Bentuk |
|---|---|
| token | `{token, name?, tariff?, power?, kwh?}` |
| code | `{items:[{code, label?}]}` |
| link | `{url, host, label?}` |
| access | `{fields:[{key, label, value, secret}], notes:[...]}` |
| instruction | `{steps:[...]}` (dari profil) |
| status | `null` |

### 8.5 Presenter tunggal

`CustomerOrderView::for(VipTransaction, Access)` mengembalikan view-model yang dipakai **semua** konsumen (halaman pembayaran, invoice, riwayat, `Api\TransactionController`, email):

```
{ state, headline, summary{product,target_masked,paid_at,finished_at},
  result?: {mode,type,data},          // hanya bila akses terverifikasi dan result_state=ready
  help: {whatsapp_text}, nomor_pesanan }
```

Menggantikan pembacaan `note` mentah di `Api\TransactionController::row` (baris 100) dan `emails/order-status-updated.blade.php` (baris 52–62).

### 8.6 Kontrol akses hasil

Status boleh dilihat dengan reference. **Hasil** butuh salah satu bukti kepemilikan (`OrderAccess::canSeeResult`):

| Bukti | Cara |
|---|---|
| Login sebagai pemilik | `customer_id` transaksi = customer login |
| Penanda sesi checkout | `CheckoutController` menyimpan `owned_orders[]` di sesi browser pembuat pesanan |
| Signed URL dari email | `URL::temporarySignedRoute('storefront.order.result', 90 hari, [reference])`; tombol "Lihat hasil" di email |
| Reference + email | Form verifikasi; email harus sama dengan `customer_email`; throttle (S-14) |

Endpoint hasil: `GET /pesanan/{reference}/hasil` → view-model dengan `result`, header S-06. Tanpa bukti → layar gerbang berisi status saja + cara memverifikasi.

### 8.7 Observabilitas

Kanal log `fulfillment_result`: `rule`, `mode`, `outcome (ready|unparsed|none)`, `parser_v`, tanpa nilai. Metrik harian: tingkat `ready` per rule; jumlah `unparsed`; jumlah `unprofiled`. Ambang alarm pada §16.

---

## 9. Frontend UX Specification

Prinsip: mobile-first (lebar ≤ 600 px), bahasa non-teknis, satu tugas per layar, tombol utama lebar penuh (tinggi ≥ 48 px), tidak ada istilah "provider/trx/note". Semua komponen dirender server-side dari view-model §8.5. **Tidak ada layar yang dibuat dari `note` mentah.**

### 9.1 Komponen

| Komponen | Fungsi |
|---|---|
| `order-tracker` | Tiga langkah Dibayar → Diproses → Selesai + teks status |
| `result-card` | Rangka: ikon status, judul, slot isi, footer email/bantuan |
| `status-card` | Ringkasan sukses untuk `STATUS_ONLY` |
| `token-card` | Token besar terkelompok 4-4-4-4-4 + rincian |
| `code-card` | Satu/banyak kode, masing-masing dengan Salin |
| `link-card` | Buka Link + Salin Link + langkah |
| `access-card` | Baris label:nilai, password tersembunyi (S-13) |
| `assisted-card` | Langkah berikutnya + WhatsApp |
| `copy-button` | Clipboard API + fallback `execCommand`; berubah "✓ Tersalin" 2 detik; diumumkan ke pembaca layar |
| `result-gate` | "Buka email atau masuk untuk melihat hasil" + form reference+email |
| `whatsapp-help` | Tombol WhatsApp dengan Nomor Pesanan terisi |

### 9.2 Spesifikasi per state

| # | State | Kondisi | Judul | Isi & aksi |
|---|---|---|---|---|
| 1 | **Processing** | `status` ∈ pending/waiting/processing, pembayaran lunas | "Pesananmu sedang diproses" | `order-tracker` (Dibayar ✓ / Diproses ● / Selesai ○); "Biasanya beberapa menit"; "Kamu boleh menutup halaman ini. Hasil dikirim ke email {masked} dan tersimpan di sini." |
| 2 | **Success status-only** | `success` + `STATUS_ONLY` | "Berhasil dikirim" | `status-card`: "{Produk} sudah masuk ke {tujuan dimasker}." Waktu selesai. Nomor Pesanan. Tombol "Beli Lagi". Tanpa hasil tambahan. |
| 3a | **Token** | `success` + `ready` + `TOKEN` | "Token listrikmu siap" | `token-card`: token besar; **SALIN TOKEN** (menyalin 20 digit tanpa pemisah); nama pelanggan, tarif/daya, kWh; "Masukkan 20 digit ini ke meteran, lalu tekan OK." |
| 3b | **Code** | idem + `CODE` | "Kodemu siap" | `code-card`: tiap kode monospace + Salin; cara pakai dari profil (`guide`); "Kode ini hanya bisa dipakai sekali. Jangan dibagikan." |
| 3c | **Link** | idem + `LINK` | "Undanganmu siap" | `link-card`: **BUKA LINK**, Salin Link, langkah 1-2-3 dari profil |
| 3d | **Access** | idem + `ACCESS` | "Akun kamu siap" | `access-card`: baris akun/email/profil; password tersembunyi + [👁] + Salin; ketentuan pakai; "Jangan ubah password atau nama profil." |
| 3e | **Sukses, hasil belum bisa ditampilkan** | `success` + mode delivery + `unparsed` | "Pesanan berhasil" | "Detail pesananmu sedang disiapkan tim kami dan akan dikirim ke email {masked}." [WhatsApp]. Tanpa teks provider. Admin diperingatkan. |
| 4 | **Assisted** | `success` + `ASSISTED` | "Pesanan berhasil, satu langkah lagi" | `assisted-card`: langkah dari profil (mis. ML Gift: "Tambahkan akun gift sebagai teman di game, lalu kami kirimkan skin-mu"); [WhatsApp]. |
| 5 | **Error (gagal memuat/teknis)** | Polling gagal / jaringan | "Belum bisa memeriksa status" | "Periksa koneksi. Pesananmu tetap aman." [Coba Lagi]; status terakhir tetap tampil. |
| 6 | **Paid-but-fulfillment-pending** | Lunas tetapi `trx_id` kosong > 5 menit, atau `processing` melebihi ETA profil, atau `needs_attention` awal | "Lebih lama dari biasanya" | "Pembayaranmu sudah diterima dan aman. Tim kami memeriksa pesananmu. Kamu tidak perlu membayar lagi." [WhatsApp] |
| 7 | **Fulfillment failed** | `error` atau `canceled` (setelah lunas) | "Pesanan belum berhasil diproses" | Kalimat baku ALIGO; "Dana akan kami tindaklanjuti." [WhatsApp]. **Tanpa alasan provider.** |
| 8 | **Expired/attention** | `payment_status` expired/failed, atau `needs_attention` (provider menolak, refund, layanan tidak tersedia) | "Pembayaran kedaluwarsa" / "Pesanan sedang kami tangani" | Kedaluwarsa: [Pesan Ulang]. Attention: label baku `CustomerOrderStatus` ("Pesanan memerlukan penanganan") + [WhatsApp]. |

### 9.3 Wireframe (mobile)

**Token**
```
┌──────────────────────────────────┐
│  ✅  Token listrikmu siap        │
│        TOKEN LISTRIK             │
│      1234  5678  9012            │
│         3456  7890               │
│   [ 📋  SALIN TOKEN ]            │
│  Nama Pelanggan   BUDI CONTOH        │
│  Tarif / Daya     R1 / 900 VA    │
│  Jumlah kWh       161,5 kWh      │
│  Masukkan 20 digit ke meteran,   │
│  lalu tekan OK.                  │
│  Juga dikirim ke ju***@gmail.com │
└──────────────────────────────────┘
```

**Code**
```
┌──────────────────────────────────┐
│  ✅  Kodemu siap                 │
│  Steam Wallet IDR 60.000         │
│  ┌────────────────────────────┐  │
│  │  XXXX-XXXX-XXXX            │  │
│  └────────────────────────────┘  │
│  [ 📋  SALIN KODE ]              │
│  Cara pakai: (dari profil)       │
│  ⚠️ Kode hanya bisa dipakai      │
│  sekali. Jangan dibagikan.       │
└──────────────────────────────────┘
```

**Link**
```
┌──────────────────────────────────┐
│  ✅  Undanganmu siap             │
│  Canva Pro Anggota 1 Bulan       │
│  [ 🔗  BUKA LINK ]               │
│  Tim: Contoh                     │
│  [ Salin link ]                  │
│  1. Klik Buka Link               │
│  2. Login dengan email yang kamu │
│     isi saat memesan             │
│  3. Terima undangan tim          │
└──────────────────────────────────┘
```

**Access**
```
┌──────────────────────────────────┐
│  ✅  Akun kamu siap              │
│  CapCut Pro Private 30 Hari      │
│  Akun      abc@xyz.com   [Salin] │
│  Password  ••••••  [👁]  [Salin] │
│  Ketentuan: (teks dibersihkan)   │
│  ⚠️ Jangan ubah password.        │
│  [ 💬 Chat WhatsApp ]            │
└──────────────────────────────────┘
```

**Status-only**
```
┌──────────────────────────────────┐
│  ✅  Berhasil dikirim            │
│  86 Diamonds → ID 1234567 (2685) │
│  Selesai 25 Sep 2026, 21:00 WIB  │
│  Belum masuk? [ 💬 WhatsApp ]    │
└──────────────────────────────────┘
```

**Processing**
```
┌──────────────────────────────────┐
│  ✅ Pembayaran diterima          │
│  ●━━━━━●━━━━━○                   │
│  Dibayar  Diproses  Selesai      │
│  ⏳ Pesananmu sedang diproses    │
│  Boleh menutup halaman ini.      │
│  Hasil dikirim ke email kamu.    │
└──────────────────────────────────┘
```

### 9.4 Perilaku lintas layar

- Halaman `/pembayaran/{ref}` (tujuan `return_url` Tripay) menjadi *pelacak* setelah lunas dan menampilkan hasil bila akses terverifikasi. Halaman pesanan/invoice/riwayat memakai partial yang sama untuk pengambilan ulang.
- Setelah tombol Salin ditekan, teks berubah "✓ Tersalin" (bukan hanya toast).
- Copy per mode dan panduan pemakaian dikelola di config (`guide`), bukan berasal dari provider.
- Aksesibilitas: kontras AA, target sentuh ≥ 48 px, `aria-live` untuk perubahan status, hormati `prefers-reduced-motion`.
- Bila customer belum terverifikasi: layar gerbang (§8.6) menampilkan status + cara membuka hasil (email, login, atau reference+email).

---

## 10. Email Specification

Email tetap dikirim untuk semua hasil sukses sebagai **cadangan dan bukti**. Sumber isinya sama dengan frontend: `CustomerOrderView`.

| Email | Kapan | Isi | Perubahan |
|---|---|---|---|
| `OrderInvoiceMail` | Checkout dibuat | Tagihan | Tidak berubah |
| `OrderFulfilledMail` | Order diterima provider | "Sedang diproses" | Tidak menampilkan `note`; tambah tautan pelacak |
| `OrderStatusUpdatedMail` (sukses) | Event `OrderFinalized` | Ringkasan + **blok hasil sesuai mode** (token/kode/link/akses) dari view-model; `STATUS_ONLY`: ringkasan saja; `ASSISTED`: langkah; `unparsed`: "detail sedang disiapkan" | **Tidak lagi memakai `$transaction->note`** |
| `OrderStatusUpdatedMail` (gagal) | Event `OrderFinalized` (`error`) | Kalimat baku + WhatsApp | Tanpa alasan provider |

Ketentuan:
- Dikirim dari event `OrderFinalized`, yang dipicu di **kedua** jalur (§8.4). Ini menutup celah order yang langsung `success` tanpa email hasil (BUG-09).
- Idempoten: `result_notified_at` diisi saat terkirim; event ganda tidak mengirim ulang.
- Tombol **"Lihat hasil di ALIGO"** memakai signed URL (§8.6): jalur pengambilan utama dari perangkat lain.
- Hapus kalimat "kami tidak menyimpan salinan yang bisa dikirim ulang" (keliru) → "Hasil juga tersimpan di halaman pesananmu."
- Email memuat hasil apa adanya sesuai keputusan pemilik ("email sebagai backup"). Risiko kanal email dicatat di §17; flag `result_email_include_secrets` (default `true`) memungkinkan menonaktifkan pengiriman password/kode di email per mode tanpa deploy ulang.
- Notifikasi admin tidak pernah memuat nilai hasil (S-15).

---

## 11. Polling / State Machine

### 11.1 State (turunan dari data transaksi)

| State | Kondisi data |
|---|---|
| `awaiting_payment` | `payment_status` ∈ unpaid, awaiting_verification |
| `expired` | `payment_status` ∈ expired, failed |
| `paid_pending` | lunas (`paid`/`manual`), `trx_id` null, `status` pending |
| `processing` | `status` ∈ waiting, processing |
| `ready` | `status = success` dan (`result_state` ∈ ready, none) |
| `ready_unparsed` | `status = success`, mode delivery, `result_state = unparsed` |
| `failed` | `status` ∈ error, canceled (lunas) |
| `attention` | `needs_attention` (kecuali sudah `success`/`canceled`) |

### 11.2 Transisi

```
awaiting_payment ──lunas──▶ paid_pending ──order diterima──▶ processing ──success──▶ ready | ready_unparsed
        │                        │                               │
        └─expired/failed─▶ expired    └──stuck/rejected──▶ attention    └──error──▶ failed
```

`attention` dapat kembali ke `processing`/`ready` saat penyebabnya hilang (mis. saldo diisi, order diteruskan).

### 11.3 Kontrak polling

`GET /pembayaran/{reference}/status` (endpoint yang ada, diperluas; tidak pernah membawa hasil):

```json
{ "data": {
    "payment_status": "paid", "is_settled": true, "expired": false,
    "fulfillment": { "state": "processing", "mode": "TOKEN", "has_result": false,
                     "eta_seconds": 300, "updated_at": "2026-09-26T04:12:00+07:00" } } }
```

- Polling saat ini hanya untuk `unpaid`/`awaiting_verification` (payment-page.js, `pollable`) dan berhenti begitu lunas. Perluas ke `paid_pending` dan `processing`.
- Jadwal: 3 dtk × 10, 5 dtk × 12, 10 dtk × 30; berhenti pada 15 menit dengan pesan "Kami kabari lewat email begitu selesai". Tab tersembunyi tidak dipoll; cek ulang saat terlihat. Tambah jitter ±20%.
- Saat `fulfillment.state` berubah: **reload penuh** (pola yang sudah ada) agar Blade tetap satu-satunya perender hasil.
- ETA panjang (ML Gift skin 7–10 hari): tidak dipoll; tampil teks estimasi dan tautan "Cek status".
- Beban server: polling membaca DB saja (indeks `reference`); tidak memanggil provider. Polling ke provider tetap oleh `vipayment:reconcile` dan webhook.

---

## 12. Existing Bugs / Mismatches (diperbaiki nanti, bukan sekarang)

Prioritas: **P0** = harus selesai sebelum fitur diaktifkan (menyebabkan kebocoran atau checkout gagal); **P1** = selesai bersama fitur; **P2** = berikutnya. Semua temuan **TERBUKTI dari kode** kecuali disebut perlu validasi produksi.

| ID | P | Temuan | Bukti | SKU terdampak |
|---|---|---|---|---|
| BUG-01 | P1 | Validasi target hanya `required\|string\|max:190`. Tidak ada aturan format PLN (11–12 digit), nomor HP, email, URL; hint "11–12 digit" hanya teks. | `DataTujuanField::rules()` | semua form |
| BUG-02 | **P0** | **Voucher Valorant (#146) memicu cek ID.** `nicknameLookup()` mencocokkan `'valorant'` pada `vip_services.category`, sehingga `requireCheck = true` untuk produk `voucher_no_target` yang inputnya disembunyikan. `idVerified` hanya diset oleh respons cek ID → checkout kemungkinan terblokir ("ID belum terverifikasi"). Perlu uji browser di produksi. | `VipService::nicknameLookup`; `purchase-panel.js:266,615,815,1499` | 20 (`VRC*` 16, `VVAL*` 4) |
| BUG-03 | P1 | **PUBG : New State Mobile (#105)** cocok `'pubg'` → kode `pubgm` (game berbeda); cek ID memakai game yang salah. | `config('vipayment.nickname')` | 6 |
| BUG-04 | P2 | Cek ID hanya di JS dan hanya untuk 7 keluarga game (722 SKU pada populasi); PLN tanpa cek meter; jalur API/checkout langsung tidak menegakkannya. | `CheckoutController` tidak memanggil `gameNickname()` | semua SKU game di luar 722 SKU yang tercakup |
| BUG-05 | **P0** | **`note` lama terbawa dan pesan internal tertulis ke `note`.** `note = baru ?? lama`; kosong tidak menimpa. Pesan internal ditulis ke `note`: saldo kurang (`$e->getMessage()`), penolakan provider (`markError`), "Pembayaran expired/failed", refund, "Bukti transfer ditolak". Pesanan yang dibuka lagi lalu sukses dengan `note` provider kosong (mis. pulsa) tetap membawa teks itu → tampil di email sukses dan API. | `OrderService.php:174,607`; `TransactionUpdater.php:63`; `PaymentService.php:706,984,1007`; `ExpireUnpaidPaymentsCommand.php:79`; `order-status-updated.blade.php:52`; `Api/TransactionController.php:100` | semua |
| BUG-06 | P1 | Target prepaid dikirim mentah ke provider; hanya `customer_phone` yang dinormalisasi. Format 08/62/+62 bisa ditolak setelah pembayaran. Perlu validasi format yang diterima provider. | `OrderService::dispatch` → `orderPrepaid(code, target)` | 1.507 (`phone` prepaid 1.447, `customer_id` 52, `pln` 8) |
| BUG-07 | P1 | Form `email` tanpa rule `email`: salah ketik → undangan/akun terkirim ke alamat salah. | `DataTujuanField::rules()` | 20 |
| BUG-08 | P2 | `email_profile`: "Nama Profil" opsional (tidak di `ZONE_REQUIRED`) padahal deskripsi SKU meminta nama profil. | `DataTujuanField::ZONE_REQUIRED` | 4 |
| BUG-09 | **P0** | **Order yang langsung `success` pada response order tidak memicu email hasil.** `applyOrderResponse` menerima `status` (termasuk `success`) tetapi tidak memanggil `notifyFinalStatus`; poller hanya membaca `OPEN`, `apply()` keluar dini untuk status final; `OrderFulfilledMail` tidak menampilkan `note`. Perlu dicek di produksi apakah response order pernah membawa `success`. | `OrderService.php:590-634`; `TransactionUpdater.php:46,103`; `Reconciler.php:178` | produk instan (kode, voucher, PLN, pulsa) |
| BUG-10 | P2 | Akun-delivery memakai form `phone` (CapCut, Viu, Vision+) padahal data itu tidak dipakai untuk pengiriman. | `data_tujuan_category_mappings.php` (#32, #142, #143) | 5 |
| BUG-11 | P1 | Copy generik di semua produk: badge "Proses otomatis" dan langkah "Pesanan diproses otomatis setelah pembayaran dikonfirmasi"; hint voucher menjanjikan "Kode dikirim otomatis ke Riwayat Pesanan dan email" padahal Riwayat belum menampilkan hasil. | `product.blade.php` hero badge; `config/vipayment.php` (`voucher_no_target`); `purchaseSteps()` | semua |
| BUG-12 | P2 | `additional_data` tidak pernah dikirim storefront; SKU yang membutuhkan data tambahan tidak terlayani. | `purchase-panel.js` payload | 0 pada populasi |
| BUG-13 | **P0** | **Tidak ada penjaga tingkat SKU.** Sync membuat SKU baru `is_active = true`; deteksi joki hanya dari kata "joki" pada nama/game; kategori #118 tidak ada di `vipayment.not_sellable` (45, 58, 67, 230) dan namanya tanpa "vilog"; SKU `MLVILOG*` di kategori Mobile Legends tidak terblokir. CSV 24 Sep menandai #118 "DIBLOK di ALIGO" (16 SKU), tetapi penyebabnya tidak ada di kode repo: perlu konfirmasi di produksi. | `ServiceCatalogSync.php:184,273`; `config/vipayment.php` | potensial (via login) |
| BUG-14 | P1 | `zone` mentah tampil di dashboard dan API (`display_zone` sudah ada untuk joki). | `transaction-table.blade.php:31`; `Api/TransactionController.php:83` | – |
| BUG-15 | P1 | `vip_webhook_logs.payload` menyimpan `note` mentah (berisi token/kode/akun) tanpa batas waktu. | `VipaymentWebhookController` | semua delivery |
| BUG-16 | P2 | Zone dropdown tidak dicek ∈ `server_options` di server. | `DataTujuanField::rules()` | 157 |
| BUG-17 | **P0** | **Konflik form: Valorant Riot Cash (`VRC*`) `STATUS_ONLY` butuh Riot ID**, tetapi form kategori tidak meminta ID (K-02). PUBG Voucher (`VPUBM*`) dan PB Voucher (`VPB*`) berada di kategori yang meminta ID/cek ID padahal produknya kode (Lampiran B). | `data_tujuan_category_mappings.php` #146, #5, #109 | 21 |

---

## 13. Migration / Data Model Recommendation

**Hanya rekomendasi.** Tidak ada migration yang dibuat pada tahap ini. Semua perubahan aditif dan nullable; **tidak ada backfill** transaksi lama.

### 13.1 `vip_transactions`

| Kolom | Tipe | Isi | Catatan |
|---|---|---|---|
| `result_profile` | `json` NULL | Snapshot profil (§8.3) | Immutable setelah dibuat |
| `result_state` | `varchar(16)` NULL, indeks | `none` \| `ready` \| `unparsed` | NULL = belum final atau sebelum fitur |
| `result` | `longtext` NULL | JSON terenkripsi (`encrypted:array`) | Bentuk §8.4 |
| `result_at` | `timestamp` NULL | Waktu hasil ditulis | – |
| `result_notified_at` | `timestamp` NULL | Email hasil terkirim | Idempotensi email |

Model: tambah ke `$fillable`/`$casts` (`result_profile => array`, `result => encrypted:array`, `result_at`, `result_notified_at => datetime`).

### 13.2 Override profil (opsional, mengikuti pola `input_type`)

| Tabel | Kolom | Catatan |
|---|---|---|
| `service_categories` | `result_profile varchar(64)` NULL | Override kategori |
| `vip_services` | `result_profile varchar(64)` NULL | Override SKU. **Tidak masuk `SYNCABLE`** supaya sync tidak menimpanya. |

### 13.3 Lainnya

- `config/product_profiles.php` (baru), `config/fulfillment_result.php` (flag, allow-list mode, batas polling).
- `vip_webhook_logs`: redaksi `note` saat simpan atau pemangkasan terjadwal (S-11).
- Enkripsi memakai `APP_KEY`. Rotasi/kehilangan `APP_KEY` membuat `result` lama tidak terbaca; prosedur cadangan kunci masuk rencana risiko (§17).
- Transaksi lama: `result_state = NULL` → presenter menampilkan status saja tanpa hasil.

---

## 14. Implementation Order

Setiap fase dapat di-deploy sendiri dan di balik flag (§16).

| Fase | Isi | File utama |
|---|---|---|
| **0. Perbaikan prasyarat (P0)** | BUG-05 (jangan bawa `note` lama; pesan internal tidak ke `note`), BUG-09 (email di kedua jalur, sementara dengan template lama tanpa `note` mentah), BUG-02/03 (cek ID hanya untuk profil game), BUG-13 (penjaga SKU `MLVILOG*`/via login, konfirmasi #118), BUG-14 | `OrderService`, `TransactionUpdater`, `PaymentService`, `VipService::nicknameLookup`, `ServiceCatalogSync`, `config/vipayment.php`, view dashboard |
| **1. Registry profil** | `config/product_profiles.php` dari §3; `ProductProfileResolver`; tes cakupan seluruh SKU (T-COV-01); ekspor produksi (Lampiran C) | `app/Support/…`, config, test |
| **2. Form dari profil** | Payload `fields[]` dari profil; validasi format per tipe (BUG-01/06/07/08/16); override form Lampiran B; copy per mode (BUG-11) | `DataTujuanField`, `StorefrontController`, `CheckoutController`, `VipTransactionController`, `purchase-panel.js`, `product.blade.php` |
| **3. Data model + finalisasi** | Migration §13; snapshot di `draft()`; `FulfillmentOutcome::finalize` di kedua jalur; parser; event `OrderFinalized`; redaksi webhook log (BUG-15). **Mode shadow**: menulis `result_state`/`result` tetapi belum ditampilkan. | migration, `OrderService`, `TransactionUpdater`, `app/Services/Fulfillment/*`, `VipTransaction` |
| **4. Akses + presenter** | `OrderAccess`, `CustomerOrderView`, endpoint hasil, penanda sesi checkout, signed URL, throttle | `routes/web.php`, controller baru, `CheckoutController` |
| **5. Frontend** | Perluas `/status`, polling pasca-lunas, komponen §9, halaman pembayaran/invoice/riwayat, gerbang hasil | `PaymentController`, `payment-page.js`, views |
| **6. Email** | `OrderStatusUpdatedMail` dari presenter, tombol signed URL, idempotensi | `Mail/*`, `emails/*` |
| **7. Aktivasi bertahap** | Aktifkan mode per flag (§16) | config |
| **8. Pembersihan** | Hapus jalur `note` mentah di email/API; pindahkan `input_type` ke profil | – |

---

## 15. Test Matrix

Infrastruktur yang ada: `tests/Concerns/BuildsPaymentFixtures.php` (Http::fake provider). Tambah mode fixture `success_with_note` yang menerima `note`, `status`, dan opsi "langsung success di response order".

### 15.1 Fixture sampel produksi (wajib)

| Kunci | `note` | Mode | Ekspektasi |
|---|---|---|---|
| `pln` | `1234-5678-9012-3456-7890/BUDI CONTOH/R1/900VA/161,5kwh` | TOKEN | token `12345678901234567890`, name BUDI CONTOH, R1, 900VA, 161,5 |
| `canva` | `Tim Contoh - … Link Team: https://www.canva.com/…` | LINK | url canva.com, label tim |
| `capcut` | `AKUN=… \| KETENTUAN=…` | ACCESS | akun + ketentuan |
| `netflix` | `username \| Link Login Chat Admin \| CARA LOGIN=…` | ACCESS | akun, link login, cara login |
| `ml` | `Success …` | STATUS_ONLY | tidak ada hasil; note tidak muncul |
| `telkomsel` | `API…` | STATUS_ONLY | tidak ada hasil; `API…` tidak muncul |

### 15.2 Matriks

| ID | Area | Kasus wajib |
|---|---|---|
| T-COV-01 | Cakupan | Untuk setiap SKU pada ekspor produksi: tepat satu rule; tidak ada yang jatuh ke `unprofiled` (atau daftar `unprofiled` dikenali); jumlah per mode = §3.1 |
| T-RES-01 | Resolver | Urutan override → rule → kategori → kind/meta.type → default; SKU baru tak dikenal → `STATUS_ONLY` + `unprofiled` |
| T-RES-02 | Pembeda | `VPUBM*` = CODE vs UC instant = STATUS_ONLY; `VPB*` vs `PBID*`; `VVAL*` vs `VRC*`; Robux vs Gift Card; voucher operator = STATUS_ONLY; "Vouchers" mata uang game = STATUS_ONLY |
| T-SNAP-01 | Snapshot | Snapshot terbentuk di `draft()`; ubah profil katalog setelahnya tidak mengubah tampilan order lama |
| T-FIN-01 | Finalisasi | Hasil ditulis tepat sekali; callback/poll berulang tidak mengubahnya |
| T-FIN-02 | Kedua jalur | Sukses lewat response order **dan** lewat webhook/polling menulis hasil dan memicu `OrderFinalized` tepat sekali (BUG-09) |
| T-FIN-03 | Stale note | `note` lama/pesan internal (saldo kurang, refund, expired) **tidak** masuk hasil; success dengan `note` provider kosong → tidak ada hasil bocor (BUG-05) |
| T-PAR-01 | TOKEN | Sampel PLN; token tanpa strip; format tak dikenal → `unparsed` |
| T-PAR-02 | CODE | Berlabel; token per baris; banyak kode; teks bebas → `unparsed` (bukan raw) |
| T-PAR-03 | LINK | `https` valid; `http`/`javascript:`/userinfo/host di luar allow-list dinetralkan; tanpa URL → `unparsed` |
| T-PAR-04 | ACCESS | Sampel CapCut & Netflix; kunci di luar allow-list dibuang; password `secret`; tanpa kunci identitas → `unparsed` |
| T-PAR-05 | Default-deny | Untuk semua parser: HTML/script/kontrol karakter di-escape/dibuang; > 2.000 karakter dipangkas |
| T-ST-01 | STATUS_ONLY | `note` (`Success …`, `API…`, kode DANA) tidak muncul di layar, email, API, atau log |
| T-AST-01 | ASSISTED | Langkah dari profil; tidak memuat `note`; ML Gift skin |
| T-ACC-01 | Akses | Reference saja → status tanpa hasil; pemilik login, penanda sesi, signed URL (valid/kedaluwarsa/dirusak), reference+email (benar/salah, respons seragam, throttle) |
| T-ACC-02 | Header | Endpoint hasil: `no-store, private`, `noindex`; endpoint status tidak pernah membawa `result` |
| T-EML-01 | Email | Sukses per mode memuat blok hasil dari view-model yang sama dengan web; tidak memakai `$transaction->note`; `unparsed` → "detail sedang disiapkan"; idempoten (`result_notified_at`) |
| T-EML-02 | Email gagal | Tanpa alasan provider |
| T-POL-01 | Polling | `paid_pending → processing → ready` memicu reload; berhenti pada 15 menit; tab tersembunyi tidak dipoll; gagal jaringan tidak mempercepat |
| T-STA-01 | State | Semua state §11 dari kombinasi data (termasuk `attention` → kembali `processing`) |
| T-SEC-01 | Kebocoran | Scan respons/HTML/email/log untuk `trx_id`, `price`, `balance`, `provider_*`, `note` mentah: tidak ada |
| T-FRM-01 | Form | Format per tipe (PLN, HP, email, URL); zone ∈ opsi; override form Lampiran B; cek ID tidak dipakai untuk profil non-game (BUG-02) |
| T-REG-01 | Regresi | Alur checkout, pembayaran Tripay, admin order manual, reconcile tetap lulus |

---

## 16. Production Rollout Plan

1. **Validasi populasi (tanpa perubahan)**: jalankan Lampiran C di VPS; bandingkan dengan §3; selesaikan selisih. Ambil sampel `note` sukses per kategori CODE/ACCESS/LINK (**maskir kode/password sebelum dibagikan**) untuk finalisasi parser.
2. **Deploy fase 0 (perbaikan P0)** terpisah dari fitur; pantau 48 jam.
3. **Deploy migration aditif** (§13) dan registry profil dengan `FULFILLMENT_RESULT_MODES=` (kosong).
4. **Shadow**: aktifkan snapshot + finalisasi + parser, **tanpa tampil** (`result_state`/`result` terisi, UI dan email lama). Metrik: tingkat `ready` per rule.
   - Gerbang lulus: `TOKEN`, `LINK`, `ACCESS` (CONFIRMED) ≥ 99% `ready`; `CODE` ≥ 99% `ready` **per kategori** setelah sampel ditinjau; `unprofiled` = 0.
5. **Aktifkan `STATUS_ONLY`** (paling aman): tracker + status-card + polling pasca-lunas.
6. **Aktifkan `TOKEN` (PLN)** sebagai pilot, uji dengan pesanan nyata nominal terkecil (Rp5.000).
7. **Aktifkan `LINK`, `ACCESS`, lalu `CODE`**, satu mode per hari, dengan `unparsed` dipantau.
8. **Aktifkan `ASSISTED`** (ML Gift).
9. **Alihkan email** ke presenter (`RESULT_EMAIL_SOURCE=presenter`) setelah mode terkait aktif.
10. **Pembersihan** jalur `note` mentah setelah 2 minggu stabil.

Flag: `FULFILLMENT_RESULT_MODES` (daftar mode yang tampil ke customer), `RESULT_EMAIL_SOURCE` (`legacy`|`presenter`), `RESULT_EMAIL_INCLUDE_SECRETS`, `FULFILLMENT_RESULT_POLLING`.

Pemantauan minimal: `unparsed`/hari, `unprofiled`/hari, error endpoint hasil, rasio email terkirim/`OrderFinalized`, latensi `/status`.

---

## 17. Risk & Rollback Plan

### 17.1 Risiko

| # | Risiko | Dampak | Mitigasi |
|---|---|---|---|
| R-01 | Voucher operator (323 SKU, K-01) ternyata mengirim kode aktivasi di `note` | Customer tidak menerima barang di layar/email | Fase shadow mengukur pola `note` per kategori; bila terbukti, pindahkan rule P09 ke `CODE` (perubahan config, bukan kode) |
| R-02 | Parser `CODE` belum punya sampel | Kode tidak tampil (`unparsed`) | Default-deny + peringatan admin + email "detail sedang disiapkan"; gerbang shadow per kategori |
| R-03 | Riot Cash (K-02) salah mode/form | Pesanan gagal atau kode tidak terkirim | Override form + verifikasi sampel sebelum aktivasi; sementara sembunyikan 16 SKU bila perlu |
| R-04 | Email berisi kode/password (kanal tidak aman) | Kebocoran bila mailbox terkompromi | Flag `RESULT_EMAIL_INCLUDE_SECRETS`; email tetap "cadangan"; tombol signed URL; keputusan pemilik dicatat |
| R-05 | Signed URL bocor | Hasil terbaca pihak lain | Masa berlaku 90 hari, HMAC `APP_KEY`, throttle; opsi mengurangi masa berlaku |
| R-06 | Kehilangan/rotasi `APP_KEY` | `result` lama tidak terbaca | Cadangan kunci; `note` mentah tetap ada untuk admin |
| R-07 | Polling menambah beban | Latensi | Baca DB saja, indeks `reference`, jadwal menurun, batas 15 menit, `throttle:120,1` yang ada |
| R-08 | Katalog berubah setelah order | Tampilan order lama rusak | Snapshot profil immutable (S-16) |
| R-09 | Provider mengubah format `note` | Parser gagal massal | Parser versi; `unparsed` → status aman; alarm ambang per rule |
| R-10 | SKU baru salah kelas | Delivery/bocor | Default global `STATUS_ONLY` + `unprofiled` + alarm; tidak pernah delivery otomatis |
| R-11 | Pesan internal bocor lewat email lama sebelum fase 0 | Kebocoran | Fase 0 lebih dulu; template lama tidak menampilkan `note` untuk status-only |
| R-12 | Populasi produksi berbeda dari 3.408 | Selisih mapping | Fungsi total (§1.3) + Lampiran C |

### 17.2 Rollback

- **Frontend/hasil**: kosongkan `FULFILLMENT_RESULT_MODES` → UI kembali ke perilaku sekarang (pelacak status), tanpa deploy ulang. Hasil yang sudah tersimpan tetap terenkripsi dan tidak ditampilkan.
- **Email**: `RESULT_EMAIL_SOURCE=legacy` mengembalikan template lama. Template lama menampilkan `note` mentah untuk sukses (BUG-05), jadi rollback email hanya boleh dipakai setelah BUG-05 diperbaiki; kalau tidak, gunakan mode `presenter` dengan flag `RESULT_EMAIL_INCLUDE_SECRETS=false`.
- **Polling**: `FULFILLMENT_RESULT_POLLING=0` mengembalikan polling pembayaran saja.
- **Data**: migration aditif dan nullable; rollback aplikasi tidak memerlukan rollback skema. Kolom dapat dibiarkan atau dihapus belakangan. Tidak ada backfill yang perlu dibatalkan.
- **Fase 0** (perbaikan bug) tidak berada di balik flag; setiap perubahan dibuat kecil dan bisa di-revert per commit.

---

## Lampiran A — SKU non-`STATUS_ONLY` (340 SKU, eksplisit)

Semua SKU lain (3.068) mengikuti default kategori `STATUS_ONLY` pada §3.2.

**ACCESS** · #22 Amazon Prime Video · G24 · 2 SKU
`AMZPRIME1P1U-S1, AMZPRIME5P-S1`

**ACCESS** · #27 Bstation Premium · G24 · 3 SKU
`BSPREMSHRD1BLN-S1, BSPREMSHRD1THN-S1, BSPREMSHRD3BLN-S1`

**ACCESS** · #32 CapCut Pro · G13 · 2 SKU
`CAPCUTPRIVATE30D-S1, CAPCUTPRIVATE7D-S1`

**ACCESS** · #63 Gemini · G11 · 3 SKU
`GEMINIPROHEAD1THNGAR1BLN-S2, GEMINIPROHEAD1THNGAR3BLN-S2, GEMINIPROHEAD1THNGAR6BLN-S2`

**ACCESS** · #74 iQIYI Premium · G24 · 1 SKU
`IQIYISHARED-S1`

**ACCESS** · #106 Netflix Premium · G14 · 2 SKU
`NTFLXSHARE30DGAR14D-S2, NTFLXSHARE30DGAR28D-S2`

**ACCESS** · #129 Spotify Premium · G18 · 2 SKU
`SPYINDVRNDM3BLN1XGAR-S2, SPYINDVRNDM3BLNFG-S2`

**ACCESS** · #133 Youtube Premium · G21 · 2 SKU
`YTPREMGSUITE1BGAR28D-S1, YTPREMGSUITE1BGAR7D-S1`

**ACCESS** · #141 Vidio Premier · G24 · 2 SKU
`VIDIOPLATMOBPRIVATE-S1, VIDIOSHAREDMBL1BLN-S2`

**ACCESS** · #142 Vision Plus · G24 · 1 SKU
`VISIONPREMPRIVATE1BLN-S2`

**ACCESS** · #143 Viu Premium · G24 · 2 SKU
`VIU1THNGAR1BLN-S1, VIU1THNGAR3BLN-S1`

**ACCESS** · #147 WeTV Premium · G24 · 2 SKU
`WETVPRIVATE1BLN-S1, WETVSHARED1BLN-S2`

**ASSISTED** · #1 Mobile Legends · G01 · 21 SKU
`MLGIFT1089-S1, MLGIFT1089CICIPACE-S1, MLGIFT1089CICIZHUXIN-S1, MLGIFT1089SHOP-S1, MLGIFT188-S1, MLGIFT188PN-S1, MLGIFT199-S1, MLGIFT239-S1, MLGIFT269-S1, MLGIFT299-S1, MLGIFT299CN-S1, MLGIFT399-S1, MLGIFT419-S1, MLGIFT524-S1, MLGIFT599-S1, MLGIFT629-S1, MLGIFT749-S1, MLGIFT749SHOP-S1, MLGIFT899-S1, MLGIFT899SHOP-S1, MLGIFTESTESBLACKLIST-S1`

**CODE** · #4 Voucher Roblox · G07 · 11 SKU
`ROB100-S22, ROB1000-S22, ROB10000-S22, ROB11000-S22, ROB200-S22, ROB2000-S22, ROB2000-S51, ROB24000-S22, ROB4500-S22, ROB800-S22, ROBUX50-S22`

**CODE** · #4 Voucher Roblox · G08 · 30 SKU
`ROB100CAD-S16, ROB100IDR-S122, ROB100IDR-S22, ROB15CAD-S16, ROB200CAD-S16, ROB200IDR-S122, ROB200SAR-S130, ROB25USDGLO-S22, ROB300CAD-S16, ROB300IDR-S122, ROB300IDR-S22, ROB300IDRBRL-S22, ROB30USDGLO-S130, ROB400CAD-S16, ROB500CAD-S16, ROB500IDR-S122, ROB500IDR-S22, ROB500SAR-S130, ROB50CAD-S16, ROB50IDR-S122, ROB50IDR-S22, ROB50IDRBRL-S22, ROB50SAR-S130, ROB50USDGLO-S22, ROB65IDR-S122, ROB65IDR-S22, ROB75USDGLO-S130, ROBCUSTOMPACKAGE-S22, ROBCUSTOMPACKAGE2-S22, ROBCUSTOMPACKAGE3-S22`

**CODE** · #5 PUBG Mobile (GLOBAL) · G03 · 4 SKU
`VPUBM1800-S13, VPUBM325-S13, VPUBM60-S13, VPUBM660-S13`

**CODE** · #66 Voucher Garena Shell · G09 · 4 SKU
`GRN165-S13, GRN33-S13, GRN330-S13, GRN66-S13`

**CODE** · #85 Voucher Megaxus · G09 · 6 SKU
`MGX10000-S13, MGX100000-S13, MGX20000-S13, MGX210000-S13, MGX50000-S13, MGX550000-S13`

**CODE** · #99 Steam Wallet Code · G09 · 84 SKU
`MOHWRSTEAM-S22, STEAM1000INR-S16, STEAM110BRL-S16, STEAM12-S22, STEAM120-S888, STEAM165BRL-S16, STEAM175INR-S16, STEAM250-S22, STEAM2500INR-S16, STEAM250INR-S16, STEAM275BRL-S16, STEAM325INR-S16, STEAM400-S22, STEAM45-S113, STEAM45-S888, STEAM5000INR-S16, STEAM500INR-S16, STEAM55BRL-S16, STEAM6-S22, STEAM60-S22, STEAM600-S22, STEAM8-S22, STEAM90-S22, STEAMHKD100-S22, STEAMHKD1000-S22, STEAMHKD120-S22, STEAMHKD160-S22, STEAMHKD200-S22, STEAMHKD240-S22, STEAMHKD300-S22, STEAMHKD40-S22, STEAMHKD400-S22, STEAMHKD50-S22, STEAMHKD500-S22, STEAMHKD80-S22, STEAMMXN100-S16, STEAMMXN1000-S16, STEAMMXN200-S16, STEAMMXN400-S16, STEAMMXN600-S16, STEAMMYR10-S22, STEAMMYR100-S22, STEAMMYR20-S22, STEAMMYR200-S22, STEAMMYR24-S22, STEAMMYR48-S22, STEAMMYR5-S22, STEAMMYR50-S22, STEAMMYR8-S22, STEAMMYR80-S22, STEAMPHP100-S22, STEAMPHP1000-S22, STEAMPHP2200-S22, STEAMPHP250-S22, STEAMPHP50-S22, STEAMPHP500-S22, STEAMPHP800-S22, STEAMSGD10-S22, STEAMSGD20-S22, STEAMSGD30-S22, STEAMSGD5-S22, STEAMSGD50-S22, STEAMSGD75-S22, STEAMTHB100-S16, STEAMTHB100-S22, STEAMTHB1000-S22, STEAMTHB200-S22, STEAMTHB2000-S22, STEAMTHB350-S22, STEAMTHB50-S22, STEAMTHB75-S22, STEAMUSD100-S16, STEAMUSD20-S16, STEAMUSD30-S16, STEAMUSD50-S16, STEAMVND100000-S22, STEAMVND120000-S22, STEAMVND132500-S95, STEAMVND150000-S22, STEAMVND200000-S22, STEAMVND500000-S22, STEAMVND530000-S95, STEAMVND75000-S22, STEAMVND800000-S95`

**CODE** · #109 Point Blank (ID) · G04 · 1 SKU
`VPB12000-S13`

**CODE** · #126 Voucher Razer Gold · G09 · 7 SKU
`VRGOLD10-S13, VRGOLD100-S13, VRGOLD1000-S13, VRGOLD20-S13, VRGOLD200-S13, VRGOLD50-S13, VRGOLD500-S13`

**CODE** · #139 Voucher PB Zepetto · G09 · 7 SKU
`VCPB1200-S22, VCPB12000-S22, VCPB2400-S22, VCPB24000-S22, VCPB36000-S22, VCPB6000-S22, VCPB60000-S22`

**CODE** · #144 Voucher PSN · G09 · 104 SKU
`VPSN1500000IDR-S118, VPSNBRL100-S16, VPSNBRL150-S16, VPSNBRL250-S16, VPSNBRL300-S16, VPSNBRL35-S16, VPSNBRL360-S16, VPSNBRL400-S16, VPSNBRL530-S16, VPSNBRL60-S16, VPSNCAD100-S16, VPSNCAD15-S16, VPSNCAD150-S16, VPSNCAD200-S16, VPSNCAD250-S16, VPSNCAD50-S16, VPSNDE100-S16, VPSNDE110-S16, VPSNDE15-S16, VPSNDE150-S16, VPSNDE20-S16, VPSNDE200-S16, VPSNDE250-S16, VPSNDE35-S16, VPSNDE60-S16, VPSNDE80-S16, VPSNEVENTMARKETING1-S118, VPSNEVENTMARKETING2-S118, VPSNFR10-S16, VPSNFR100-S16, VPSNFR150-S16, VPSNFR20-S16, VPSNFR200-S16, VPSNFR25-S16, VPSNFR250-S16, VPSNFR50-S16, VPSNFR60-S16, VPSNFR80-S16, VPSNGBP100-S16, VPSNGBP120-S16, VPSNGBP150-S16, VPSNGBP200-S16, VPSNGBP40-S16, VPSNGBP50-S16, VPSNGBP70-S16, VPSNHKD150-S16, VPSNHKD20-S16, VPSNHKD200-S16, VPSNHKD300-S16, VPSNHKD500-S16, VPSNHKD750-S16, VPSNHKD80-S16, VPSNIDR100000-S118, VPSNIDR1000000-S118, VPSNIDR200000-S118, VPSNIDR225000-S118, VPSNIDR300000-S118, VPSNIDR600000-S118, VPSNIE10-S16, VPSNIE100-S16, VPSNIE150-S16, VPSNIE20-S16, VPSNIE200-S16, VPSNIE250-S16, VPSNIE50-S16, VPSNIE60-S16, VPSNIE80-S16, VPSNJP10000-S16, VPSNJP1100-S16, VPSNJP15000-S16, VPSNJP3000-S16, VPSNJP5000-S16, VPSNPPE12MSUS-S127, VPSNTH1000-S8AUTO, VPSNTH2500-S8AUTO, VPSNTH500-S8AUTO, VPSNTRY1000-S16, VPSNTRY1500-S16, VPSNTRY2000-S16, VPSNTRY250-S16, VPSNTRY2500-S16, VPSNTRY3000-S16, VPSNTRY4000-S16, VPSNTRY500-S16, VPSNTRY5000-S16, VPSNTRY750-S16, VPSNUSA100-S16, VPSNUSA150-S16, VPSNUSA200-S16, VPSNUSA25-S16, VPSNUSA250-S130, VPSNUSA250-S16, VPSNUSA45-S16, VPSNUSA50-S16, VPSNUSA75-S16, VPSPDE1-S122, VPSPDE12-S122, VPSPDE3-S122, VPSPE1-S122, VPSPE12-S122, VPSPE3-S122, VPSPEX1-S122, VPSPEX12-S122, VPSPEX3-S122`

**CODE** · #146 Voucher Valorant · G05 · 4 SKU
`VVALEUR10-S95, VVALEUR2_5-S95, VVALEUR35-S95, VVALEUR5-S95`

**CODE** · #196 ALFAMART VOUCHER · P02 · 5 SKU
`VALFA10, VALFA100, VALFA25, VALFA5, VALFA50`

**CODE** · #200 INDOMARET · P02 · 5 SKU
`VINDO10, VINDO100, VINDO25, VINDO5, VINDO50`

**CODE** · #202 RAZER GOLD · P02 · 7 SKU
`VRGOLD10, VRGOLD100, VRGOLD1000, VRGOLD20, VRGOLD200, VRGOLD50, VRGOLD500`

**CODE** · #252 Google Play Us Region · G09 · 1 SKU
`GPC50US-S13`

**LINK** · #31 Canva Pro · G10 · 4 SKU
`CANVAANGGOTA1BLN-S1, CANVAANGGOTA2BLN-S1, CANVADESAINER1BLN-S1, CANVAEDU1THN-S1`

**LINK** · #63 Gemini · G12 · 3 SKU
`GEMINIPROINVT1THNGAR1BLN-S2, GEMINIPROINVT1THNGAR3BLN-S2, GEMINIPROINVT1THNGAR6BLN-S2`

**TOKEN** · #182 PLN · P01 · 8 SKU
`PLN10, PLN100, PLN15, PLN20, PLN200, PLN5, PLN50, PLN500`


## Lampiran B — Override form tingkat SKU (21 SKU)

| Category | Form kategori | Form SKU (override yang diperlukan) | Mode | SKU | Kode |
|---|---|---|---|---|---|
| #109 Point Blank (ID) | game_id | voucher_no_target | CODE | 1 | `VPB12000-S13` |
| #5 PUBG Mobile (GLOBAL) | game_id | voucher_no_target | CODE | 4 | `VPUBM60-S13, VPUBM325-S13, VPUBM660-S13, VPUBM1800-S13` |
| #146 Voucher Valorant | voucher_no_target | game_id | STATUS_ONLY | 16 | `VRC45-S22, VRC75-S22, VRC475-S130, VRC149K-S22, VRC950-S130, VRC149K-S130, VRC219K-S22, VRC219K-S130, VRC359K-S22, VRC1905-S130, VRC2380-S130, VRC359K-S130, VRC3330-S130, VRC739K-S22, VRC4760-S130, VRC9520-S130` |

## Lampiran C — Validasi populasi terhadap produksi (read-only)

Ekspor SKU aktif produksi dalam scope:

```sql
SELECT s.id, s.kind, s.service_category_id, sc.name AS category, s.code, s.name,
       s.status, s.is_active, s.input_type, s.meta
FROM vip_services s
JOIN service_categories sc ON sc.id = s.service_category_id
WHERE s.kind IN ('game','prepaid')
  AND s.is_active = 1
  AND sc.is_active = 1
  AND sc.id NOT IN (45, 58, 67, 118, 230)
  AND s.code NOT LIKE '%VILOG%'
  AND (JSON_EXTRACT(s.meta, '$.joki') IS NULL OR JSON_EXTRACT(s.meta, '$.joki') = false);
```

Pemeriksaan:
1. Hitung SKU dan bandingkan dengan 3.408 (dan per kategori dengan §3.2).
2. Jalankan resolver §8.2 atas ekspor; hasil harus 0 SKU `unprofiled`; jumlah per mode dibandingkan dengan §3.1.
3. Cek override manual: `SELECT id, code, input_type FROM vip_services WHERE input_type IS NOT NULL;` dan `SELECT id, name, input_type FROM service_categories WHERE input_type IS NULL;`.
4. Konfirmasi #118 dan pola `MLVILOG*`: `SELECT id, code, is_active, status FROM vip_services WHERE code LIKE '%VILOG%';`.

Sampel `note` sukses per kategori delivery (**maskir kode/token/password sebelum dibagikan**):

```sql
SELECT sc.id, sc.name, s.code, t.status, LEFT(t.note, 200) AS note
FROM vip_transactions t
JOIN vip_services s ON s.id = t.vip_service_id
JOIN service_categories sc ON sc.id = s.service_category_id
WHERE t.channel = 'web' AND t.status = 'success' AND t.note IS NOT NULL
  AND sc.id IN (4, 62, 66, 85, 99, 112, 126, 139, 140, 144, 145, 146, 196, 200, 202, 252, 63, 129, 133, 141, 142, 143, 147, 22, 27, 74)
ORDER BY t.id DESC;
```

Cek stale note (BUG-05): `SELECT reference, status, note FROM vip_transactions WHERE status='success' AND (note LIKE '%Saldo%' OR note LIKE '%menolak%' OR note LIKE 'Pembayaran %');`

## Lampiran D — Ringkasan alasan per rule

Rincian alasan dan konflik per rule ada pada §3.3 (kolom Catatan) dan §3.6.
