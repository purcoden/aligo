# FINAL FUNCTIONAL & SECURITY AUDIT — ALIGO

**Tanggal Audit:** 16 Desember 2026  
**Workspace:** `C:\Users\Achmad gozali\aligo`  
**Branch Aktif:** `feat/topup-migration-from-source` (baseline commit `a1a32a1`; branch backup `backup/pre-topup-migration-20261216` & `backup/main-before-seo-merge-20261015` utuh)  
**Mode Pengamanan Saat Audit:** `APP_ENV=local`, `APP_DEBUG=true`, `DUITKU_MODE=sandbox`, `DUITKU_IS_PRODUCTION=false`, `DIGIFLAZZ_MODE=production` (read-only), `DIGIFLAZZ_FULFILLMENT_ENABLED=false`, `DIGIFLAZZ_ALLOW_PRODUCTION_TRANSACTIONS=false`.

---

## 1. Ringkasan Hasil Audit

| Dimensi Audit | Status | Ringkasan |
|---|---|---|
| Alur Transaksi Pelanggan & Katalog | **PASS** | 28 kategori aktif (29 Digiflazz, `POINT BLANK` nonaktif karena cut-off provider), 343 SKU production, 64 seed lama nonaktif & utuh, 24 kategori memakai aset `products-blue/`, 0 broken image, input `UID\|Server` & `UID+Zone` terverifikasi. |
| Integrasi Duitku (Sandbox) | **PASS** | Live sandbox `getPaymentMethods` (23 metode), live `/v2/inquiry`, dan live `/transactionStatus` (`01 / PROCESS`) terverifikasi; signature, nominal, idempotency, anti-downgrade, cross-verification, ambiguous recovery, dan `duitku:reconcile` lulus 13/13 automated test. |
| Integrasi Digiflazz (Read-Only Prod) | **PASS (Locked)** | Live production `cek-saldo` (`Rp0`) & `price-list` (343 SKU) terverifikasi; double-lock (`fulfillment_enabled=false`, `allow_production_transactions=false`) memblokir transaksi sungguhan; fulfillment, HMAC-SHA1 webhook, idempotency `ref_id`, dan `digiflazz:reconcile` lulus seluruh test. |
| Admin & Otorisasi | **PASS** | 104/104 route `/admin*` diaudit, 0 route non-auth yang tidak terlindungi, `CheckAccess` fail-closed, guard `web` vs `customer` terpisah, anti mass-assignment teruji. |
| Keamanan Aplikasi | **PASS (dengan temuan dependency)** | 0 SQLi, 0 XSS pada output Blade, 0 secret hardcoded, 0 secret bocor di `laravel.log`, CSRF & rate-limit bucket terisolasi aktif, upload bukti transfer tervalidasi MIME + `getimagesize` di disk privat, security headers lengkap. **Temuan High:** 6 advisory High pada dependency Composer (`composer audit`). |
| Database & Recovery | **PASS** | `PRAGMA integrity_check: ok`, 0 FK violation, 0 orphan, 0 duplikasi, 6 unique constraint pada `vip_transactions`, 45/45 migration `Ran`, backup SQLite & git tersedia. |
| Automated Tests & Build | **PASS** | **987/987 PHPUnit PASS (8,895 assertions), 0 FAIL, 0 ERROR, 0 DEPRECATION**; `npm run build` sukses (`3.25s`); `npm audit --omit=dev`: **0 vulnerabilities**. |

---

## 2. Daftar Pemeriksaan

1. **Alur Transaksi Pelanggan**
   - Pemilihan 28 kategori aktif (`Game`: 14 aktif, `Pulsa`: 7, `Lainnya`: 7) + pencarian header (`/katalog/cari`) + filter tab storefront.
   - Validasi input berdasarkan `input_type` (`game_id_server`, `game_id_zone`, `game_id`, `phone`, `pln`, `customer_id`) — server wajib dipilih (`422` bila kosong) untuk `Genshin Impact` & `Honkai Star Rail` (`os_asia`, `os_usa`, `os_euro`, `os_cht`), format `customer_no` = `UID|Server`.
   - Perhitungan nominal & biaya layanan otoritatif di server (`PaymentService::quote()`); manipulasi harga/status dari klien ditolak.
   - Pembuatan order, invoice, state transition (`unpaid → paid → processing → success/error/canceled`), serta halaman cek pesanan (`/invoices`, `/invoices/cari`, `/pembayaran/{reference}/status`).

