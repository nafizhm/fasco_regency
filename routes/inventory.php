<?php

use Illuminate\Support\Facades\Route;

Route::get('admin/fee-marketing/{fee_marketing}/pdf', [\App\Http\Controllers\FeeMarketingController::class, 'pdf'])->name('fee-marketing.pdf');
Route::resource('admin/fee-marketing', \App\Http\Controllers\FeeMarketingController::class);

Route::get('admin/spk/{spk}/word', [\App\Http\Controllers\SpkController::class, 'word'])->name('spk.word');
Route::post('admin/spk/{spk}/pembayaran', [\App\Http\Controllers\SpkController::class, 'payment'])->name('spk.payment');
Route::resource('admin/spk', \App\Http\Controllers\SpkController::class);
Route::get('admin/rekap-transaksi', [\App\Http\Controllers\RekapTransaksiController::class, 'index'])->name('rekap-transaksi.index');
Route::get('admin/spk/{spk}/pembayaran/{payment}/bukti', [\App\Http\Controllers\SpkController::class, 'proof'])->name('spk.proof');

Route::get('admin/tukang/absen', [\App\Http\Controllers\Pengaturan\AbsenTukangController::class, 'index'])->name('absen-tukang.index');
Route::post('admin/tukang/absen', [\App\Http\Controllers\Pengaturan\AbsenTukangController::class, 'store'])->name('absen-tukang.store');
Route::get('admin/tukang/laporan', [\App\Http\Controllers\Pengaturan\LaporanTukangController::class, 'index'])->name('laporan-tukang.index');

