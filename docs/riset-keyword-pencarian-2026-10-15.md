# Riset & Pemetaan Keyword Pencarian ALIGO — 2026-10-15

Tujuan: pencarian storefront/dasbor menemukan produk dari singkatan, nama populer,
mata uang in-game, variasi tulis, dan typo — **tanpa** menyentuh harga, SKU,
provider, atau alur transaksi. Tidak ada angka volume pencarian di dokumen ini:
tidak ada sumber yang bisa diverifikasi (Google Keyword Planner/Trends tidak
diakses), jadi prioritas ditentukan dari **intent & relevansi**, bukan volume.

## 1. Audit kondisi awal
| Area | Temuan |
|---|---|
| Pencarian header | `GET /katalog/cari` → indeks `{name, slug, kind, image, url, flash}`; klien (`main.js::searchGames`) hanya cocok *substring nama* atau *inisial*. "diamond ml", "freefire", "valoran", "token listrik", "tsel" → **kosong**. |
| Pencarian dasbor | `dashboard-catalog.js` hanya `indexOf` pada `data-name` (label). |
| SEO halaman | Sudah matang: title/description unik per produk (rumus berbasis nama + jumlah nominal + harga terendah), canonical, OG/Twitter (`partials/seo-meta`), JSON-LD Product/Organization/WebSite/Article/Breadcrumb, sitemap+robots dinamis, halaman privat `noindex`. |
| Kekosongan SEO | Meta description beranda hanya menyebut game; katalog juga berisi paket data, PLN, e-wallet. |

## 2. Sumber riset (validasi pemakaian istilah — bukan volume)
- Telkomsel Jelajah: peringkat game populer & singkatan ML/FF — telkomsel.com/jelajah
- Fortune IDN: "CODM", "FF" — fortuneidn.com (game paling terkenal di Indonesia)
- Lapakgaming: halaman Valorant (VP/points), ZZZ — lapakgaming.com/id-id/valorant
- VCGamers: Valorant VP & voucher Riot Cash, PUBG Mobile UC, By.U pulsa, Roblox gift card — vcgamers.com
- Tokopedia Digital / Shopee: pulsa & paket data per operator (Telkomsel, Indosat/IM3, XL, Axis, Tri, Smartfren, By.U), token listrik — tokopedia.com/pulsa, shopee.co.id/produk-digital/token-listrik
- BCA edukasi / Bisnis.com: istilah "top up e-wallet", DANA/GoPay/OVO/ShopeePay/LinkAja
- Metro TV/Cermati/Kontan: istilah "token listrik", "IDPEL", "nomor meter", "token PLN prabayar"
- Detik/Shopee Inspirasi: "top up diamond ML", Itemku/Dunia Games sebagai konteks pembelian

Keterbatasan jujur: hasil pencarian umumnya halaman toko/blog; beberapa pasangan
(HoK, HSR, ZZZ, GI, MCGG, CP/CODM) singkatannya **tidak tertulis eksplisit** di sumber
yang ditemukan dan berasal dari pengetahuan umum komunitas — ditandai di bawah.
Typo (mis. "valoran", "gensin") adalah heuristik ejaan, **bukan** data kueri nyata.

## 3. Pemetaan per produk (ringkas; lengkap di `config/search_keywords.php`)
| Produk | Utama | Alternatif / mata uang | Long-tail / transaksi | Typo / tulis |
|---|---|---|---|---|
| Mobile Legends | ml, mlbb | diamond ml, wdp, starlight member | top up ml | mobile legend, mobil legend |
| Free Fire | ff | garena | diamond ff, top up ff | freefire, free fier |
| Free Fire Max | ff max | — | top up ff max | ffmax |
| PUBG Mobile | pubgm | uc pubg, unknown cash | top up pubg | pabji |
| Valorant (+ voucher) | valo, vp | valorant points, riot cash | top up valorant, voucher valorant | valoran, valorent |
| CODM | codm, cp | cod mobile | top up codm | cod m |
| Genshin / HSR / ZZZ / HoK | gi / hsr / zzz / hok | genesis crystal, welkin / oneiric shard / monochrome / token | top up genshin/hsr/zzz/hok | gensin, genshin impak |
| Roblox | robux | roblox gift card | top up robux | roblok |
| Telkomsel | tsel, simpati | kartu halo | pulsa/paket data/kuota telkomsel | telkomsl |
| Indosat, XL, Axis, Tri, Smartfren, By.U | isat/im3, xl axiata, bronet, 3/three, smart, byu | — | pulsa/kuota/paket data {operator} | smartfern, oredoo |
| PLN | token pln, token listrik | listrik prabayar, pulsa listrik | beli token listrik | tokn listrik |
| DANA/OVO/GoPay/ShopeePay/LinkAja | saldo {x} | dompet digital, e wallet | isi/top up {x} | go pay, shopee pay, link aja |
| Streaming/aplikasi/TV, sosmed | nama + singkatan (yt, ig, tt, gpt) | — | followers/likes/views | — |

Prinsip anti-tabrakan: setiap alias dimiliki produk *yang menjadi tujuannya*;
kata generik tunggal ("top up", "murah", "game") **tidak** dimasukkan; alias yang
sudah ada di nama tidak diulang; alias bersama sah hanya bila intent-nya memang
sama (mis. "e wallet" → DANA/OVO/GoPay..., "ff" → Free Fire & Free Fire Max,
dengan nama persis diberi skor lebih tinggi).

