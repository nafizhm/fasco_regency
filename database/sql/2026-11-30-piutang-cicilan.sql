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
