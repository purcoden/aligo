# Audit & Desain Validasi Pendaftaran User ALIGO — 2026-10-14

> **Status: audit dan rekomendasi saja.** Tidak ada kode, database, migrasi, konfigurasi, UI, checkout, pembayaran, fulfillment, maupun guest storefront yang diubah. Tidak ada commit/push. `/var/www/kawaltransaksi` tidak disentuh (path itu bahkan tidak ada di mesin kerja ini). **Menunggu persetujuan sebelum implementasi.**
>
> Semua temuan "kondisi sekarang" diverifikasi langsung dari kode repo (file:baris disebut). Versi paket diambil dari agregator publik (LaraPlugins, Packagist) dan **perlu dikonfirmasi dengan `composer require --dry-run` di staging** sebelum dipakai (versi PHP production belum diketahui; `composer.json` mensyaratkan `^8.2`).

---

## 1. Ringkasan

| Tujuan | Rekomendasi inti |
|---|---|
| Email terverifikasi sebelum akun dipakai transaksi | Akun baru **tidak langsung login**. Daftar → kode OTP 6 digit ke email → verifikasi → baru login. Akun belum terverifikasi **tidak punya sesi login**, sehingga `auth('customer')` kosong dan checkout otomatis memperlakukannya sebagai tamu. **Kode checkout/pembayaran/fulfillment tidak perlu disentuh.** |
| Pembatasan email | Kebijakan **hybrid** berbasis konfigurasi: daftar domain tepercaya (Gmail, Outlook/Hotmail/Live, Yahoo, iCloud, dst.) lolos tanpa gesekan; domain lain boleh bila bukan disposable dan punya MX; disposable diblokir lewat daftar terpelihara (paket + pembaruan terjadwal). OTP tetap wajib untuk semua. |
| Nomor telepon tanpa OTP SMS | Validasi dengan **libphonenumber** (lewat `propaganistas/laravel-phone`), wilayah bawaan **ID**, hanya nomor **seluler**, simpan format yang sama dengan data sekarang (`62…` tanpa `+`), tolak pola palsu, tetap unik, dan jujur bahwa format valid ≠ nomor aktif/milik user. |
| Keamanan | Kode disimpan sebagai hash, kedaluwarsa 10 menit, maksimal 5 percobaan per kode, cooldown kirim ulang bertahap, rate limit per akun/IP/email, respons generik, pembersihan akun tak terverifikasi agar email/nomor tidak bisa "diduduki". |
| Kompatibilitas | Perubahan skema kecil (1 kolom + 1 tabel), 2 paket Composer, 1 layanan email transaksional yang andal. Password reset yang sudah ada dipakai sebagai pola dan menjadi bukti kepemilikan email tambahan. |

---

## 2. Kondisi sekarang (terverifikasi di kode)

### 2.1 Alur pendaftaran
`App\Http\Controllers\Store\AuthController::register()` (`AuthController.php:~101-135`):

- Validasi: `name` ≤120, `username` regex + unik, `email` = aturan Laravel `email|max:190|unique:customers,email` **tanpa mode `rfc`/`dns`**, `phone` = `string|max:24`, `password` min 8 + konfirmasi.
- Nomor: `Customer::normalizePhone()` lalu **hanya** cek `null` atau `strlen < 10`, plus cek duplikat (termasuk soft-deleted).
- Setelah `Customer::create(...)` akun **langsung login** (`Auth::guard('customer')->login`) dan diarahkan ke `/dashboard`. Tidak ada verifikasi apa pun.
- Rate limit pendaftaran hanya `throttle:10,1` **per IP** (`routes/web.php`, grup `guest:customer`).

### 2.2 Akibat nyata saat ini
1. **Akun bisa dipakai transaksi seketika** dengan email siapa pun. `CheckoutController` (baris ~74, ~148-151) menautkan pesanan ke akun dan memakai `customer_email` **milik akun** untuk email invoice (`OrderInvoiceMail`, `OrderFulfilledMail`, `OrderStatusUpdatedMail`). Penyerang bisa mendaftar dengan email korban lalu memesan sehingga korban menerima email invoice/hasil pesanan (**penyalahgunaan sebagai pengirim email massal**).
2. **Nomor telepon bisa palsu**. Hasil uji langsung `normalizePhone()` + aturan `strlen ≥ 10`:

