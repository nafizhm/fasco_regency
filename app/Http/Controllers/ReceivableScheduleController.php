<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\InstallmentReceivableService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReceivableScheduleController extends Controller
{
    use \App\Traits\InventoryAccess;

    public function edit($id, InstallmentReceivableService $service)
    {
        $this->authorizeInventory('pembayaran.index', 'edit');
        $customer = Customer::findOrFail($id);
        $payments = $service->payments($id)->orderByDesc('tanggal')->orderByDesc('id')->get();
        $allocations = DB::table('piutang_cicilan_alokasi')->whereIn('id_cicilan', DB::table('piutang_cicilan')->where('id_customer', $id)->select('id'))->get()->groupBy('id_cicilan');
        $rows = DB::table('piutang_cicilan')->where('id_customer', $id)->orderBy('jatuh_tempo')->orderBy('id')->get()
            ->map(fn ($row) => ['jatuh_tempo' => $row->jatuh_tempo, 'nominal' => $row->nominal, 'keterangan' => $row->keterangan,
                'alokasi' => $allocations->get($row->id, collect())->map(fn ($a) => ['id_pemasukan' => $a->id_pemasukan, 'nominal' => $a->nominal])->all()])->all();

        return view('admin.dashboard.receivable-schedule', compact('customer', 'payments', 'rows'));
    }

    public function update(Request $request, $id, InstallmentReceivableService $service)
    {
        $this->authorizeInventory('pembayaran.index', 'edit');
        $money = ['required', 'regex:/^[0-9]+$/', 'numeric', 'min:1', 'max:999999999999'];
        $values = $request->validate([
            'jadwal' => 'nullable|array|max:100',
            'jadwal.*.jatuh_tempo' => 'required|date_format:Y-m-d',
            'jadwal.*.nominal' => $money,
            'jadwal.*.keterangan' => 'nullable|string|max:255',
            'jadwal.*.alokasi' => 'nullable|array|max:100',
            'jadwal.*.alokasi.*.id_pemasukan' => 'required|integer',
            'jadwal.*.alokasi.*.nominal' => $money,
        ]);
        DB::transaction(function () use ($values, $id, $service) {
            Customer::lockForUpdate()->findOrFail($id);
            $payments = $service->payments($id)->lockForUpdate()->get()->keyBy('id');
            $used = [];
            foreach ($values['jadwal'] ?? [] as $key => $row) {
                $sum = 0;
                $seen = [];
                foreach ($row['alokasi'] ?? [] as $aKey => $allocation) {
                    $payment = $payments->get($allocation['id_pemasukan']);
                    $amount = (int) $allocation['nominal'];
                    $used[$allocation['id_pemasukan']] = ($used[$allocation['id_pemasukan']] ?? 0) + $amount;
                    if (! $payment || isset($seen[$allocation['id_pemasukan']]) || $used[$allocation['id_pemasukan']] > (int) $payment->nominal) {
                        throw ValidationException::withMessages(["jadwal.$key.alokasi.$aKey.nominal" => 'Pembayaran tidak sesuai customer, dipilih berulang, atau alokasinya melebihi nominal pembayaran.']);
                    }
                    $seen[$allocation['id_pemasukan']] = true;
                    $sum += $amount;
                }
                if ($sum > (int) $row['nominal']) {
                    throw ValidationException::withMessages(["jadwal.$key.nominal" => 'Total alokasi tidak boleh melebihi nominal cicilan.']);
                }
            }
            $ids = DB::table('piutang_cicilan')->where('id_customer', $id)->pluck('id');
            DB::table('piutang_cicilan_alokasi')->whereIn('id_cicilan', $ids)->delete();
            DB::table('piutang_cicilan')->where('id_customer', $id)->delete();
            foreach ($values['jadwal'] ?? [] as $row) {
                $scheduleId = DB::table('piutang_cicilan')->insertGetId(['id_customer' => $id, 'jatuh_tempo' => $row['jatuh_tempo'], 'nominal' => $row['nominal'], 'keterangan' => $row['keterangan'] ?? null]);
                foreach ($row['alokasi'] ?? [] as $allocation) {
                    DB::table('piutang_cicilan_alokasi')->insert(['id_cicilan' => $scheduleId, 'id_pemasukan' => $allocation['id_pemasukan'], 'nominal' => $allocation['nominal']]);
                }
            }
        });

        return redirect()->route('receivable-schedule.edit', $id)->with('success', 'Jadwal cicilan dan alokasi pembayaran berhasil disimpan.');
    }
}
