# ALIGO — Ringkasan arsitektur untuk AI/code assistant (INTERNAL)

Dokumen internal: **jangan dipindahkan ke `public/`** (rincian rate limit, keamanan, dan alur internal tidak untuk publik).
Versi publik untuk crawler ada di `public/llms.txt`. Sumber kebenaran adalah kode/config; dokumen ini ringkasan.
Tidak ada secret di sini: hanya nama variabel `.env`.

## 1. Stack
- Laravel 12 (PHP ^8.2), MySQL; tes memakai SQLite in-memory (`phpunit.xml`: cache/session array, queue sync).
- Storefront: Blade (`resources/views/store/**`, layout `store/layouts/app|bare.blade.php`). CSS/JS storefront
  dimuat dari bundle `public/assets/dist/storefront.min.{css,js}` (dibangun `scripts/build-storefront-assets.sh`
  dari `aligo-ui.css`, `storefront.css`, `aligo-loading.css`, `main.js`, `aligo-ui.js`, `aligo-loading.js`,
  `hscroll-hint.js`; layout jatuh ke berkas sumber bila dist tidak ada). **Mengubah CSS/JS inti storefront tidak
  berefek di produksi sebelum bundle dibangun ulang**; gaya khusus halaman dimuat lewat `@push('head')`/partial `<style>`.
  `assistant.css/js` dimuat terpisah.
- Panel admin: Blade di prefix `/admin` (layout `resources/views/layouts`). Halaman auth admin memakai Vite
  (`resources/css/app.css`, `resources/js/app.js`; Tailwind 3, Alpine, axios) → `public/build` (`npm run build`).
- Paket PHP aktif: laravel/sanctum, realrashid/sweet-alert, league/flysystem-aws-s3-v3, laravel/tinker.
  Dev: breeze, ide-helper, pail, pint, collision, mockery, faker.

## 2. Struktur kode
- `app/Http/Controllers/{Store,Api,Webhooks}` + controller admin di root; `app/Models`; `app/Support` (Media, ServiceLabel, PaymentChannelCatalog, …).
- `app/Services/`: `Vipayment` (OrderService, client), `Tripay`, `Payment`, `Fulfillment`, `FlashSale`, `Assistant`, `ImageOptimization`, `ImageUploadService`, `Seo`.
- `app/Jobs/OptimizeImageJob.php`; `app/Console/Commands/*`; jadwal di `routes/console.php`; rute di `routes/web.php`.
- Tes: `tests/Feature`, `tests/Unit`, `tests/js` (tes Node, mis. `node tests/js/payment-polling.test.js`).

## 3. Autentikasi
- Dua guard sesi (`config/auth.php`): `web` (admin, model User) dan `customer` (pelanggan, model Customer).
- Pelanggan: `/masuk`, `/daftar`, `/lupa-password`, dashboard `/dashboard`; akun opsional untuk checkout.
  Pelanggan juga punya token Sanctum (`HasApiTokens`) untuk jalur API.
- Admin: rute auth bawaan Breeze (`routes/auth.php`) dibungkus prefix `/admin`; RBAC lewat model Role/RolePermission/Module.

## 4. Katalog, checkout, pembayaran
- Katalog: `ServiceCategory` (+`CatalogFilter`) dan `VipService` (nominal), disinkron dari pemasok VIPayment
  (`vipayment:sync-services` tiap jam); margin/pembulatan di `config/vipayment.php`.
- Checkout: `POST /checkout` (`Api\CheckoutController`) → `Vipayment\OrderService::draft()`. Harga Flash Sale diputuskan
  di server dan dibekukan saat draft; batas "1 IP = 1 pembelian per Flash Sale" (HMAC IP, `FlashSaleIp`).
- Pembayaran: gateway **Tripay** (`config/tripay.php`); kanal di `config/payment_channels.php`
  (virtual_account, cstore, qris, ewallet, qris_manual, manual_transfer) dengan toggle/biaya per kanal (`PaymentSetting`).
  Halaman `/pembayaran/*`; bukti transfer manual di bucket privat (URL presigned).
