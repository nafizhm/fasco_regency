-- 30 November 2026: periode penjualan siteplan sebagai sumber grafik bulanan/tahunan.
SET @sales_month_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kavling_peta' AND COLUMN_NAME = 'bulan_penjualan') = 0,
 'ALTER TABLE `kavling_peta` ADD COLUMN `bulan_penjualan` TINYINT UNSIGNED NULL', 'SELECT 1');
PREPARE sales_period_stmt FROM @sales_month_sql;
EXECUTE sales_period_stmt;
DEALLOCATE PREPARE sales_period_stmt;
SET @sales_year_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kavling_peta' AND COLUMN_NAME = 'tahun_penjualan') = 0,
 'ALTER TABLE `kavling_peta` ADD COLUMN `tahun_penjualan` SMALLINT UNSIGNED NULL', 'SELECT 1');
PREPARE sales_period_stmt FROM @sales_year_sql;
EXECUTE sales_period_stmt;
DEALLOCATE PREPARE sales_period_stmt;
SET @sales_index_sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kavling_peta' AND INDEX_NAME = 'kavling_sales_period_index') = 0,
 'ALTER TABLE `kavling_peta` ADD INDEX `kavling_sales_period_index` (`tahun_penjualan`, `bulan_penjualan`)', 'SELECT 1');
PREPARE sales_period_stmt FROM @sales_index_sql;
EXECUTE sales_period_stmt;
DEALLOCATE PREPARE sales_period_stmt;
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_11_30_040000_add_sales_period_to_kavling_peta', (SELECT COALESCE(MAX(m.batch), 0) + 1 FROM `migrations` m)
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_30_040000_add_sales_period_to_kavling_peta');
-- Isi bulan/tahun di Update Status Siteplan (user Safira). Tidak menebak periode data lama.
-- Ready tidak masuk grafik. Proses/Sold tanpa periode valid ditampilkan sebagai jumlah belum lengkap.
