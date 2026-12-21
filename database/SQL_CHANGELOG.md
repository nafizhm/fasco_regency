# Titik awal SQL berikutnya

## Sesi baru 20 November 2026

Permintaan pengguna: catat perubahan SQL mulai sesi ini. Paket sesi ini berada di `database/sql/2026-11-20-session-changes.sql`; tidak mengulang perubahan sesi sebelumnya.

1. Migrasi `2026_11_20_000000_add_biaya_kpr_to_detail_akad`: tambah `detail_akad.biaya_kpr` bertipe `DECIMAL(18,2) NULL` untuk isian Biaya KPR opsional pada tambah dan edit akad. Data lama tetap NULL.

Tambahkan perubahan SQL berikutnya pada sesi ini ke paket tersebut.

2. Migrasi `2026_11_20_010000_add_laporan_tukang_menu`: tambah submenu **Laporan Tukang** di bawah Tukang, route `laporan-tukang.index`, dengan hak lihat diwarisi dari Absen Tukang (fallback Data Tukang). Laporan mingguan dan bulanan memakai absensi, tarif historis, dan tambahan gaji yang sudah tersimpan; tidak menambah tabel transaksi. Periode bulanan berdasarkan tanggal Sabtu akhir pekan kerja sesuai pilihan pengguna. Preview dan PDF memakai data serta template tabel yang sama.

3. Migrasi `2026_11_20_020000_add_rekap_transaksi_menu`: tambah menu **Rekap Transaksi** tepat setelah SPK dengan menggeser urutan menu berikutnya; hak lihat diwarisi dari SPK. Filter tanggal awal–akhir inklusif, pilihan ringkasan per kategori atau detail seluruh transaksi, preview dan cetak PDF. Sumber: `pemasukan`, `pengeluaran`, `barang_masuk_pembayaran`, `spk_pembayaran`. Tidak menambah tabel transaksi. SQL deployment ditambahkan ke paket sesi ini.

4. Migrasi `2026_11_23_000000_create_fee_marketing` (23 November 2026): tambah tabel `fee_marketing` (nomor unik, tanggal, jumlah rupiah bulat, data JSON dalam LONGTEXT, timestamps), menu **Fee Marketing** setelah Pemasukan pada kelompok yang sama, serta hak lihat/tambah/edit/hapus yang diwarisi dari Pemasukan. Data JSON menyimpan kop, penerima, rincian fee per level, riwayat, rekening dan tanda tangan. Komisi dihitung persentase × harga deal; total fee = BLT + komisi; jumlah bukti = jumlah fee saat ini. Modul ini menyimpan bukti mandiri dan tidak otomatis membuat transaksi pengeluaran. SQL hosting yang dapat dijalankan ulang ditambahkan ke `database/sql/2026-11-20-session-changes.sql`.

5. Migrasi `2026_11_23_010000_move_fee_marketing_to_main_menu`: ubah `menu.id_parent` menjadi `0` untuk `fee-marketing.index` agar tampil sebagai menu utama. Data dan hak akses tetap. Query khusus tersedia di `database/sql/2026-11-23-fee-marketing-menu-utama.sql` dan juga ditambahkan ke paket SQL sesi.

6. Migrasi `2026_11_23_020000_add_delegated_to_to_work_priorities`: tambah `work_priorities.delegated_to VARCHAR(200) NULL` beserta indeks. Nilai NULL tetap menjadi Prioritas Pekerjaan; nama terisi menjadi Delegasi Pekerjaan. Dashboard menampilkan dua panel 50:50 pada desktop dan bertumpuk pada layar kecil, dengan tambah tugas dan pembaruan status masing-masing. SQL khusus hosting: `database/sql/2026-11-23-delegasi-pekerjaan.sql`, juga digabung ke paket SQL sesi. Prasyarat: tabel `work_priorities` dari fitur Prioritas Pekerjaan sudah tersedia.

## Catatan baseline sebelumnya

Permintaan pengguna pada 10 November 2026: SQL berikutnya harus dimulai dari penambahan jatuh tempo pembayaran Barang Masuk pada sesi ini.

Baseline sebelumnya: `UPDATE_GUDANG_2026_11_10.sql`, sampai migrasi `2026_11_10_030000_add_attachment_type_to_barang_masuk_lampiran`. Jangan masukkan ulang perubahan sebelum titik awal ini kecuali diminta pengguna.

