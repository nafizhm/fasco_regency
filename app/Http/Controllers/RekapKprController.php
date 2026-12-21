<?php

namespace App\Http\Controllers;

use App\Models\BankKPR;
use App\Models\RekapKpr;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RekapKprController extends Controller
{
    use \App\Traits\InventoryAccess;

    private function permissions(): array
    {
        return (array) DB::table('hak_akses')->join('menu', 'menu.id', '=', 'hak_akses.id_menu')
            ->where('id_user', auth()->id())->where('route_name', 'rekap-kpr.index')->select('hak_akses.*')->first();
    }

    private function banks(): array
    {
        return BankKPR::orderBy('nama')->pluck('nama')
            ->map(fn ($name) => mb_strtoupper(trim($name)))->filter()->unique()->values()->all();
    }

    public function index(Request $request)
    {
        $this->authorizeInventory('rekap-kpr.index');

        return view('admin.rekap_kpr.index', $this->reportData($request) + [
            'banks' => $this->banks(), 'permissions' => $this->permissions(),
        ]);
    }

    public function pdf(Request $request)
    {
        $this->authorizeInventory('rekap-kpr.index');

        return Pdf::loadView('admin.rekap_kpr.pdf', $this->reportData($request))
            ->setPaper('a4', 'landscape')->stream('rekap-kpr.pdf');
    }

    private function reportData(Request $request): array
    {
        $filters = $request->validate(['bank' => 'nullable|string|max:100', 'q' => 'nullable|string|max:255']);
        $bank = isset($filters['bank']) ? mb_strtoupper(trim($filters['bank'])) : '';
        $q = trim($filters['q'] ?? '');
        $items = RekapKpr::query()->when($bank, fn ($query) => $query->where('bank', $bank))
            ->when($q, fn ($query) => $query->where(function ($query) use ($q) {
                foreach (['nama_user', 'blok', 'perumahan', 'keterangan'] as $field) {
                    $query->orWhere($field, 'like', '%'.$q.'%');
                }
            }))->orderBy('id')->get()->groupBy('bank');
        $groups = $items->keys();

        return compact('items', 'groups', 'bank', 'q');
    }

    public function create()
    {
        $this->authorizeInventory('rekap-kpr.index', 'tambah');

        return view('admin.rekap_kpr.form', ['data' => new RekapKpr(['perumahan' => 'FR']), 'banks' => $this->banks()]);
    }

    public function edit($id)
    {
        $this->authorizeInventory('rekap-kpr.index', 'edit');

        return view('admin.rekap_kpr.form', ['data' => RekapKpr::findOrFail($id), 'banks' => $this->banks()]);
    }

    public function show($id)
    {
        $this->authorizeInventory('rekap-kpr.index');

        return view('admin.rekap_kpr.show', ['data' => RekapKpr::findOrFail($id), 'permissions' => $this->permissions()]);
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
        $this->authorizeInventory('rekap-kpr.index', $id ? 'edit' : 'tambah');
        if (is_string($request->input('bank'))) {
            $request->merge(['bank' => mb_strtoupper(trim($request->input('bank')))]);
        }
        $values = $request->validate([
            'bank' => ['required', 'string', 'max:100', Rule::in($this->banks())], 'nama_user' => 'required|string|max:255', 'blok' => 'nullable|string|max:100',
            'tanggal_booking' => 'nullable|date_format:Y-m-d', 'tanggal_itj' => 'nullable|date_format:Y-m-d', 'tanggal_masuk' => 'nullable|date_format:Y-m-d',
            'keterangan' => 'nullable|string|max:5000', 'perumahan' => 'required|string|max:150', 'tandai_merah' => 'nullable|boolean',
        ], ['bank.in' => 'Pilih bank yang terdaftar di master Bank KPR.']);
        $values['bank'] = mb_strtoupper(trim($values['bank']));
        $values['tandai_merah'] = $request->boolean('tandai_merah');
        $data = $id ? RekapKpr::findOrFail($id) : new RekapKpr;
        $data->fill($values)->save();

        return redirect()->route('rekap-kpr.index')->with('success', 'Rekap KPR berhasil disimpan.');
    }

    public function destroy($id)
    {
        $this->authorizeInventory('rekap-kpr.index', 'hapus');
        RekapKpr::findOrFail($id)->delete();

        return redirect()->route('rekap-kpr.index')->with('success','Rekap KPR berhasil dihapus.');
    }
}
