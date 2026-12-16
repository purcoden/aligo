# Audit Digiflazz untuk Migrasi dari VIPReseller — ALIGO

Tanggal audit: 2026-10-16 · Cabang: `feat/assistant-9router`
Metode: dashboard Digiflazz Buyer (akun "ALIGO", sudah login, saldo Rp 0, API masih **Development Mode**) dijelajahi hanya-baca; dokumentasi resmi `developer.digiflazz.com`; pembacaan kode ALIGO. **Tidak ada** transaksi, penyimpanan, penghapusan, atau perubahan kode/DB/konfigurasi/akun yang dilakukan. Tidak ada kunci API yang disalin ke dokumen ini.

Legenda: ✅ terverifikasi langsung · 📄 dari dokumentasi resmi · ⚠️ belum terverifikasi / asumsi.

---

## 1. Ringkasan untuk orang awam

- **VIPReseller** = satu katalog besar. Kita menarik semua layanan lewat API, lalu menjualnya dengan margin kita sendiri. Kode produk, harga, dan status datang dari satu pemasok.
- **Digiflazz** = *pasar* tempat banyak seller bersaing. Satu produk (mis. "Telkomsel 5.000") dijual oleh banyak seller dengan harga dan kode berbeda. Kita sebagai **buyer** harus: (1) *mendaftarkan* produk ke akun kita, (2) menentukan kode produk kita sendiri (`buyer_sku_code`), (3) memilih seller, (4) menaruh batas harga maksimal, lalu (5) baru produk itu bisa dipesan via API.
- Konsekuensi terbesar: **katalog Digiflazz bukan "tarik semua lalu jual"**. Yang muncul di API hanya produk yang sudah kita daftarkan di dashboard. Ini kebalikan dari `ServiceCatalogSync` yang sekarang.
- Bagusnya: Digiflazz punya **`ref_id` buatan kita sendiri** yang berfungsi sebagai kunci idempotensi. Ini menyelesaikan masalah terbesar integrasi VIPReseller saat ini (order ambigu tanpa ID yang bisa ditanyakan).

---

## 2. Hasil eksplorasi dashboard Digiflazz

### 2.1 Menu samping ✅
Transaksi · Atur Profil · Produk · Isi Saldo · **Atur Koneksi** · Laporan · Faktur · Notifikasi · Log · Daftar Seller · Seller Diblokir. Header: Pindah ke Seller Area, Daftar Harga, FAQ, Channel Telegram Buyer.

### 2.2 `Produk → Daftar Produk Prabayar` (`/buyer-area/product`) ✅
Inilah daftar produk **milik akun kita**, bukan katalog global.

- **Tab kategori:** Pulsa, Data, Games, Voucher, E-Money, PLN, Paket SMS & Telpon, Aktivasi Voucher, TV, Masa Aktif, Aktivasi Perdana, Media Sosial, eSIM, Gas, Malaysia/China/Vietnam/Thailand/Singapore/Philippines Topup, Streaming, Bundling. Di bawahnya sub-tab brand (mis. Pulsa → Telkomsel, Indosat, Axis, Smartfren, Tri, XL, by.U) lalu tipe (Umum, Zona 1–12, Cek Hutang).
- **Tombol atas:** *Tambah Produk Menggunakan Upload Excel*, *Simpan Semua Perubahan*, *Download Produk*, *Hapus Produk yang Dipilih*, *Cari Semua Produk*, *Tampilkan Produk Gangguan*, *Tampilkan Semua Produk*, *Tambah Produk*, kolom pencarian.
- **Kolom tabel per produk:**
  | Kolom | Arti |
  |---|---|
  | Kode Produk | `buyer_sku_code` — **kita yang menentukan** (contoh yang terlihat: `s5`, `s10`) |
  | Harga Max (Rp) | batas harga tertinggi yang kita mau bayar; bisa diedit inline |
  | Nama Produk | nama master Digiflazz |
  | Pilih Seller → "Ubah Seller" | seller yang dipakai |
  | Seller (sort status) | tipe koneksi (api / IP), kode SKU di sisi seller, nama seller tersamar |
  | Harga | harga seller terpilih saat ini |
  | Stok | ∞ atau angka |
  | Multi | apakah seller mendukung transaksi multi (nomor sama berulang) |
  | Status | sakelar OFF/ON per produk |