| Input | Hasil tersimpan | Diterima? |
|---|---|---|
| `0000000000` | `62000000000` | **ya** |
| `0811111111` | `62811111111` | **ya** |
| `+1 415 555 0132` (AS) | `6214155550132` | **ya**, dirusak jadi "62…" |
| `+44 7911 123456` (UK) | `62447911123456` | **ya**, dirusak |
| `+65 9123 4567` (Singapura) | `62591234567` | **ya**, dirusak |
| `08123456789012345678` | 21 digit | **ya** (kolom `varchar(24)`) |

   Penyebab: `normalizePhone()` (`Customer.php:70`) menambahkan `62` ke nomor apa pun yang tidak diawali `0`/`62` dan memakai `ltrim($digits,'62')` yang membuang karakter `6`/`2` di depan. Tidak ada cek kode negara, panjang maksimum, maupun jenis seluler.
3. **Email tanpa pembatasan domain**: domain disposable diterima. Alamat disimpan apa adanya; unik hanya lewat indeks `customers_email_unique` (kolasi `utf8mb4_unicode_ci`, tidak peka huruf besar/kecil). Alias Gmail (`a.b@gmail.com`, `ab+x@gmail.com`) dianggap berbeda.
4. **Penggantian email di profil langsung berlaku** (`DashboardController::updateProfile`): hanya minta kata sandi saat ini, tanpa bukti kepemilikan email baru.
5. **Enumerasi akun** lewat pesan `unique` ("Email sudah dipakai", "Nomor WhatsApp sudah terdaftar") di form daftar; hanya dibatasi 10 permintaan/menit/IP.

### 2.3 Infrastruktur yang ada dan relevan
| Hal | Fakta |
|---|---|
| Skema `customers` | **Tidak didefinisikan di migrasi**; hanya ada di `database/aligo.sql:182`. Kolom: `id, name, username, email varchar(255), phone varchar(24), password, is_active, last_login_at, last_login_ip, remember_token, timestamps, deleted_at`. Indeks unik: `username`, `email`, `phone`. **Tidak ada `email_verified_at`.** Satu-satunya migrasi terkait: `password_reset_tokens`. |
| Dampak ke tes | Migrasi `2026_08_29_000100_add_unique_slug_to_service_categories_table` gagal di SQLite memori (sudah menyebabkan 10 tes `Auth/*` error sebelum perubahan apa pun). Tes registrasi baru harus membangun skema manual seperti tes dashboard yang ada (`tests/Concerns/BuildsDashboardFixtures.php`). |
| Email | `MAIL_MAILER=sendmail` pada `.env` repo, `MAIL_FROM_ADDRESS=halo@aligo.id`. Semua email transaksi (`Mail::to()->send(...)`) dikirim **sinkron** dalam `try/catch`; **tidak ada** `ShouldQueue` pada mailable/notifikasi. `QUEUE_CONNECTION=database` ada, tetapi tidak ada bukti worker berjalan (tidak ada dokumentasi worker/supervisor di `docs/`). |
| Pola yang bisa ditiru | `PasswordResetController::sendResetLink`: rate limit per IP (5/5 menit) + per email (3/15 menit), respons generik, broker Laravel (token 60 menit, throttle 60 dtk), template `emails/customer-reset-password.blade.php` (merek ALIGO). |
| Cache | `CACHE_STORE=database` (dipakai `RateLimiter`); sesi `file`. |
| Pustaka | `composer.json` **tidak** memuat libphonenumber maupun daftar disposable email. |
| `normalizePhone()` dipakai di | Checkout (`CheckoutController:151`, `VipTransactionController:160`), `TransactionController:75`, `OrderAccess:76,79` (verifikasi kepemilikan hasil pesanan), admin `CustomerController:87,105`, login (`AuthController:61`), profil. **Jangan diubah perilakunya** (mengubahnya menyentuh checkout/fulfillment). Validasi ketat harus berupa kelas baru khusus registrasi/profil. |
| Token API | Ada `bearerCustomer()` (Sanctum) di `CheckoutController`, tetapi tidak ada endpoint penerbit token di repo; tidak ada API registrasi. |
| `is_active` | Hanya diperiksa saat login, bukan tiap request. |

