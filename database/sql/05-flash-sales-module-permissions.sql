-- ============================================================
-- Modul "Flash Sale" — daftarkan modul + beri akses penuh ke role
-- Administrator. Pola sama dengan 01-articles-module-permissions.sql
-- (id modul tidak ditulis eksplisit; role_permissions memakai subquery
-- ke slug 'flash-sales'). Aman dijalankan berulang (NOT EXISTS).
--
-- Jalankan SETELAH `php artisan migrate` (tabel flash_sales &
-- flash_sale_items) dan sebelum membuka menu Flash Sale di admin.
-- ============================================================

INSERT INTO `modules` (`name`, `slug`, `created_at`, `updated_at`)
SELECT 'Flash Sales', 'flash-sales', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `modules` WHERE `slug` = 'flash-sales');

INSERT INTO `role_permissions` (`role_id`, `module_id`, `can_view`, `can_create`, `can_edit`, `can_delete`, `created_at`, `updated_at`)
SELECT r.id, m.id, 1, 1, 1, 1, NOW(), NOW()
FROM `roles` r
CROSS JOIN `modules` m
WHERE r.name = 'Administrator'
  AND m.slug = 'flash-sales'
  AND NOT EXISTS (
      SELECT 1 FROM `role_permissions` rp
      WHERE rp.role_id = r.id AND rp.module_id = m.id
  );