- Webhook: `POST /webhooks/tripay` (allowlist IP dari config + verifikasi `X-Callback-Signature`) dan
  `POST /webhooks/vipayment` memicu fulfillment (`Services/Fulfillment`). Rekonsiliasi terjadwal: `tripay:reconcile`,
  `vipayment:reconcile`, `payments:expire-unpaid`, `ops:watchdog`.

## 5. Penyimpanan & media
- Dua disk S3-kompatibel (Cloudflare R2): `r2_public` (aset storefront; URL dari `R2_PUBLIC_URL`) dan `r2_private` (bukti transfer).
- `App\Support\Media::publicUrl($path)` = satu-satunya pembuat URL publik; hanya punya method itu (diuji `MediaTest`).
- `ImageUploadService::store()` menyimpan **original apa adanya** (nama UUID, `Cache-Control` immutable) dan thumbnail WebP (q80,
  lebar sesuai `config/media.php`). Folder: `banners/original|thumbs`, `service-categories/original|thumbs`,
  `articles/images/original|thumbs`, `articles/og`, `qris-manual`. `config/storage_paths.php` memetakan layout lama VPS → R2
  (`storage:migrate-r2`).

## 6. Optimasi gambar (JPEG/PNG → WebP)
Aturan yang tidak boleh dilanggar:
1. **Original tidak pernah diubah, ditimpa, dipindah, atau dihapus oleh optimasi** (hanya Admin yang menghapus gambarnya).
2. Derivatif **async** (job antrean `default` setelah original tersimpan; `MEDIA_OPTIMIZE_MODE=queue|inline|off`), idempoten,
   aman di-retry; gagal apa pun ⇒ original tetap dipakai dan unggahan tidak gagal.
3. Derivatif/varian baru dipakai frontend **hanya bila status `ready`** (ditulis, dibaca ulang, cocok byte/MIME/dimensi).
4. Dikecualikan: `qris-manual` (harus piksel-persis), `articles/og`, bucket privat.
- Komponen: `ImageOptimizer` (satu pipeline untuk unggah & backfill), ledger tabel `image_derivatives`
  (kunci `disk, source_path, variant`; migrasi `2026_10_05_000100` + `2026_10_06_000100`), `DerivativeResolver`
  (peta `ready` ter-cache), `OptimizeImageJob`, command `media:optimize` (`--dry-run` hanya baca, `--verify`, `--force`, `--disk`).
- Derivatif utama: `{dir}/optimized/{nama}.webp` (q88, sisi terpanjang ≤2560, transparansi & orientasi EXIF dijaga; sumber WebP dilewati).
- Varian responsif: `{dir}/optimized/{nama}-{lebar}w.webp` (`variant = w{lebar}`, q75). Dikonfigurasi di
  `media.optimize.variant_folders` (saat ini banner `[1280]`) dan `targets.*.variants` untuk backfill.
- Env: `MEDIA_OPTIMIZE_{ENABLED,SERVE,MODE,QUALITY,VARIANT_QUALITY,MAX_EDGE,DISK}`. `SERVE=false` = frontend selalu pakai original.
- Butuh GD+WebP di PHP; tanpa itu semua dilewati (aman).

## 7. Banner responsif
- `Banner::srcset` menyusun kandidat: thumbnail (config `media.banner.thumb_width`=960) + varian `ready` (1280w) + original (1974w);
  kandidat varian yang belum `ready` tidak pernah dicantumkan (tidak ada 404). `sizes` di `store/home.blade.php`.
- Descriptor memakai **lebar nyata** berkas bila ledger sudah mencatatnya (hasil `media:optimize`), selain itu config.
- Thumbnail usang (mis. 480px padahal 960): `media:rebuild-thumbs banner --dry-run` (laporan nyata vs target),
  `--stale` (bangun ulang hanya yang usang); original tidak disentuh.
- Banner LCP: `fetchpriority="high"` pada slide pertama, slide lain `loading="lazy"`; rasio frame `1080/424`.
- Logo situs `general/logo.webp` (360×324); atribut `width/height` `<img>` harus selalu 360/324 (rasio 1,111).