---

## 3. Desain yang direkomendasikan

### 3.1 Alur verifikasi email (OTP)

```
Daftar ──► akun dibuat (email_verified_at = NULL), TIDAK login
        └► sesi menyimpan "pending_verification" (id akun, kedaluwarsa)
        └► kirim OTP ke email ──► halaman "Masukkan kode"
                                   ├─ kode benar ─► email_verified_at = now(), login, regenerate sesi ─► /dashboard
                                   ├─ kode salah  ─► hitung percobaan (maks 5/kode)
                                   └─ kirim ulang ─► cooldown bertahap

Login dengan akun belum terverifikasi
  └► kredensial benar tetapi TIDAK dibuat sesi login
  └► kirim OTP (jika cooldown lewat) ─► halaman "Masukkan kode" (alur yang sama)
```

**Mengapa tanpa sesi login untuk akun belum terverifikasi:** dengan begitu `auth('customer')->user()` bernilai `null` untuk akun tersebut, sehingga `CheckoutController` (yang membaca `auth('customer')->user()`) memperlakukannya sebagai tamu, persis alur guest yang sudah ada. Syarat "akun belum bisa dipakai transaksi" terpenuhi **tanpa mengubah satu baris pun di checkout, pembayaran, atau fulfillment**, dan dashboard otomatis terkunci oleh `auth.customer`.

> Catatan: tamu tetap boleh checkout tanpa akun (perilaku sekarang, tidak diubah). Kontak tamu di checkout tidak diverifikasi; itu di luar cakupan ini dan sengaja tidak disentuh.

**Sesi yang sudah login saat rilis:** akun lama yang masih memegang sesi tidak ikut terkunci oleh alur di atas. Perlu middleware kecil `EnsureCustomerEmailVerified` (ditambahkan ke grup `web`, pola sama dengan `AuthenticateCustomerSession`) yang mengeluarkan (logout) pelanggan berstatus belum terverifikasi dan mengarahkannya ke halaman kode. Lagi-lagi tanpa menyentuh checkout.

### 3.2 Spesifikasi OTP

| Parameter | Nilai rekomendasi | Alasan |
|---|---|---|
| Format | 6 digit numerik, dibangkitkan `random_int(0, 999999)` (CSPRNG), diisi nol di depan | 10^6 kombinasi + batas percobaan sudah cukup; 8 digit mempersulit pengetikan di HP |
| Penyimpanan | **Hash** `hash_hmac('sha256', $kode . '|' . $customerId . '|' . $purpose, APP_KEY)`; banding dengan `hash_equals` | Basis data bocor tidak membocorkan kode aktif |
| Masa berlaku | **10 menit** | Cukup untuk email lambat; pendek agar jendela serang kecil |
| Percobaan | **5 salah per kode**, lalu kode hangus (harus kirim ulang) | Peluang tebak acak ≤ 5/10^6 per kode |
| Kunci akun | 5 kode hangus berturut-turut dalam 1 jam → kunci verifikasi akun **30 menit** | Menutup brute force "kirim ulang lalu tebak lagi" |
| Satu kode aktif | Kode baru **membatalkan** kode lama (per akun + tujuan) | Mencegah banyak kode valid sekaligus |
| Sekali pakai | Ditandai `consumed_at`; tidak bisa dipakai ulang | Anti-replay |
| Kirim ulang | Cooldown **60 dtk** (pertama), **2 menit** (kedua), **5 menit** (ketiga dst.) | Anti-spam bertahap |
| Batas kirim | **5 kode/jam** dan **10 kode/hari** per alamat email | Mencegah email bombing ke korban |
| Rate limit IP | Pendaftaran **5/jam & 20/hari** per IP; percobaan verifikasi **15/15 menit** per IP; kirim ulang **10/jam** per IP | Mencegah pendaftaran massal & tebakan terdistribusi sederhana |
| Respons | Pesan generik untuk "kode salah/kedaluwarsa"; jangan bedakan akun ada/tidak pada alur login & kirim ulang | Anti-enumerasi |
| Log | **Jangan** mencatat kode (log hanya: akun, tujuan, hasil, IP) | Hindari kebocoran lewat log |
| Konkurensi | Penambahan `attempts` dan penandaan `consumed_at` dalam transaksi (`lockForUpdate`) | Cegah balapan tebakan paralel |
| Kegagalan kirim email | Tampilkan "Gagal mengirim kode, coba lagi"; jangan menghabiskan jatah kirim bila server email gagal | UX dan keadilan kuota |