Perubahan sejak titik awal:

1. Migrasi `2026_11_10_040000_add_jatuh_tempo_to_barang_masuk`: tambah `barang_masuk.jatuh_tempo` bertipe `DATE NULL`. Kolom opsional untuk tanggal jatuh tempo pembayaran supplier.
2. Migrasi `2026_11_10_050000_add_manual_work_type_to_barang_keluar_detail`: tambah `barang_keluar_detail.jenis_pekerjaan` bertipe `VARCHAR(255) NULL` untuk pekerjaan ketik manual. Unit kini diambil berdasarkan lokasi tanpa mewajibkan Setting Proyek.

Perubahan tampilan berikutnya (tanpa perubahan DB): jatuh tempo digabung ke Status dengan sisa hari/terlambat, urutan belum lunas berdasarkan jatuh tempo lalu lunas di bawah, tombol aksi berupa ikon dengan tooltip.

Pilihan Barang Keluar ditambah filter Cluster sebelum Lokasi Unit, memakai kolom `kavling_peta.nama_cluster` yang sudah ada. Tidak ada SQL tambahan untuk filter ini.

```sql
ALTER TABLE `barang_masuk` ADD COLUMN `jatuh_tempo` DATE NULL;
ALTER TABLE `barang_keluar_detail` ADD COLUMN `jenis_pekerjaan` VARCHAR(255) NULL;
```

Tambahkan perubahan DB berikutnya ke daftar ini agar paket SQL lanjutan lengkap. SQL di atas belum diberikan sebagai paket deployment kepada pengguna; migrasi lokal dijalankan saat implementasi fitur.

## 24 November 2026 - Purchase Order

Migrasi 2026_11_24_000000_rename_purchase_order_menu mengganti title menu pengajuan-pembelian.index menjadi Purchase Order. Route dan hak akses tetap. SQL hosting: database/sql/2026-11-24-purchase-order.sql, juga ditambahkan ke paket sesi 20 November. PDF memakai logo Logo Login seperti kwitansi serta area Order By, tanda tangan dan nama lengkap; tidak menambah kolom transaksi.

## 24 November 2026 - Tampilkan riwayat kwitansi

Migrasi `2026_11_24_010000_add_tampilkan_kwitansi_to_pemasukan` menambah `pemasukan.tampilkan_kwitansi` BOOLEAN NOT NULL DEFAULT 1. Centang Tampilkan pada tambah/edit pembayaran menentukan baris riwayat kwitansi beserta total riwayat. Data lama dan pembayaran baru default tampil; saldo transaksi dan jumlah utama kwitansi tetap menggunakan seluruh pembayaran. SQL deployment idempoten dicatat dalam paket sesi 20 November.


## 28 November 2026 - Pengajuan Tagihan

Migrasi `2026_11_28_000000_create_pengajuan_tagihan`: tabel header `pengajuan_tagihan` dan rincian `pengajuan_tagihan_detail`, nomor unik, tanggal, status (Draft/Diajukan/Disetujui/Ditolak/Dibayar), keterangan, tanggal nota maksimal, nama, uraian, nominal rupiah bulat untuk Fasco Regency/Tegalgondo/Ruko/Bedali/Lumajang, rekening serta lampiran privat per baris. Total dihitung dari rincian. Menu utama **Pengajuan Tagihan**, route `pengajuan-tagihan.index`, dengan akses lihat/tambah/edit/hapus untuk username `nita`. Tidak membuat transaksi pengeluaran otomatis.

SQL khusus sesi ini untuk hosting: `database/sql/2026-11-28-pengajuan-tagihan.sql`; juga ditambahkan ke paket `database/sql/2026-11-20-session-changes.sql`. Gunakan salah satu sesuai baseline hosting. SQL dapat dijalankan ulang dan mencatat migrasi. Setelah deploy kode dan SQL, login ulang sebagai nita untuk menyegarkan menu session. Lampiran disimpan pada disk local (`storage/app/private` sesuai konfigurasi aplikasi); tidak membutuhkan storage link publik.


Penyesuaian alur Pengajuan Tagihan (28 November 2026): tambah dan edit melalui modal, satu pengajuan memuat banyak baris tagihan. Validasi disajikan di modal tanpa menghilangkan isian/lampiran yang dipilih. Tidak ada perubahan struktur database atau SQL tambahan.