2. **Duitku Payment Gateway**
   - Pemisahan `sandbox` (`https://sandbox.duitku.com/webapi/api/merchant`) dan `production` (`https://passport.duitku.com/webapi/api/merchant`).
   - Verifikasi signature SHA-256 (`getpaymentmethod`), MD5 (`v2/inquiry`, `transactionStatus`, dan callback webhook via `hash_equals`).
   - Validasi `merchantCode`, `merchantOrderId`, `reference`, dan nominal ketat (`amount === payment_amount`).
   - Cross-verification callback lunas ke `POST /transactionStatus` (membalas `503` saat gangguan sementara agar Duitku retry).
   - Penanganan timeout/5xx (`DuitkuAmbiguousException` → `recoverAmbiguousDuitkuCreate()` → `duitku:reconcile` tanpa membuat `merchantOrderId` baru).
   - Audit trail pada tabel `duitku_callbacks` (anti-flood: signature tidak valid ditolak `403` sebelum insert DB).

3. **Digiflazz Provider**
   - Sinkronisasi 343 SKU production dengan preservasi kurasi admin & tanpa menghapus 64 produk lokal lama.
   - Validasi `sell_price > cost_price` pada 100% SKU aktif (margin `10%`, pembulatan `Rp100`, `max_price = min(cost_price, sell_price)`).
   - Fulfillment hanya setelah pembayaran terverifikasi (`is_settled`), dikunci `Cache::lock` + `lockForUpdate()`, `provider_ref_id` deterministik.
   - Penanganan saldo kurang (`RC 44/61`), timeout/ambigu (`DISPATCH_AMBIGUOUS`, retry memakai `ref_id` sama), callback HMAC-SHA1 (`X-Hub-Signature`, fail-closed), dan `digiflazz:reconcile`.
   - Double-lock production tetap aktif (`DIGIFLAZZ_FULFILLMENT_ENABLED=false`, `DIGIFLAZZ_ALLOW_PRODUCTION_TRANSACTIONS=false`).

4. **Admin & Otorisasi**
   - 104 route `/admin*` terproteksi `auth:web` + `auth.session` + `checkAccess:<modul>,<aksi>` (fail-closed untuk guest, customer guard, role null, atau permission tak dikenal).
   - Pendaftaran admin publik tidak tersedia; `BlockAdminOnPublicTunnel` aktif.
   - Proteksi perubahan harga, produk, kategori, voucher, rekening manual, dan pengaturan pembayaran hanya untuk admin berizin.

