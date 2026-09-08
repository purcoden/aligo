-- ============================================================
-- 3 artikel contoh untuk modul "Informasi & Berita".
--
-- Gambar sudah disertakan di arsip ini di
-- storage/app/public/articles/{uuid}.webp (+ thumb/ dan og/) — path yang
-- dirujuk di bawah cocok persis dengan penamaan yang dihasilkan
-- App\Services\ImageUploadService (UUID polos, tanpa prefiks tambahan).
-- Salin folder articles/ ke storage/app/public/articles/ di server sebelum
-- menjalankan SQL ini (lihat README-INFORMASI-BERITA.md untuk urutan
-- lengkapnya — gambar harus ada LEBIH DULU sebelum baris ini dijalankan,
-- supaya tidak ada kartu artikel yang tampil dengan gambar rusak).
--
-- created_by dibiarkan NULL: id user admin berbeda-beda tiap instalasi,
-- dan kolom ini nullable (ON DELETE SET NULL) — tidak ada MASALAH
-- fungsional kalau dikosongkan, cuma kolom "dibuat oleh" di panel admin
-- akan kosong untuk tiga baris ini.
--
-- Idempoten lewat slug: aman dijalankan ulang, tidak akan menduplikasi.
-- ============================================================

INSERT INTO `articles`
    (`title`, `slug`, `category`, `excerpt`, `body`, `image_path`, `image_thumb`,
     `meta_title`, `meta_description`, `og_image_path`,
     `priority`, `is_active`, `published_at`, `created_by`, `created_at`, `updated_at`)
SELECT * FROM (SELECT
    'Honor of Kings Kini Tersedia di ALIGO' AS title,
    'honor-of-kings-kini-tersedia-di-aligo' AS slug,
    'Katalog' AS category,
    'Top up Token langsung dengan ID dan server, proses rata-rata di bawah satu menit.' AS excerpt,
    '<p>Kabar baik untuk penggemar Honor of Kings — mulai hari ini, top up Token Honor of Kings sudah bisa dilakukan langsung dari ALIGO.</p><h3>Cara top up</h3><ul><li>Buka halaman produk Honor of Kings di katalog kami.</li><li>Masukkan User ID dan Server sesuai akun kamu.</li><li>Pilih nominal Token, lalu selesaikan pembayaran.</li></ul><p>Seperti layanan lain di ALIGO, proses top up berjalan otomatis begitu pembayaran dikonfirmasi — rata-rata selesai dalam waktu kurang dari satu menit.</p><blockquote>Pastikan User ID dan Server yang kamu masukkan sudah benar. Pesanan yang sudah diproses ke provider tidak dapat dibatalkan.</blockquote>' AS body,
    'articles/97acd133-c1ef-4f34-a634-bd67ad817e11.webp' AS image_path,
    'articles/thumb/97acd133-c1ef-4f34-a634-bd67ad817e11.webp' AS image_thumb,
    'Top Up Honor of Kings Termurah & Otomatis' AS meta_title,
    'Top up Token Honor of Kings di ALIGO — proses otomatis di bawah satu menit, harga bersaing, pembayaran lengkap.' AS meta_description,
    'articles/og/97acd133-c1ef-4f34-a634-bd67ad817e11.webp' AS og_image_path,
    1 AS priority,
    1 AS is_active,
    '2026-08-28 09:00:00' AS published_at,
    NULL AS created_by,
    '2026-08-28 09:00:00' AS created_at,
    '2026-08-28 09:00:00' AS updated_at
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM `articles` WHERE `slug` = 'honor-of-kings-kini-tersedia-di-aligo');

INSERT INTO `articles`
    (`title`, `slug`, `category`, `excerpt`, `body`, `image_path`, `image_thumb`,
     `meta_title`, `meta_description`, `og_image_path`,
     `priority`, `is_active`, `published_at`, `created_by`, `created_at`, `updated_at`)