Penyesuaian form Pengajuan Tagihan: satu kali input/simpan satu tagihan, layout vertikal dengan label kiri dan isian kanan, tanpa tombol tambah baris di dalam form. Tambah tagihan berikutnya dari halaman detail pengajuan; edit satu tagihan mempertahankan tagihan lainnya. Tidak ada perubahan SQL.

Daftar Pengajuan Tagihan diperbarui menjadi DataTables satu baris per tagihan, seluruh kolom detail, filter status dan total mengikuti pencarian/filter. Aksi lampiran mendukung preview PDF/gambar; Word/Excel diunduh. Simpan kembali ke daftar, tanpa tombol Buka Pengajuan atau jumlah tagihan. Hapus pada daftar hanya menghapus tagihan terpilih (header dihapus jika tagihan terakhir). Tidak ada perubahan SQL.

Penyempurnaan daftar Pengajuan Tagihan: nomor dan tanggal pengajuan digabung satu kolom, tanggal nota maksimal tidak ditampilkan pada daftar, lampiran dibuka dalam modal (PDF/gambar) dengan tombol unduh. Indeks filter status dan total DataTables disesuaikan. Tidak ada perubahan SQL.

Cetak PDF Pengajuan Tagihan: tombol di samping Tambah Pengajuan, A4 landscape, seluruh baris hasil filter status/pencarian DataTables beserta urutannya (semua halaman), total hanya data tercetak. Endpoint POST pengajuan-tagihan.pdf memeriksa hak lihat. Tidak ada perubahan SQL.


## 28 November 2026 - Invoice IPL

Migrasi `2026_11_28_010000_create_invoice_ipl`: tabel `invoice_ipl` (nomor unik, nama penghuni, alamat rumah, tanggal STU, nominal tahunan bulat, jatuh tempo, rekening pembayaran dan penandatangan), tabel `invoice_ipl_pembayaran` (tanggal, nominal, transaksi, keterangan), menu utama **Invoice IPL**, akses lihat/tambah/edit/hapus untuk username `nita`. Form tambah/edit halaman terpisah; riwayat pembayaran opsional dan bisa beberapa baris. Total pembayaran, sisa dan status dihitung dari rincian. Cetak PDF A4 portrait mengikuti contoh bukti IPL, logo dari Logo Login. Tidak otomatis membuat transaksi pemasukan.

Hosting: jalankan `database/sql/2026-11-28-invoice-ipl.sql`, atau paket kumulatif `database/sql/2026-11-20-session-changes.sql` sesuai baseline. SQL dapat diulang dan mencatat migrasi. Deploy kode lalu login ulang Nita untuk menampilkan menu.

Invoice IPL: rekening perusahaan dan penandatangan dibuat tetap sesuai contoh (Laji Siswanto, BCA, 3681655211, Marianita, Staff Administrasi). Isian tersebut dihapus dari form; server menetapkan nilainya dan tampilan detail/PDF selalu memakai data tetap, termasuk invoice lama. Tidak ada perubahan struktur atau SQL tambahan.

Dashboard Piutang KPR: tombol Cetak PDF, laporan landscape (A4 hingga empat termin, A3 untuk lebih banyak termin), sumber data dan tabel bersama dengan halaman laporan. Memuat rincian termin, persentase dan total piutang. Tidak ada perubahan SQL.

Dashboard Piutang: tombol Cetak PDF A4 landscape, mengikuti filter jatuh tempo serta pencarian/urutan DataTables pada semua halaman. Sumber perhitungan tetap DashboardReceivableService, total hanya customer tercetak. Tidak ada perubahan SQL.

Paket gabungan khusus sesi 28 November 2026: `database/sql/2026-11-28-session-changes.sql`, berisi Pengajuan Tagihan dan Invoice IPL berikut hak akses Nita. Isinya sudah tercakup dalam paket kumulatif 20 November; pilih paket sesuai baseline hosting, tidak perlu mengimpor keduanya.

Hak cetak laporan Dashboard Piutang dan Piutang KPR dibatasi hanya username Tutut (case-insensitive), baik tombol maupun endpoint PDF. Tidak ada perubahan SQL.


## 28 November 2026 - Rekap KPR