**Penyimpanan kode — dua opsi:**
- **(Disarankan) Tabel baru `customer_email_verifications`**: `id, customer_id, purpose (register|email_change), email (alamat yang diverifikasi), code_hash, attempts, sent_at, expires_at, consumed_at, ip, timestamps`. Cooldown, riwayat kirim, dan audit bertahan walau cache dibersihkan.
- Alternatif tanpa tabel: kunci `Cache` (driver `database` sudah ada) berisi hash+percobaan. Lebih sederhana, tetapi cooldown/audit hilang saat cache dibersihkan dan sulit dilacak. Tidak disarankan untuk fitur keamanan.

### 3.3 Pembatasan email

**Prinsip:** domain populer **tidak membuktikan** pemilik alamat menguasainya (siapa pun bisa mengetik `orangmana@gmail.com`). Daftar domain hanya menurunkan risiko spam/disposable; **satu-satunya bukti kepemilikan adalah OTP**.

Lapisan berurutan (kegagalan di lapisan mana pun menolak dengan pesan jelas):

1. **Normalisasi:** `trim`, huruf kecil, buang spasi/karakter kontrol, panjang ≤190 (selaras aturan sekarang).
2. **Sintaks:** `email:rfc` (tanpa `dns` di aturan validasi karena memperlambat request dan gagal bila DNS lambat). Tolak IDN/homograf mencurigakan (hanya ASCII pada tahap awal).
3. **Disposable/temporary:** tolak bila domain ada di daftar terpelihara. Rekomendasi: paket **`propaganistas/laravel-disposable-email`** (mendukung Laravel 12; daftar dari proyek `disposable/disposable`; paket merilis pembaruan daftar mingguan; perintah `disposable:update` dijadwalkan harian di `routes/console.php`). Alternatif: `erag/laravel-disposable-email`. Ditambah **override konfigurasi** (`allow`/`deny` manual) untuk kasus khusus tanpa menunggu rilis paket.
4. **Domain tepercaya (konfigurasi):** lolos tanpa langkah tambahan. Daftar awal (bisa diubah di `config/registration.php`, bukan hardcode di kode):
   `gmail.com, googlemail.com, outlook.com, hotmail.com, live.com, msn.com, yahoo.com, yahoo.co.id, ymail.com, icloud.com, me.com, mac.com, proton.me, protonmail.com, zoho.com`
   (+ varian regional Outlook/Hotmail/Yahoo bila perlu, mis. `outlook.co.id`).
5. **Domain lain (kustom/kampus/kantor):** diizinkan bila (a) bukan disposable, (b) punya catatan **MX atau A** (`checkdnsrr`, batas waktu 2 detik, hasil di-cache 24 jam, **fail-open** bila DNS error agar pengguna sah tidak terblokir), dan (c) OTP berhasil.
6. **Kanonisasi alias (fase 2, opsional):** Gmail/Googlemail abaikan titik dan `+tag`; semua provider abaikan `+tag` untuk pemeriksaan duplikat. Butuh kolom `email_canonical` (mencegah satu orang membuat banyak akun lewat alias). Alamat asli yang diketik tetap disimpan dan dipakai untuk pengiriman.

