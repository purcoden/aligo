# AUDIT REMEDIATION REPORT — ALIGO

**Tanggal:** 16 Desember 2026  
**Project:** `C:\Users\Achmad gozali\aligo`  
**Branch Aktif:** `feat/topup-migration-from-source`  
**Referensi Audit Sebelumnya:** `FINAL-FUNCTIONAL-SECURITY-AUDIT.md`

---

## 1. Ringkasan Eksekutif

Seluruh temuan dependency keamanan Composer (**60 advisory**, termasuk **6 High**) telah diselesaikan secara terarah tanpa perubahan major version dan tanpa breaking changes. Setelah pembaruan:
- **`composer audit`**: **0 advisories** (turun dari 60 → 0).
- **`npm audit --omit=dev`**: **0 vulnerabilities**.
- **Full PHPUnit (`php artisan test`)**: **987/987 PASS (8,895 assertions), 0 FAIL, 0 ERROR, 0 DEPRECATION**.
- **Frontend Build (`npm run build`)**: **SUKSES (`2.84s`)**.
- **Pengamanan Transaksi Tetap Aktif**: `DIGIFLAZZ_FULFILLMENT_ENABLED=false`, `DIGIFLAZZ_ALLOW_PRODUCTION_TRANSACTIONS=false`, `DUITKU_MODE=sandbox`, `DUITKU_IS_PRODUCTION=false`.

---

## 2. Remediated Composer Security Advisories `[HIGH — SELESAI]`

### A. Kondisi Awal (`composer audit` Sebelum Remediation)
- **Total:** 60 security advisories pada 13 package (**0 Critical, 6 High, 43 Medium, 11 Low**).
- **Backup Lockfile:** `composer.lock` dibackup sebelum perubahan di `scratch/composer.lock.backup-20261216`.

### B. Detail 6 Advisory Tingkat HIGH

| Package | Versi Awal | Versi Terdampak | CVE / Advisory ID | Deskripsi Singkat | Versi Setelah Update | Status |
|---|---|---|---|---|---|---|
| `laravel/framework` | `v12.69.1` | `<12.74.0` | `CVE-2026-142610` | Numeric validation resource exhaustion via extreme exponent | `v12.77.0` | **RESOLVED** |
| `laravel/framework` | `v12.69.1` | `<12.74.0` | `CVE-2026-142612` | DoS via crafted JSON request body | `v12.77.0` | **RESOLVED** |
| `league/commonmark` | `2.10.0` | `>=2.0.0,<=2.10.1` | `PKSA-m4t9-vsgq-8khn` | Quadratic-time DoS pada GFM Table extension | `2.10.12` | **RESOLVED** |
| `symfony/filesystem` | `v8.1.6` | `>=8.1.0,<8.1.11` | `CVE-2026-135803` | Path traversal karena prefix `://` dianggap root | `v8.2.1` | **RESOLVED** |
| `symfony/http-foundation` | `v7.4.18` | `>=7.4.0,<7.4.19` | `CVE-2026-108082` | ReDoS pada `HeaderUtils::split()` via `Cache-Control` | `v7.4.26` | **RESOLVED** |
| `symfony/http-kernel` | `v7.4.18` | `>=7.4.0,<7.4.24` | `CVE-2026-133743` | Untrusted Forwarded header pada inline fragments | `v7.4.26` | **RESOLVED** |

### C. Ringkasan 13 Package Utama yang Diperbarui Secara Terarah
Perintah dijalankan hanya untuk 13 package terdampak (`--with-dependencies`, `composer.json` tidak diubah, 0 major version jump, 0 package dihapus):
- `laravel/framework`: `v12.69.1` → `v12.77.0`
- `league/commonmark`: `2.10.0` → `2.10.12`
- `symfony/filesystem`: `v8.1.6` → `v8.2.1`
- `symfony/http-foundation`: `v7.4.18` → `v7.4.26`
- `symfony/http-kernel`: `v7.4.18` → `v7.4.26`
- `symfony/mailer`: `v7.4.17` → `v7.4.26`
- `symfony/mime`: `v7.4.18` → `v7.4.26`
- `symfony/routing`: `v7.4.18` → `v7.4.26`
- `guzzlehttp/guzzle`: `7.15.5` → `7.19.0`
- `guzzlehttp/psr7`: `2.13.1` → `2.13.8`
- `nesbot/carbon`: `3.13.2` → `3.15.2`
- `vlucas/phpdotenv`: `v5.7.0` → `v5.8.1`
- `laravel/pint`: `v1.30.5` → `v1.33.0`
- *(Total lockfile: 1 install `symfony/polyfill-time v1.42.0`, 52 patch/minor updates, 0 removals).*

