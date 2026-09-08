-- ============================================================
-- Modul "Informasi & Berita" — daftarkan modul + beri akses penuh
-- ke role Administrator (id 5, satu-satunya role yang ada di dump ini).
--
-- id KOLOM MODULES SENGAJA TIDAK DITULIS (auto-increment): dump referensi
-- (aligo__1_.sql) menunjukkan id tertinggi 58, tapi database yang sedang
-- berjalan mungkin sudah punya baris lain di atas itu sejak dump diambil.
-- Menulis id secara eksplisit berisiko bentrok atau — lebih buruk —
-- menimpa modul lain yang kebetulan memakai id yang sama.
--
-- role_permissions.module_id memakai subquery ke slug 'articles', bukan
-- angka hasil tebakan, supaya SQL ini tetap benar berapa pun id yang
-- benar-benar didapat modul barunya.
--
-- Aman dijalankan berulang: kedua INSERT dijaga NOT EXISTS.
-- ============================================================

INSERT INTO `modules` (`name`, `slug`, `created_at`, `updated_at`)
SELECT 'Articles', 'articles', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `modules` WHERE `slug` = 'articles');

INSERT INTO `role_permissions` (`role_id`, `module_id`, `can_view`, `can_create`, `can_edit`, `can_delete`, `created_at`, `updated_at`)
SELECT r.id, m.id, 1, 1, 1, 1, NOW(), NOW()
FROM `roles` r
CROSS JOIN `modules` m
WHERE r.name = 'Administrator'
  AND m.slug = 'articles'
  AND NOT EXISTS (
      SELECT 1 FROM `role_permissions` rp
      WHERE rp.role_id = r.id AND rp.module_id = m.id
  );
