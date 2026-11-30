<?php

namespace App\Http\Controllers;

use App\Models\InvoiceIpl;
use App\Models\PengaturanMedia;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class InvoiceIplController extends Controller
{
    use \App\Traits\InventoryAccess;

    private function permissions(): array
    {
        return (array) DB::table('hak_akses')->join('menu', 'menu.id', '=', 'hak_akses.id_menu')->where('id_user', auth()->id())->where('route_name', 'invoice-ipl.index')->select('hak_akses.*')->first();
    }

    public function index()
    {
        $this->authorizeInventory('invoice-ipl.index');

        return view('admin.invoice_ipl.index', ['items' => InvoiceIpl::with('pembayaran')->orderByDesc('id')->get(), 'permissions' => $this->permissions()]);
    }

    public function create()
    {
        $this->authorizeInventory('invoice-ipl.index', 'tambah');
        $data = new InvoiceIpl(['nomor' => 'IPL-'.now('Asia/Jakarta')->format('Ymd').'-'.strtoupper(\Illuminate\Support\Str::random(6)),
            'tanggal_stu' => now('Asia/Jakarta')->toDateString(), 'jatuh_tempo' => now('Asia/Jakarta')->addYear()->toDateString(),
            'nominal_tahun' => 0, 'jabatan' => 'PT. Dwi Raka Graha']);

        return view('admin.invoice_ipl.form', compact('data'));
    }

    public function edit($id)
    {
        $this->authorizeInventory('invoice-ipl.index', 'edit');

        return view('admin.invoice_ipl.form', ['data' => InvoiceIpl::with('pembayaran')->findOrFail($id)]);
    }

    public function show($id)
    {
        $this->authorizeInventory('invoice-ipl.index');

        return view('admin.invoice_ipl.show', ['data' => InvoiceIpl::with('pembayaran')->findOrFail($id), 'permissions' => $this->permissions()]);
    }

    public function store(Request $request)
    {
        return $this->save($request);
    }

    public function update(Request $request, $id)
    {
        return $this->save($request, $id);
    }

    private function save(Request $request, $id = null)
    {
        $this->authorizeInventory('invoice-ipl.index', $id ? 'edit' : 'tambah');
        $money = ['required', 'regex:/^[0-9]+$/', 'numeric', 'min:0', 'max:999999999999'];
        $values = $request->validate([
            'nomor' => ['required', 'string', 'max:100', Rule::unique('invoice_ipl')->ignore($id)],
            'nama' => 'required|string|max:255', 'alamat' => 'required|string|max:3000',
            'tanggal_stu' => 'required|date_format:Y-m-d', 'jatuh_tempo' => 'required|date_format:Y-m-d|after_or_equal:tanggal_stu',
            'nominal_tahun' => $money,
            'status_ipl' => ['sometimes', 'required', Rule::in(array_keys(InvoiceIpl::STATUS_IPL))],
            'keterangan' => 'nullable|string|max:3000',
            'pembayaran' => 'nullable|array|max:100', 'pembayaran.*.tanggal' => 'required|date_format:Y-m-d',
            'pembayaran.*.nominal' => $money, 'pembayaran.*.transaksi' => ['required', Rule::in(['Transfer', 'Tunai', 'QRIS', 'Debit', 'Lainnya'])],
            'pembayaran.*.keterangan' => 'nullable|string|max:1000',
            'pembayaran.*.id' => ['nullable', 'integer', 'distinct', Rule::exists('invoice_ipl_pembayaran', 'id')->where('id_invoice', $id ?? 0)],
            'pembayaran.*.bukti_bayar' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'pembayaran.*.hapus_bukti' => 'nullable|boolean',
        ]);
        $uploaded = [];
        $obsolete = [];
        try {
            DB::transaction(function () use ($id, $values, &$uploaded, &$obsolete) {
                $data = $id ? InvoiceIpl::lockForUpdate()->findOrFail($id) : new InvoiceIpl;
                $data->fill(array_merge(collect($values)->except('pembayaran')->all(), InvoiceIpl::PERUSAHAAN))->save();
                $existing = $data->pembayaran()->get()->keyBy('id');
                $obsolete = $existing->pluck('bukti_bayar')->filter()->all();
                $data->pembayaran()->delete();
                foreach ($values['pembayaran'] ?? [] as $line) {
                    $path = ! empty($line['hapus_bukti']) ? null : $existing->get($line['id'] ?? null)?->bukti_bayar;
                    if (! empty($line['bukti_bayar'])) {
                        $path = $line['bukti_bayar']->store('invoice-ipl/bukti', 'local');
                        if (! $path) {
                            throw new \RuntimeException('Bukti bayar gagal disimpan.');
                        }
                        $uploaded[] = $path;
                    } elseif ($path) {
                        $obsolete = array_diff($obsolete, [$path]);
                    }
                    unset($line['id'], $line['hapus_bukti']);
                    $line['bukti_bayar'] = $path;
                    $data->pembayaran()->create($line);
                }
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($uploaded);
            throw $exception;
        }
        Storage::disk('local')->delete($obsolete);

        return redirect()->route('invoice-ipl.index')->with('success', 'Invoice IPL berhasil disimpan.');
    }

    public function destroy($id)
    {
        $this->authorizeInventory('invoice-ipl.index', 'hapus');
        $files = DB::transaction(function () use ($id) {
            $data = InvoiceIpl::lockForUpdate()->findOrFail($id);
            $files = $data->pembayaran()->pluck('bukti_bayar')->filter()->all();
            $data->pembayaran()->delete();
            $data->delete();

            return $files;
        });
        Storage::disk('local')->delete($files);

        return redirect()->route('invoice-ipl.index')->with('success', 'Invoice IPL berhasil dihapus.');
    }

    public function bukti($id, $payment)
    {
        $this->authorizeInventory('invoice-ipl.index', 'edit');
        $line = InvoiceIpl::findOrFail($id)->pembayaran()->findOrFail($payment);
        abort_unless($line->bukti_bayar && Storage::disk('local')->exists($line->bukti_bayar), 404);

        return response()->file(Storage::disk('local')->path($line->bukti_bayar), ['X-Content-Type-Options' => 'nosniff']);
    }

    public function pdf($id)
    {
        $this->authorizeInventory('invoice-ipl.index');
        $data = InvoiceIpl::with('pembayaran')->findOrFail($id);
        $logoData = null;
        $file = PengaturanMedia::where('jenis_data', 'Logo Login')->value('nama_file');
        if ($file) {
            $path = public_path('config_media/'.$file);
            if (is_file($path) && ($info = @getimagesize($path)) && $info[0] * $info[1] <= 4000000) {
                $logoData = 'data:'.$info['mime'].';base64,'.base64_encode(file_get_contents($path));
            }
        }

        return Pdf::loadView('admin.invoice_ipl.pdf', compact('data', 'logoData'))->setPaper('a4', 'portrait')->stream('invoice-ipl-'.$data->id.'.pdf');
    }
}
