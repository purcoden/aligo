# Audit Judul & Meta SEO ALIGO — 2026-10-15

Cakupan: seluruh halaman storefront + seluruh 230 kategori di dump DB `database/aligo.sql`
(termasuk nonaktif/terblokir), dibandingkan dengan kondisi produksi https://aligo.id (69 kategori tampil).
**Tidak ada janji peringkat Google.** Judul yang lebih relevan hanya memperbaiki kecocokan intent & keterbacaan.

## 1. Riset (Claude in Chrome, halaman nyata kompetitor — dibaca 2026-10-15)
| Halaman | `<title>` yang teramati | Pola |
|---|---|---|
| lapakgaming.com/id-id/mobile-legends | "Top Up ML Murah & Resmi, Garansi Uang Kembali \| Lapakgaming" | Top Up + singkatan ML + klaim + merek |
| codashop.com/id-id/mobile-legends | "Top up ML Murah \| Bonus Diamond Hingga 2x \| Codashop ID" | Top up + ML + promo + merek |
| tokopedia.com/pln/token-listrik | "Token Listrik - Beli & Isi Voucher Pulsa PLN Oktober 2026 \| Tokopedia" | produk + kata kerja "Beli & Isi" + sinonim "pulsa PLN" |
| tokopedia.com/pulsa/telkomsel | tidak terbaca (halaman dirender klien, title generik) | — |

Pelajaran yang dipakai: (a) pencari memakai singkatan **ML/FF** di judul; (b) kata kerja **Top Up / Beli** di depan;
(c) merek di akhir. Yang **tidak** ditiru: "Murah/Termurah/Resmi/Bonus 2x" — ALIGO tidak punya data banding harga
atau bukti status resmi, jadi klaim itu tidak dipakai (juga ditegaskan tes `StorefrontSeoHeadTest`).
Keterbatasan: SERP Google tidak diakses (otomatisasi Google rawan CAPTCHA & tidak boleh dilewati), jadi riset memakai
halaman kompetitor langsung, bukan peringkat/volume. Tidak ada angka volume pencarian di dokumen ini.

## 2. Audit kondisi awal
| Temuan | Contoh produksi |
|---|---|
| Judul produk memakai label provider mentah | `Beli TELKOMSEL — …`, `Beli DANA — …`, `Beli BY.U — …`, `Beli Token Listrik` |
| Sufiks judul panjang (37 huruf) + batas nama 34 huruf → >60 karakter dan terpotong di tengah kata | "Harga & Pembelian Otomatis \| ALIGO" |
| Potongan nama bisa menghapus pembeda varian (S1/S2, bracket) → judul duplikat | Facebook Profile Followers S1 vs S2 |
| Label ALL-CAPS & kata "Murah" dari provider ikut masuk judul | "BAKMI GM", "Garena Shell Murah" |
| Singkatan pencarian tidak ada di judul game populer | "Mobile Legends ID" tanpa "ML" |
| Beranda tidak menyebut pulsa/PLN | title lama "Top Up Game & Voucher Digital Otomatis 24 Jam" |
| Halaman statis (FAQ, kontak, kalkulator, artikel, legal) | unik, ada description, canonical benar — tidak diubah |

## 3. Perubahan (tampilan SEO saja)
Tiga lapisan dipisah: **nama provider** (`name`, SKU) tidak berubah · **label katalog** (`label`: kartu, H1, checkout) tidak
berubah · **judul SEO** = `App\Support\SeoTitle` + `config/seo_titles.php` (baru).
- Format: `{Top Up|Beli} {nama} — Daftar Harga | ALIGO` (≈ 45–60 karakter; "Daftar Harga" benar: halaman memuat daftar nominal & harga).
- Override terarah (`exact`, kunci = nama provider): operator → "Beli Pulsa & Paket Data Telkomsel" (halaman produksi memang memuat
  *Pulsa Reguler* + *Paket Internet*, dicek langsung), PLN → "Beli Token Listrik PLN", e-wallet → "Top Up Saldo DANA/OVO/GoPay/…".
