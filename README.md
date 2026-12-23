# ALIGO — Local Development Guide

Panduan singkat untuk menjalankan project **ALIGO** di lingkungan development lokal (Windows + XAMPP).

## 1. Persiapan Environment (`.env.local`)

ALIGO mendukung file `.env.local` secara otomatis melalui `bootstrap/app.php`:
- Jika `.env.local` tersedia dan `.env` tidak ada, Laravel otomatis memuat `.env.local`.
- Jika `.env` tersedia (misalnya di production), Laravel tetap menggunakan `.env` standar tanpa perubahan perilaku.

Langkah setup lokal:
1. Salin `.env.example` menjadi `.env.local`.
2. Generate `APP_KEY` lokal dengan `php artisan key:generate`.
3. Pastikan pengaturan lokal aktif:
   ```env
   APP_ENV=local
   APP_DEBUG=true
   APP_URL=http://127.0.0.1:8000
   ```

## 2. Database Lokal (XAMPP MySQL)

1. Nyalakan **MySQL** di XAMPP Control Panel (`127.0.0.1:3306`).
2. Pastikan database lokal `aligo_local` tersedia.
3. Konfigurasi di `.env.local`:
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=aligo_local
   DB_USERNAME=root
   DB_PASSWORD=
   ```
4. Jalankan migrasi:
   ```bash
   php artisan migrate
   ```

## 3. Menjalankan Aplikasi & Build Asset

```bash
php artisan serve --host=127.0.0.1 --port=8000
npm run build
php artisan test
```

## 4. Aturan Keamanan Environment

- **`.env.local`** adalah konfigurasi lokal dan **tidak boleh masuk Git** (sudah dilindungi `.gitignore`).
- **`.env.production`** (jika disimpan secara lokal) hanya sebagai arsip/referensi lokal yang terisolasi — **jangan pernah dibagikan, dimuat ke development lokal, atau di-commit ke Git**.
- Gunakan selalu credential lokal/sandbox untuk development; jangan gunakan API key production.