- **Baris dapat dibuka (chevron):** Faktur Pajak (Ya/Tidak), Jam Cut Off, Deskripsi Produk, Deskripsi Seller, "Update Terakhir".
- Contoh yang terlihat di akun: 8 produk Telkomsel, semuanya ON, harga Rp 6.300 – Rp 104.290. (Akun baru: baru kategori Pulsa yang tampak berisi; kategori lain belum diperiksa satu per satu ⚠️.)

### 2.3 Dialog "Pilih Seller" ✅ (dibuka, ditutup tanpa memilih)
Satu SKU punya banyak seller. Kolom: bintang favorit, Seller (tipe + kode SKU seller), **Harga**, Deskripsi Seller, Stok, **FP** (faktur pajak), **Multi**, **Cut Off**, **Jam CS**, **SLA** (kebijakan refund/komplain), tombol *Pilih*. Filter: Stok, FP, Multi. Untuk Telkomsel 5.000 harga seller berkisar sekitar Rp 5.120 – Rp 5.750 (yang terlihat), sedangkan seller aktif yang terpilih di akun ini berharga Rp 6.300 — jadi **harga tidak otomatis termurah** ⚠️ (mekanisme pemilihan/fallback seller tidak terdokumentasi di halaman yang saya lihat).

### 2.4 `Produk → Tambah` (`/buyer-area/product/add`) ✅
Katalog master Digiflazz untuk didaftarkan ke akun. Per baris: Nama Produk, Deskripsi, **Total Produk Anda**, **Total Produk Seller Aktif**, tombol *Tambah*. Fitur: checkbox + *Tambah Produk yang Dipilih* (massal), *Download Contoh Excel Tambah Produk*, opsi **"Buat Kode Produk Otomatis"**.

**Games** punya ratusan brand (Garena, Mobile Legends, Free Fire, PUBG Mobile, Genshin, Honkai Star Rail, Valorant, Point Blank, dst.). Mobile Legends dibuka ✅: ±**401 SKU** nominal (3, 5, 10 … 27.864 Diamond, plus varian "+ Starlight Member") dan satu SKU **"Mobile Legends Cek Username"**. Sub-tab region/jenis: Umum, Membership, Malaysia, Indonesia, Singapore, Global, Filipina, dst. Keterangan: *"no pelanggan = gabungan antara user_id dan zone_id"*.

> Dampak: katalog game Digiflazz jauh **lebih granular** dari VIPReseller (nominal berbeda-beda sangat rapat). Kita harus memilih subset yang dijual, bukan mengimpor semuanya.

### 2.5 `Atur Koneksi` ✅
Metode: DigiSwitch, **API**, JABBER, IRS, Otomax, ST-24, Payuni, Sipas, Tiger Engine, FM, Serpul. Kita hanya butuh **API**.

`Atur Koneksi → API`:
- **Toggle Development / Production** (akun ini sekarang: Development; banner "bertransaksi hanya setelah ke production").
- Username, Development Key, Production Key (tersembunyi di balik tombol; peringatan keamanan "jangan beri Production Key ke pihak lain").
- **Whitelist IP** terpisah untuk Development dan Production (pisah koma). Isian sekarang berisi 3 IP yang **bukan dari kita** ⚠️ — harus diganti dengan IP server produksi ALIGO sebelum go-live.
- Menyimpan perubahan wajib **kode Google Authenticator** ✅ (kita tidak menyimpan apa pun; tidak bisa otomatis).
- Tab **Webhook**: Payload URL, Content type (application/json), Secret, saklar Aktif/Non-aktif. Saat ini **kosong dan non-aktif** ✅.