## 4. Pemetaan per halaman (SEO)
| Halaman | Intent | Status |
|---|---|---|
| `/` | navigasi + transaksi game & PPOB | description diperbarui menyebut paket data, token PLN, e-wallet |
| `/produk/{slug}` | transaksi spesifik | sudah unik per produk; tidak diubah |
| `/informasi`, `/informasi/{slug}` | informasi | title/description unik (DB `seo_title`/`seo_description`) |
| `/calculator/{winrate,magic-wheel,zodiac}` | informasi ML (WR ML, diamond skin event) | sudah unik & saling tidak bertabrakan |
| `/leaderboard` | sosial | `noindex,follow` |
| `/faq`, `/kontak`, kebijakan | bantuan/legal | title/description unik |
| auth, invoices, payment, dashboard | privat | `noindex` |
Tidak ada `<meta keywords>` (diabaikan mesin pencari modern) dan tidak ada keyword stuffing di halaman.

## 5. Implementasi
- `config/search_keywords.php` — pemetaan; `App\Support\SearchKeywords` — normalisasi + pencocokan *kata utuh* ke nama kategori (bukan ID → aman terhadap sync).
- `/katalog/cari` menambahkan `keywords`; `main.js::searchGames` — normalisasi tanda baca, AND antar-kata, skor (nama persis > alias persis > awalan > substring), kata ≤2 huruf hanya cocok kata utuh/awalan, toleransi spasi ("freefire"), tetap kompatibel dengan indeks tanpa `keywords`.
- Pencarian dasbor memakai `data-keywords` yang sama.
- Tidak ada perubahan harga, SKU, provider, checkout, atau skema DB.

## 6. Audit ulang commit 63a4f91 (2026-10-15)
Metode: Claude in Chrome di https://aligo.id (produksi, kode lama) — indeks `/katalog/cari`
(69 kategori), baseline pencarian langsung di kotak cari, dan pengecekan 83 halaman
(beranda, informasi, FAQ/kontak/legal, kalkulator, 69 produk, auth, invoice). Indeks produksi
dipakai untuk menghitung alias dengan kode baru dan menjalankan `searchGames()` asli di Node
atas 110 kueri (singkatan, alias, typo, intent, jenis produk, kueri tak bermakna).
Produksi belum memuat kode baru (belum di-deploy), jadi UI baru tidak bisa dilihat langsung di browser.

**Baseline produksi (kode lama):** "diamond ml", "freefire", "tsel", "pulsa", "e wallet", "gensin",
"top up pubg" → kosong; hanya nama substring yang cocok.

**Temuan & perbaikan**
| # | Temuan | Perbaikan |
|---|---|---|
| 1 | PUBG: New State Mobile ikut mendapat alias UC ("pubgm", "uc pubg") — salah, mata uangnya NC | `exclude: new state` pada aturan PUBG |
| 2 | "Riot Points" dipetakan ke Valorant; itu mata uang League of Legends | dipindah ke aturan League of Legends (+ "lol") |
| 3 | Arena Breakout (non-Infinite) mendapat alias "abi/infinite" | aturan terpisah untuk Arena Breakout: Infinite |
| 4 | Kueri "vp" menyeret "Voucher PSN" lewat inisial nama | cadangan inisial/ejaan-gabung hanya jika tidak ada kecocokan utama |
| 5 | "tri" menyeret Blood Strike ("strike") dan Indosat ("matrix") lewat substring | substring nama/alias hanya untuk kata ≥4 huruf |
| 6 | "ff": Free Fire vs Free Fire Max bergantung urutan indeks | tie-break: nama lebih pendek dulu |
| 7 | "top up game", "beli token listrik", "isi dana" kosong/berisik | kata pengantar transaksi (top up, beli, isi, murah, harga…) dibuang dari kueri; jenis produk (Game/Voucher/E-Wallet/Paket Internet) kini dapat dicari |
| 8 | Typo satu huruf tanpa alias ("telkomsl", "mobile legen") | toleransi 1 huruf (kata ≥5 huruf), hanya bila tak ada hasil lebih kuat — "garena" tidak menyeret "Arena Breakout" |
| 9 | Produk produksi tanpa alias (Ragnarok M, Arena of Valor, Age of Empires, Lords Mobile, State of Survival, League of Legends, Love and Deepspace) | alias ditambah (aov, aoe, rom/zeny, lm, sos, lol, deepspace) |
| 10 | Frasa alias persis ("riot points") kalah dari kecocokan kata per kata | kecocokan seluruh frasa = skor 95 |

**Kosong yang BENAR (produk tidak ada di katalog produksi):** Honkai: Star Rail/HSR, ShopeePay, Netflix, Canva, TikTok.
Alias mereka tetap ada di config dan otomatis aktif bila kategorinya ditambahkan.

**Halaman (produksi):** 83 URL dicek — semua 200, tidak ada title duplikat, semua punya description,
canonical sama dengan path, halaman privat/leaderboard `noindex`, sitemap memuat 113 URL
(termasuk 3 kalkulator di `/calculator/*`). Tidak ada tabrakan keyword antar halaman.
Catatan koreksi: path kalkulator adalah `/calculator/...` (bukan `/kalkulator`).