5. **Keamanan Aplikasi**
   - **SQL Injection:** Seluruh `whereRaw` memakai binding `?`; `DB::raw`/`selectRaw` hanya ekspresi statis konstan — **0 temuan**.
   - **XSS:** Seluruh output `{!! !!}` pada Blade diaudit (`JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP`, `e()`, atau `$article->safe_body`) — **0 temuan**.
   - **CSRF:** Aktif untuk semua route web; pengecualian hanya 4 endpoint webhook bertanda tangan di `bootstrap/app.php`.
   - **IDOR:** Akses detail order/dashboard/bukti transfer terisolasi per pemilik (`OrderAccess`, guard `customer`, `paymentProof` hanya admin berizin).
   - **Rate Limiting:** Bucket terisolasi (parameter prefix ke-3 pada setiap `throttle:` — diverifikasi oleh `RateLimitBucketIsolationTest`).
   - **Upload Bukti Transfer:** Validasi ekstensi, `finfo` MIME asli (`image/jpeg`, `image/png`, `image/webp`), `getimagesize()`, ukuran maks 4 MB, disimpan di disk privat `payment_proofs` tanpa URL publik.
   - **Credential & `.env`:** `.env` terabaikan di `.gitignore`, 0 secret hardcoded di kode, 0 secret bocor di `storage/logs/laravel.log`, redaksi API key aktif di `DuitkuClient` & `SafeMailLog`.
   - **Security Headers:** `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, `COOP`, `HSTS` (HTTPS), dan CSP (enforced + Report-Only nonce-based).

6. **Database & Recovery**
   - `PRAGMA integrity_check`: `ok` | `PRAGMA foreign_key_check`: `0` pelanggaran.
   - 6 unique constraint pada `vip_transactions` (`reference`, `checkout_key`, `payment_reference`, `provider_ref_id`, `(provider, trx_id)`, `unique_code_scope`) + index pada `duitku_callbacks`, `tripay_callbacks`, `provider_webhook_logs`, `vip_services`, `service_categories`.
   - 45/45 migration berstatus `Ran`.
   - Backup database lokal & aset recovery original tersimpan aman di direktori `scratch/` serta branch backup Git.

---

## 3. Temuan Berdasarkan Tingkat Risiko

### Critical (0 Temuan)
- Tidak ditemukan celah kritis pada kode aplikasi, autentikasi, otorisasi, maupun integritas alur uang.

### High (2 Temuan — Prasyarat Wajib Sebelum Production)
1. **[H-01] Advisory Keamanan Dependency Composer (`composer audit`)**:
   - Ditemukan **6 advisory High** (serta 43 Medium, 11 Low; **0 Critical**) pada 13 paket Composer (`laravel/framework`, `symfony/http-foundation`, `symfony/http-kernel`, `symfony/filesystem`, `league/commonmark`, `guzzlehttp/guzzle`, dll.).
   - *Mitigasi*: Jalankan `composer update` pada environment staging lalu jalankan ulang seluruh 987 PHPUnit test sebelum deploy production. *(Tidak dilakukan mass-upgrade paksa pada audit ini agar tidak mengubah `composer.lock` di luar ruang lingkup tanpa uji staging).*
2. **[H-02] `DIGIFLAZZ_WEBHOOK_SECRET` Belum Diisi**:
   - Endpoint `POST /webhooks/digiflazz` secara aman berstatus fail-closed (`503`) sampai `DIGIFLAZZ_WEBHOOK_SECRET` diisi dan disinkronkan dengan dashboard Digiflazz.

### Medium (3 Temuan — Operasional / Konfigurasi Sebelum Go-Live)
1. **[M-01] Deposit Digiflazz Production `Rp0`**:
   - Saldo akun Digiflazz production saat ini `Rp0`; fulfillment sungguhan akan gagal (`RC 44/61`) sampai deposit diisi.
2. **[M-02] Pengujian Live Webhook Masuk (HTTPS Publik) Belum Dilakukan**:
   - Seluruh skenario callback Duitku & Digiflazz lulus 100% pada simulasi/mock test, tetapi pengiriman callback nyata dari server Duitku & Digiflazz memerlukan URL HTTPS publik (staging/production).
3. **[M-03] `APP_DEBUG=true` & `APP_ENV=local` (Sesuai Mode Development)**:
   - Aman untuk pengembangan lokal; **wajib** diubah ke `APP_ENV=production` dan `APP_DEBUG=false` saat deploy server production agar exception handler JSON/HTML generik aktif penuh.

### Low (2 Temuan)
1. **[L-01] 2 Kategori Prepaid Tanpa Gambar Khusus (`K-VISION dan GOL`, `Pertamina Gas`)**:
   - Menampilkan fallback `category-placeholder.svg` secara rapi tanpa broken image; opsional ditambahkan gambar khusus di panel admin.
2. **[L-02] `DUITKU_CALLBACK_IPS` Belum Diisi**:
   - Signature MD5 + cross-verification `/transactionStatus` sudah melindungi endpoint webhook; mengisi IP resmi callback Duitku di `.env` production menambah lapisan pertahanan (defense-in-depth).

---

## 4. Perbaikan yang Dilakukan

Selama rangkaian audit fungsional, visual, dan keamanan (sebelum/hingga audit final ini):
- Isolasi penuh kredensial & flag mode provider pada `phpunit.xml` (`force="true"`) agar test suite tidak pernah memanggil API live atau terpengaruh `.env` lokal.
- Perbaikan `CustomerNoFormatter::format()` untuk format `UID|Server` pada `game_id_server` (`Genshin Impact` & `Honkai Star Rail`).
- Perbaikan `DuitkuClient::postJson()` agar `ConnectionException` dan HTTP 5xx selalu melempar `DuitkuAmbiguousException` (mencegah salah klasifikasi timeout sebagai "order tidak ada").
- Konfigurasi CA bundle TLS Windows (`DIGIFLAZZ_CA_BUNDLE`, `DUITKU_CA_BUNDLE`) tanpa pernah menonaktifkan SSL verification.
- Perbaikan rasio thumbnail `ServiceCategory::getImageFitAttribute()` (`>= 0.95` → `contain`) dan `.product-hero__avatar` 3:4 (`132×176` desktop, `96×128` mobile).
- Pada audit statis & keamanan akhir ini, tidak ditemukan cacat kode kritis baru yang memerlukan perubahan kode tambahan.

---

## 5. Hasil Seluruh Test & Build

| Pengujian / Pemeriksaan | Hasil | Detail |
|---|---|---|
| Full PHPUnit (`php artisan test`) | **PASS** | **987 passed (8,895 assertions), 0 failed, 0 errors, 0 deprecations** (109.51s) |
| Integrasi Duitku & Isolasi (`DuitkuPaymentIntegrationTest`) | **PASS** | 13/13 passed |
| Katalog & Formatter (`DigiflazzCatalogRefinementTest`) | **PASS** | 6/6 passed (121 assertions) |
| Digiflazz Fulfillment, Client, Sync, Webhook, Activation | **PASS** | Seluruh suite Digiflazz lulus |
| Keamanan & Constraint (`TransactionAntiManipulationSecurityTest`, `TransactionIntegrityConstraintsTest`, `RateLimitBucketIsolationTest`) | **PASS** | Seluruh suite keamanan & otorisasi lulus |
| Frontend Build (`npm run build`) | **PASS** | Built in `3.25s` (`public/build/manifest.json`) |
| Dependency Audit NPM (`npm audit --omit=dev`) | **PASS** | **0 vulnerabilities** |
| Dependency Audit Composer (`composer audit`) | **PERLU UPDATE** | 0 Critical, 6 High, 43 Medium, 11 Low (13 paket) |
| Migration Status (`php artisan migrate:status`) | **PASS** | 45/45 `Ran` |
| SQLite Integrity & Foreign Keys | **PASS** | `PRAGMA integrity_check = ok`, `0` FK violations |

---

## 6. Masalah yang Belum Terselesaikan

1. Pembaruan paket Composer untuk menutup 6 advisory High (`composer audit`).
2. Pengisian `DIGIFLAZZ_WEBHOOK_SECRET` dan pengujian ping webhook live dari dashboard Digiflazz.
3. Uji live penerimaan callback masuk Duitku Sandbox & Digiflazz melalui endpoint HTTPS publik (staging).
4. Top up deposit akun Digiflazz production (saat ini `Rp0`).

---

## 7. Kesiapan Aplikasi untuk Production

**Status: SIAP UNTUK TAHAP STAGING / PRE-PRODUCTION — BELUM SIAP LANGSUNG GO-LIVE PRODUCTION.**

Secara fungsional, arsitektur transaksi, keamanan aplikasi, database, dan visual storefront, **ALIGO sudah solid dan terverifikasi penuh** (987/987 test PASS, 0 temuan Critical, 0 broken image). Namun aplikasi **belum boleh langsung dibuka ke transaksi production** sebelum temuan High (`composer update` & `DIGIFLAZZ_WEBHOOK_SECRET`), uji webhook HTTPS staging, dan checklist go-live di bawah ini diselesaikan.

---

## 8. Checklist Wajib Sebelum Go-Live Production

- [ ] Jalankan `composer update` di staging untuk menutup 6 advisory High pada `composer audit`, lalu verifikasi ulang `php artisan test` (0 fail).
- [ ] Isi `DIGIFLAZZ_WEBHOOK_SECRET` di `.env` server dan verifikasi tombol **Ping Webhook** (`200 pong`) di dashboard Digiflazz (`https://<domain>/webhooks/digiflazz`).
- [ ] Daftarkan URL callback publik `https://<domain>/webhooks/duitku` di dashboard Duitku dan isi `DUITKU_CALLBACK_IPS` dengan IP resmi Duitku.
- [ ] Uji 1 siklus end-to-end lengkap pada server staging HTTPS (checkout → bayar Duitku Sandbox → callback masuk ke `/webhooks/duitku` → status berubah `paid` secara otomatis).
- [ ] Pastikan konfigurasi server production: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<domain>`, database production (MySQL/PostgreSQL/SQLite terbackup), `SESSION_SECURE_COOKIE=true`, `MAIL_MAILER=failover` (Resend + Brevo teruji), serta cron `schedule:run` dan queue worker aktif.
- [ ] Isi deposit Digiflazz production secukupnya.
- [ ] **Terakhir (dengan persetujuan eksplisit pemilik):** Aktifkan `DUITKU_MODE=production`, `DUITKU_IS_PRODUCTION=true`, `DIGIFLAZZ_FULFILLMENT_ENABLED=true`, dan `DIGIFLAZZ_ALLOW_PRODUCTION_TRANSACTIONS=true`, lalu uji 1 transaksi nominal kecil dan pantau log/invoice/SN.
