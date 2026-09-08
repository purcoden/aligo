-- ============================================================
-- Modul "Transfer Manual" (CRUD rekening) & "Pengaturan Pembayaran"
-- (biaya layanan per kanal) — daftarkan modul + beri akses penuh ke role
-- Administrator, mengikuti pola persis 01-articles-module-permissions.sql.
--
-- id KOLOM MODULES SENGAJA TIDAK DITULIS (auto-increment) — lihat alasan
-- lengkap di 01-articles-module-permissions.sql. role_permissions.module_id
-- memakai subquery ke slug, bukan angka tebakan.
--
-- Aman dijalankan berulang: semua INSERT dijaga NOT EXISTS.
-- ============================================================

INSERT INTO `modules` (`name`, `slug`, `created_at`, `updated_at`)
SELECT 'Transfer Manual', 'manual-transfer', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `modules` WHERE `slug` = 'manual-transfer');

INSERT INTO `modules` (`name`, `slug`, `created_at`, `updated_at`)
SELECT 'Pengaturan Pembayaran', 'payment-settings', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `modules` WHERE `slug` = 'payment-settings');

INSERT INTO `role_permissions` (`role_id`, `module_id`, `can_view`, `can_create`, `can_edit`, `can_delete`, `created_at`, `updated_at`)
SELECT r.id, m.id, 1, 1, 1, 1, NOW(), NOW()
FROM `roles` r
CROSS JOIN `modules` m
WHERE r.name = 'Administrator'
  AND m.slug IN ('manual-transfer', 'payment-settings')
  AND NOT EXISTS (
      SELECT 1 FROM `role_permissions` rp
      WHERE rp.role_id = r.id AND rp.module_id = m.id
  );