Route::get('admin/master/barang/{barang}/history', [\App\Http\Controllers\Master\BarangController::class, 'history'])->name('barang.history');
Route::resource('admin/master/barang', \App\Http\Controllers\Master\BarangController::class)->except(['create', 'show']);
Route::resource('admin/master/supplier', \App\Http\Controllers\Master\SupplierController::class)->except(['create', 'show']);
Route::resource('admin/master/satuan', \App\Http\Controllers\Master\SatuanController::class)->except(['create', 'show']);
Route::get('admin/gudang/pengajuan-pembelian/{id}/penerimaan', [\App\Http\Controllers\PengajuanPembelianController::class, 'receiving'])->name('pengajuan-pembelian.receiving');
Route::get('admin/gudang/pengajuan-pembelian/{id}/pdf', [\App\Http\Controllers\PengajuanPembelianController::class, 'pdf'])->name('pengajuan-pembelian.pdf');
Route::resource('admin/gudang/pengajuan-pembelian', \App\Http\Controllers\PengajuanPembelianController::class);
Route::resource('admin/gudang/barang-masuk', \App\Http\Controllers\BarangMasukController::class)->except(['edit']);
Route::get('admin/gudang/barang-masuk/{barang_masuk}/nota', [\App\Http\Controllers\BarangMasukController::class, 'nota'])->name('barang-masuk.nota');
Route::get('admin/gudang/barang-masuk/{barang_masuk}/excel', [\App\Http\Controllers\BarangMasukController::class, 'excel'])->name('barang-masuk.excel');
Route::get('admin/gudang/barang-masuk/{barang_masuk}/payment-info', [\App\Http\Controllers\BarangMasukController::class, 'paymentInfo'])->name('barang-masuk.payment-info');
Route::post('admin/gudang/barang-masuk/{barang_masuk}/payment', [\App\Http\Controllers\BarangMasukController::class, 'storePayment'])->name('barang-masuk.payment.store');
Route::post('admin/gudang/barang-masuk/{barang_masuk}/bukti-pelunasan', [\App\Http\Controllers\BarangMasukController::class, 'storeSettlementProof'])->name('barang-masuk.settlement-proof.store');
Route::post('admin/gudang/barang-masuk/validasi-jumlah', [\App\Http\Controllers\BarangMasukController::class, 'validateJumlah'])->name('barang-masuk.validate-jumlah');
Route::get('admin/gudang/barang-keluar/unit-by-lokasi/{id}', [\App\Http\Controllers\BarangKeluarController::class, 'getUnitsByLokasi'])->name('barang-keluar.unit-by-lokasi');
Route::get('admin/gudang/barang-keluar/pekerjaan-by-project/{id}', [\App\Http\Controllers\BarangKeluarController::class, 'getPekerjaanByProject'])->name('barang-keluar.pekerjaan-by-project');
Route::resource('admin/gudang/barang-keluar', \App\Http\Controllers\BarangKeluarController::class);
Route::get('admin/gudang/barang-keluar/{barang_keluar}/nota', [\App\Http\Controllers\BarangKeluarController::class, 'nota'])->name('barang-keluar.nota');
Route::resource('admin/gudang/pengajuan-barang', \App\Http\Controllers\Gudang\PengajuanBarangController::class);
Route::get('admin/gudang/riwayat-mutasi', [\App\Http\Controllers\Gudang\RiwayatMutasiController::class, 'index'])->name('riwayat-mutasi.index');
Route::resource('admin/pengaturan/tukang', \App\Http\Controllers\Pengaturan\TukangController::class)->except(['create', 'show']);
Route::get('admin/pengaturan/setting-proyek/units-by-lokasi/{id}', [\App\Http\Controllers\Pengaturan\SettingProyekController::class, 'getUnitsByLokasi'])->name('setting-proyek.units-by-lokasi');
Route::resource('admin/pengaturan/setting-proyek', \App\Http\Controllers\Pengaturan\SettingProyekController::class)->except(['create', 'show']);
Route::get('admin/pengaturan/master-project/{master_project}/pekerjaan', [\App\Http\Controllers\Pengaturan\MasterProjectController::class, 'pekerjaanIndex'])->name('master-project.pekerjaan.index');
Route::post('admin/pengaturan/master-project/{master_project}/pekerjaan', [\App\Http\Controllers\Pengaturan\MasterProjectController::class, 'storePekerjaan'])->name('master-project.pekerjaan.store');
Route::get('admin/pengaturan/master-project/pekerjaan/{pekerjaan}/edit', [\App\Http\Controllers\Pengaturan\MasterProjectController::class, 'editPekerjaan'])->name('master-project.pekerjaan.edit');
Route::put('admin/pengaturan/master-project/pekerjaan/{pekerjaan}', [\App\Http\Controllers\Pengaturan\MasterProjectController::class, 'updatePekerjaan'])->name('master-project.pekerjaan.update');
Route::delete('admin/pengaturan/master-project/pekerjaan/{pekerjaan}', [\App\Http\Controllers\Pengaturan\MasterProjectController::class, 'destroyPekerjaan'])->name('master-project.pekerjaan.destroy');
Route::get('admin/pengaturan/master-project/pekerjaan/{pekerjaan}/material', [\App\Http\Controllers\Pengaturan\MasterProjectController::class, 'material'])->name('master-project.material');
Route::put('admin/pengaturan/master-project/pekerjaan/{pekerjaan}/material', [\App\Http\Controllers\Pengaturan\MasterProjectController::class, 'updateMaterial'])->name('master-project.material.update');
Route::get('admin/pengaturan/master-project/pekerjaan/{pekerjaan}/jasa', [\App\Http\Controllers\Pengaturan\MasterProjectController::class, 'jasa'])->name('master-project.jasa');
Route::put('admin/pengaturan/master-project/pekerjaan/{pekerjaan}/jasa', [\App\Http\Controllers\Pengaturan\MasterProjectController::class, 'updateJasa'])->name('master-project.jasa.update');
Route::resource('admin/pengaturan/master-project', \App\Http\Controllers\Pengaturan\MasterProjectController::class)->except(['create', 'show']);

Route::get('admin/gudang/stok-barang', [\App\Http\Controllers\Gudang\StokBarangController::class, 'index'])->name('stok-barang.index');
