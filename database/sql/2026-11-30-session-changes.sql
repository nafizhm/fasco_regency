-- Paket seluruh perubahan SQL sesi 30 November 2026.
-- Prasyarat: tabel Invoice IPL dan modul piutang/pembayaran sebelumnya sudah tersedia.
-- Berisi bukti bayar/status/keterangan IPL, jadwal cicilan, dan data awal tiga customer.
-- Perubahan tampilan serta hak status Pengajuan Tagihan diterapkan melalui kode, tanpa SQL.
-- Jalankan paket ini ATAU paket kumulatif 20 November sesuai baseline hosting.

-- 30 November 2026: bukti bayar per pembayaran Invoice IPL.
SET @ipl_bukti_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'invoice_ipl_pembayaran' AND COLUMN_NAME = 'bukti_bayar') = 0,
 'ALTER TABLE `invoice_ipl_pembayaran` ADD COLUMN `bukti_bayar` VARCHAR(255) NULL', 'SELECT 1');
PREPARE ipl_bukti_stmt FROM @ipl_bukti_sql;
EXECUTE ipl_bukti_stmt;
DEALLOCATE PREPARE ipl_bukti_stmt;
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_11_30_000000_add_bukti_bayar_to_invoice_ipl_pembayaran', (SELECT COALESCE(MAX(m.batch), 0) + 1 FROM `migrations` m)
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_30_000000_add_bukti_bayar_to_invoice_ipl_pembayaran');

-- 30 November 2026: status manual Invoice IPL.
SET @ipl_status_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'invoice_ipl' AND COLUMN_NAME = 'status_ipl') = 0,
 'ALTER TABLE `invoice_ipl` ADD COLUMN `status_ipl` VARCHAR(50) NOT NULL DEFAULT ''Lancar''', 'SELECT 1');
PREPARE ipl_status_stmt FROM @ipl_status_sql;
EXECUTE ipl_status_stmt;
DEALLOCATE PREPARE ipl_status_stmt;
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_11_30_010000_add_status_ipl_to_invoice_ipl', (SELECT COALESCE(MAX(m.batch), 0) + 1 FROM `migrations` m)
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_30_010000_add_status_ipl_to_invoice_ipl');

-- 30 November 2026: keterangan manual Invoice IPL.
SET @ipl_keterangan_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'invoice_ipl' AND COLUMN_NAME = 'keterangan') = 0,
 'ALTER TABLE `invoice_ipl` ADD COLUMN `keterangan` TEXT NULL', 'SELECT 1');