### 2.6 Halaman lain ✅ (hanya dilihat)
- **Laporan:** Riwayat Topup Saldo, Riwayat Transaksi Prepaid/Pascabayar/Hotel, Riwayat Pemakaian Saldo, Riwayat Penjualan per Seller, Download Laporan, Laporan Transaksi Tidak Valid, Laporan Pengajuan Penggalan.
- **Log:** hanya "Log Manajer → JABBER" (tidak relevan untuk API).
- **Daftar Seller:** daftar + sorting seller.
- **Isi Saldo, Transaksi, Faktur, Notifikasi, Seller Diblokir, Atur Profil:** ⚠️ **tidak dibuka**. `/buyer-area/deposit` menghasilkan 404; menu sebenarnya ada di submenu sidebar. Metode/minimum/biaya deposit **belum terverifikasi**.

---

## 3. Cara kerja Digiflazz dari awal (alur buyer)

1. Daftar akun buyer, verifikasi, isi **deposit** (saldo). Transaksi memotong saldo ini. (API error 61: "Belum pernah melakukan deposit".)
2. **Cari & tambah produk**: `Produk → Tambah`, pilih kategori → brand → produk → *Tambah* (atau massal / Excel). Tentukan **Kode Produk** sendiri atau centang kode otomatis.
3. **Pilih seller** per produk (*Ubah Seller*), atur **Harga Max**, nyalakan **Status ON**, lalu *Simpan Semua Perubahan*.
4. **Atur Koneksi → API**: dapatkan username & key, daftarkan IP, (opsional) isi webhook, ganti ke Production.
5. Transaksi lewat API memakai `buyer_sku_code` kita + `customer_no` + `ref_id` unik buatan kita.
6. Hasil: `Sukses` / `Pending` / `Gagal`. Pending diselesaikan lewat webhook atau cek status.

**Harga & status:** harga yang kita bayar = harga seller terpilih (selama ≤ Harga Max, kalau tidak: RC 69). Status produk bisa ON/OFF kita, dan juga berubah oleh seller (`seller_product_status`), gangguan, atau cut-off (RC 66).

**Supplier & mekanisme:** Digiflazz = perantara; seller adalah pihak yang benar-benar memenuhi pesanan. SLA, jam cut-off, dan kebijakan komplain berbeda per seller.

---

## 4. Manual (dashboard) vs otomatis (API) 📄

| Hal | Dashboard (manual) | API (otomatis) |
|---|---|---|
| Menambah produk ke akun, memilih seller, Harga Max, ON/OFF | ✅ satu-satunya cara (+ Upload Excel massal) | ❌ tidak ada endpoint buyer untuk ini ⚠️ (tidak ditemukan di dokumentasi buyer) |
| Mengganti seller | ✅ | ❌ ⚠️ |
| Daftar harga & status produk | tampil di tabel | ✅ `POST /v1/price-list` (`cmd: prepaid`/`pasca`) |
| Cek saldo | tampil di sidebar | ✅ `POST /v1/cek-saldo` |
| Isi saldo (deposit) | ✅ | ✅ endpoint `deposit` ada di dokumentasi (belum diuji, tidak dipakai di audit ini ⚠️) |
| Transaksi | — | ✅ `POST /v1/transaction` |
| Status transaksi | Laporan | ✅ ulangi `/v1/transaction` dengan `ref_id` sama; pasca: `status-pasca` |
| Inquiry PLN pascabayar / tagihan | — | ✅ `inquiry-pln`, `cek-tagihan`, `bayar-tagihan` |
| Callback hasil | atur URL di tab Webhook | ✅ webhook `POST` |
| Whitelist IP, key, mode Dev/Prod | ✅ + OTP Google Authenticator | ❌ |
| Laporan & faktur | ✅ | ❌ |

