-- Paket perubahan SQL mulai sesi fitur upload bukti pelunasan barang masuk,
-- 7 Desember 2026. Tambahkan perubahan SQL sesi berikutnya di file ini.
--
-- 1. Upload bukti pelunasan untuk barang masuk berstatus Lunas.
-- Tidak ada ALTER/CREATE/UPDATE data deployment untuk fitur ini.
-- Memakai tabel barang_masuk_lampiran dan kolom jenis_lampiran VARCHAR(30)
-- yang sudah tersedia dari migrasi 2026_11_10_030000.
-- Kategori 'pelunasan' disimpan oleh aplikasi saat user mengupload bukti.
-- File berada di public/assets/barang-masuk/lampiran (folder harus writable).
--
-- Paket ini tidak mencakup script penghapusan data Rosita.

-- 2. Cetak Excel pada detail barang masuk, di sebelah Cetak Nota PDF.
-- Memakai PhpSpreadsheet yang sudah tersedia. Tidak ada perubahan SQL.

-- 3. Absen Tukang: tambahan kode PL (Proyek Lain).
-- PL hanya keterangan, tidak menambah jumlah masuk/gaji sesuai konfirmasi user.
-- Disimpan dalam JSON kolom hari yang sudah ada. Tidak ada perubahan SQL.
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