Migrasi `2026_11_28_020000_create_rekap_kpr`: tabel `rekap_kpr` menyimpan bank, nama user KPR, blok, tanggal booking/ITJ/masuk opsional, keterangan, perumahan dan penanda merah. Menu utama **Rekap KPR** (`rekap-kpr.index`), hak lihat/tambah/edit/hapus untuk username `tutut`. Tabel dikelompokkan per bank seperti contoh BRI/BNI/MANDIRI/BSN; nama bank lain dapat diketik. Filter bank dan pencarian tersedia. Data manual mandiri, tidak mengubah customer atau transaksi KPR.

SQL hosting khusus: `database/sql/2026-11-28-rekap-kpr.sql`; juga ditambahkan ke kedua paket sesi `2026-11-28-session-changes.sql` dan `2026-11-20-session-changes.sql`. Pilih salah satu sesuai baseline hosting. Login ulang Tutut setelah deploy.

Menu BAST: tombol Cetak PDF daftar BAST (A4 landscape), mengikuti pencarian DataTables seluruh halaman, hanya customer aktif. Hak lihat menu bast.index diperiksa pada tombol dan endpoint. Tidak ada perubahan SQL.

Rekap KPR: SQL `database/sql/2026-11-28-rekap-kpr-akses-semua-user.sql` memberikan hak lihat/tambah/edit/hapus kepada semua user yang sudah ada, mempertahankan beranda dan akses menu lainnya. Juga ditambahkan pada kedua paket SQL sesi. Jalankan setelah menu Rekap KPR tersedia, lalu login ulang. Tidak otomatis memberikan akses untuk akun baru di masa depan.


## 28 November 2026 - Status Siteplan Penjualan

Migrasi `2026_11_28_030000_add_siteplan_sales_status`: kolom nullable `kavling_peta.siteplan_status` untuk override manual Ready/Proses/Sold, tabel `siteplan_sales_colors` untuk warna global Proses/Sold. Default customer aktif = Sold, booking aktif = Proses, lainnya Ready. Override hanya memengaruhi siteplan penjualan dan cetak; nomor blok Ready tetap tampil, lainnya SOLD/PROSES. Menu khusus Update Status Siteplan serta endpoint perubahan hanya untuk username Safira (case-insensitive). SQL hosting `database/sql/2026-11-28-siteplan-sales-status.sql`, juga tercakup paket kumulatif 20 November.

Siteplan Penjualan: label SOLD/PROSES dipusatkan pada geometri unit, diputar mengikuti sisi terpanjang dan ukuran font menyesuaikan ruang unit. Renderer sama untuk layar dan cetak PDF/JPG. Tidak ada perubahan SQL.

## 30 November 2026 - Bukti bayar Invoice IPL

Migrasi `2026_11_30_000000_add_bukti_bayar_to_invoice_ipl_pembayaran`: kolom nullable `invoice_ipl_pembayaran.bukti_bayar`. Tombol Upload Bukti Bayar di sebelah Hapus setiap baris pembayaran; JPG/PNG/PDF maksimal 5 MB, tersimpan bersama form. File disimpan privat dan dibuka melalui endpoint dengan hak edit Invoice IPL. Bukti lama dipertahankan saat edit, file diganti/dihapus mengikuti pembayaran. SQL hosting tercakup `database/sql/2026-11-20-session-changes.sql`.

## 30 November 2026 - Status manual IPL

Kolom `invoice_ipl.status_ipl` VARCHAR(50), default Lancar untuk data lama dan baru. Pilihan di bawah Jatuh Tempo: Lancar, Terlambat kurang dari 3 bulan, Terlambat lebih dari 3 bulan, Macet. Kolom Keterangan daftar menampilkan badge kecil hijau/kuning/merah/gelap sesuai status manual. Status perhitungan pembayaran tetap tersedia untuk detail invoice. Migrasi `2026_11_30_010000_add_status_ipl_to_invoice_ipl`, SQL tercatat pada paket kumulatif `database/sql/2026-11-20-session-changes.sql`.

## 30 November 2026 - Keterangan Invoice IPL

Kolom nullable `invoice_ipl.keterangan` TEXT melalui migrasi `2026_11_30_020000_add_keterangan_to_invoice_ipl`. Isian opsional maksimal 3000 karakter setelah Status pada form tambah/edit, ditampilkan di bawah badge status dalam kolom Keterangan daftar IPL. Keterangan per pembayaran tetap terpisah. SQL hosting tercatat dalam `database/sql/2026-11-20-session-changes.sql`.

## 30 November 2026 - Jadwal cicilan piutang customer

