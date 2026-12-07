-- Jatuh tempo pembangunan per unit. Aman dijalankan ulang.
SET @construction_due_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kavling_peta'
       AND COLUMN_NAME = 'construction_due_date') = 0,
    'ALTER TABLE `kavling_peta` ADD COLUMN `construction_due_date` DATE NULL',
    'SELECT 1'
);
PREPARE construction_due_stmt FROM @construction_due_sql;
EXECUTE construction_due_stmt;
DEALLOCATE PREPARE construction_due_stmt;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_07_010000_add_construction_due_date_to_kavling_peta',
       (SELECT COALESCE(MAX(m.batch), 0) + 1 FROM `migrations` m)
WHERE NOT EXISTS (
    SELECT 1 FROM `migrations`
    WHERE `migration` = '2026_12_07_010000_add_construction_due_date_to_kavling_peta'
);