### D. Hasil Verifikasi Pasca-Update
- `composer audit --no-interaction`: **`No security vulnerability advisories found.`**
- Breaking changes / kompatibilitas: **0 regresi** — seluruh **987/987 PHPUnit tests PASS**.

---

## 3. Audit & Panduan Webhook Digiflazz `[HIGH — SIAP KONFIGURASI SERVER]`

Implementasi `App\Http\Controllers\Webhooks\DigiflazzWebhookController` (`POST /webhooks/digiflazz`) terverifikasi:
- **Fail-Closed**: Menolak request dengan HTTP `503` apabila `DIGIFLAZZ_WEBHOOK_SECRET` kosong.
- **HMAC-SHA1 Raw Body**: Menghitung `'sha1=' . hash_hmac('sha1', $request->getContent(), $secret)` dari **body mentah** (bukan JSON hasil decode) dan membandingkan secara timing-safe (`hash_equals`).
- **Invalid Signature Rejection**: Signature kosong/salah ditolak HTTP `401` **sebelum** menulis ke DB (anti-flood), tanpa mencatat payload/secret ke log.
- **Ping Event**: Mendukung uji ping dari dashboard Digiflazz (`hook_id` → `200 {"message":"pong"}`).
- **Duplicate Callback & Idempotency**: `DigiflazzFulfillmentService::applyCallback()` + `TransactionUpdater::apply()` mengunci baris (`lockForUpdate`), memvalidasi `buyer_sku_code` & `customer_no`, dan menolak perubahan dari status final (`success`/`error`/`canceled`).
- **Log Hygiene**: `signature_header` tidak disimpan di `provider_webhook_logs`, tidak ada secret yang ditulis ke log.

### Panduan Konfigurasi `DIGIFLAZZ_WEBHOOK_SECRET` di Environment Server
1. Generate secret acak kuat di server staging/production (minimal 32 byte hex):
   ```bash
   openssl rand -hex 32
   ```
2. Simpan secret pada environment server (`.env` server dengan permission `600`, bukan di Git):
   ```env
   DIGIFLAZZ_WEBHOOK_SECRET=<hasil_generate_server>
   ```
3. Jalankan `php artisan config:cache` di server.
4. Masuk ke Dashboard Digiflazz → **Atur Koneksi → API → Webhook**:
   - URL Webhook: `https://<domain-staging-atau-prod>/webhooks/digiflazz`
   - Secret: masukkan nilai yang sama persis dengan `DIGIFLAZZ_WEBHOOK_SECRET`
   - Event: **Update Transaksi (Prepaid)**
5. Klik **Ping / Test Webhook** dan pastikan respons `200 {"message":"pong"}`.

---

## 4. Kesiapan Endpoint Callback Sandbox (Duitku & Digiflazz)

| Endpoint | Route Name | CSRF Exempt | Rate Limit Bucket | Verifikasi Otomatis (Mock/Simulasi) | Uji Live Request Masuk (HTTPS Publik) |
|---|---|---|---|---|---|
| `POST /webhooks/duitku` | `webhooks.duitku` | Ya (`bootstrap/app.php`) | `300,1,webhook-duitku:` | **PASS** (signature MD5, `merchantCode`, nominal, cross-verify `/transactionStatus`, 503 retry, duplicate idempotency, anti-downgrade, `duitku:reconcile`) | **Belum diuji** (memerlukan HTTPS publik staging) |
| `POST /webhooks/digiflazz` | `webhooks.digiflazz` | Ya (`bootstrap/app.php`) | `300,1,webhook-digiflazz:` | **PASS** (HMAC-SHA1 raw body, fail-closed 503, invalid 401, duplicate idempotency, `digiflazz:reconcile`) | **Belum diuji** (memerlukan `DIGIFLAZZ_WEBHOOK_SECRET` + HTTPS publik staging) |

> **Catatan Kejujuran Audit:** Seluruh alur callback sudah teruji 100% secara otomatis menggunakan simulasi HTTP/mock, namun **belum diklaim terverifikasi secara live** sampai server staging HTTPS menerima request callback nyata dari Duitku Sandbox dan Digiflazz.

---

## 5. Checklist Persiapan Server Staging