Migrasi `2026_11_30_030000_create_piutang_cicilan`: tabel `piutang_cicilan` (customer, tanggal jatuh tempo per cicilan, nominal bulat, keterangan/periode), `piutang_cicilan_alokasi` (cicilan, pemasukan, nominal alokasi). SQL hosting mandiri `database/sql/2026-11-30-piutang-cicilan.sql`, juga tercakup paket kumulatif 20 November. Pilih satu paket sesuai baseline.

Halaman Jadwal Cicilan & Alokasi Pembayaran dari menu Pembayaran customer atau rincian dashboard; akses edit mengikuti `pembayaran.index`. Alokasi harus dari customer yang sama, bukan pencairan KPR/biaya ganti nama, dan tidak boleh melebihi pembayaran atau cicilan. Pembayaran di muka dapat melunasi periode mendatang; pembayaran parsial dan tunggakan tetap tampil. Dashboard jatuh tempo/notifikasi/PDF mengikuti cicilan belum lunas; daftar semua sisa piutang tetap memuat saldo keseluruhan. Pembayaran dihapus/dikurangi/dipindah customer atau berubah menjadi kategori yang dikecualikan tidak lagi melunasi cicilan secara berlebihan. Transaksi bertanggal masa depan baru dihitung pada tanggalnya.

Tidak melakukan tebakan jadwal dari keterangan DP maupun memindahkan tanggal jatuh tempo customer secara permanen. Data tanpa jadwal menggunakan aturan lama. Setelah deploy, isi jadwal cicilan berikutnya dan alokasikan pembayaran yang sudah ada sesuai kesepakatan customer; penerimaan uang tidak dicatat ulang.

Data awal berdasarkan konfirmasi pengguna: Supriyadi Rp5.700.000 tanggal 30, Aden Rp20.000.000 tanggal 27, Maria Rp1.000.000 tanggal 30. SQL `2026-11-30-piutang-cicilan-data.sql` mengalokasikan pembayaran terakhir November ke cicilan November dan membuat cicilan bulanan berikutnya sampai saldo tersisa tertutup, cicilan terakhir disesuaikan sisa saldo. Terakhir bulan pendek memakai hari terakhir bulan. Patch aman diulang, melewati customer yang sudah punya jadwal atau saldo/pembayaran berbeda dari snapshot lokal. Juga ditambahkan ke paket kumulatif 20 November. Customer lain perlu diatur sesuai kesepakatan; tidak dibuatkan jadwal otomatis dari riwayat DP.

Form Tambah Pembayaran menyediakan pilihan Alokasi Cicilan. Jika dipilih, pembayaran baru langsung dialokasikan maksimal sisa cicilan tersebut dalam transaksi yang sama. Kelebihan pembayaran dapat dialokasikan ke periode lain melalui halaman jadwal. Pembayaran lama dapat dialokasikan tanpa mencatat ulang pemasukan.

## 30 November 2026 - Pilihan periode cicilan pada pembayaran dan paket SQL sesi

Isian Periode Cicilan pada Tambah Pembayaran menampilkan bulan/tahun, sisa kewajiban, dan jatuh tempo. Bisa memilih beberapa periode; nominal dibagi mulai dari tanggal jatuh tempo paling awal. Pembayaran sebagian terakumulasi pada periode yang sama. Periode teralokasi penuh tidak ditawarkan lagi. Periode ditampilkan di riwayat pembayaran. Booking/admin/pembayaran tanpa periode tetap dapat disimpan. Alokasi pembayaran yang dihapus/dikoreksi dihitung ulang saat membaca pilihan periode; pembayaran masa depan tetap dicadangkan pada pilihan, tetapi belum melunasi dashboard sebelum tanggal pembayaran. Tidak ada kolom periode tambahan: bulan/tahun mengikuti jatuh tempo jadwal yang direferensikan oleh alokasi.

Paket lengkap khusus perubahan sesi ini: `database/sql/2026-11-30-session-changes.sql`. Mencakup bukti bayar/status/keterangan Invoice IPL, dua tabel cicilan/alokasi, dan data jadwal Supriyadi/Aden/Maria yang telah dikonfirmasi. Prasyarat tabel Invoice IPL dan modul pembayaran/piutang sebelumnya sudah tersedia. Seluruh SQL ini juga ada pada paket kumulatif `2026-11-20-session-changes.sql`; pilih paket sesuai baseline. Penyesuaian Periode Cicilan, badge/tata letak daftar, dan pembatasan status Pengajuan Tagihan master/nita memerlukan deploy kode, tanpa SQL tambahan.