**Mode kebijakan (konfigurasi `registration.email_policy`):**
| Mode | Perilaku | Catatan |
|---|---|---|
| `hybrid` (**disarankan**) | Langkah 1-5 di atas | Seimbang: gesekan nol untuk provider besar, tetap menyaring disposable |
| `allowlist` | Hanya daftar tepercaya | Paling ketat, tetapi memblokir pengguna sah (email kantor/kampus/domain sendiri, provider lain) dan harus dipelihara manual |
| `blocklist` | Hanya blokir disposable | Paling longgar |

**Keterbatasan yang harus dipahami pemilik:** daftar disposable tidak pernah lengkap (layanan baru muncul tiap hari); pemblokiran provider gratis besar tidak mungkin dan tidak diinginkan; penyerang bisa memakai Gmail sungguhan. Karena itu OTP, batas laju, dan pembersihan akun adalah pertahanan utama, bukan daftar domain.

### 3.4 Validasi nomor telepon tanpa OTP SMS

**Pustaka:** `propaganistas/laravel-phone` (v6.0.3, rilis 2026-03-18 menurut LaraPlugins; mendukung Laravel 11/12/13 dan PHP 8.2-8.5) yang membungkus `giggsey/libphonenumber-for-php` (port libphonenumber Google).

**Kebijakan:**
1. **Wilayah bawaan `ID`**, hanya nomor **seluler** (`phone:ID,mobile` atau padanannya lewat objek `PhoneNumber`). Alasan: dukungan ALIGO berbasis WhatsApp dan pasar Indonesia; nomor asing yang lolos hari ini justru dirusak `normalizePhone()` (lihat 2.2). Bila pemilik ingin membuka pasar luar negeri, gunakan `phone:INTERNATIONAL,mobile` dengan awalan `+` wajib.
2. **Format input yang diterima:** `0812…`, `62812…`, `+62812…`, `812…`, dengan spasi/strip/kurung (dinormalkan dulu).
3. **Format simpan:** E.164 **tanpa `+`** (`62812…`), **identik dengan data sekarang**, sehingga indeks unik `customers_phone_unique`, login-dengan-nomor, `OrderAccess`, dan pencocokan checkout tetap berjalan. Nilai dihasilkan dari `PhoneNumber::formatE164()` lalu hilangkan `+`. `varchar(24)` cukup.
4. **Pola palsu yang ditolak** (setelah lolos libphonenumber): ≥7 digit identik berurutan, urutan naik/turun ≥7 (`1234567…`, `…7654321`), kurang dari 4 digit berbeda pada nomor pelanggan, dan daftar nomor contoh/dummy persis (mis. **`081234567890`, yang justru dipakai sebagai placeholder di form daftar dan profil**: `register.blade.php:52`, `profile.blade.php:54`; pengguna sering mengirimkan contoh apa adanya).
5. **Duplikasi:** tetap unik (indeks yang ada) dan **tangkap `QueryException` 23000** (balapan dua pendaftaran bersamaan), bukan hanya `exists()` sebelum insert. Pesan duplikat tidak membedakan "milik akun terverifikasi" vs "belum".
6. **Rate limit:** bagian dari batas pendaftaran per IP/jam di 3.2; tambah batas per nomor (5 percobaan daftar/hari) untuk mencegah pemakaian nomor korban berulang.
7. **Jangan ubah `Customer::normalizePhone()`** (dipakai checkout dan fulfillment). Buat kelas baru (mis. `App\Support\Phone\RegistrationPhone`) yang memanggil libphonenumber lalu menghasilkan string yang **sama formatnya** dengan data lama. Pemakaian di `AuthController::register` dan `DashboardController::updateProfile` saja.

**Keterbatasan (harus ditulis jelas ke pemilik):**
- Validasi format/jenis seluler **tidak membuktikan** nomor aktif, tidak membuktikan milik user, dan metadata prefiks operator hanya sebaru versi pustaka (perlu `composer update` berkala).
- Tanpa OTP, siapa pun bisa memakai nomor orang lain. Karena nomor tidak dipakai sebagai kredensial pengiriman pesanan, risiko utamanya adalah **pendudukan nomor** (korban tidak bisa mendaftar dengan nomornya sendiri). Mitigasi pada 3.5.
- Opsi pemeriksaan kepemilikan **tanpa SMS** untuk fase lanjut (tidak diwajibkan): tautan `wa.me` berisi kode yang dikirim user ke WhatsApp ALIGO dan dicocokkan lewat webhook WhatsApp Business (butuh integrasi tambahan; di luar cakupan sekarang).

