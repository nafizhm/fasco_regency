-- HAPUS PERMANEN ROSITA DWI LESTARI, termasuk customer dan transaksi terkait.
-- Export backup database hosting terlebih dahulu.
-- Jalankan SELURUH script pada satu koneksi. Jangan jalankan COMMIT jika ada error.
-- Memerlukan tabel modul sesuai database aplikasi lokal yang diperiksa 7 Desember 2026.
-- File lampiran fisik dan log aktivitas historis tetap tersimpan.

START TRANSACTION;

-- Jangan memakai ID lokal 65 secara langsung: ID hosting bisa berbeda.
-- Jika nama tidak ditemukan atau lebih dari satu, @rosita_id NULL dan tidak ada data dihapus.
SET @rosita_id = NULL;
SELECT IF(COUNT(*) = 1, MIN(id), NULL) INTO @rosita_id
FROM customer
WHERE UPPER(TRIM(nama_lengkap)) = 'ROSITA DWI LESTARI';

-- UPDATE tanpa mengubah nilai memperoleh kunci baris selama transaksi.
-- Tidak memakai SELECT FOR UPDATE yang diubah pagination phpMyAdmin.
UPDATE customer SET id = id WHERE id = @rosita_id;

-- Hapus alokasi dan rincian sebelum transaksi induknya.
DELETE a FROM piutang_cicilan_alokasi a
LEFT JOIN piutang_cicilan c ON c.id = a.id_cicilan
LEFT JOIN pemasukan p ON p.id = a.id_pemasukan
WHERE c.id_customer = @rosita_id OR p.id_customer = @rosita_id;

DELETE r FROM pemasukan_retensi r
JOIN pemasukan p ON p.id = r.id_pemasukan
WHERE p.id_customer = @rosita_id;

DELETE e FROM pengeluaran e
LEFT JOIN piutang p ON p.id = e.id_piutang
LEFT JOIN pembelian_cancel b ON b.id = e.id_pembelian_cancel
WHERE p.id_customer = @rosita_id OR b.id_customer = @rosita_id;

DELETE FROM pemasukan WHERE id_customer = @rosita_id;
DELETE FROM piutang_cicilan WHERE id_customer = @rosita_id;
DELETE FROM piutang WHERE id_customer = @rosita_id;
DELETE FROM pembelian_cancel WHERE id_customer = @rosita_id;
DELETE FROM pindah_unit WHERE id_customer = @rosita_id;

DELETE s FROM wawancara_sp3k s
JOIN wawancara w ON w.id = s.id_wawancara
WHERE w.id_customer = @rosita_id;

DELETE FROM detail_akad WHERE id_customer = @rosita_id;
DELETE FROM rekap_akad WHERE id_customer = @rosita_id;
DELETE FROM wawancara WHERE id_customer = @rosita_id;
DELETE FROM upload_file WHERE id_customer = @rosita_id;
DELETE FROM persyaratan_legal WHERE id_customer = @rosita_id;
DELETE FROM balik_nama WHERE id_customer = @rosita_id;
DELETE FROM bast WHERE id_customer = @rosita_id;
DELETE FROM customer_tempo WHERE id_customer = @rosita_id;
DELETE FROM invoice WHERE id_customer = @rosita_id;
DELETE FROM ppjb WHERE id_customer = @rosita_id;
DELETE FROM sppr WHERE id_customer = @rosita_id;
DELETE FROM spr WHERE id_customer = @rosita_id;

-- Hanya lepas hubungan unit, jangan hapus master kavling/cluster.
UPDATE kavling_peta SET id_customer = NULL WHERE id_customer = @rosita_id;
DELETE FROM customer WHERE id = @rosita_id
AND UPPER(TRIM(nama_lengkap)) = 'ROSITA DWI LESTARI';

SELECT @rosita_id AS id_target,
    (SELECT COUNT(*) FROM customer WHERE id = @rosita_id) AS sisa_customer,
    (SELECT COUNT(*) FROM pemasukan WHERE id_customer = @rosita_id) AS sisa_pemasukan,
    (SELECT COUNT(*) FROM piutang WHERE id_customer = @rosita_id) AS sisa_piutang;

-- Mode awal: pemeriksaan dengan rollback, semua perubahan dibatalkan.
-- Jika seluruh perintah berhasil dan target benar, ganti ROLLBACK di bawah
-- menjadi COMMIT lalu jalankan ulang SELURUH script untuk menghapus permanen.
ROLLBACK;