## 30 November 2026 - Periode penjualan siteplan dan grafik dashboard

Migrasi `2026_11_30_040000_add_sales_period_to_kavling_peta`: `kavling_peta.bulan_penjualan` TINYINT UNSIGNED nullable, `tahun_penjualan` SMALLINT UNSIGNED nullable, index `kavling_sales_period_index`. SQL mandiri `database/sql/2026-11-30-siteplan-sales-period.sql`, juga tercakup paket sesi 30 November dan kumulatif 20 November. Periode data lama tidak diisi dengan perkiraan.

Update Status Siteplan (tetap khusus Safira): filter Ready/Proses/Sold berdasarkan status efektif, kolom bulan dan tahun penjualan. Periode wajib untuk Proses/Sold (bulan 1-12, tahun 2000-2100); Ready mengosongkan periode. Status, bulan, dan tahun disimpan bersamaan per unit.

Sumber grafik bulanan sebelumnya `pengajuan_hold.tgl_booking` (stt_reg 1/2) dan `akad.tgl_akad` melalui `detail_akad.status=2`. Sekarang memakai `SiteplanSalesReport`: satu unit siteplan dihitung sekali sesuai status efektif terkini dan periode penjualan, seri Proses/Sold, seluruh project. Grafik tahunan memakai sumber yang sama. Filter tahun bulanan mengikuti tahun periode, grafik tahunan tetap seluruh tahun tercatat. Ready tidak dihitung; Proses/Sold tanpa periode valid ditampilkan sebagai jumlah unit yang perlu dilengkapi, tidak masuk grafik. Pergantian status/periodenya memperbarui grafik, bukan menyimpan riwayat perpindahan status. Lengkapi periode pada data lama setelah deploy.

## 3 Desember 2026 - Pembatasan pemasukan dan pengeluaran per user

Migrasi `2026_12_03_000000_add_finance_creators` menambah kolom nullable berindex `created_by` pada `pemasukan` dan `pengeluaran`. Input dari kedua menu menyimpan ID user login, tidak menerima pemilik dari request, dan edit tidak mengganti pemilik. Data lama diisi dari log create pertama dengan menu dan ID transaksi yang tepat; log edit tidak dijadikan pemilik. Data tanpa log create yang dapat dikenali tetap NULL dan tidak ditampilkan di kedua menu.

Daftar, pencarian, jumlah data/total, detail, edit, update, hapus, dan cetak pengeluaran dibatasi untuk pemilik pada semua akun tanpa pengecualian admin. Pembatasan diterapkan pada controller kedua menu, bukan global scope laporan/modul lain. Transaksi otomatis/modul lain tanpa pemilik tetap tidak tampil di kedua menu. SQL mandiri `database/sql/2026-12-03-finance-creators.sql`, juga disertakan pada paket kumulatif `2026-11-20-session-changes.sql`; jalankan salah satu atau migrasi Laravel sebelum memakai kode baru.
## 7 Desember 2026 - SQL penghapusan khusus Rosita Dwi Lestari

`database/sql/2026-12-07-delete-rosita.sql` disiapkan atas permintaan pengguna untuk menghapus permanen customer Rosita beserta pemasukan, piutang, pembatalan, dan data administrasi terkait. ID dicari dari nama persis dan hanya dipakai jika ditemukan tepat satu customer. Hubungan kavling dilepas tanpa menghapus master kavling. Lampiran fisik dan log historis tidak dihapus. Script tidak dijalankan pada database lokal maupun hosting; default ROLLBACK untuk pemeriksaan, diganti COMMIT setelah target dan hasil diperiksa. Backup hosting diperlukan sebelum eksekusi. SQL khusus ini hanya direferensikan dalam paket kumulatif, tidak dijalankan otomatis. Schema hosting harus memiliki tabel modul yang disebutkan dalam script.

Perbaikan kompatibilitas phpMyAdmin pada script hapus Rosita: penguncian customer memakai `SELECT id INTO @rosita_locked_id ... FOR UPDATE` tanpa result set, mencegah penambahan otomatis `LIMIT` sesudah `FOR UPDATE`. Default script tetap ROLLBACK.


### Koreksi uji penghapusan Rosita � 7 Desember 2026

