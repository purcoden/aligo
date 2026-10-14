# Identitas Pelanggan ALIGO

## Model
- **Terdaftar**: baris `customers` (deleted_at NULL). **Dihapus**: soft delete; transaksinya tetap menunjuk `customer_id`.
- **Tamu**: pasangan (email, nomor) ternormalisasi pada `vip_transactions.customer_id IS NULL`. Tamu **tidak** disimpan sebagai baris `customers`, jadi checkout berulang tidak bisa menggandakan profil dan tidak ada race condition pembuatan profil.
- **Perlu Ditinjau**: email atau nomor sama dipakai lebih dari satu identitas. Hanya penanda; tidak ada penggabungan otomatis.
- Normalisasi: email huruf kecil + trim (`Customer::normalizeEmail`, juga mutator `email`); nomor `Customer::normalizePhone` (62xxx).
- Total pembayaran = `SUM(sell_price)` transaksi `paid`/`manual` (sama dengan dashboard admin).

## Aturan
1. Checkout tamu: `CheckoutIdentityResolver` menyimpan `identity_flag` (`matched_registered` / `conflict`) + `matched_customer_id` pada pesanan. `customer_id` tetap NULL.
2. Riwayat tamu ditautkan otomatis **hanya** saat email akun terbukti dimiliki (`markEmailAsVerified`: OTP, reset sandi, dibuat admin) dan hanya untuk transaksi dengan email yang sama persis dan `customer_id` masih NULL. Nomor saja tidak pernah cukup.
3. Admin (Customer → Detail): tautkan identitas tamu ke akun, atau gabungkan dua akun. Wajib berbagi minimal satu kontak. Gabung = pindah `customer_id`, akun sumber di-soft-delete. Tidak ada transaksi/pembayaran/invoice yang dihapus.

## Migration (satu, aman, tanpa backfill)
`2026_10_16_000100_add_identity_matching_to_vip_transactions_table`: kolom nullable `identity_flag`, `matched_customer_id`; indeks `customer_email`, `customer_phone`, `customer_id` (hanya bila belum ada). Tanpa unique constraint baru.

## Deploy (setelah disetujui; JANGAN dijalankan otomatis)
```bash
# 1. backup
mysqldump --single-transaction -u USER -p DB vip_transactions customers > backup_$(date +%F_%H%M).sql
# 2. deploy
cd /path/aligo && git pull origin main && composer install --no-dev -o
php artisan migrate --pretend      # tinjau SQL dulu
php artisan migrate --force
php artisan optimize:clear
```

## Rollback
- Kode: `git revert <hash>`; migration: `php artisan migrate:rollback --step=1` (hanya membuang kolom/indeks, transaksi aman).
- Tautan riwayat / penggabungan: setiap perpindahan dicatat di `storage/logs` (`customers: riwayat tamu ditautkan` / `akun digabung`, berisi `transaction_ids`). Kembalikan dengan `UPDATE vip_transactions SET customer_id = <lama/NULL> WHERE id IN (...)`; akun sumber merge dipulihkan via `UPDATE customers SET deleted_at = NULL WHERE id = ...`.
