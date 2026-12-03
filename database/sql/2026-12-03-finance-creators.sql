
-- 3 Desember 2026: pemilik input pemasukan/pengeluaran. Data tanpa log create tetap NULL.
SET @finance_creator_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pemasukan' AND COLUMN_NAME = 'created_by') = 0,
 'ALTER TABLE `pemasukan` ADD COLUMN `created_by` BIGINT UNSIGNED NULL, ADD INDEX `pemasukan_created_by_index` (`created_by`)', 'SELECT 1');
PREPARE finance_creator_stmt FROM @finance_creator_sql;
EXECUTE finance_creator_stmt;
DEALLOCATE PREPARE finance_creator_stmt;
UPDATE `pemasukan` p SET p.created_by = (
 SELECT l.id_user FROM log_aktivitas_pengguna l
 WHERE l.id_user > 0 AND SUBSTRING_INDEX(l.aktivitas, ' di menu ', -1) = CONCAT('Pemasukan melakukan create data dengan id ', p.id)
 ORDER BY l.id ASC LIMIT 1
) WHERE p.created_by IS NULL;
SET @finance_creator_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengeluaran' AND COLUMN_NAME = 'created_by') = 0,
 'ALTER TABLE `pengeluaran` ADD COLUMN `created_by` BIGINT UNSIGNED NULL, ADD INDEX `pengeluaran_created_by_index` (`created_by`)', 'SELECT 1');
PREPARE finance_creator_stmt FROM @finance_creator_sql;
EXECUTE finance_creator_stmt;
DEALLOCATE PREPARE finance_creator_stmt;
UPDATE `pengeluaran` p SET p.created_by = (
 SELECT l.id_user FROM log_aktivitas_pengguna l
 WHERE l.id_user > 0 AND SUBSTRING_INDEX(l.aktivitas, ' di menu ', -1) = CONCAT('Pengeluaran melakukan create data dengan id ', p.id)
 ORDER BY l.id ASC LIMIT 1
) WHERE p.created_by IS NULL;
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_03_000000_add_finance_creators', (SELECT COALESCE(MAX(m.batch), 0) + 1 FROM `migrations` m)
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_03_000000_add_finance_creators');