## 8. Queue & scheduler
- `QUEUE_CONNECTION=database` (default config). Tanpa daemon: scheduler menjalankan
  `queue:work --stop-when-empty --tries=3 --max-time=240` tiap 5 menit; cron produksi memanggil `php artisan schedule:run` tiap menit.
- Konsekuensi: derivatif/varian gambar baru muncul ≤ ±5 menit; antrean `default` dipakai bersama email.

## 9. Asisten AI (Gemini)
- Endpoint `POST /asisten/chat` (`Store\AssistantController`) → `Services/Assistant/AssistantService`. Stateless; riwayat dikirim klien (maks 6 item).
- Model dari env `GEMINI_API_KEY`, `GEMINI_MODEL` (tanpa default); panggilan `generateContent` dengan kunci di header; function calling.
- Alur: `ScopeGuard` (hanya keamanan: injection dan pertanyaan infrastruktur) → **model menilai scope dari makna** (bukan keyword) →
  tool server-side `list_catalog` / `lookup_product` (`CatalogContext` membaca katalog aktual; Flash Sale ikut di prompt).
- Penjaga keluaran: kebocoran prompt, penyebutan provider/infrastruktur, dan **validasi harga** (semua Rupiah di jawaban harus ada di data tool/katalog).
- Di luar scope = jawaban penolakan profesional (`fallback=false`); kegagalan teknis (HTTP/timeout/respons rusak) = pesan cadangan (`fallback=true`).
  Asisten tidak boleh menyebut provider/model/API/infrastruktur.
- UI: `store/partials/assistant.blade.php`, `public/assets/js/assistant.js`, `assistant.css` (tombol floating → menu WhatsApp/Instagram/AI Support → jendela chat).

## 10. Rate limit & keamanan
- Throttle per-endpoint dengan prefix bucket terpisah (`routes/web.php`): login, register, checkout, status/verifikasi/konfirmasi pembayaran,
  cek-ID, webhook, dan asisten (`ASSISTANT_RATE_PER_MINUTE`/`_PER_DAY`, dua lapis). Akses pesanan memakai URL bertanda tangan (`signed`).
- `SecurityHeaders`: CSP ENFORCED minimal (frame-ancestors, base-uri, object-src, form-action) + CSP Report-Only penuh
  (`config/security.php`; storefront `script-src 'self'` + nonce, tanpa skrip inline).
- Proxy tepercaya di `config/trustedproxies.php`; webhook Tripay diverifikasi (IP + signature).

## 11. Konfigurasi/deploy yang relevan (nama env saja)
- `TRIPAY_*`, `VIPAYMENT_*`, `GEMINI_*`, `ASSISTANT_*`, `R2_*` (public/private), `MEDIA_OPTIMIZE_*`, `SECURITY_CSP_*`, `OPS_*`, `FLASH_SALE_IP_*`, `MAIL_*`.
- Rilis: `composer install`, `php artisan migrate --force` (**migrasi dulu**, baru kode yang memakai kolom baru), `storage:link` bila perlu,
  bangun ulang bundle storefront bila CSS/JS inti berubah, `npm run build` bila aset Vite admin berubah.
- Urutan optimasi gambar di produksi: migrasi → `media:optimize --dry-run` → tinjau → `media:optimize`.

## 12. Tes & alur kerja
- `php artisan test` (atau `composer test`); satu berkas: `php artisan test tests/Feature/<Nama>.php`.
- Tes yang meng-encode gambar butuh GD+WebP; `artisan test` memakai proses anak, jadi jalankan langsung:
  `php -d extension=gd vendor/bin/phpunit` (tanpa GD, tes terkait di-skip).
- Beberapa tes Breeze (Auth/*, ProfileTest, ExampleTest) sudah gagal sebelum perubahan terbaru; bandingkan dengan baseline sebelum menyimpulkan regresi.
- `composer dev` menjalankan server, `queue:listen`, pail, dan Vite. Format kode: `vendor/bin/pint`.
- Jangan membuat panggilan ke R2/produksi dari lingkungan lokal untuk pengujian; gunakan `Storage::fake` atau `--disk=public`.