- Singkatan (`abbr`): "Mobile Legends ID" → "…(ML)", "Free Fire" → "…(FF)", "Free Fire Max" → "…(FF Max)".
- Pembersihan: ALL-CAPS dirapikan, "murah/termurah" dibuang; pemotongan di batas kata (maks 52 huruf agar pembeda varian terjaga).
- Meta description, JSON-LD `Product.name`, og:title mengikuti nama yang sama → konsisten.
- Beranda: title baru "Top Up Game, Voucher, Pulsa & Token PLN Otomatis — ALIGO"; description memuat paket data, PLN, e-wallet.
- Alias pencarian (`config/search_keywords.php`) tetap terpisah dari judul: alias tidak pernah tampil di judul kecuali singkatan di `abbr`.

## 4. Risiko & kompatibilitas
- **URL/slug/canonical/sitemap: tidak berubah** (slug dari DB; canonical = `route('storefront.product')`; sitemap = `ServiceCategory::storefront()`).
- **SKU, harga, provider, checkout: tidak tersentuh** (hanya blade `<title>`/meta/JSON-LD; tidak ada kolom/ migrasi baru).
- **Nonaktif tidak otomatis terbit**: kelayakan tampil tetap `ServiceCategory::storefront()` (aktif + layanan listable + bukan via-login/`not_sellable`).
  Tes baru memastikan kategori nonaktif, via-login, terblokir, dan tanpa layanan tidak muncul di indeks pencarian walau alias cocok, dan `/produk/{slug}` mereka 404.
- Kanibalisasi: judul unik per produk (tes unik untuk override; tabel di bawah menandai duplikat). Kalkulator ML (informasi) dan halaman produk ML (transaksi) berbeda intent.

## 5. Rekomendasi untuk admin (tidak diubah otomatis)
1. Likee: ID 77 (kind game) dan 172 (kind social) menghasilkan judul sama — nonaktifkan satu atau ubah label salah satunya sebelum keduanya aktif.
2. Ubah label ALL-CAPS di admin (mis. "TELKOMSEL" → "Telkomsel") agar H1 & kartu ikut rapi; judul SEO sudah ditangani kode.
3. Tautan internal: artikel/panduan → halaman produk terkait (mis. kalkulator ML → Top Up Mobile Legends) bisa ditambahkan editorial; tidak diotomasi di sini agar tidak memaksa tautan.
4. Aktifkan produk nonaktif lewat prosedur normal admin; judul & alias sudah siap.

## 6. Lampiran — seluruh 230 kategori (status mengacu dump DB 2026-09-08; produksi bisa berbeda)
Kolom "Judul SEO (nama)" = bagian sebelum " — Daftar Harga | ALIGO". "Alias" = jumlah alias pencarian yang terpetakan (0 = nama produk sudah menjadi kueri itu sendiri / tidak ada singkatan yang pasti).

