<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Pengaturan\HakAksesController;
use App\Models\Barang;
use App\Models\BarangMasuk;
use App\Models\BarangMasukDetail;
use App\Models\BarangMasukPembayaran;
use App\Models\Supplier;
use App\Services\HargaBarangService;
use App\Services\StockService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class BarangMasukController extends Controller
{
    use \App\Traits\InventoryAccess;
    private const LAMPIRAN_DIR = 'assets/barang-masuk/lampiran';
    private const BUKTI_BAYAR_DIR = 'assets/barang-masuk/pembayaran';

    public function index(Request $request)
    {
        $this->authorizeInventory('barang-masuk.index', 'lihat');
        Carbon::setLocale('id');

        $permissions = HakAksesController::getUserPermissions();

        if ($request->ajax()) {
            $data = BarangMasuk::with(['lampiran', 'pengajuanPembelian', 'detail.barang.satuan'])
                ->orderByRaw('CASE WHEN total_harga > 0 AND terbayar >= total_harga THEN 1 ELSE 0 END')
                ->orderByRaw('CASE WHEN jatuh_tempo IS NULL THEN 1 ELSE 0 END')
                ->orderBy('jatuh_tempo')
                ->orderByDesc('id');

            return DataTables::of($data)
                ->addIndexColumn()
                ->filterColumn('nomor_pengajuan', function ($query, $keyword) {
                    $query->whereHas('pengajuanPembelian', fn ($purchase) => $purchase->where('nomor', 'like', '%'.$keyword.'%'));
                })
                ->filterColumn('supplier', function ($query, $keyword) {
                    $query->whereHas('supplier', fn ($supplier) => $supplier->where('nama', 'like', '%'.$keyword.'%'));
                })
                ->filterColumn('detail_barang', function ($query, $keyword) {
                    $query->whereHas('detail.barang', fn ($barang) => $barang->where('nama', 'like', '%'.$keyword.'%'));
                })
                ->filterColumn('total_harga', function ($query, $keyword) {
                    $keyword = preg_replace('/^(?:rp\.?\s*)/i', '', trim($keyword));
                    $query->where('total_harga', 'like', '%'.str_replace('.', '', $keyword).'%');
                })
                ->filterColumn('status_pembayaran', function ($query, $keyword) {
                    $query->whereRaw("LOWER(CASE WHEN total_harga > 0 AND terbayar >= total_harga THEN 'Lunas' WHEN terbayar > 0 THEN 'Belum Lunas' ELSE 'Belum Dibayar' END) LIKE ?", ['%'.mb_strtolower($keyword).'%']);
                })
                ->addColumn('nomor_pengajuan', fn ($row) => $row->pengajuanPembelian?->nomor ?? '-')
                ->addColumn('tanggal', function ($row) {
                    return Carbon::parse($row->tanggal)->translatedFormat('d F Y');
                })
                ->addColumn('supplier', function ($row) {
                    return Supplier::find($row->id_supplier)?->nama ?? 'Supplier Tidak Diketahui';
                })
                ->addColumn('detail_barang', function ($row) {
                    if ($row->detail->isEmpty()) return '-';
                    return $row->detail->map(function ($detail) {
                        $name = $detail->barang?->nama ?? 'Barang tidak tersedia';
                        $unit = $detail->barang?->satuan?->nama_satuan ?? '';
                        $quantity = number_format((int) $detail->jumlah, 0, ',', '.');
                        return '<div>'.e($name).' <span class="text-muted">('.e(trim($quantity.' '.$unit)).')</span></div>';
                    })->implode('');
                })
                ->editColumn('jatuh_tempo', fn ($row) => $row->jatuh_tempo
                    ? Carbon::parse($row->jatuh_tempo)->translatedFormat('d F Y') : '-')
                ->addColumn('jum_item', function ($row) {
                    return number_format((int) $row->jum_item, 0, ',', '.');
                })
                ->addColumn('total_harga', function ($row) {
                    return '<div class="d-flex justify-content-between"><span>Rp.</span><span>' . number_format((int) $row->total_harga, 0, ',', '.') . '</span></div>';
                })
                ->addColumn('status_pembayaran', function ($row) {
                    $settled = (int) $row->total_harga > 0 && (int) $row->terbayar >= (int) $row->total_harga;
                    $label = $settled ? 'Lunas' : ((int) $row->terbayar > 0 ? 'Belum Lunas' : 'Belum Dibayar');
                    $color = $settled ? 'success' : ((int) $row->terbayar > 0 ? 'warning' : 'danger');
                    $html = '<span class="badge badge-' . $color . '">' . $label . '</span>';
                    if (!$row->jatuh_tempo) {
                        return $html . '<div class="small text-muted mt-1">Jatuh tempo belum diisi</div>';
                    }
                    $due = Carbon::parse($row->jatuh_tempo, 'Asia/Jakarta')->startOfDay();
                    $html .= '<div class="small mt-1">Jatuh tempo: ' . e($due->translatedFormat('d F Y')) . '</div>';
                    if (!$settled) {
                        $days = (int) Carbon::now('Asia/Jakarta')->startOfDay()->diffInDays($due, false);
                        $description = $days < 0 ? 'Terlambat ' . abs($days) . ' hari'
                            : ($days === 0 ? 'Jatuh tempo hari ini' : $days . ' hari lagi');
                        $html .= '<div class="small font-weight-bold ' . ($days <= 0 ? 'text-danger' : 'text-muted') . '">' . $description . '</div>';
                    }
                    return $html;
                })
                ->addColumn('action', function ($row) use ($permissions) {
                    $showUrl = route('barang-masuk.show', $row->id);
                    $deleteUrl = route('barang-masuk.destroy', $row->id);
                    $paymentUrl = route('barang-masuk.payment.store', $row->id);
                    $isLunas = (int) $row->terbayar >= (int) $row->total_harga && (int) $row->total_harga > 0;

                    $btn = '<div class="d-flex justify-content-center">';

                    if ($permissions['edit']) {
                        if ($isLunas) {
                            $btn .= '<a href="' . e($showUrl) . '" class="btn btn-secondary btn-sm mx-1" data-toggle="tooltip" title="Lihat detail" aria-label="Lihat detail"><i class="fas fa-eye" aria-hidden="true"></i></a>';
                            $btn .= '<button type="button" class="btn btn-success btn-sm mx-1 btn-upload-settlement-proof"'
                                . ' data-upload-url="' . e(route('barang-masuk.settlement-proof.store', $row->id)) . '"'
                                . ' data-info-url="' . e(route('barang-masuk.payment-info', $row->id)) . '"'
                                . ' data-toggle="tooltip" title="Upload Bukti Pelunasan" aria-label="Upload Bukti Pelunasan">'
                                . '<i class="fas fa-upload" aria-hidden="true"></i></button>';
                        } else {
                            $btn .= '<a href="' . e($showUrl) . '" class="btn btn-primary btn-sm mx-1" data-toggle="tooltip" title="Edit" aria-label="Edit"><i class="fas fa-edit" aria-hidden="true"></i></a>';
                            $btn .= '<button type="button" class="btn btn-success btn-sm mx-1 btn-open-payment"'
                                . ' data-id="' . e($row->id) . '"'
                                . ' data-payment-url="' . e($paymentUrl) . '"'
                                . ' data-supplier="' . e(Supplier::find($row->id_supplier)?->nama ?? 'Supplier Tidak Diketahui') . '"'
                                . ' data-total="' . e((string) $row->total_harga) . '"'
                                . ' data-paid="' . e((string) $row->terbayar) . '"'
                                . ' data-toggle="tooltip" title="Pembayaran" aria-label="Pembayaran"><i class="fas fa-money-bill-wave" aria-hidden="true"></i></button>';
                        }
                    }
                    if ($permissions['hapus']) {
                        $btn .= '<form action="' . e($deleteUrl) . '" method="POST" style="display:inline;">'
                            . csrf_field()
                            . method_field('DELETE')
                            . '<button type="submit" class="delete-button btn btn-danger btn-sm mx-1" data-toggle="tooltip" title="Hapus" aria-label="Hapus"><i class="fas fa-trash" aria-hidden="true"></i></button></form>';
                    }

                    $btn .= '</div>';

                    return $btn;
                })
                ->rawColumns(['action', 'total_harga', 'status_pembayaran', 'detail_barang'])
                ->make(true);
        }

        return view('admin.barang_masuk.index', compact('permissions'));
    }

    public function create()
    {
        $this->authorizeInventory('barang-masuk.index', 'tambah');
        $supplierList = Supplier::orderBy('nama')->get();
        $barangList = Barang::with('satuan')->orderBy('nama')->get();
        $pengajuanList = \App\Models\PengajuanPembelian::with('supplier')->orderByDesc('id')->get();

        return view('admin.barang_masuk.create', compact('supplierList', 'barangList', 'pengajuanList'));
    }

    public function validateJumlah(Request $request)
    {
        $this->authorizeInventory('barang-masuk.index', 'lihat');
        return response()->json(['valid' => true]);
    }

    public function show(string $id)
    {
        $this->authorizeInventory('barang-masuk.index', 'lihat');
        $data = BarangMasuk::with(['lampiran', 'pembayaran', 'pengajuanPembelian.detail'])->findOrFail($id);
        $detailList = BarangMasukDetail::where('id_masuk', $data->id)->orderBy('id')->get();
        $supplierList = Supplier::orderBy('nama')->get();
        $barangList = Barang::with('satuan')->orderBy('nama')->get();
        $selectedSupplierId = $data->id_supplier;
        $legacyAttachment = null;

        return view('admin.barang_masuk.show', compact(
            'data',
            'detailList',
            'supplierList',
            'barangList',
            'selectedSupplierId',
            'legacyAttachment'
        ));
    }

    public function nota(string $id)
    {
        $this->authorizeInventory('barang-masuk.index', 'lihat');
        Carbon::setLocale('id');

        $data = BarangMasuk::with(['detail.barang.satuan', 'supplier'])->findOrFail($id);
        $detailList = $data->detail;
        $pembayaranList = BarangMasukPembayaran::where('id_barang_masuk', $data->id)->orderBy('tanggal_pembayaran')->get();

        $company = app(\App\Services\InventoryCompany::class)->details();

        $nota = [
            'no_nota' => 'BM-' . str_pad((string) $data->id, 5, '0', STR_PAD_LEFT),
            'tanggal' => Carbon::parse($data->tanggal)->translatedFormat('d F Y'),
            'supplier' => $data->supplier?->nama ?? '-',
            'nama_penerima' => $data->nama_penerima ?: '-',
            'total_harga' => (int) $data->total_harga,
            'terbayar' => (int) $data->terbayar,
            'sisa' => max((int) $data->total_harga - (int) $data->terbayar, 0),
            'terbilang' => $this->terbilang((int) $data->total_harga),
            'status_pembayaran' => $this->labelStatusPembayaran($data),
        ];

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('admin.barang_masuk.nota', compact('company', 'nota', 'detailList', 'pembayaranList'))
            ->setPaper('a4', 'portrait')->stream($nota['no_nota'].'.pdf');
    }

    public function excel(string $id)
    {
        $this->authorizeInventory('barang-masuk.index', 'lihat');
        $data = BarangMasuk::with(['detail.barang.satuan', 'supplier', 'pembayaran'])->findOrFail($id);
        $company = app(\App\Services\InventoryCompany::class)->details();
        $number = 'BM-' . str_pad((string) $data->id, 5, '0', STR_PAD_LEFT);
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle('Nota Barang Masuk');
        $text = function (string $cell, $value) use ($sheet) {
            $sheet->setCellValueExplicit($cell, (string) $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        };
        foreach ([$company['nama_perusahaan'], $company['alamat'], $company['telp'], 'NOTA BARANG MASUK'] as $index => $value) {
            $row = $index + 1;
            $sheet->mergeCells("A{$row}:G{$row}");
            $text("A{$row}", $value);
        }
        $sheet->getStyle('A1:G4')->getAlignment()->setHorizontal('center');
        $sheet->getStyle('A1:G1')->getFont()->setBold(true)->setSize(16);
        $sheet->getStyle('A4:G4')->getFont()->setBold(true)->setSize(14);
        foreach ([6 => ['No. Nota', $number], 7 => ['Tanggal', Carbon::parse($data->tanggal)->format('d-m-Y')],
            8 => ['Supplier', $data->supplier?->nama ?? '-'], 9 => ['Penerima', $data->nama_penerima ?: '-'],
            10 => ['Status', $this->labelStatusPembayaran($data)],
            11 => ['Jatuh Tempo', $data->jatuh_tempo ? Carbon::parse($data->jatuh_tempo)->format('d-m-Y') : '-']] as $row => $values) {
            $sheet->mergeCells("A{$row}:B{$row}")->mergeCells("C{$row}:G{$row}");
            $text("A{$row}", $values[0]);
            $text("C{$row}", $values[1]);
        }
        $sheet->fromArray(['No', 'Barang', 'Jumlah', 'Satuan', 'Harga Beli (Rp)', 'Subtotal (Rp)', 'Keterangan'], null, 'A13');
        $row = 14;
        foreach ($data->detail as $index => $detail) {
            $sheet->setCellValue("A{$row}", $index + 1);
            $text("B{$row}", $detail->barang?->nama ?? '-');
            $sheet->setCellValue("C{$row}", (int) $detail->jumlah);
            $text("D{$row}", $detail->barang?->satuan?->nama_satuan ?? '-');
            $sheet->setCellValue("E{$row}", (int) $detail->harga_beli);
            $sheet->setCellValue("F{$row}", (int) $detail->sub_total);
            $text("G{$row}", $detail->keterangan ?? '');
            $row++;
        }
        foreach (['Total Harga' => (int) $data->total_harga, 'Sudah Dibayar' => (int) $data->terbayar,
            'Sisa Bayar' => max(0, (int) $data->total_harga - (int) $data->terbayar)] as $label => $value) {
            $sheet->mergeCells("A{$row}:E{$row}");
            $text("A{$row}", $label);
            $sheet->setCellValue("F{$row}", $value);
            $sheet->getStyle("A{$row}:G{$row}")->getFont()->setBold(true);
            $row++;
        }
        $sheet->getStyle('E14:F'.$row)->getNumberFormat()->setFormatCode('#,##0');
        $row += 2;
        $sheet->mergeCells("A{$row}:G{$row}");
        $text("A{$row}", 'RIWAYAT PEMBAYARAN');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;
        $sheet->fromArray(['Tanggal', 'Jumlah Bayar (Rp)', 'Keterangan'], null, "A{$row}");
        foreach ($data->pembayaran->sortBy('tanggal_pembayaran') as $payment) {
            $row++;
            $text("A{$row}", Carbon::parse($payment->tanggal_pembayaran)->format('d-m-Y'));
            $sheet->setCellValue("B{$row}", (int) $payment->jumlah_bayar);
            $sheet->getStyle("B{$row}")->getNumberFormat()->setFormatCode('#,##0');
            $text("C{$row}", $payment->keterangan ?? '');
        }
        foreach (['A' => 18, 'B' => 32, 'C' => 22, 'D' => 14, 'E' => 22, 'F' => 22, 'G' => 40] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
        $sheet->getStyle('A13:G13')->getFont()->setBold(true);
        $sheet->getStyle('A13:G'.$row)->getAlignment()->setWrapText(true);
        $sheet->freezePane('C14');
        $sheet->getPageSetup()->setOrientation('landscape')->setPaperSize(9)->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageSetup()->setPrintArea('A1:G'.$row);

        return response()->streamDownload(function () use ($book) {
            try {
                (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output');
            } finally {
                $book->disconnectWorksheets();
            }
        }, $number.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function labelStatusPembayaran(BarangMasuk $data): string
    {
        if ((int) $data->terbayar <= 0) {
            return 'Belum Dibayar';
        }

        if ((int) $data->terbayar < (int) $data->total_harga) {
            return 'Belum Lunas';
        }

        return 'Lunas';
    }

    private function terbilang(int $nilai): string
    {
        $angka = [
            '', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan',
            'sepuluh', 'sebelas',
        ];

        $convert = function (int $n) use (&$convert, $angka): string {
            if ($n < 12) {
                return $angka[$n];
            }
            if ($n < 20) {
                return $convert($n - 10) . ' belas';
            }
            if ($n < 100) {
                return $convert((int) floor($n / 10)) . ' puluh ' . $angka[$n % 10];
            }
            if ($n < 200) {
                return 'seratus ' . $convert($n - 100);
            }
            if ($n < 1000) {
                return $convert((int) floor($n / 100)) . ' ratus ' . $convert($n % 100);
            }
            if ($n < 2000) {
                return 'seribu ' . $convert($n - 1000);
            }
            if ($n < 1000000) {
                return $convert((int) floor($n / 1000)) . ' ribu ' . $convert($n % 1000);
            }
            if ($n < 1000000000) {
                return $convert((int) floor($n / 1000000)) . ' juta ' . $convert($n % 1000000);
            }

            return $convert((int) floor($n / 1000000000)) . ' miliar ' . $convert($n % 1000000000);
        };

        return trim($convert($nilai)) ?: 'nol';
    }

    public function store(Request $request)
    {
        $this->authorizeInventory('barang-masuk.index', 'tambah');
        $request->validate(array_merge($this->rules(), [
            'id_pengajuan_pembelian' => 'required|integer|exists:pengajuan_pembelian,id',
        ]), $this->messages());
        $this->validateItems($request);

        DB::beginTransaction();
        $storedFiles = [];
        try {
            app(\App\Services\PurchaseReceivingService::class)->validate($request);
            $summary = $this->buildSummary($request);

            $data = BarangMasuk::create([
                'id_po' => null,
                'id_pengajuan_pembelian' => $request->id_pengajuan_pembelian,
                'id_supplier' => $request->id_supplier,
                'tanggal' => $request->tanggal,
                'jatuh_tempo' => $request->input('jatuh_tempo'),
                'nama_penerima' => $request->nama_penerima,
                'total_harga' => $summary['total_harga'],
                'jum_item' => $summary['jum_item'],
                'terbayar' => 0,
                'status' => 0,
            ]);

            $this->syncDetail($data, $request);
            $data->load('detail');

            app(StockService::class)->addBarangMasuk($data);
            app(HargaBarangService::class)->handleCreate($data);
            $storedFiles = $this->storeLampiran($data, $request);

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Barang Masuk berhasil disimpan.',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            $this->purgeLampiranFiles($storedFiles);
            if ($e instanceof \Illuminate\Validation\ValidationException) { throw $e; }
            Log::error('Error saving Barang Masuk: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menyimpan Barang Masuk.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        $this->authorizeInventory('barang-masuk.index', 'edit');
        $request->validate($this->rules(), $this->messages());
        $this->validateItems($request);
        $reference = BarangMasuk::findOrFail($id)->id_pengajuan_pembelian;

        DB::beginTransaction();
        $storedFiles = [];
        $deletedFiles = [];
        try {
            // Lock purchase first, matching creation and preventing competing receipts.
            if ($reference) \App\Models\PengajuanPembelian::whereKey($reference)->lockForUpdate()->firstOrFail();
            $data = BarangMasuk::with(['lampiran', 'detail'])->lockForUpdate()->findOrFail($id);
            if ((int) $request->id_pengajuan_pembelian !== (int) $data->id_pengajuan_pembelian) {
                throw \Illuminate\Validation\ValidationException::withMessages(['id_pengajuan_pembelian' => 'Referensi pengajuan penerimaan tidak dapat diubah.']);
            }
            if ($reference) app(\App\Services\PurchaseReceivingService::class)->validate($request, (int) $data->id);
            $oldDetails = $data->detail->map(fn ($detail) => clone $detail);
            if ((int) $data->terbayar >= (int) $data->total_harga && (int) $data->total_harga > 0) {
                throw \Illuminate\Validation\ValidationException::withMessages(['pembayaran' => 'Data yang sudah lunas tidak bisa diedit lagi.']);
            }
            $summary = $this->buildSummary($request);

            if ($summary['total_harga'] < (int) $data->terbayar) {
                throw \Illuminate\Validation\ValidationException::withMessages(['harga_beli' => 'Total pembelian tidak boleh lebih kecil dari pembayaran yang sudah tercatat.']);
            }
            $data->update([
                'id_supplier' => $request->id_supplier,
                'tanggal' => $request->tanggal,
                'jatuh_tempo' => $request->input('jatuh_tempo'),
                'nama_penerima' => $request->nama_penerima,
                'id_po' => null,
                'total_harga' => $summary['total_harga'],
                'jum_item' => $summary['jum_item'],
            ]);

            BarangMasukDetail::where('id_masuk', $data->id)->delete();
            $this->syncDetail($data, $request);
            $deletedFiles = $this->deleteMarkedLampiran($data, $request);
            $data->load('detail');

            $this->refreshPaymentStatus($data);

            app(StockService::class)->updateBarangMasuk($data);
            app(HargaBarangService::class)->handleUpdate($data->fresh('detail'), $oldDetails);
            $storedFiles = $this->storeLampiran($data, $request);

            DB::commit();
            $this->purgeLampiranFiles($deletedFiles);

            return response()->json([
                'status' => 'success',
                'message' => 'Barang Masuk berhasil disimpan.',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            $this->purgeLampiranFiles($storedFiles);
            if ($e instanceof \Illuminate\Validation\ValidationException) { throw $e; }
            Log::error('Error updating Barang Masuk: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menyimpan Barang Masuk.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function destroy(string $id)
    {
        $this->authorizeInventory('barang-masuk.index', 'hapus');
        $reference = BarangMasuk::findOrFail($id)->id_pengajuan_pembelian;
        DB::beginTransaction();
        try {
            if ($reference) \App\Models\PengajuanPembelian::whereKey($reference)->lockForUpdate()->firstOrFail();
            $data = BarangMasuk::with(['lampiran', 'pembayaran', 'detail'])->lockForUpdate()->findOrFail($id);
            if ($data->pembayaran->isNotEmpty()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['pembayaran' => 'Pembelian yang sudah memiliki pembayaran tidak dapat dihapus.']);
            }
            $deletedDetails = $data->detail->map(fn ($detail) => clone $detail);
            $deletedFiles = $data->lampiran->pluck('file_name')->filter()->values()->all();
            $deletedProofFiles = $data->pembayaran->pluck('bukti_bayar')->filter()->values()->all();
            app(StockService::class)->deleteBarangMasuk($data);

            $data->lampiran()->delete();
            $data->pembayaran()->delete();
            BarangMasukDetail::where('id_masuk', $data->id)->delete();
            $data->delete();
            app(HargaBarangService::class)->handleDelete($data, $deletedDetails);

            DB::commit();
            $this->purgeLampiranFiles($deletedFiles);
            $this->purgePaymentFiles($deletedProofFiles);

            return response()->json(['status' => 'success']);
        } catch (\Exception $e) {
            DB::rollBack();
            if ($e instanceof \Illuminate\Validation\ValidationException) { throw $e; }
            Log::error('Error destroying Barang Masuk: ' . $e->getMessage());

            return response()->json(['status' => 'error', 'message' => 'Gagal menghapus Barang Masuk.'], 500);
        }
    }

    public function paymentInfo(string $id)
    {
        $this->authorizeInventory('barang-masuk.index', 'lihat');
        $data = BarangMasuk::with(['pembayaran', 'lampiran'])->findOrFail($id);

        return response()->json([
            'data' => [
                'id' => $data->id,
                'tanggal' => $data->tanggal,
                'total_harga' => (int) $data->total_harga,
                'terbayar' => (int) $data->terbayar,
                'sisa' => max((int) $data->total_harga - (int) $data->terbayar, 0),
                'jum_item' => (int) $data->jum_item,
                'status' => $this->getPaymentStatusLabel($data),
                'bukti_pelunasan' => $data->lampiran->where('jenis_lampiran', 'pelunasan')->values()->map(fn ($proof) => [
                    'name' => $proof->file_original_name ?: $proof->file_name,
                    'url' => asset(self::LAMPIRAN_DIR . '/' . $proof->file_name),
                ]),
                'pembayaran' => $data->pembayaran
                    ->sortByDesc('id')
                    ->values()
                    ->map(function ($pembayaran) {
                        return [
                            'tanggal_pembayaran' => Carbon::parse($pembayaran->tanggal_pembayaran)->translatedFormat('d F Y'),
                            'jumlah_bayar' => number_format((int) $pembayaran->jumlah_bayar, 0, ',', '.'),
                            'keterangan' => $pembayaran->keterangan ?: '-',
                            'bukti_url' => $pembayaran->bukti_bayar ? asset(self::BUKTI_BAYAR_DIR . '/' . $pembayaran->bukti_bayar) : null,
                            'bukti_ext' => strtolower($pembayaran->bukti_bayar_extension ?: ''),
                            'bukti_type' => strtolower($pembayaran->bukti_bayar_extension ?: '') === 'pdf' ? 'pdf' : 'image',
                            'bukti_name' => $pembayaran->bukti_bayar_original_name ?: $pembayaran->bukti_bayar,
                        ];
                    }),
            ],
        ]);
    }

    public function storeSettlementProof(Request $request, string $id)
    {
        $this->authorizeInventory('barang-masuk.index', 'edit');
        $request->validate([
            'bukti_pelunasan' => 'required|file|mimes:jpg,jpeg,png,pdf|max:2048',
        ], [
            'bukti_pelunasan.required' => 'Pilih bukti pelunasan terlebih dahulu.',
            'bukti_pelunasan.mimes' => 'Bukti pelunasan harus berupa JPG, JPEG, PNG, atau PDF.',
            'bukti_pelunasan.max' => 'Ukuran bukti pelunasan maksimal 2 MB.',
        ]);

        $storedFile = null;
        try {
            DB::transaction(function () use ($request, $id, &$storedFile) {
                $data = BarangMasuk::lockForUpdate()->findOrFail($id);
                if ((int) $data->total_harga <= 0 || (int) $data->terbayar < (int) $data->total_harga) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'bukti_pelunasan' => 'Bukti pelunasan hanya dapat diupload untuk transaksi yang sudah lunas.',
                    ]);
                }

                $directory = public_path(self::LAMPIRAN_DIR);
                if (!is_dir($directory)) {
                    mkdir($directory, 0755, true);
                }
                $file = $request->file('bukti_pelunasan');
                $extension = strtolower($file->extension());
                $storedFile = Str::uuid() . '.' . $extension;
                $file->move($directory, $storedFile);
                $data->lampiran()->create([
                    'file_name' => $storedFile,
                    'file_original_name' => $file->getClientOriginalName(),
                    'file_extension' => $extension,
                    'jenis_lampiran' => 'pelunasan',
                ]);
            });
        } catch (\Throwable $error) {
            $this->deleteLampiranFile($storedFile);
            throw $error;
        }

        return response()->json(['status' => 'success', 'message' => 'Bukti pelunasan berhasil diupload.']);
    }

    public function storePayment(Request $request, string $id)
    {
        $this->authorizeInventory('barang-masuk.index', 'edit');
        $data = BarangMasuk::findOrFail($id);

        $request->validate([
            'tanggal_pembayaran' => 'required|date',
            'jumlah_bayar' => ['required', 'regex:/^\d+(?:\.\d{3})*$/', 'max:20'],
            'keterangan_pembayaran' => 'nullable|string',
            'bukti_bayar' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
        ], [
            'tanggal_pembayaran.required' => 'Tanggal pembayaran wajib diisi.',
            'jumlah_bayar.required' => 'Jumlah bayar wajib diisi.',
            'bukti_bayar.mimes' => 'Bukti bayar harus berupa JPG, JPEG, PNG, atau PDF.',
            'bukti_bayar.max' => 'Ukuran bukti bayar maksimal 2MB.',
        ]);

        $jumlahBayar = (int) str_replace('.', '', (string) $request->jumlah_bayar);
        DB::beginTransaction();
        $storedFile = null;
        try {
            $data = BarangMasuk::lockForUpdate()->findOrFail($id);
            $sisaBayar = max((int) $data->total_harga - (int) $data->terbayar, 0);
            if ($jumlahBayar <= 0 || $jumlahBayar > $sisaBayar) {
                throw \Illuminate\Validation\ValidationException::withMessages(['jumlah_bayar' => 'Jumlah bayar harus lebih besar dari nol dan tidak melebihi sisa bayar.']);
            }
            $filePayload = $this->storePaymentProof($request);
            $storedFile = $filePayload['bukti_bayar'] ?? null;

            BarangMasukPembayaran::create([
                'id_barang_masuk' => $data->id,
                'tanggal_pembayaran' => $request->tanggal_pembayaran,
                'jumlah_bayar' => $jumlahBayar,
                'keterangan' => $request->keterangan_pembayaran ?? '',
                'bukti_bayar' => $filePayload['bukti_bayar'] ?? null,
                'bukti_bayar_original_name' => $filePayload['bukti_bayar_original_name'] ?? null,
                'bukti_bayar_extension' => $filePayload['bukti_bayar_extension'] ?? null,
            ]);

            $this->refreshPaymentStatus($data->fresh());

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Pembayaran berhasil disimpan.',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            $this->deletePaymentFile($storedFile);
            if ($e instanceof \Illuminate\Validation\ValidationException) { throw $e; }
            Log::error('Error saving Barang Masuk payment: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menyimpan pembayaran.',
            ], 500);
        }
    }

    private function rules(): array
    {
        return [
            'id_pengajuan_pembelian' => 'nullable|integer|exists:pengajuan_pembelian,id',
            'id_supplier' => 'required|exists:supplier,id',
            'nama_penerima' => 'required|string|max:50',
            'tanggal' => 'required|date',
            'jatuh_tempo' => 'nullable|date_format:Y-m-d|after_or_equal:tanggal',
            'id_barang' => 'required|array|min:1',
            'id_barang.*' => 'required|distinct|exists:barang,id',
            'jumlah' => 'required|array|min:1',
            'jumlah.*' => ['required', 'regex:/^\d+(?:\.\d{3})*$/', 'max:20'],
            'harga_beli' => 'required|array|min:1',
            'harga_beli.*' => ['required', 'regex:/^\d+(?:\.\d{3})*$/', 'max:20'],
            'keterangan' => 'nullable|array',
            'keterangan.*' => 'nullable|string|max:1000',
            'lampiran' => 'nullable|array',
            'lampiran.*' => 'file|mimes:jpg,jpeg,png,pdf|max:2048',
            'lampiran_nota' => 'nullable|array|max:10',
            'lampiran_nota.*' => 'file|mimes:jpg,jpeg,png,pdf|max:2048',
            'lampiran_surat_jalan' => 'nullable|array|max:10',
            'lampiran_surat_jalan.*' => 'file|mimes:jpg,jpeg,png,pdf|max:2048',
            'lampiran_foto_barang' => 'nullable|array|max:10',
            'lampiran_foto_barang.*' => 'file|mimes:jpg,jpeg,png,webp|max:2048',
            'delete_attachment_ids' => 'nullable|array',
            'delete_attachment_ids.*' => 'integer',
        ];
    }

    private function validateItems(Request $request): void
    {
        $keys = array_keys($request->id_barang);
        if ($keys !== array_keys($request->jumlah) || $keys !== array_keys($request->harga_beli)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['jumlah' => 'Setiap barang harus memiliki jumlah dan harga beli.']);
        }
        foreach ($keys as $key) {
            $quantity = (int) str_replace('.', '', $request->jumlah[$key]);
            $price = (int) str_replace('.', '', $request->harga_beli[$key]);
            if ($quantity < ($request->filled('id_pengajuan_pembelian') ? 0 : 1) || $quantity > 1000000000 || $price > 1000000000000 || $quantity * $price > 9000000000000000) {
                throw \Illuminate\Validation\ValidationException::withMessages(['jumlah.'.$key => 'Jumlah harus positif dan nominal pembelian dalam batas yang valid.']);
            }
        }
    }

    private function messages(): array
    {
        return [
            'id_pengajuan_pembelian.required' => 'Nomor pengajuan pembelian wajib dipilih.',
            'id_supplier.required' => 'Supplier wajib dipilih.',
            'id_supplier.exists' => 'Supplier tidak ditemukan.',
            'nama_penerima.required' => 'Nama penerima harus diisi.',
            'tanggal.required' => 'Tanggal masuk harus diisi.',
            'jatuh_tempo.date_format' => 'Tanggal jatuh tempo tidak valid.',
            'jatuh_tempo.after_or_equal' => 'Jatuh tempo tidak boleh sebelum tanggal masuk.',
            'id_barang.required' => 'Minimal 1 barang harus diisi.',
            'id_barang.*.required' => 'Barang harus dipilih untuk setiap baris.',
            'id_barang.*.distinct' => 'Barang tidak boleh dipilih lebih dari satu kali.',
            'id_barang.*.exists' => 'Barang yang dipilih tidak valid.',
            'jumlah.required' => 'Jumlah harus diisi.',
            'jumlah.*.required' => 'Jumlah harus diisi untuk setiap barang.',
            'harga_beli.required' => 'Harga beli harus diisi.',
            'harga_beli.*.required' => 'Harga beli harus diisi untuk setiap barang.',
            'lampiran.*.mimes' => 'Lampiran harus berupa JPG, JPEG, PNG, atau PDF.',
            'lampiran.*.max' => 'Ukuran setiap lampiran maksimal 2MB.',
            'lampiran_nota.max' => 'Maksimal 10 file nota pembelian.',
            'lampiran_surat_jalan.max' => 'Maksimal 10 file surat jalan.',
            'lampiran_foto_barang.max' => 'Maksimal 10 foto barang datang.',
            'lampiran_nota.*.mimes' => 'Nota harus berupa JPG, PNG, atau PDF.',
            'lampiran_surat_jalan.*.mimes' => 'Surat jalan harus berupa JPG, PNG, atau PDF.',
            'lampiran_foto_barang.*.mimes' => 'Foto barang datang harus berupa JPG, PNG, atau WEBP.',
            'lampiran_nota.*.max' => 'Ukuran nota maksimal 2 MB per file.',
            'lampiran_surat_jalan.*.max' => 'Ukuran surat jalan maksimal 2 MB per file.',
            'lampiran_foto_barang.*.max' => 'Ukuran foto maksimal 2 MB per file.',

        ];
    }

    private function syncDetail(BarangMasuk $data, Request $request): void
    {
        foreach ($request->id_barang as $index => $idBarang) {
            $jumlah = (int) str_replace('.', '', $request->jumlah[$index]);
            $hargaBeli = (int) str_replace('.', '', $request->harga_beli[$index]);

            if ($jumlah === 0) continue;

            BarangMasukDetail::create([
                'id_masuk' => $data->id,
                'id_barang' => $idBarang,
                'jumlah' => $jumlah,
                'keterangan' => $request->keterangan[$index] ?? '',
                'harga_beli' => $hargaBeli,
                'sub_total' => $hargaBeli * $jumlah,
            ]);
        }
    }

    private function buildSummary(Request $request): array
    {
        $totalHarga = 0;

        foreach ($request->id_barang as $index => $idBarang) {
            $jumlah = (int) str_replace('.', '', $request->jumlah[$index]);
            $hargaBeli = (int) str_replace('.', '', $request->harga_beli[$index]);

            $totalHarga += ($jumlah * $hargaBeli);
        }

        return [
            'total_harga' => $totalHarga,
            'jum_item' => count(array_filter($request->jumlah, fn ($quantity) => (int) str_replace('.', '', $quantity) > 0)),
        ];
    }

    private function storeLampiran(BarangMasuk $data, Request $request): array
    {
        $groups = ['lampiran' => null, 'lampiran_nota' => 'nota',
            'lampiran_surat_jalan' => 'surat_jalan', 'lampiran_foto_barang' => 'foto_barang'];
        $storedFiles = [];
        try {
            foreach ($groups as $field => $category) {
                foreach ($request->file($field, []) as $file) {
                    $directory = public_path(self::LAMPIRAN_DIR);
                    if (!is_dir($directory)) {
                        mkdir($directory, 0755, true);
                    }
                    $extension = strtolower($file->extension());
                    $fileName = Str::uuid() . '.' . $extension;
                    $file->move($directory, $fileName);
                    $storedFiles[] = $fileName;
                    $data->lampiran()->create([
                        'file_name' => $fileName,
                        'file_original_name' => $file->getClientOriginalName(),
                        'file_extension' => $extension,
                        'jenis_lampiran' => $category,
                    ]);
                }
            }
        } catch (\Throwable $error) {
            $this->purgeLampiranFiles($storedFiles);
            throw $error;
        }
        return $storedFiles;
    }

    private function deleteMarkedLampiran(BarangMasuk $data, Request $request): array
    {
        $deleteIds = collect($request->input('delete_attachment_ids', []))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values();

        if ($deleteIds->isEmpty()) {
            return [];
        }

        $lampiranList = $data->lampiran()->whereIn('id', $deleteIds)->get();
        $deletedFiles = [];

        foreach ($lampiranList as $lampiran) {
            if ($lampiran->file_name) {
                $deletedFiles[] = $lampiran->file_name;
            }
            $lampiran->delete();
        }

        return $deletedFiles;
    }

    private function storePaymentProof(Request $request): array
    {
        if (!$request->hasFile('bukti_bayar') || !$request->file('bukti_bayar')->isValid()) {
            return [];
        }

        $directory = public_path(self::BUKTI_BAYAR_DIR);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        $file = $request->file('bukti_bayar');
        $extension = strtolower($file->getClientOriginalExtension());
        $fileName = Str::uuid() . '.' . $extension;
        $file->move($directory, $fileName);

        return [
            'bukti_bayar' => $fileName,
            'bukti_bayar_original_name' => $file->getClientOriginalName(),
            'bukti_bayar_extension' => $extension,
        ];
    }

    private function refreshPaymentStatus(BarangMasuk $data): void
    {
        $terbayar = (int) $data->pembayaran()->sum('jumlah_bayar');
        $totalHarga = (int) $data->total_harga;

        $data->update([
            'terbayar' => $terbayar,
            'status' => $totalHarga > 0 && $terbayar >= $totalHarga ? 1 : 0,
        ]);
    }

    private function getPaymentStatusLabel(BarangMasuk $data): string
    {
        $terbayar = (int) $data->terbayar;
        $totalHarga = (int) $data->total_harga;

        if ($terbayar <= 0) {
            return 'Belum Dibayar';
        }

        if ($terbayar < $totalHarga) {
            return 'Belum Lunas';
        }

        return 'Lunas';
    }

    private function purgeLampiranFiles(array $fileNames): void
    {
        foreach ($fileNames as $fileName) {
            $this->deleteLampiranFile($fileName);
        }
    }

    private function purgePaymentFiles(array $fileNames): void
    {
        foreach ($fileNames as $fileName) {
            $this->deletePaymentFile($fileName);
        }
    }

    private function deleteLampiranFile(?string $fileName): void
    {
        if (!$fileName) {
            return;
        }

        $path = public_path(self::LAMPIRAN_DIR . '/' . $fileName);

        if (file_exists($path)) {
            unlink($path);
        }
    }

    private function deletePaymentFile(?string $fileName): void
    {
        if (!$fileName) {
            return;
        }

        $path = public_path(self::BUKTI_BAYAR_DIR . '/' . $fileName);

        if (file_exists($path)) {
            unlink($path);
        }
    }
}