SELECT INTO ternyata tetap dipaginasi phpMyAdmin pengguna. Penguncian diganti dengan `UPDATE customer SET id = id WHERE id = @rosita_id`, tanpa SELECT FOR UPDATE. Seluruh 29 statement script benar-benar dijalankan pada MySQL lokal 8.0.30 dalam transaksi berakhir ROLLBACK: sebelum rollback customer/pemasukan/piutang target masing-masing tersisa 0. Pengujian kedua menambahkan `LIMIT 0, 25` pada semua SELECT untuk mensimulasikan perilaku phpMyAdmin; lulus. Seluruh 23 tabel dipastikan InnoDB dan hash snapshot sebelum/sesudah kedua pengujian identik. Tidak ada penghapusan permanen. Script file tetap default ROLLBACK; versi COMMIT untuk eksekusi permanen diberikan sesuai permintaan pengguna. Hosting dan UI phpMyAdmin belum diuji langsung.

## 7 Desember 2026 - Awal sesi upload bukti pelunasan barang masuk

Mulai permintaan ini, setiap perubahan SQL untuk upload hosting dikumpulkan dalam `database/sql/2026-12-07-session-changes.sql` dan tetap dicatat pada paket kumulatif 20 November. Paket sesi baru tidak mencakup penghapusan Rosita.

Action pada transaksi Gudang > Barang Masuk yang lunas menyediakan tombol Upload Bukti Pelunasan bagi pengguna dengan hak lihat dan edit. File JPG/JPEG/PNG/PDF maksimal 2 MB disimpan sebagai lampiran kategori `pelunasan` menggunakan tabel `barang_masuk_lampiran` dan kolom `jenis_lampiran` VARCHAR(30) yang sudah ada. Bukti dapat dilihat di modal upload dan daftar lampiran halaman detail. Upload tidak membuat pembayaran baru atau mengubah nominal/stok. Tidak ada perubahan SQL/schema untuk fitur ini; migrasi jenis lampiran 10 November harus sudah tersedia di hosting.

File deployment: `app/Http/Controllers/BarangMasukController.php`, `routes/inventory.php`, `resources/views/admin/barang_masuk/index.blade.php`, `resources/views/admin/barang_masuk/show.blade.php`, dan file baru `resources/views/admin/barang_masuk/settlement_proof_modal.blade.php`. Folder publik `assets/barang-masuk/lampiran` harus bisa ditulis PHP. Setelah deploy, bersihkan cache route dan view sesuai konfigurasi hosting. Validasi: 22 tests InventoryTransactionsTest lulus (297 assertions), termasuk upload tambahan, otorisasi, penolakan transaksi belum lunas/nilai total nol, validasi file, serta nominal/stok yang tetap.

### 7 Desember 2026 - Cetak Excel nota barang masuk

Tombol Cetak Excel ditambahkan di sebelah Cetak Nota PDF pada halaman detail barang masuk. Endpoint `barang-masuk.excel` mengunduh XLSX dengan identitas perusahaan/supplier/penerima, detail barang, harga/subtotal, ringkasan pembayaran, jatuh tempo, dan riwayat pembayaran. Nominal disimpan sebagai angka Excel; teks disimpan eksplisit sebagai string agar nama/keterangan tidak dieksekusi sebagai formula. Hak lihat barang masuk diperiksa di server. Memakai PhpSpreadsheet yang sudah ada, tanpa perubahan SQL. File deployment: `app/Http/Controllers/BarangMasukController.php`, `routes/inventory.php`, `resources/views/admin/barang_masuk/show.blade.php`. Pengujian: seluruh 23 InventoryTransactionsTest lulus (320 assertions); XLSX hasil unduhan dibaca kembali dan nilai barang, total, pembayaran, tipe sel teks, serta pembatasan akses diverifikasi.

### 7 Desember 2026 - Kode absen PL (Proyek Lain)

Isian/datalist Absen Tukang dan validasi server menerima PL, termasuk input huruf kecil yang dinormalisasi menjadi PL. Sesuai konfirmasi pengguna, PL hanya keterangan dan tidak menambah jumlah masuk atau gaji; perhitungan laporan mingguan/bulanan tetap konsisten dengan aturan ini. PL tampil saat membuka kembali absen dan pada rincian laporan mingguan/cetak. Petunjuk kode diperbarui pada absen dan laporan. Tidak ada perubahan SQL karena kode disimpan dalam JSON `absen_tukang_detail.hari` yang sudah ada. File deployment: `app/Http/Controllers/Pengaturan/AbsenTukangController.php`, `resources/views/admin/pengaturan/tukang/absen.blade.php`, `resources/views/admin/pengaturan/tukang/laporan-table.blade.php`.

