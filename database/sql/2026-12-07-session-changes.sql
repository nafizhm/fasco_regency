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
