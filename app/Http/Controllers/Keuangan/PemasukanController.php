<?php
namespace App\Http\Controllers\Keuangan;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Pengaturan\HakAksesController;
use App\Models\Bank;
use App\Models\KategoriTransaksi;
use App\Models\Pemasukan;
use App\Models\Piutang;
use App\Traits\LogAktivitasTrait;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class PemasukanController extends Controller
{
    use LogAktivitasTrait;
    public function index(Request $request)
    {
        Carbon::setLocale('id');

        $permissions = HakAksesController::getUserPermissions();

        if ($request->ajax()) {
            $request->validate([
                'tanggal_awal' => ['nullable', 'date_format:Y-m-d'],
                'tanggal_akhir' => ['nullable', 'date_format:Y-m-d', ...($request->filled('tanggal_awal') ? ['after_or_equal:tanggal_awal'] : [])],
            ], [
                'tanggal_akhir.after_or_equal' => 'Tanggal akhir harus sama dengan atau setelah tanggal awal.',
            ]);

            $data = Pemasukan::ownedByCurrentUser()->with(['kategori'])
                ->where(function ($query) {
                    $query->whereNull('id_customer')->orWhere('id_customer', 0);
                })
                ->orderByDesc('tanggal');

            if ($request->filled('filter_tanggal')) {
                $data->whereDate('tanggal', $request->filter_tanggal);
            }
            if ($request->filled('tanggal_awal')) {
                $data->whereDate('tanggal', '>=', $request->tanggal_awal);
            }
            if ($request->filled('tanggal_akhir')) {
                $data->whereDate('tanggal', '<=', $request->tanggal_akhir);
            }

            return DataTables::of($data)
                ->addColumn('nominal_total', fn ($row) => (string) $row->nominal)
                ->addIndexColumn()
                ->addColumn('tanggal', function ($row) {
                    return Carbon::parse($row->tanggal)->translatedFormat('j F Y');
                })
                ->editColumn('nominal', function ($row) {
                    return '
                    <div class="d-flex justify-content-between harga-format w-100">
                        <span>Rp.</span>
                        <span>' . number_format($row->nominal, 0, ',', '.') . '</span>
                    </div>';
                })
                ->addColumn('rekening', function ($row) {
                    $bank = Bank::find($row->id_bank);
                    return $bank ? $bank->nama : 'Bank Tidak Diketahui';
                })
                ->addColumn('id_kategori_transaksi', function ($row) {
                    $kategori = KategoriTransaksi::find($row->id_kategori_transaksi);
                    $nama     = $kategori ? $kategori->kategori : 'Tidak Diketahui';
                    return $nama;
                })
                ->filter(function ($query) use ($request) {
                    if ($request->has('search') && $request->input('search.value') != '') {
                        $search = $request->input('search.value');

                        $bankIds     = Bank::where('nama', 'like', "%$search%")->pluck('id');
                        $kategoriIds = KategoriTransaksi::where('kategori', 'like', "%$search%")->pluck('id');

                        $query->where(function ($q) use ($bankIds, $kategoriIds, $search) {
                            $q->whereIn('id_bank', $bankIds)
                                ->orWhereIn('id_kategori_transaksi', $kategoriIds)
                                ->orWhere('keterangan', 'like', "%$search%");
                        });
                    }
                })
                ->filterColumn('tanggal', function ($query, $keyword) {
                    $query->where(function ($q) use ($keyword) {
                        $q->WhereDate('tanggal', 'like', "%{$keyword}%");
                    });
                })
                ->addColumn('action', function ($row) use ($permissions) {
                    $editUrl   = route('pemasukan.edit', $row->id);
                    $detailUrl = route('pemasukan.show', $row->id);
                    $deleteUrl = route('pemasukan.destroy', $row->id);

                    $isDetailOnly = $row->id_hutang != 0 || $row->id_customer != 0 || $row->id_mutasi != 0;

                    $btn = '<div class="d-flex justify-content-center">';

                    if ($row->lampiran) {
                        $attachmentUrl = asset('assets/keuangan/pemasukan/' . rawurlencode(basename($row->lampiran)));
                        $btn .= '<button type="button" class="btn btn-info btn-sm mx-1 attachment-button"'
                            . ' data-url="' . e($attachmentUrl) . '"'
                            . ' data-filename="' . e(basename($row->lampiran)) . '"'
                            . ' title="Lihat Lampiran" aria-label="Lihat Lampiran">'
                            . '<i class="fas fa-paperclip" aria-hidden="true"></i></button>';
                    }

                    if ($isDetailOnly) {
                        $btn .= '<button class="btn btn-primary btn-sm mx-1 detail-button" title="Lihat Detail" aria-label="Lihat Detail"
            data-id="' . e($row->id) . '"
            data-url="' . e($detailUrl) . '">
            <i class="fas fa-eye" aria-hidden="true"></i>
        </button>';
                    } else {
                        if ($permissions['edit']) {
                            $btn .= '<button class="btn btn-primary btn-sm mx-1 edit-button" title="Edit" aria-label="Edit"
                data-id="' . e($row->id) . '"
                data-url="' . e($editUrl) . '">
                <i class="fas fa-edit" aria-hidden="true"></i>
            </button>';
                        }
                    }

                    if ($permissions['hapus']) {
                        if ($isDetailOnly) {
                            $btn .= '<button class="btn btn-danger btn-sm mx-1" title="Hapus tidak tersedia" aria-label="Hapus tidak tersedia" disabled>
                <i class="fas fa-trash" aria-hidden="true"></i>
            </button>';
                        } else {
                            $btn .= '<form action="' . e($deleteUrl) . '" method="POST" style="display:inline;">
                ' . csrf_field() . method_field('DELETE') . '
                <button type="submit" class="delete-button btn btn-danger btn-sm mx-1" title="Hapus" aria-label="Hapus">
                    <i class="fas fa-trash" aria-hidden="true"></i>
                </button>
            </form>';
                        }
                    }

                    $btn .= '</div>';
                    return $btn;
                })

                ->rawColumns(['action', 'tanggal', 'nominal', 'id_kategori_transaksi'])
                ->make(true);
        }

        $paymentCategoryId = KategoriTransaksi::where('kategori', 'Pembayaran Piutang')->where('jenis_kategori', 'PEMASUKAN')->value('id');
        $kategoriTransaksi = KategoriTransaksi::where('jenis_kategori', 'PEMASUKAN')
            ->where(fn ($query) => $query->whereNotIn('id', [1, 2, 3, 4, 5, 6, 7, 17, 19, 20])->orWhere('id', $paymentCategoryId))
            ->get();

        $kategoriTransaksiDetail = KategoriTransaksi::where('jenis_kategori', 'PEMASUKAN')
            ->get();

        app(\App\Services\PiutangPaymentService::class)->syncAll();
        $PiutangList = Piutang::with('customer')->where('sisa_bayar', '>', 0)
            ->orderBy('id_customer')->orderBy('id')->get();


        return view('admin.keuangan.pemasukan.index', compact('paymentCategoryId', 'permissions', 'kategoriTransaksi', 'kategoriTransaksiDetail', 'PiutangList'));
    }
    public function edit($id)
    {
        $list = Pemasukan::ownedByCurrentUser()->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'data'   => $list,
        ]);
    }

    public function show($id)
    {
        $list = Pemasukan::ownedByCurrentUser()->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'data'   => $list,
        ]);
    }

    public function store(Request $request)
    {
        abort_if(KategoriTransaksi::where('kategori', 'Pencairan KPR')->whereKey($request->id_kategori_transaksi)->exists(),
            422, 'Input pencairan KPR melalui detail pembayaran agar akad dan batas plafon diperiksa.');
        $request->validate([
            'tanggal'               => 'required|date',
            'nominal'               => 'required',
            'lampiran'              => 'required|file|mimes:jpg,jpeg,png,pdf|max:2048',
            'id_kategori_transaksi' => 'required',
            'id_piutang'            => 'required_if:id_kategori_transaksi,' . KategoriTransaksi::where('kategori', 'Pembayaran Piutang')->where('jenis_kategori', 'PEMASUKAN')->value('id') . '|nullable|integer|min:1|exists:piutang,id',
        ], [
            'tanggal.required'               => 'Tanggal wajib diisi.',
            'tanggal.date'                   => 'Tanggal harus berupa tanggal.',
            'nominal.required'               => 'Nominal wajib diisi.',
            'lampiran.required'              => 'Lampiran wajib diisi.',
            'lampiran.file'                  => 'Lampiran harus berupa file.',
            'lampiran.mimes'                 => 'Format lampiran harus jpg, jpeg, png, atau pdf.',
            'lampiran.max'                   => 'Ukuran file maksimal 2MB.',
            'id_kategori_transaksi.required' => 'Kategori transaksi wajib dipilih.',
            'id_piutang.required_if'         => 'Piutang wajib dipilih',
        ]);

        if (! empty($request->id_piutang)) {
            app(\App\Services\PiutangPaymentService::class)->syncPiutang($request->id_piutang);
            $piutang = Piutang::find($request->id_piutang);

            if ($piutang) {
                $nominalInput = (int) str_replace('.', '', $request->nominal);

                if ($nominalInput > $piutang->sisa_bayar) {
                    return response()->json([
                        'errors' => ['nominal' => ['Nominal tidak boleh lebih besar dari sisa piutang.']],
                    ], 422);
                }
            }
        }

        $db = [
            'id_piutang'            => $request->id_piutang ?? 0,
            'id_customer'           => isset($piutang) ? ($piutang->id_customer ?? 0) : 0,
            'id_lokasi'             => isset($piutang) ? ($piutang->customer?->id_lokasi ?? 0) : 0,
            'id_hutang'             => 0,
            'id_invoice'            => 0,
            'id_mutasi'             => 0,
            'id_bank'               => 0,
            'tanggal'               => $request->tanggal,
            'nominal'               => str_replace('.', '', $request->nominal),
            'id_kategori_transaksi' => $request->id_kategori_transaksi,
            'keterangan'            => $request->keterangan ?? '',
        ];

        if ($request->hasFile('lampiran')) {

            $file = $request->file('lampiran');
            $ext  = $file->getClientOriginalExtension();

            $filename = Str::random(25) . '.' . $ext;
            $file->move(public_path('assets/keuangan/pemasukan/'), $filename);

            $db['lampiran'] = $filename;
        }

        $pk = new Pemasukan($db);
        $pk->created_by = auth()->id();
        $pk->save();
        $this->logCreate('Pemasukan', $pk->id);

        return response()->json(['status' => 'success']);
    }

    public function update(Request $request, $id)
    {
        $data = Pemasukan::ownedByCurrentUser()->findOrFail($id);
        abort_if($data->plafon_sp3k !== null, 422, 'Pencairan KPR dikelola melalui detail pembayaran.');

        $rules = [
            'tanggal' => 'required|date',
            'nominal' => 'required',
        ];

        if ($request->id_kategori_transaksi == 2) {
            $rules['id_kategori_transaksi'] = 'required';
        }

        if (empty($data->lampiran)) {
            $rules['lampiran'] = 'required|file|mimes:jpg,jpeg,png,pdf|max:2048';
        } elseif ($request->hasFile('lampiran')) {
            $rules['lampiran'] = 'file|mimes:jpg,jpeg,png,pdf|max:2048';
        }

        $request->validate($rules, [
            'tanggal.required'  => 'Tanggal wajib diisi.',
            'tanggal.date'      => 'Tanggal harus berupa tanggal.',
            'nominal.required'  => 'Nominal wajib diisi.',
            'lampiran.required' => 'Lampiran wajib diisi.',
            'lampiran.file'     => 'Lampiran harus berupa file.',
            'lampiran.mimes'    => 'Format lampiran harus jpg, jpeg, png, atau pdf.',
            'lampiran.max'      => 'Ukuran file maksimal 2MB.',
        ]);

        $db = [
            'tanggal'    => $request->tanggal,
            'keterangan' => $request->keterangan ?? '',
            'nominal'    => str_replace('.', '', $request->nominal),
        ];

        if ($request->hasFile('lampiran')) {
            if (! empty($data->lampiran) && file_exists(public_path('assets/keuangan/pemasukan/' . $data->lampiran))) {
                unlink(public_path('assets/keuangan/pemasukan/' . $data->lampiran));
            }

            $file = $request->file('lampiran');
            $ext  = $file->getClientOriginalExtension();

            $filename = Str::random(25) . '.' . $ext;
            $file->move(public_path('assets/keuangan/pemasukan/'), $filename);

            $db['lampiran'] = $filename;
        }

        if ($request->has('id_piutang')) {
            $request->validate(['id_piutang' => 'nullable|integer|min:1|exists:piutang,id']);
            $db['id_piutang'] = $request->id_piutang ?? 0;
        }

        $data->update($db);
        $this->logEdit('Pemasukan', $data->id);

        return response()->json(['status' => 'success']);
    }

    public function destroy($id)
    {
        $data = Pemasukan::ownedByCurrentUser()->findOrFail($id);
        abort_if($data->plafon_sp3k !== null, 422, 'Pencairan KPR dikelola melalui detail pembayaran.');
        if (! empty($data->lampiran) && file_exists(public_path('assets/keuangan/pemasukan/' . $data->lampiran))) {
            unlink(public_path('assets/keuangan/pemasukan/' . $data->lampiran));
        }

        $this->logDelete('Pemasukan', $data->id);
        $data->delete();

        return response()->json(['status' => 'success']);
    }
}