SELECT * FROM (SELECT
    'QRIS Jadi Metode Default untuk Semua Nominal' AS title,
    'qris-jadi-metode-default-untuk-semua-nominal' AS slug,
    'Pembayaran' AS category,
    'Biaya layanan QRIS turun dan kini bisa dipakai mulai transaksi Rp 1.000.' AS excerpt,
    '<p>Kami memperbarui pengaturan metode pembayaran QRIS di ALIGO — mulai sekarang QRIS bisa dipakai untuk transaksi mulai dari Rp 1.000, tanpa batas minimum yang sebelumnya berlaku.</p><h3>Yang berubah</h3><ul><li>Batas minimum transaksi QRIS diturunkan dari Rp 10.000 menjadi Rp 1.000.</li><li>Biaya layanan QRIS lebih rendah dibanding sebelumnya.</li><li>QRIS tetap didukung semua e-wallet dan m-banking yang mendukung QRIS nasional.</li></ul><p>Metode pembayaran lain — virtual account bank, e-wallet langsung, dan gerai retail — tidak berubah dan tetap tersedia seperti biasa.</p>' AS body,
    'articles/cdea9e44-19e4-4eb4-82f4-f40d78c61d6f.webp' AS image_path,
    'articles/thumb/cdea9e44-19e4-4eb4-82f4-f40d78c61d6f.webp' AS image_thumb,
    'QRIS Kini Bisa untuk Transaksi Mulai Rp 1.000' AS meta_title,
    'Batas minimum QRIS di ALIGO turun jadi Rp 1.000 dengan biaya layanan lebih rendah. Top up game jadi makin fleksibel.' AS meta_description,
    'articles/og/cdea9e44-19e4-4eb4-82f4-f40d78c61d6f.webp' AS og_image_path,
    2 AS priority,
    1 AS is_active,
    '2026-08-21 10:00:00' AS published_at,
    NULL AS created_by,
    '2026-08-21 10:00:00' AS created_at,
    '2026-08-21 10:00:00' AS updated_at
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM `articles` WHERE `slug` = 'qris-jadi-metode-default-untuk-semua-nominal');

INSERT INTO `articles`
    (`title`, `slug`, `category`, `excerpt`, `body`, `image_path`, `image_thumb`,
     `meta_title`, `meta_description`, `og_image_path`,
     `priority`, `is_active`, `published_at`, `created_by`, `created_at`, `updated_at`)
SELECT * FROM (SELECT
    'Cek Transaksi Tanpa Perlu Login' AS title,
    'cek-transaksi-tanpa-perlu-login' AS slug,
    'Layanan' AS category,
    'Cukup masukkan nomor invoice untuk melihat status pesanan dan bukti top up.' AS excerpt,
    '<p>Halaman Cek Transaksi di ALIGO kini bisa diakses tanpa perlu login ke akun. Cukup masukkan nomor invoice yang kamu terima lewat email tagihan atau yang tertera di halaman pembayaran, dan status pesananmu langsung tampil.</p><h3>Yang bisa kamu lihat</h3><ul><li>Status pesanan terkini — menunggu pembayaran, diproses, sedang dikerjakan, atau selesai.</li><li>Detail layanan dan nominal yang dipesan.</li><li>Tanggal dan waktu transaksi.</li></ul><p>Kalau kamu sudah punya akun ALIGO, riwayat lengkap transaksimu tetap bisa dilihat lewat halaman dashboard setelah login.</p>' AS body,
    'articles/7f23bcde-df5c-46af-a283-9f13f037362b.webp' AS image_path,
    'articles/thumb/7f23bcde-df5c-46af-a283-9f13f037362b.webp' AS image_thumb,
    'Cek Status Pesanan Top Up Tanpa Login | ALIGO' AS meta_title,
    'Lacak status transaksi top up game di ALIGO hanya dengan nomor invoice — tidak perlu login.' AS meta_description,
    'articles/og/7f23bcde-df5c-46af-a283-9f13f037362b.webp' AS og_image_path,
    3 AS priority,
    1 AS is_active,
    '2026-08-14 08:30:00' AS published_at,
    NULL AS created_by,
    '2026-08-14 08:30:00' AS created_at,
    '2026-08-14 08:30:00' AS updated_at
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM `articles` WHERE `slug` = 'cek-transaksi-tanpa-perlu-login');
