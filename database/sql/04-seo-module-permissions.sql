-- Modul "SEO" (download sitemap.xml & robots.txt) — pola sama dengan
-- 03-payment-module-permissions.sql. Aman dijalankan berulang.

INSERT INTO `modules` (`name`, `slug`, `created_at`, `updated_at`)
SELECT 'SEO', 'seo', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `modules` WHERE `slug` = 'seo');

INSERT INTO `role_permissions` (`role_id`, `module_id`, `can_view`, `can_create`, `can_edit`, `can_delete`, `created_at`, `updated_at`)
SELECT r.id, m.id, 1, 1, 1, 1, NOW(), NOW()
FROM `roles` r
CROSS JOIN `modules` m
WHERE r.name = 'Administrator'
  AND m.slug = 'seo'
  AND NOT EXISTS (
      SELECT 1 FROM `role_permissions` rp
      WHERE rp.role_id = r.id AND rp.module_id = m.id
  );