### 3.5 Akun tak terverifikasi, "pendudukan" email/nomor, dan akun lama

- **Pendudukan (squatting):** karena `email`, `phone`, dan `username` unik, penyerang bisa mendaftarkan email/nomor korban dan menghalangi korban mendaftar. Mitigasi: **akun belum terverifikasi dan tanpa transaksi** yang lebih tua dari **24 jam** dianggap kedaluwarsa. Pendaftaran baru dengan email/nomor yang sama **menggantikan** akun kedaluwarsa itu. Perintah terjadwal harian `customers:purge-unverified` menghapus permanen (bukan soft delete) akun sejenis berumur >3 hari, karena indeks unik juga mencakup baris yang soft-deleted (kode sekarang memang memeriksa `withTrashed()` untuk nomor).
- **Akun lama (legacy):** kolom baru `email_verified_at` akan `NULL` untuk semua akun yang ada. Rekomendasi: **wajibkan verifikasi pada login berikutnya** (alur sama dengan akun baru), dengan jalur bantuan manual bila email lama salah/tidak aktif: admin dapat menandai terverifikasi atau mengganti email dari panel admin (`CustomerController`). Jalankan dulu `SELECT COUNT(*) FROM customers WHERE deleted_at IS NULL` di production untuk mengukur dampak (dump repo hanya memuat 1 akun contoh; jumlah sebenarnya belum diketahui). Alternatif yang lebih ringan: tandai terverifikasi otomatis akun yang sudah punya transaksi sukses, sisanya wajib verifikasi. Keputusan ini bersifat kebijakan (butuh persetujuan).
- **Akun buatan admin** (`CustomerController::store`): dianggap tepercaya, set `email_verified_at = now()` saat dibuat.
- **Ganti email di profil:** email baru **tidak** langsung menggantikan yang lama. Simpan sebagai permintaan (`purpose = email_change`), kirim OTP ke **email baru**, ganti hanya setelah kode benar (tetap perlu kata sandi saat ini seperti sekarang). Email lama menerima pemberitahuan perubahan.
- **Reset kata sandi sukses** membuktikan penguasaan email → tandai `email_verified_at` bila masih kosong (aman karena token dikirim ke email itu).

### 3.6 Email transaksional (kebutuhan layanan)

| Kebutuhan | Rekomendasi |
|---|---|
| Pengiriman | **Jangan bergantung pada `sendmail`** untuk OTP. Gunakan SMTP/API penyedia email transaksional (pilih satu: mis. Cloudflare Email Service, Amazon SES, Brevo, Mailgun, Postmark; pemilih adalah keputusan bisnis). |
| Autentikasi domain | Atur **SPF, DKIM, DMARC** untuk `aligo.id` agar masuk inbox Gmail/Outlook/Yahoo/iCloud (penyedia besar kini menolak/menyaring pengirim tanpa autentikasi). |
| Pengirim | Alamat khusus mis. `no-reply@aligo.id` (atau tetap `halo@aligo.id` bila balasan ingin diterima) dengan nama "ALIGO". |
| Sinkron vs antrean | **Kirim sinkron** (pola semua email lain) dengan batas waktu pendek dan `try/catch`, **kecuali** worker antrean terbukti berjalan di production (`QUEUE_CONNECTION=database` ada, worker tidak terdokumentasi). OTP yang tertunda di antrean tanpa worker = pengguna tidak bisa daftar. |
| Template | Tambah `emails/customer-email-otp.blade.php` mengikuti `emails/layouts` (merek ALIGO); isi: kode besar, masa berlaku 10 menit, peringatan "jangan bagikan kode", tanpa tautan masuk otomatis. |
| Pemantauan | Pantau bounce/kegagalan kirim; catat kegagalan (tanpa kode) agar gejala "OTP tidak sampai" bisa didiagnosis. |
| Kuota | Perkirakan: 1 email/pendaftaran + kirim ulang; batas per email/IP di 3.2 menjaga biaya. |