PREPARE ipl_keterangan_stmt FROM @ipl_keterangan_sql;
EXECUTE ipl_keterangan_stmt;
DEALLOCATE PREPARE ipl_keterangan_stmt;
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_11_30_020000_add_keterangan_to_invoice_ipl', (SELECT COALESCE(MAX(m.batch), 0) + 1 FROM `migrations` m)
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_30_020000_add_keterangan_to_invoice_ipl');
-- Jadwal cicilan dan alokasi pembayaran piutang customer (30 November 2026).
-- Deploy kode bersama SQL ini. Tidak mengubah saldo atau transaksi pembayaran lama.
CREATE TABLE IF NOT EXISTS `piutang_cicilan` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `id_customer` BIGINT UNSIGNED NOT NULL,
  `jatuh_tempo` DATE NOT NULL,
  `nominal` BIGINT UNSIGNED NOT NULL,
  `keterangan` VARCHAR(255) NULL,
  KEY `piutang_cicilan_id_customer_index` (`id_customer`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `piutang_cicilan_alokasi` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `id_cicilan` BIGINT UNSIGNED NOT NULL,
  `id_pemasukan` BIGINT UNSIGNED NOT NULL,
  `nominal` BIGINT UNSIGNED NOT NULL,
  KEY `piutang_cicilan_alokasi_id_pemasukan_index` (`id_pemasukan`),
  UNIQUE KEY `piutang_cicilan_alokasi_id_cicilan_id_pemasukan_unique` (`id_cicilan`, `id_pemasukan`),
  CONSTRAINT `piutang_cicilan_alokasi_id_cicilan_foreign` FOREIGN KEY (`id_cicilan`) REFERENCES `piutang_cicilan` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_11_30_030000_create_piutang_cicilan', (SELECT COALESCE(MAX(m.batch), 0) + 1 FROM `migrations` m)
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_30_030000_create_piutang_cicilan');
-- Setelah impor: Pembayaran > customer > Jadwal Cicilan & Alokasi Pembayaran.
-- Isi jadwal sesuai kesepakatan dan alokasikan pembayaran lama/baru ke periodenya.
-- Tanpa jadwal, dashboard tetap memakai tanggal jatuh tempo customer lama.
-- Data cicilan berdasarkan konfirmasi pengguna 30 November 2026.
-- Jalankan setelah 2026-11-30-piutang-cicilan.sql. Aman diulang, tidak menimpa jadwal.
-- Hanya diterapkan jika saldo dan pembayaran sesuai snapshot yang telah diperiksa.
START TRANSACTION;

-- SUPRIYADI
SET @cicilan_customer = (SELECT id FROM customer WHERE nama_lengkap = 'SUPRIYADI' AND stt_arsip = 0 LIMIT 1);
SELECT id FROM customer WHERE id = @cicilan_customer FOR UPDATE;
SET @cicilan_payment = (SELECT id FROM pemasukan WHERE id_customer = @cicilan_customer AND tanggal = '2026-11-25' AND nominal = 5700000 AND keterangan LIKE 'Dp %' ORDER BY id DESC LIMIT 1);
SET @cicilan_balance = (SELECT COALESCE(SUM(nominal),0) FROM piutang WHERE id_customer = @cicilan_customer AND (jenis_piutang IS NULL OR jenis_piutang <> 'bank')) - (SELECT COALESCE(SUM(nominal),0) FROM pemasukan WHERE id_customer = @cicilan_customer AND id_kategori_transaksi NOT IN (SELECT id FROM kategori_transaksi WHERE kategori = 'Pencairan KPR') AND (keterangan IS NULL OR keterangan NOT LIKE 'Biaya ganti nama%'));
SET @cicilan_apply = (@cicilan_customer IS NOT NULL AND @cicilan_payment IS NOT NULL AND @cicilan_balance = 23350000 AND NOT EXISTS (SELECT 1 FROM piutang_cicilan WHERE id_customer = @cicilan_customer));
INSERT INTO piutang_cicilan (id_customer, jatuh_tempo, nominal, keterangan)
SELECT @cicilan_customer, '2026-11-30', 5700000, 'Cicilan November 2026' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2026-12-30', 5700000, 'Cicilan 12/2026' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2027-01-30', 5700000, 'Cicilan 01/2027' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2027-02-28', 5700000, 'Cicilan 02/2027' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2027-03-30', 5700000, 'Cicilan 03/2027' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2027-04-30', 550000, 'Cicilan 04/2027' WHERE @cicilan_apply = 1;
INSERT INTO piutang_cicilan_alokasi (id_cicilan, id_pemasukan, nominal)
SELECT id, @cicilan_payment, 5700000 FROM piutang_cicilan WHERE id_customer = @cicilan_customer AND jatuh_tempo = '2026-11-30' AND @cicilan_apply = 1;
SELECT 'SUPRIYADI' AS customer, IF(@cicilan_apply = 1, 'Jadwal dibuat', 'Dilewati: jadwal sudah ada atau saldo/pembayaran berbeda') AS hasil;

-- ADEN ROYYAN TAHTA
SET @cicilan_customer = (SELECT id FROM customer WHERE nama_lengkap = 'ADEN ROYYAN TAHTA' AND stt_arsip = 0 LIMIT 1);
SELECT id FROM customer WHERE id = @cicilan_customer FOR UPDATE;
SET @cicilan_payment = (SELECT id FROM pemasukan WHERE id_customer = @cicilan_customer AND tanggal = '2026-11-24' AND nominal = 20000000 AND keterangan LIKE 'Dp %' ORDER BY id DESC LIMIT 1);
SET @cicilan_balance = (SELECT COALESCE(SUM(nominal),0) FROM piutang WHERE id_customer = @cicilan_customer AND (jenis_piutang IS NULL OR jenis_piutang <> 'bank')) - (SELECT COALESCE(SUM(nominal),0) FROM pemasukan WHERE id_customer = @cicilan_customer AND id_kategori_transaksi NOT IN (SELECT id FROM kategori_transaksi WHERE kategori = 'Pencairan KPR') AND (keterangan IS NULL OR keterangan NOT LIKE 'Biaya ganti nama%'));
SET @cicilan_apply = (@cicilan_customer IS NOT NULL AND @cicilan_payment IS NOT NULL AND @cicilan_balance = 59000000 AND NOT EXISTS (SELECT 1 FROM piutang_cicilan WHERE id_customer = @cicilan_customer));
INSERT INTO piutang_cicilan (id_customer, jatuh_tempo, nominal, keterangan)
SELECT @cicilan_customer, '2026-11-27', 20000000, 'Cicilan November 2026' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2026-12-27', 20000000, 'Cicilan 12/2026' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2027-01-27', 20000000, 'Cicilan 01/2027' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2027-02-27', 19000000, 'Cicilan 02/2027' WHERE @cicilan_apply = 1;
INSERT INTO piutang_cicilan_alokasi (id_cicilan, id_pemasukan, nominal)
SELECT id, @cicilan_payment, 20000000 FROM piutang_cicilan WHERE id_customer = @cicilan_customer AND jatuh_tempo = '2026-11-27' AND @cicilan_apply = 1;
SELECT 'ADEN ROYYAN TAHTA' AS customer, IF(@cicilan_apply = 1, 'Jadwal dibuat', 'Dilewati: jadwal sudah ada atau saldo/pembayaran berbeda') AS hasil;

-- MARIA ELISABETH
SET @cicilan_customer = (SELECT id FROM customer WHERE nama_lengkap = 'MARIA ELISABETH' AND stt_arsip = 0 LIMIT 1);
SELECT id FROM customer WHERE id = @cicilan_customer FOR UPDATE;
SET @cicilan_payment = (SELECT id FROM pemasukan WHERE id_customer = @cicilan_customer AND tanggal = '2026-11-27' AND nominal = 1000000 AND keterangan LIKE 'Dp %' ORDER BY id DESC LIMIT 1);
SET @cicilan_balance = (SELECT COALESCE(SUM(nominal),0) FROM piutang WHERE id_customer = @cicilan_customer AND (jenis_piutang IS NULL OR jenis_piutang <> 'bank')) - (SELECT COALESCE(SUM(nominal),0) FROM pemasukan WHERE id_customer = @cicilan_customer AND id_kategori_transaksi NOT IN (SELECT id FROM kategori_transaksi WHERE kategori = 'Pencairan KPR') AND (keterangan IS NULL OR keterangan NOT LIKE 'Biaya ganti nama%'));
SET @cicilan_apply = (@cicilan_customer IS NOT NULL AND @cicilan_payment IS NOT NULL AND @cicilan_balance = 35854969 AND NOT EXISTS (SELECT 1 FROM piutang_cicilan WHERE id_customer = @cicilan_customer));
INSERT INTO piutang_cicilan (id_customer, jatuh_tempo, nominal, keterangan)
SELECT @cicilan_customer, '2026-11-30', 1000000, 'Cicilan November 2026' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2026-12-30', 1000000, 'Cicilan 12/2026' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2027-01-30', 1000000, 'Cicilan 01/2027' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2027-02-28', 1000000, 'Cicilan 02/2027' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2027-03-30', 1000000, 'Cicilan 03/2027' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2027-04-30', 1000000, 'Cicilan 04/2027' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2027-05-30', 1000000, 'Cicilan 05/2027' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2027-06-30', 1000000, 'Cicilan 06/2027' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2027-07-30', 1000000, 'Cicilan 07/2027' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2027-08-30', 1000000, 'Cicilan 08/2027' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2027-09-30', 1000000, 'Cicilan 09/2027' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2027-10-30', 1000000, 'Cicilan 10/2027' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2027-11-30', 1000000, 'Cicilan 11/2027' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2027-12-30', 1000000, 'Cicilan 12/2027' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2028-01-30', 1000000, 'Cicilan 01/2028' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2028-02-29', 1000000, 'Cicilan 02/2028' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2028-03-30', 1000000, 'Cicilan 03/2028' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2028-04-30', 1000000, 'Cicilan 04/2028' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2028-05-30', 1000000, 'Cicilan 05/2028' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2028-06-30', 1000000, 'Cicilan 06/2028' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2028-07-30', 1000000, 'Cicilan 07/2028' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2028-08-30', 1000000, 'Cicilan 08/2028' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2028-09-30', 1000000, 'Cicilan 09/2028' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2028-10-30', 1000000, 'Cicilan 10/2028' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2028-11-30', 1000000, 'Cicilan 11/2028' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2028-12-30', 1000000, 'Cicilan 12/2028' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2029-01-30', 1000000, 'Cicilan 01/2029' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2029-02-28', 1000000, 'Cicilan 02/2029' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2029-03-30', 1000000, 'Cicilan 03/2029' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2029-04-30', 1000000, 'Cicilan 04/2029' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2029-05-30', 1000000, 'Cicilan 05/2029' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2029-06-30', 1000000, 'Cicilan 06/2029' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2029-07-30', 1000000, 'Cicilan 07/2029' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2029-08-30', 1000000, 'Cicilan 08/2029' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2029-09-30', 1000000, 'Cicilan 09/2029' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2029-10-30', 1000000, 'Cicilan 10/2029' WHERE @cicilan_apply = 1
UNION ALL
SELECT @cicilan_customer, '2029-11-30', 854969, 'Cicilan 11/2029' WHERE @cicilan_apply = 1;
INSERT INTO piutang_cicilan_alokasi (id_cicilan, id_pemasukan, nominal)
SELECT id, @cicilan_payment, 1000000 FROM piutang_cicilan WHERE id_customer = @cicilan_customer AND jatuh_tempo = '2026-11-30' AND @cicilan_apply = 1;
SELECT 'MARIA ELISABETH' AS customer, IF(@cicilan_apply = 1, 'Jadwal dibuat', 'Dilewati: jadwal sudah ada atau saldo/pembayaran berbeda') AS hasil;
COMMIT;


-- Penyempurnaan Periode Cicilan pada form/riwayat Pembayaran memakai tabel cicilan/alokasi di atas.
-- Bulan/tahun mengikuti jatuh tempo; tidak ada kolom tambahan. Deploy kode bersama SQL.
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