### 7 Desember 2026 - Jatuh tempo pembangunan per unit

Migrasi `2026_12_07_010000_add_construction_due_date_to_kavling_peta` menambahkan `kavling_peta.construction_due_date` DATE nullable. Tanggal melekat pada unit, bukan tiap laporan. Tombol Isi/Ubah jatuh tempo tersedia di kotak unit bagi user dengan hak tambah laporan. Tanggal dapat dikoreksi atau dikosongkan; server memvalidasi tanggal dan hak akses. Kotak laporan berwarna merah dan bertuliskan Melewati jatuh tempo jika tanggal lebih kecil dari hari ini Asia/Jakarta dan progres terakhir belum 100% (termasuk belum ada laporan). Pada hari jatuh tempo belum merah; unit selesai tidak merah. Tampilan siteplan mempertahankan warna berdasarkan persentase.

SQL hosting mandiri: `database/sql/2026-12-07-construction-due-date.sql`, juga disalin ke paket sesi `2026-12-07-session-changes.sql` dan kumulatif `2026-11-20-session-changes.sql`. SQL idempotent dan mencatat migrasi agar tidak dijalankan dua kali. Pilih satu paket SQL atau migrasi Laravel. Data lama tetap NULL; tidak ada pengisian tanggal perkiraan. Migrasi khusus ini sudah dijalankan di lokal. File deploy: controller ConstructionReportController, routes/web.php, resources/views/admin/construction/index.blade.php, file baru due_date.blade.php, public/css/construction.css, dan migrasi tersebut. Validasi: 14 ConstructionReportTest lulus (107 assertions), termasuk batas hari, progres selesai, input tanggal, edit/hapus jatuh tempo, dan hak akses.

## 21 Desember 2026 - Master Bank KPR sebagai sumber pilihan rekap

Dropdown bank pada filter serta form tambah/edit Rekap KPR hanya mengambil nama dari master `bank_kpr`. Nama pilihan dinormalisasi ke huruf besar tanpa spasi tepi; server menolak bank di luar master. Nama bank baru ditambahkan melalui menu Bank KPR. Kelompok bank pada halaman rekap dan PDF hanya muncul jika memiliki data sesuai filter; hasil kosong menampilkan pesan tanpa tabel bank kosong. Daftar bawaan bank di model dihapus.

SQL mandiri: `database/sql/2026-12-21-sync-rekap-kpr-banks.sql`, juga disalin ke paket kumulatif `database/sql/2026-11-20-session-changes.sql`. Jalankan salah satu query sebelum memakai form baru untuk menambahkan nama bank dari rekap yang belum terdaftar di master. Query melewatkan nama kosong dan membandingkan nama memakai UPPER/TRIM agar tidak menggandakan nama yang berbeda huruf besar/kecil atau spasi tepi. Data rekap dan bank master yang sudah ada tidak diubah/dihapus. Tidak ada perubahan schema. Query disiapkan, belum dijalankan pada database aplikasi/hosting.

Validasi: 5 RekapKprTest lulus (80 assertions), meliputi CRUD dan hak akses, pilihan master, penolakan bank di luar master, kelompok kosong sesuai filter, PDF, serta query sinkronisasi dua kali tanpa duplikasi atau perubahan data rekap pada SQLite in-memory. Eksekusi MySQL/hosting belum diuji.

### 21 Desember 2026 - Absen Tukang Ruko (R)

Pilihan R = Ruko ditambahkan pada Absen Tukang. Input r diterima dan disimpan sebagai R. R dihitung 1 hari masuk pada jumlah masuk dan total gaji di halaman absen serta laporan mingguan/bulanan/cetak. Petunjuk kode dan validasi server diperbarui. Tidak ada perubahan schema atau SQL data karena memakai JSON hari yang sudah tersedia. Validasi: 11 TukangAttendanceTest lulus (128 assertions), termasuk normalisasi R, pembukaan ulang, perhitungan campuran R/M/setengah hari/PL dan tambahan gaji pada laporan mingguan serta bulanan.