- [ ] **Environment Aplikasi:** `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<domain-staging>`, `APP_KEY` unik per server, `SESSION_SECURE_COOKIE=true`.
- [ ] **Database Staging:** Gunakan database dedicated staging (MySQL/PostgreSQL atau SQLite dengan backup harian), jalankan `php artisan migrate --force`, verifikasi `migrate:status`.
- [ ] **Pengamanan Provider di Staging:**
  - `DUITKU_MODE=sandbox`, `DUITKU_IS_PRODUCTION=false`, `DUITKU_CALLBACK_URL=https://<domain-staging>/webhooks/duitku`, `DUITKU_RETURN_URL=https://<domain-staging>/pembayaran/selesai`.
  - `DIGIFLAZZ_MODE=production` (read-only katalog), `DIGIFLAZZ_FULFILLMENT_ENABLED=false`, `DIGIFLAZZ_ALLOW_PRODUCTION_TRANSACTIONS=false`, `DIGIFLAZZ_WEBHOOK_SECRET=<secret-staging>`.
- [ ] **Cron Scheduler:** Tambahkan satu entri cron sistem setiap menit:
  ```cron
  * * * * * cd /path/to/aligo && php artisan schedule:run >> /dev/null 2>&1
  ```
- [ ] **Queue Worker Daemon:** Jalankan daemon tunggal via systemd/Supervisor (`php artisan queue:work --tries=3 --timeout=90 --sleep=3`), hindari worker duplikat.
- [ ] **Storage & Permissions:**
  - `storage/` dan `bootstrap/cache/` writable hanya oleh user web/PHP-FPM (`chmod -R 775 storage bootstrap/cache`, `.env` `chmod 600`).
  - Jalankan `php artisan storage:link`; pastikan disk `payment_proofs` tetap privat (di luar `public/`).
- [ ] **Log Rotation:** Set `LOG_CHANNEL=daily` dan `LOG_DAILY_DAYS=14` (atau `logrotate` Linux) agar `storage/logs/` tidak memenuhi disk.
- [ ] **Backup Database:** Jadwalkan backup otomatis harian + verifikasi prosedur restore sebelum go-live.
- [ ] **HTTPS & Trusted Proxy:** Pasang sertifikat TLS valid, atur `TRUSTED_PROXIES` di `.env` (dibaca `config/trustedproxies.php`) agar `request()->ip()`, HSTS, dan rate limiting membaca IP klien asli.
- [ ] **Health Check:** Pantau endpoint `GET /up` (`200 OK`) dan jalankan `php artisan ops:watchdog` secara terjadwal.

---

## 6. Hasil Verifikasi Akhir

| Pemeriksaan | Hasil Aktual |
|---|---|
| `composer audit --no-interaction` | **0 advisories** (sebelumnya 60: 6 High, 43 Medium, 11 Low) |
| `npm audit --omit=dev` | **0 vulnerabilities** |
| Full PHPUnit (`php artisan test`) | **987/987 PASS (8,895 assertions), 0 FAIL, 0 ERROR, 0 DEPRECATION** |
| Frontend Build (`npm run build`) | **SUKSES (`2.84s`)** |
| Migration Status (`php artisan migrate:status`) | **45/45 `Ran`** |
| Admin Route Authorization | **104/104 `/admin*` route terproteksi (0 unprotected)** |
| Database Integrity & Foreign Keys | **`PRAGMA integrity_check = ok`, 0 FK violations, 0 orphans** |
| Secret Leakage (`storage/logs/laravel.log` & kode) | **0 secrets leaked** |

---

## 7. Temuan Tersisa & Status Kesiapan Staging

**Temuan Tersisa (Hanya di Level Environment Staging/Production):**
1. Pengisian `DIGIFLAZZ_WEBHOOK_SECRET` pada server staging dan verifikasi ping webhook Digiflazz.
2. Uji penerimaan live webhook Duitku Sandbox (`POST /webhooks/duitku`) melalui HTTPS publik di server staging.
3. Deposit Digiflazz production (`Rp0` saat ini) — hanya perlu diisi menjelang aktivasi transaksi production.

**Status Kesiapan:** **SIAP UNTUK DEPLOYMENT KE SERVER STAGING.**  
Seluruh temuan keamanan kode dan dependency (`composer audit` & `npm audit`) telah bersih 100%, seluruh 987 test lulus, dan seluruh pengamanan transaksi production tetap terkunci aman.