Detail API 📄 (https://developer.digiflazz.com/api/buyer/):
- Base: `https://api.digiflazz.com/v1/…`, semua `POST`, `Content-Type: application/json`. Whitelist IP Digiflazz (sisi kita menerima webhook): doc menyebut `52.74.250.133`.
- **Signature (`sign`) = `md5(...)`**: cek saldo `md5(username+apiKey+"depo")`; price-list `md5(username+apiKey+"pricelist")`; transaksi `md5(username+apiKey+ref_id)`.
- Transaksi: `username, buyer_sku_code, customer_no, ref_id, sign` + opsional `testing`, `max_price`, `cb_url`, `allow_dot`. Respons dibungkus `data`: `ref_id, customer_no, buyer_sku_code, message, status, rc, sn, buyer_last_saldo, price, tele, wa`.
- **Sinkron:** request langsung mendapat Sukses/Gagal/Pending. **Cek status = kirim ulang dengan `ref_id` sama**; jangan cek transaksi >90 hari (akan membuat transaksi **baru**); jangan panggil ulang < 1 menit.
- Price-list punya **limit panggilan**; dokumentasi menyarankan simpan ke DB sendiri. Filter `category/brand/type` tidak real-time (selisih ~10–15 menit).
- Field price-list prabayar: `product_name, category, brand, type, seller_name, price, buyer_sku_code, buyer_product_status, seller_product_status, unlimited_stock, stock, multi, start_cut_off, end_cut_off, desc`.
- **Webhook:** header `X-Digiflazz-Event` (contoh di dokumentasi: `create`, `resend`), `X-Hub-Signature: sha1=<HMAC-SHA1 body dengan Secret>` (hanya dikirim bila Secret diisi), `User-Agent` `Digiflazz-Hookshot` (prabayar) / `Digiflazz-Pasca-Hookshot` / `Digiflazz-Hotel-Hookshot`. Satu URL untuk semua jenis. Daftar lengkap event & kebijakan retry: ⚠️ belum terbaca penuh (pembacaan bagian akhir halaman terhalang oleh pembatas alat).
- **Response code penting (RC):** 00 Sukses · 01 Timeout · 02 Gagal · 03 Pending · 40 payload error · 41 signature salah (cek key sesuai mode) · 43 SKU tidak ada/non-aktif · 44 saldo kurang · 45 IP tidak dikenal · 49 ref_id tidak unik · 50 transaksi tidak ditemukan · 62 seller gangguan · 66 cut-off · 68 stok habis · 69 harga seller > Harga Max · 70 timeout biller · 71 produk tidak stabil · 74 refund. Kolom "Terbentuk Transaksi" menentukan apakah saldo sempat terpakai (RC 01/02/03/50/70–74 = ya; 40–49/6x = tidak).
- **Sandbox** 📄: `testing:true` + SKU `xld10` dengan nomor `087800001230` (sukses), `…232` (gagal), `…233` (pending → callback sukses), `…234` (pending → callback gagal).
- **Tidak ditemukan** di dokumentasi buyer: endpoint cek-stok per SKU, endpoint nickname terpisah, endpoint profil (selain cek saldo) ⚠️. Cek username game tampaknya berupa **SKU tersendiri** ("Mobile Legends Cek Username") ✅ di katalog; cara memakainya lewat API ⚠️ belum diuji.

---

## 5. Audit integrasi VIPReseller di ALIGO (arsitektur saja)

| Bagian | File | Peran |
|---|---|---|
| Klien HTTP | `app/Services/Vipayment/VipaymentClient.php` | `Http::asForm()` ke `vip-reseller.co.id/api/{game-feature,prepaid,social-media}`; auth `key` + `sign=md5(apiId+apiKey)`; `profile`, `services`, `order`, `status`, `service-stock`, `get-nickname`; tanpa retry |
| Konfigurasi | `config/vipayment.php` | base URL, kredensial, timeout 60s (webhook-status 20s), `price_tier` basic/premium/special, margin default, daftar nickname, `not_sellable`, preset form |
| Sync katalog | `app/Services/Vipayment/ServiceCatalogSync.php` | tarik **seluruh** katalog 3 jenis → `upsert` `vip_services` (kunci `kind+code`); margin/`is_active` tidak ditimpa; hilang dari katalog → `empty`; hitung ulang `sell_price`; buat `ServiceCategory` otomatis |
| Model | `app/Models/VipService.php`, `VipTransaction.php`, `VipWebhookLog.php` | tiga `kind` (game/prepaid/social); harga modal `price_basic/premium/special`; status `waiting/processing/success/error` |
| Order | `app/Services/Vipayment/OrderService.php` | `draft()` (harga beku, flash sale, stok), `fulfill()` dengan kunci cache + penanda `sending/ambiguous/accepted/rejected/balance/not_received`; **tidak pernah retry otomatis** |
| Webhook | `app/Http/Controllers/Webhooks/VipaymentWebhookController.php` (`POST /webhooks/vipayment`, `routes/web.php:454`) | verifikasi header `X-Client-Signature` = md5(id+key), cocokkan `trxid`, lalu **tidak mempercayai payload**: status diverifikasi ulang lewat `status()` |
| Rekonsiliasi | `app/Services/Vipayment/Reconciler.php`, `TransactionUpdater.php` | replay callback yatim, polling status bertingkat, pulihkan pesanan lunas yang belum terkirim, eskalasi ke admin |
| Jadwal | `routes/console.php` | `vipayment:sync-services` tiap jam; `sync-stock` tiap menit; `reconcile --only=orphans,status` tiap 2 menit; `--only=paid` tiap 5 menit |
| Nickname/stok | `VipService::nicknameLookup()`, `StorefrontController.php:259,276`, `StockSync.php`, `OrderService::assertStock()` | cek ID game di storefront; stok game berstok |
| Checkout | `app/Http/Controllers/Api/CheckoutController.php` | `draft()` → bayar (Tripay) → `fulfill()` |

Sifat penting VIPReseller yang kode saat ini andalkan:
1. Katalog ditarik penuh dan otomatis; satu `code` per layanan.
2. Tiga endpoint/skema berbeda per jenis (game/prepaid/social).
3. **Tidak ada `ref_id` klien**; ID transaksi (`trxid`) baru ada setelah balasan order → muncul state ambigu, callback yatim.
4. Tiga tingkat harga modal dalam satu respons.
5. Status disediakan tersendiri (`waiting/processing/success/error`) + stok per layanan + `get-nickname` bawaan.
6. Webhook berautentikasi statis (md5 id+key).

---

## 6. Perbedaan VIPReseller vs Digiflazz

| Aspek | VIPReseller (kini) | Digiflazz |
|---|---|---|
| Sumber katalog | Tarik semua via API | Harus **didaftarkan manual** di dashboard; API hanya mengembalikan produk akun kita |
| Identitas produk | `code` dari provider | `buyer_sku_code` **buatan kita** (Digiflazz juga punya kode seller internal) |
| Harga | 3 tier modal (basic/premium/special) | Satu harga per seller terpilih; ada `Harga Max` kita; harga bisa berubah jika seller diganti |
| Seller | Satu pemasok | Banyak seller per SKU; kualitas/SLA/cut-off berbeda |
| Auth | `key` + `sign=md5(id+key)` di form-data | JSON `username` + `sign=md5(username+apiKey+suffix)`; mode Dev/Prod punya key beda |
| ID transaksi | `trxid` dari provider (baru ada setelah order) | `ref_id` **dari kita**, unik, ada sejak awal |
| Idempotensi | Tidak ada → order ambigu tidak boleh diulang | Ada: ulang dengan `ref_id` sama = cek status (aman), RC 49 jika `ref_id` dipakai ulang secara tak sah ⚠️ perilaku persisnya diuji dulu |
| Status | `waiting/processing/success/error` | `Sukses/Pending/Gagal` + `rc` (≥ 20 kode) |
| Callback | `X-Client-Signature` statis | `X-Hub-Signature` HMAC-SHA1 dengan Secret (lebih kuat) |
| Stok | `service-stock` per layanan | Hanya `unlimited_stock`/`stock` di price-list ⚠️ |
| Cek nickname game | `get-nickname` per game | Dikesankan SKU "Cek Username" ⚠️ |
| Sosial media | Katalog `social-media` dengan `quantity` min/maks | Ada kategori "Media Sosial" di dashboard; skema order via API (qty, min/maks) ⚠️ belum diverifikasi |
| Joki / topup via login | Skema khusus (`orderGameJoki`) | ⚠️ tidak teridentifikasi; kemungkinan tidak tersedia |
| Pascabayar | Tidak dipakai | `inquiry/bayar-tagihan`, PLN pasca — di luar cakupan ALIGO sekarang |
| Limit | Tidak terdokumentasi | Price-list dibatasi; cek status ≥ 1 menit |
| Biaya/pajak | — | Opsi Faktur Pajak per seller |
| Jam operasi | per layanan | **Cut-off seller** (RC 66) |

---

## 7. Kebutuhan penyesuaian

1. **Lapisan abstraksi provider.** Pecah `VipaymentClient` menjadi antarmuka `ProviderClient` (price list, order, status, saldo) dengan implementasi VIP dan Digiflazz. Hindari fork di setiap pemanggil (`OrderService`, `Reconciler`, `ServiceCatalogSync`, `StockSync`, controller storefront).
2. **Pemetaan SKU.** `vip_services.code` ↔ `buyer_sku_code`. Rencanakan kolom `provider` + tabel pemetaan (atau kolom `supplier_code`) — **jangan menimpa baris/ID VIP yang ada**, karena `vip_transaction.vip_service_id`, Flash Sale, kategori, dan SEO bergantung padanya.
3. **Sync berubah arah.** Dari "tarik semua → buat produk baru" ke "perbarui harga/status **hanya untuk SKU yang sudah dipetakan**". Produk baru Digiflazz tidak otomatis ikut; tambah mode "laporan SKU belum dipetakan".
4. **Satu harga modal.** `price_basic/premium/special` → hanya satu. Pertahankan `sell_price`; pastikan margin dihitung dari harga Digiflazz saat ini dan beri alarm jika `price > Harga Max`.
5. **`ref_id`.** Gunakan `VipTransaction::reference` (sudah unik) sebagai `ref_id`. Ini memungkinkan mengganti state `ambiguous` dengan cek status terjamin idempoten — **tetapi** logika "jangan retry" harus dipertahankan sampai perilaku `ref_id` diuji di sandbox, karena request ulang dengan `ref_id` sama setelah status Gagal ⚠️ bisa/tidak membuat transaksi baru.
6. **Pemetaan status/RC.** `Sukses→success`, `Pending→waiting/processing`, `Gagal→error`, dengan pengecualian: RC 44 (saldo) → `DISPATCH_BALANCE`; RC 40–49, 6x → "pasti tanpa order" (boleh retry); RC 01/03/70/71 → jangan jadikan gagal final tanpa cek status. Perluas `isBalanceShortage()` dan `config('vipayment.balance_rejection')`.
7. **Webhook baru** `POST /webhooks/digiflazz`: verifikasi `X-Hub-Signature` (HMAC-SHA1 body mentah, `hash_equals`), simpan ke `VipWebhookLog`, cocokkan dengan `ref_id`, **tetap verifikasi status ke API** seperti pola `verifyAndApply()`.
8. **Nickname & stok.** Jangan asumsikan `get-nickname`/`service-stock` ada. Uji SKU "Cek Username"; jika tidak praktis, nonaktifkan cek ID di storefront untuk game tertentu atau pertahankan VIP khusus nickname sementara.
9. **Cut-off & seller.** Tampilkan/hormati `start_cut_off`/`end_cut_off`; RC 66 → tahan pesanan lunas seperti `holdUnavailable()`.
10. **Whitelist IP** produksi wajib stabil (IP statis). Hosting ALIGO sekarang ⚠️ (shared hosting?) — pastikan keluar lewat IP tetap.
11. **Penyesuaian form tujuan.** Skema `customer_no` per game (user_id+zone_id digabung) harus dicocokkan dengan `DataTujuanField`/preset yang sekarang memisah `target` dan `zone`.

---

## 8. Potensi kendala

| Risiko | Penjelasan | Mitigasi |
|---|---|---|
| Katalog tidak otomatis | Produk wajib didaftarkan manual (atau Excel); kerja operasional besar untuk ±ratusan SKU | Impor massal lewat Excel; mulai dengan top-seller |
| Harga tidak otomatis termurah | Seller terpilih bisa jauh lebih mahal daripada seller lain (terlihat di Telkomsel 5.000) | Audit seller berkala; Harga Max ketat; alarm margin |
| Harga/ketersediaan berubah | Seller bisa gangguan/cut-off | Simpan seller cadangan; pantau `seller_product_status` |
| Limit price-list | Sync tiap jam seperti sekarang mungkin kena limit | Cache + frekuensi lebih jarang; sync per `category/brand` |
| Double order | Cek status = request transaksi; >90 hari membuat transaksi baru | Jangan pernah polling transaksi tua; batasi umur polling; gunakan `ref_id` konsisten |
| Respons sinkron lama | Timeout bisa meninggalkan state tak pasti | Tetap tandai ambigu; cek status ≥ 1 menit kemudian |
| Joki/via login/sosial media | Dukungan belum terbukti | Inventarisasi sebelum cut-over; pertahankan di VIP bila perlu |
| Nickname check | Mungkin tidak tersedia | Lihat butir 7.8 |
| Saldo 0 | Akun belum pernah deposit (RC 61) | Isi deposit sebelum uji produksi |
| Webhook belum dikonfigurasi | Hanya akan jalan setelah URL + Secret diisi | Dilakukan oleh pemilik akun (butuh OTP) |
| Whitelist IP salah | RC 45 | Ganti dengan IP server ALIGO |
| Pajak/faktur | Seller beda soal faktur pajak | Pilih seller FP sesuai kebijakan |

---

## 9. Urutan migrasi aman (checklist bertahap)

Prinsip: **jangan menghapus atau mengubah data/produk VIP**; Digiflazz masuk sebagai provider baru yang dapat diganti per SKU/kategori, dengan jalur mundur.

### Fase 0 — Persiapan akun (manual, oleh pemilik akun)
- [ ] Isi deposit awal dan konfirmasi metode/minimum deposit (⚠️ belum terverifikasi)
- [ ] Siapkan IP statis server produksi, daftarkan di *Whitelist IP* (Development & Production), simpan dengan OTP
- [ ] Catat username + Development Key + Production Key di `.env` (**jangan di repo/chat**)
- [ ] Putuskan: ke Production hanya setelah Fase 3 lulus

### Fase 1 — Inventarisasi & pemetaan (tanpa mengubah kode)
- [ ] Ekspor daftar `vip_services` aktif/terjual (kind, code, kategori, harga jual)
- [ ] Untuk tiap kategori ALIGO, cari padanannya di Digiflazz (Games/Voucher/E-Money/PLN/Data/Pulsa/Media Sosial) dan catat yang **tidak ada** (joki, via login, sosmed spesifik)
- [ ] Tentukan `buyer_sku_code` kita (konvensi, mis. `{brand}-{nominal}`) atau gunakan kode otomatis
- [ ] Bandingkan harga modal Digiflazz vs VIP per SKU (dasar keputusan margin)
- [ ] Putuskan strategi: cut-over per kategori, bukan big-bang

### Fase 2 — Daftarkan produk di Digiflazz (manual/Excel)
- [ ] Download *Contoh Excel Tambah Produk*; susun massal untuk kategori percobaan
- [ ] Pilih seller dengan SLA/cut-off baik, atur Harga Max, nyalakan Status ON → *Simpan Semua Perubahan*
- [ ] Verifikasi dengan `price-list` bahwa SKU muncul di API

### Fase 3 — Implementasi aman (kode; mode Development)
- [ ] Buat `ProviderClient` + `DigiflazzClient` (signature, `ref_id`, timeout) — tanpa menyentuh `VipaymentClient`
- [ ] Tambah kolom `provider`/pemetaan SKU lewat migrasi *tambahan* (tidak mengubah data lama)
- [ ] Sync Digiflazz hanya memperbarui harga/status SKU terpetakan
- [ ] Route `/webhooks/digiflazz` + verifikasi HMAC-SHA1 + verifikasi ulang status
- [ ] Peta RC → status/dispatch state; uji tiap RC penting
- [ ] Uji sandbox (`testing:true`, `xld10`): sukses, gagal, pending→callback sukses, pending→callback gagal
- [ ] Uji idempotensi `ref_id` (ulang dengan `ref_id` sama) & perilaku 49
- [ ] Uji SKU "Cek Username"; putuskan nasib nickname & stok
- [ ] Tes otomatis untuk semua di atas

### Fase 4 — Pilot produksi
- [ ] Ganti ke **Production**; pasang webhook URL + Secret (OTP)
- [ ] Aktifkan Digiflazz untuk **satu kategori kecil** (mis. PLN atau e-wallet), flag per-kategori; VIP tetap jalur lain
- [ ] Transaksi nyata kecil; cocokkan saldo, `ref_id`, status, webhook, email pelanggan
- [ ] Pantau `ops:watchdog`, log webhook, pesanan tertahan

### Fase 5 — Perluasan bertahap
- [ ] Pindahkan kategori demi kategori; setiap tahap: bandingkan margin, tingkat sukses, waktu proses
- [ ] Simpan jalur balik ke VIP selama masa transisi

### Fase 6 — Pensiunkan VIP
- [ ] Setelah semua kategori stabil dan tidak ada transaksi VIP terbuka: matikan job `vipayment:*`, simpan data historis
- [ ] Hapus kode/konfigurasi VIP hanya setelah periode aman (jangan menghapus tabel/riwayat lebih dulu)

---

## 10. Yang belum terverifikasi (jangan dianggap fakta)

- Metode, minimum, dan biaya deposit; isi menu Transaksi, Faktur, Notifikasi, Seller Diblokir, Atur Profil.
- Daftar lengkap event webhook, kebijakan retry & batas waktu balasan webhook.
- Cara Digiflazz memilih seller otomatis/fallback bila seller terpilih gangguan.
- Endpoint API untuk menambah/menghapus produk atau mengganti seller (tidak ditemukan; diasumsikan tidak ada).
- Dukungan API untuk sosial media (quantity), joki, topup via login, serta cara memakai SKU "Cek Username" lewat API.
- Perilaku persis `ref_id` ganda dan batas rate price-list.
- Isi kategori di luar Pulsa/Games-MLBB (tidak dibuka satu per satu).
- Apakah IP whitelist yang sudah terisi di akun memang bawaan atau milik pihak lain.
- Hosting ALIGO punya IP keluar statis atau tidak.

## 11. Bukti

- Dashboard (hanya-baca): `/buyer-area/product`, `/product/add`, `/connection`, `/connection/api` (+ tab Webhook), `/report`, `/log`, `/list-seller`.
- Dokumentasi resmi: `https://developer.digiflazz.com/api/buyer/{persiapan, cek-saldo, daftar-harga, topup, cek-status, response-code, webhook, test-case, inquiry-pln}` dan `/alasan-gagal/`.
- Kode: `app/Services/Vipayment/*`, `config/vipayment.php`, `app/Models/Vip*.php`, `app/Http/Controllers/Webhooks/VipaymentWebhookController.php`, `routes/console.php`, `routes/web.php:449-463`.
