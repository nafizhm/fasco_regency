-- 21 Desember 2026 - Salin nama bank rekap ke master Bank KPR.
-- Jalankan sebelum memakai form rekap baru. Aman dijalankan ulang.
-- Nama dibandingkan tanpa membedakan huruf besar/kecil dan spasi tepi.
INSERT INTO `bank_kpr` (`nama`)
SELECT DISTINCT UPPER(TRIM(r.`bank`))
FROM `rekap_kpr` r
WHERE r.`bank` IS NOT NULL
  AND TRIM(r.`bank`) <> ''
  AND NOT EXISTS (
      SELECT 1 FROM `bank_kpr` b
      WHERE UPPER(TRIM(b.`nama`)) = UPPER(TRIM(r.`bank`))
  );