### 3.7 Model ancaman ringkas

| Ancaman | Mitigasi |
|---|---|
| Brute force kode | 5 percobaan/kode, kunci akun 30 menit, rate limit IP, kode hash + `hash_equals` |
| Email bombing ke korban | 5 kode/jam & 10/hari per email, cooldown bertahap, batas IP |
| Pendaftaran massal/bot | Batas 5/jam & 20/hari per IP; pertimbangkan Cloudflare Turnstile (skill tersedia) pada fase lanjut |
| Enumerasi akun | Respons generik di login/kirim ulang; pesan "sudah terdaftar" saat daftar tetap ada demi UX (dibatasi IP), keputusan pemilik |
| Pendudukan email/nomor | Kedaluwarsa akun tak terverifikasi 24 jam + purge terjadwal |
| Pembajakan sesi/fixation | `session()->regenerate()` setelah verifikasi; token CSRF tetap |
| Replay kode | `consumed_at` + satu kode aktif per akun/tujuan |
| Akun lama dengan email palsu | Wajib verifikasi saat login berikutnya + bantuan admin |
| Kebocoran lewat log | Kode tidak pernah dicatat |

---

## 4. Perkiraan perubahan (saat implementasi, setelah disetujui)

**Basis data (butuh persetujuan eksplisit):**
- Migrasi 1: `customers.email_verified_at` (timestamp, nullable) — dibungkus `Schema::hasColumn` karena skema asli tidak berasal dari migrasi.
- Migrasi 2: tabel `customer_email_verifications`.
- (Fase 2) Migrasi 3: `customers.email_canonical` + indeks.

**Paket Composer:** `propaganistas/laravel-phone`, `propaganistas/laravel-disposable-email`.

**Berkas baru (≈14):**
- `config/registration.php` (kebijakan email, daftar tepercaya, batas laju, masa berlaku).
- `app/Services/Auth/EmailOtpService.php` (buat/kirim/verifikasi, cooldown, penguncian).
- `app/Mail/CustomerEmailOtpMail.php` + `resources/views/emails/customer-email-otp.blade.php`.
- `app/Rules/RegistrationEmail.php` (sintaks, disposable, MX, kebijakan).
- `app/Support/Phone/RegistrationPhone.php`.
- `app/Http/Controllers/Store/EmailVerificationController.php`.
- `app/Http/Middleware/EnsureCustomerEmailVerified.php`.
- `app/Console/Commands/PurgeUnverifiedCustomers.php`.
- 2 migrasi, 2 view halaman verifikasi (UI; **butuh persetujuan desain**).
- Tes: `tests/Feature/Auth/…` baru dengan skema manual (karena migrasi SQLite sudah rusak sejak sebelum ini), tes unit untuk `EmailOtpService`, `RegistrationEmail`, `RegistrationPhone`.

**Berkas diubah (≈7):** `AuthController` (register/login mengikuti alur baru), `DashboardController::updateProfile` (ganti email via OTP, validasi nomor), `PasswordResetController` (tandai terverifikasi setelah reset), `Customer` (casts + helper `hasVerifiedEmail`), `routes/web.php` (rute verifikasi + throttle), `bootstrap/app.php` (daftarkan middleware ke grup `web`), `routes/console.php` (jadwal `disposable:update` dan purge), `CustomerController` admin (set terverifikasi saat dibuat + aksi tandai terverifikasi).

**Tidak diubah:** `CheckoutController`, `OrderService`, `PaymentService`, webhook, fulfillment, `Customer::normalizePhone()`, guest storefront, halaman login/daftar (UI) sampai desain disetujui.

## 5. Tahapan implementasi