| ID | Status (dump) | Grup | Nama provider | Judul SEO (nama) | Alias |
|---|---|---|---|---|---|
| 1 | aktif | topup-game | Mobile Legends | Top Up Mobile Legends (ML) | 15 |
| 3 | aktif | topup-game | Tower of Fantasy | Top Up Tower of Fantasy | 3 |
| 4 | aktif | voucher | Voucher Roblox | Beli Voucher Roblox (Robux) | 6 |
| 5 | aktif | topup-game | PUBG Mobile (GLOBAL) | Top Up PUBG Mobile (GLOBAL, UC) | 7 |
| 6 | aktif | topup-game | Call of Duty Mobile (Indonesia) | Top Up CODM (Call of Duty Mobile) Indonesia | 6 |
| 7 | aktif | topup-game | Arena Breakout | Top Up Arena Breakout | 3 |
| 8 | aktif | topup-game | Honkai: Star Rail | Top Up Honkai: Star Rail | 6 |
| 9 | nonaktif | lainnya | Dragonheir Silent Gods | Beli Dragonheir Silent Gods | 0 |
| 10 | aktif | topup-game | PUBG Mobile (ID) | Top Up PUBG Mobile (ID, UC) | 7 |
| 11 | aktif | topup-game | Honor of Kings Global | Top Up Honor of Kings Global (HoK) | 6 |
| 12 | aktif | topup-game | Tarisland (ASIA) | Top Up Tarisland (ASIA) | 0 |
| 13 | aktif | topup-game | Zenless Zone Zero (ZZZ) | Top Up Zenless Zone Zero (ZZZ) | 4 |
| 14 | aktif | topup-game | King of Avalon | Top Up King of Avalon | 1 |
| 15 | aktif | topup-game | Magic Chess: Go Go | Top Up Magic Chess: Go Go (MCGG) | 4 |
| 16 | aktif | topup-game | Marvel Rivals | Top Up Marvel Rivals | 2 |
| 17 | aktif | topup-game | Arena Breakout: Infinite (PC) | Top Up Arena Breakout: Infinite (PC) | 6 |
| 18 | aktif | topup-game | Ace Racer | Top Up Ace Racer | 0 |
| 19 | aktif | topup-game | AFK Journey | Top Up AFK Journey | 0 |
| 20 | aktif | topup-game | Astral Guardians: Cyber Fantasy | Top Up Astral Guardians: Cyber Fantasy | 0 |
| 21 | nonaktif | lainnya | Alight Motion | Beli Alight Motion | 0 |
| 22 | aktif | streaming | Amazon Prime Video | Beli Amazon Prime Video | 0 |
| 23 | aktif | topup-game | Age of Empires Mobile | Top Up Age of Empires Mobile | 3 |
| 24 | aktif | topup-game | Arena of Valor | Top Up Arena of Valor | 3 |
| 25 | aktif | topup-game | Apex Legends Mobile | Top Up Apex Legends Mobile | 2 |
| 26 | aktif | topup-game | Blockman Go | Top Up Blockman Go | 4 |
| 27 | aktif | streaming | Bstation Premium | Beli Bstation Premium | 3 |
| 28 | aktif | topup-game | Blood Strike | Top Up Blood Strike | 3 |
| 29 | aktif | topup-game | Be The King | Top Up Be The King | 0 |
| 31 | aktif | apps | Canva Pro | Beli Canva Pro | 2 |
| 32 | aktif | apps | CapCut Pro | Beli CapCut Pro | 3 |
| 33 | aktif | topup-game | Castle Duels | Top Up Castle Duels | 0 |
| 34 | aktif | apps | ChatGPT | Beli ChatGPT | 5 |
| 35 | aktif | topup-game | Chimeraland | Top Up Chimeraland | 0 |
| 36 | aktif | topup-game | Call of Duty Mobile | Top Up Call of Duty Mobile (CODM) | 6 |
| 37 | aktif | topup-game | Conquer Online (Point Card) | Top Up Conquer Online (Point Card) | 0 |
| 38 | aktif | topup-game | Delta Force (Garena) | Top Up Delta Force (Garena) | 3 |
| 39 | aktif | topup-game | Delta Force | Top Up Delta Force | 3 |
| 40 | aktif | streaming | Disney Hotstar | Beli Disney Hotstar | 1 |
| 41 | aktif | topup-game | Dragon Nest 2 Evolution | Top Up Dragon Nest 2 Evolution | 2 |
| 42 | aktif | topup-game | Dragon Raja | Top Up Dragon Raja | 0 |
| 43 | aktif | topup-game | Dynasty Heroes | Top Up Dynasty Heroes | 0 |
| 44 | aktif | topup-game | Dynasty Warriors: Overlords | Top Up Dynasty Warriors: Overlords | 0 |
| 45 | terblokir | game-login | eFootball 2023 Vilog | Top Up eFootball 2023 Vilog | 5 |
| 46 | aktif | topup-game | Eggy Party | Top Up Eggy Party | 0 |
| 52 | aktif | topup-game | EA SPORTS FC Mobile | Top Up EA SPORTS FC Mobile | 5 |
| 53 | aktif | topup-game | Free Fire | Top Up Free Fire (FF) | 11 |
| 54 | aktif | topup-game | Free Fire Global | Top Up Free Fire Global (FF) | 11 |
| 55 | aktif | topup-game | Free Fire Max | Top Up Free Fire Max (FF Max) | 16 |
| 56 | aktif | topup-game | Free Fire Max Global | Top Up Free Fire Max Global (FF Max) | 16 |
| 57 | aktif | topup-game | Free Fire Promo | Top Up Free Fire Promo (FF) | 11 |
| 58 | nonaktif | lainnya | Free Fire Vilog | Beli Free Fire Vilog (FF) | 11 |
| 59 | aktif | topup-game | Farlight 84 | Top Up Farlight 84 | 0 |
| 60 | aktif | topup-game | Football Master 2 | Top Up Football Master 2 | 0 |
| 61 | aktif | voucher | Voucher Fortnite V Bucks | Voucher Fortnite V Bucks | 3 |
| 62 | aktif | voucher | Apple Gift Card | Beli Apple Gift Card | 5 |
| 63 | aktif | apps | Gemini | Beli Gemini | 4 |
| 64 | aktif | apps | Getcontact Premium | Beli Getcontact Premium | 2 |
| 65 | aktif | topup-game | Genshin Impact | Top Up Genshin Impact | 10 |
| 66 | aktif | voucher | Voucher Garena Shell | Voucher Garena Shell | 1 |
| 67 | terblokir | game-login | Genshin Impact Vilog | Top Up Genshin Impact Vilog | 10 |
| 68 | aktif | topup-game | Growtopia | Top Up Growtopia | 3 |
| 69 | aktif | topup-game | Garena Undawn | Top Up Garena Undawn | 0 |
| 70 | aktif | topup-game | Honkai Star Rail | Top Up Honkai Star Rail | 6 |
| 71 | aktif | topup-game | Honkai Impact 3 | Top Up Honkai Impact 3 | 4 |
| 72 | aktif | topup-game | Infinite Borders | Top Up Infinite Borders | 0 |
| 73 | aktif | topup-game | Identity V | Top Up Identity V | 3 |
| 74 | aktif | streaming | iQIYI Premium | Beli iQIYI Premium | 2 |
| 75 | aktif | apps | Warp Plus | Beli Warp Plus | 2 |
| 76 | aktif | topup-game | LifeAfter | Top Up LifeAfter | 0 |
| 77 | aktif | sosmed | Likee | Beli Likee ⚠ duplikat | 0 |
| 78 | aktif | sosmed | Lita | Beli Lita | 0 |
| 79 | aktif | topup-game | Lords Mobile | Top Up Lords Mobile | 3 |
| 80 | aktif | topup-game | Love and Deepspace | Top Up Love and Deepspace | 1 |
| 81 | aktif | topup-game | League of Legends | Top Up League of Legends | 4 |
| 82 | aktif | topup-game | Light of Thel | Top Up Light of Thel | 0 |
| 83 | aktif | topup-game | Light of Thel: New Era | Top Up Light of Thel: New Era | 0 |
| 84 | aktif | topup-game | Magic Chess: Go Go (Global) | Top Up Magic Chess: Go Go (Global, MCGG) | 4 |
| 85 | aktif | voucher | Voucher Megaxus | Voucher Megaxus | 3 |
| 99 | aktif | voucher | Steam Wallet Code | Beli Steam Wallet Code | 5 |
| 100 | aktif | topup-game | Marvel Duel | Top Up Marvel Duel | 0 |
| 101 | aktif | topup-game | Marvel Snap | Top Up Marvel Snap | 0 |
| 102 | aktif | topup-game | Metal Slug Awakening | Top Up Metal Slug Awakening | 0 |
| 103 | aktif | topup-game | Marvel Super War | Top Up Marvel Super War | 0 |
| 104 | aktif | topup-game | NBA Infinite (Europe) | Top Up NBA Infinite (Europe) | 0 |
| 105 | aktif | topup-game | PUBG : New State Mobile | Top Up PUBG : New State Mobile (NC) | 1 |
| 106 | aktif | streaming | Netflix Premium | Beli Netflix Premium | 3 |
| 107 | aktif | topup-game | Omega Legends | Top Up Omega Legends | 0 |
| 108 | aktif | topup-game | One Punch Man | Top Up One Punch Man | 1 |
| 109 | aktif | topup-game | Point Blank (ID) | Top Up Point Blank (ID) | 6 |
| 110 | aktif | apps | Perplexity AI | Beli Perplexity AI | 2 |
| 111 | aktif | apps | PicsArt Pro | Beli PicsArt Pro | 2 |
| 112 | aktif | voucher | PO Garena Shell | Beli PO Garena Shell | 2 |
| 113 | aktif | topup-game | PUBGM GLOBAL | Top Up PUBGM Global (UC) | 7 |
| 114 | aktif | lainnya | Generate QR Upi | Beli Generate QR Upi | 0 |
| 115 | aktif | streaming | RCTI Plus | Beli RCTI Plus | 1 |
| 116 | aktif | streaming | Resso Premium | Beli Resso Premium | 1 |
| 117 | aktif | topup-game | Ragnarok M Eternal Love (SEA) | Top Up Ragnarok M Eternal Love (SEA) | 4 |
| 118 | aktif | game-login | Roblox Via Login | Top Up Roblox Via Login | 7 |
| 119 | aktif | topup-game | Ragnarok Origin Classic | Top Up Ragnarok Origin Classic | 5 |
| 120 | aktif | topup-game | Ragnarok Origin | Top Up Ragnarok Origin | 5 |
| 121 | aktif | topup-game | RagnaroK X Next Generation | Top Up RagnaroK X Next Generation | 5 |
| 122 | aktif | topup-game | RagnaroK X Razer Link | Top Up RagnaroK X Razer Link | 5 |
| 123 | aktif | topup-game | PUBGM INDO A | Top Up PUBGM Indo A (UC) | 7 |
| 124 | aktif | topup-game | Rush Royale | Top Up Rush Royale | 0 |
| 125 | aktif | topup-game | Revelation Infinite Journey | Top Up Revelation Infinite Journey | 0 |
| 126 | aktif | voucher | Voucher Razer Gold | Voucher Razer Gold | 2 |
| 127 | aktif | topup-game | Sausage Man | Top Up Sausage Man | 0 |
| 128 | aktif | topup-game | State of Survival: Zombie War | Top Up State of Survival: Zombie War | 2 |
| 129 | aktif | streaming | Spotify Premium | Beli Spotify Premium | 2 |
| 130 | aktif | topup-game | Super Sus | Top Up Super Sus | 0 |
| 131 | aktif | topup-game | Tank Company | Top Up Tank Company | 0 |
| 132 | aktif | apps | Telegram Premium | Beli Telegram Premium | 1 |
| 133 | aktif | streaming | Youtube Premium | Beli Youtube Premium | 3 |
| 134 | aktif | streaming | TikTok Music | Beli TikTok Music | 5 |
| 135 | aktif | topup-game | Tom and Jerry Chase | Top Up Tom and Jerry Chase | 0 |
| 136 | aktif | topup-game | Tarisland (NA:EU) | Top Up Tarisland (NA:EU) | 0 |
| 137 | aktif | topup-game | PUBGM INDO B | Top Up PUBGM Indo B (UC) | 7 |
| 138 | aktif | topup-game | Valorant | Top Up Valorant Points (VP) | 11 |
| 139 | aktif | voucher | Voucher PB Zepetto | Voucher PB Zepetto | 2 |
| 140 | aktif | voucher | Garena Shell Murah | Beli Garena Shell | 2 |
| 141 | aktif | streaming | Vidio Premier | Beli Vidio Premier | 2 |
| 142 | aktif | streaming | Vision Plus | Beli Vision Plus | 6 |
| 143 | aktif | streaming | Viu Premium | Beli Viu Premium | 1 |
| 144 | aktif | voucher | Voucher PSN | Beli Voucher PSN (PlayStation Network) | 8 |
| 145 | aktif | voucher | PlayStation Network (PSN) | Beli PlayStation Network (PSN) | 6 |
| 146 | aktif | voucher | Voucher Valorant | Voucher Valorant | 10 |
| 147 | aktif | streaming | WeTV Premium | Beli WeTV Premium | 3 |
| 148 | aktif | topup-game | Watcher Of Realms | Top Up Watcher Of Realms | 0 |
| 149 | aktif | topup-game | War Robots | Top Up War Robots | 0 |
| 150 | aktif | topup-game | Whiteout Survival | Top Up Whiteout Survival | 2 |
| 151 | aktif | sosmed | Zepeto | Beli Zepeto | 3 |
| 152 | aktif | topup-game | Zenless Zone Zero | Top Up Zenless Zone Zero | 5 |
| 153 | aktif | pulsa | AXIS | Beli Pulsa & Paket Data Axis | 4 |
| 154 | aktif | retail | BAKMI GM | Beli Bakmi GM | 2 |
| 155 | aktif | ewallet | BRI BRIZZI | Beli BRI Brizzi | 7 |
| 156 | aktif | pulsa | BY.U | Beli Pulsa & Paket Data by.U | 4 |
| 157 | aktif | pulsa-intl | CELCOM | Beli Celcom | 4 |
| 158 | aktif | pulsa-intl | CHINA TOPUP | Beli China Topup | 3 |
| 159 | aktif | ewallet | DANA | Top Up Saldo DANA | 6 |
| 160 | aktif | pulsa-intl | DIGI | Beli Digi | 4 |
| 161 | aktif | pulsa | TRI | Beli Pulsa & Paket Data Tri | 7 |
| 162 | aktif | pulsa | SMART | Beli Smart | 0 |
| 163 | aktif | pulsa-intl | GLOBE | Beli Globe | 4 |
| 164 | aktif | pulsa | TELKOMSEL | Beli Pulsa & Paket Data Telkomsel | 10 |
| 165 | aktif | ewallet | GO PAY | Top Up Saldo GoPay | 6 |
| 166 | aktif | ewallet | GO PAY DRIVER | Top Up Saldo GoPay Driver | 6 |
| 167 | aktif | ewallet | GRAB | Top Up Saldo Grab | 5 |
| 168 | aktif | ewallet | GRAB DRIVER | Top Up Saldo Grab Driver | 5 |
| 169 | aktif | pulsa | INDOSAT | Beli Pulsa & Paket Data Indosat (IM3) | 11 |
| 170 | aktif | voucher | ITUNES | Beli Voucher iTunes | 5 |
| 171 | aktif | tv | K-VISION DAN GOL | Beli K-Vision DAN GOL | 6 |
| 172 | aktif | sosmed | LIKEE | Beli Likee ⚠ duplikat | 0 |
| 173 | aktif | ewallet | LINKAJA | Top Up Saldo LinkAja | 6 |
| 174 | aktif | ewallet | MANDIRI E-TOLL | Beli Mandiri E-Toll | 4 |
| 175 | aktif | ewallet | MAXIM | Top Up Saldo Maxim | 5 |
| 176 | aktif | ewallet | DOKU | Beli Doku | 0 |
| 177 | aktif | pulsa-intl | MAXIS | Beli Maxis | 4 |
| 178 | aktif | tv | NEX PARABOLA | Beli NEX Parabola | 5 |
| 179 | aktif | tv | ORANGE TV | Beli Orange TV | 5 |
| 180 | aktif | ewallet | OVO | Top Up Saldo OVO | 6 |
| 181 | aktif | pulsa-intl | PHILIPPINES - SMART | Beli Philippines - Smart | 4 |
| 182 | aktif | pln | PLN | Beli Token PLN Prabayar Online | 10 |
| 183 | aktif | pln | PLN Promo | Beli Token PLN Prabayar Promo | 10 |
| 184 | aktif | voucher | ROBLOX | Beli Roblox | 7 |
| 185 | aktif | ewallet | SHOPEE PAY | Top Up Saldo ShopeePay | 6 |
| 186 | aktif | pulsa-intl | SINGTEL | Beli Singtel | 4 |
| 187 | aktif | pulsa | SMARTFREN | Beli Pulsa & Paket Data Smartfren | 7 |
| 188 | aktif | pulsa-intl | SMART PINOY | Beli Smart Pinoy | 4 |
| 189 | aktif | pulsa-intl | STARHUB | Beli Starhub | 4 |
| 190 | aktif | pulsa-intl | SUN TELECOM | Beli SUN Telecom | 4 |
| 191 | aktif | ewallet | TAPCASH BNI | Beli Tapcash BNI | 7 |
| 192 | aktif | pulsa-intl | THAILAND TOPUP | Beli Thailand Topup | 3 |
| 193 | aktif | ewallet | TIX ID | Beli TIX ID | 3 |
| 194 | aktif | pulsa-intl | TUNETALK | Beli Tunetalk | 4 |
| 195 | aktif | pulsa-intl | UMOBILE | Beli Umobile | 4 |
| 196 | aktif | retail | ALFAMART VOUCHER | Beli Voucher Alfamart | 2 |
| 197 | aktif | retail | CARREFOUR / TRANSMART | Beli Carrefour / Transmart | 2 |
| 198 | aktif | streaming | VIDIO | Beli Vidio | 3 |
| 199 | aktif | pulsa-intl | VIETNAM TOPUP | Beli Vietnam Topup | 3 |
| 200 | aktif | retail | INDOMARET | Beli Voucher Indomaret | 3 |
| 201 | aktif | retail | JUNGLELAND | Beli Jungleland | 2 |
| 202 | aktif | voucher | RAZER GOLD | Beli Razer Gold | 3 |
| 203 | aktif | voucher | SPOTIFY | Beli Spotify | 3 |
| 204 | aktif | retail | ANCOL | Beli Ancol | 2 |
| 205 | aktif | pulsa | XL | Beli Pulsa & Paket Data XL | 6 |
| 206 | aktif | retail | YOSHINOYA | Beli Yoshinoya | 2 |
| 207 | aktif | pulsa | WIFI ID | Beli Wifi ID | 2 |
| 208 | aktif | pulsa-intl | XOX | Beli XOX | 4 |
| 209 | aktif | sosmed | Telegram Post View | Beli Telegram Post View | 5 |
| 210 | aktif | sosmed | Instagram Likes Asing S2 [ Refill / Garansi ] | Beli Instagram Likes Asing S2 [ Refill / Garansi ] | 7 |
| 211 | aktif | sosmed | TikTok Live Stream | Beli TikTok Live Stream | 8 |
| 212 | aktif | sosmed | Facebook Video Views | Beli Facebook Video Views | 6 |
| 213 | aktif | sosmed | Instagram Followers Asing S2 [ Refill / Garansi ] | Beli Instagram Followers Asing S2 [ Refill / Garansi ] | 8 |
| 214 | aktif | sosmed | Instagram Followers Asing S2 [ No Refill - Low Quality ] | Beli Instagram Followers Asing S2 [ No Refill - Low Quality ] | 8 |
| 215 | aktif | sosmed | Facebook Live Stream S2 | Beli Facebook Live Stream S2 | 6 |
| 216 | aktif | sosmed | Telegram Channnel Members / Group | Beli Telegram Channnel Members / Group | 2 |
| 217 | aktif | sosmed | TikTok Likes | Beli TikTok Likes | 7 |
| 218 | aktif | sosmed | Youtube Likes / Dislikes | Beli Youtube Likes / Dislikes | 6 |
| 219 | aktif | sosmed | TikTok Followers [ New Update ] | Beli TikTok Followers [ New Update ] | 8 |
| 220 | aktif | sosmed | Facebook Group Members | Beli Facebook Group Members | 3 |
| 221 | aktif | sosmed | Facebook Post Likes / Emoticon S2 | Beli Facebook Post Likes / Emoticon S2 | 5 |
| 222 | aktif | sosmed | Instagram Followers Asing S2 [ New After Update ] | Beli Instagram Followers Asing S2 [ New After Update ] | 8 |
| 223 | aktif | sosmed | TikTok Followers | Beli TikTok Followers | 7 |
| 224 | aktif | sosmed | Facebook Profile Followers / Friends S2 | Beli Facebook Profile Followers / Friends S2 | 6 |
| 225 | aktif | sosmed | Instagram Likes Asing S2 | Beli Instagram Likes Asing S2 | 7 |
| 226 | aktif | sosmed | Twitch Followers | Beli Twitch Followers | 4 |
| 227 | aktif | sosmed | Telegram Reactions | Beli Telegram Reactions | 2 |
| 228 | aktif | sosmed | Instagram Likes Indonesia | Beli Instagram Likes Indonesia | 7 |
| 229 | aktif | sosmed | Instagram Followers Indonesia [REAL AKTIF] [PACKAGES - SLOW] | Beli Instagram Followers Indonesia [REAL AKTIF] [PACKAGES - SLOW] | 8 |
| 230 | terblokir | lainnya | Z - Test API | Beli Z - Test API | 0 |
| 231 | aktif | sosmed | Instagram Likes Asing S1 | Beli Instagram Likes Asing S1 | 7 |
| 232 | aktif | sosmed | Instagram Story / Impressions / Saves | Beli Instagram Story / Impressions / Saves | 5 |
| 233 | aktif | sosmed | TikTok Views | Beli TikTok Views | 7 |
| 234 | aktif | sosmed | Facebook Story | Beli Facebook Story | 3 |
| 235 | aktif | sosmed | Facebook Profile Followers / Friends S1 | Beli Facebook Profile Followers / Friends S1 | 6 |
| 236 | aktif | sosmed | Facebook Pages Followers / Likes S1 | Beli Facebook Pages Followers / Likes S1 | 8 |
| 237 | aktif | sosmed | Facebook Reels | Beli Facebook Reels | 3 |
| 238 | aktif | sosmed | Facebook Post Likes / Emoticon S1 | Beli Facebook Post Likes / Emoticon S1 | 5 |
| 239 | aktif | sosmed | Facebook Live Stream S1 | Beli Facebook Live Stream S1 | 6 |
| 240 | aktif | sosmed | Youtube Watch Time [ Jam Tayang ] | Beli Youtube Watch Time [ Jam Tayang ] | 3 |
| 241 | aktif | sosmed | Youtube Views | Beli Youtube Views | 6 |
| 242 | aktif | sosmed | Youtube Short Likes | Beli Youtube Short Likes | 6 |
| 243 | aktif | sosmed | Youtube Live Stream / Premier | Beli Youtube Live Stream / Premier | 7 |
| 244 | aktif | sosmed | Twitch Live Stream / Views | Beli Twitch Live Stream / Views | 4 |
| 245 | aktif | sosmed | Youtube Social Shares | Beli Youtube Social Shares | 4 |
| 246 | aktif | sosmed | Threads Followers | Beli Threads Followers | 5 |
| 247 | aktif | sosmed | Instagram Followers Asing S3 [ Refill / Garansi ] | Beli Instagram Followers Asing S3 [ Refill / Garansi ] | 8 |
| 248 | aktif | sosmed | Instagram Followers Indonesia | Beli Instagram Followers Indonesia | 8 |
| 249 | aktif | sosmed | Shopee Followers | Beli Shopee Followers | 3 |
| 252 | aktif | voucher | Google Play Us Region | Beli Kode Voucher Google Play (US Region) | 5 |