| Tahap | Isi | Gerbang persetujuan |
|---|---|---|
| 0 | Keputusan kebijakan (3 pertanyaan di bawah) + penyedia email dipilih + DNS SPF/DKIM/DMARC | Pemilik |
| 1 | Kolom/tabel + `EmailOtpService` + mailable, **tanpa** mengubah alur (fitur dimatikan lewat konfigurasi `registration.otp_enabled=false`) | Migrasi |
| 2 | Validasi email & nomor baru (kelas + paket) dipasang di register/profil | — |
| 3 | Alur daftar/login memakai OTP (UI halaman kode) | Desain UI |
| 4 | Middleware `EnsureCustomerEmailVerified`, verifikasi akun lama, aksi admin | Kebijakan akun lama |
| 5 | Purge terjadwal, ganti email lewat OTP, reset password menandai terverifikasi | — |
| 6 | Staging penuh, uji beban ringan & email nyata, lalu aktifkan flag bertahap | — |

**Skenario uji utama:** OTP benar/salah/kedaluwarsa/habis percobaan/kirim ulang/cooldown/kunci akun; akun belum terverifikasi tidak punya sesi dan checkout-nya diperlakukan sebagai tamu; login akun lama memicu verifikasi; ganti email butuh OTP email baru; nomor: `0000000000`, `+1…`, `+65…`, 21 digit, urutan/pengulangan, contoh dummy, duplikat paralel; email: disposable, domain tanpa MX, alias Gmail, huruf besar; rate limit per email/IP; purge tidak menghapus akun bertransaksi; tidak ada regresi pada checkout/pembayaran/guest (tes paritas yang sudah ada tetap hijau).

## 6. Risiko dan trade-off

1. **Gesekan pendaftaran:** OTP menambah satu langkah; email yang tidak sampai = pengguna tertahan. Mitigasi: pengirim andal, cooldown yang jelas, bantuan WhatsApp/admin.
2. **Akun lama terkunci** bila emailnya salah/tak aktif. Mitigasi: jalur admin + komunikasi sebelum rilis; ukur jumlah akun dulu.
3. **Daftar tepercaya terlalu sempit** memblokir pengguna sah (mode `allowlist`); `hybrid` mengurangi risiko ini.
4. **Ketergantungan layanan email**: bila down, pendaftaran dan login akun belum terverifikasi terhenti (tamu tetap bisa checkout).
5. **Daftar disposable dari pihak ketiga** (pembaruan otomatis dari internet): jadwalkan dengan penanganan gagal-aman, simpan salinan terakhir, dan sediakan override manual.
6. **`email:dns`/pencarian MX** di jalur request dapat lambat: dibatasi 2 detik, di-cache, fail-open.
7. **Enumerasi** melalui pesan "sudah terdaftar" tetap ada demi kegunaan; keputusan pemilik.
8. **Kompatibilitas PHP/paket** belum diverifikasi terhadap versi PHP production; lakukan `composer require --dry-run` di staging.
9. **Tes:** skema `customers` tidak ada di migrasi dan migrasi SQLite sudah rusak; semua tes baru memakai skema manual.

## 7. Keputusan yang diperlukan

1. **Kebijakan domain email:** `hybrid` (disarankan), `allowlist`, atau `blocklist`? Dan konfirmasi daftar domain tepercaya awal.
2. **Akun lama:** wajib verifikasi pada login berikutnya (disarankan) atau otomatis terverifikasi bila sudah punya transaksi sukses?
3. **Nomor telepon:** hanya seluler Indonesia (disarankan) atau juga internasional?
4. **Penyedia email transaksional** dan alamat pengirim; apakah worker antrean sudah berjalan di production (menentukan sinkron vs antrean).
5. **Pesan "sudah terdaftar"** saat daftar: tetap spesifik (UX) atau generik (anti-enumerasi)?
6. **Persetujuan migrasi** (`email_verified_at`, tabel verifikasi) dan **desain halaman verifikasi** (UI) sebelum tahap 1 dan 3.
7. **Fase lanjut:** kanonisasi alias Gmail (`email_canonical`) dan Cloudflare Turnstile di form daftar: sekarang atau nanti?

---

Sumber verifikasi paket: [LaraPlugins — propaganistas/laravel-phone](https://laraplugins.io/plugins/propaganistas/laravel-phone), [Packagist — propaganistas/laravel-disposable-email](https://root.packagist.org/packages/propaganistas/laravel-disposable-email), [Laravel News — laravel-disposable-email](https://laravel-news.com/package/propaganistas-laravel-disposable-email).
