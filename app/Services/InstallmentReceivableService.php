<?php

namespace App\Services;

use App\Models\KategoriTransaksi;
use App\Models\Pemasukan;
use Illuminate\Support\Facades\DB;

class InstallmentReceivableService
{
    public function periods(int $customerId)
    {
        $customer = \App\Models\Customer::findOrFail($customerId);
        $this->annotate(collect([$customer]), true);

        return collect($customer->jadwal_cicilan ?? [])->map(fn ($row) => (object) array_merge($row, [
            'periode' => \Carbon\Carbon::parse($row['jatuh_tempo'])->locale('id')->translatedFormat('F Y'),
        ]));
    }

    public function allocatePayment(\App\Models\Pemasukan $payment, int $scheduleId, string $field = 'id_cicilan'): int
    {
        $schedule = DB::table('piutang_cicilan')->where('id', $scheduleId)->where('id_customer', $payment->id_customer)->lockForUpdate()->first();
        if (! $schedule || ! $this->payments($payment->id_customer)->whereKey($payment->id)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([$field => 'Cicilan atau jenis pembayaran tidak sesuai.']);
        }
        $remaining = $this->periods($payment->id_customer)->firstWhere('id', $scheduleId)?->sisa ?? 0;
        $alreadyUsed = DB::table('piutang_cicilan_alokasi')->where('id_pemasukan', $payment->id)->sum('nominal');
        $amount = min(max(0, (int) $payment->nominal - (int) $alreadyUsed), $remaining);
        if ($amount < 1) {
            throw \Illuminate\Validation\ValidationException::withMessages([$field => 'Cicilan sudah dialokasikan penuh. Periksa Jadwal Cicilan atau pilih cicilan lain.']);
        }
        DB::table('piutang_cicilan_alokasi')->insert(['id_cicilan' => $scheduleId, 'id_pemasukan' => $payment->id, 'nominal' => $amount]);

        return $amount;
    }

    public function payments(int $customerId)
    {
        return Pemasukan::where('id_customer', $customerId)
            ->whereNotIn('id_kategori_transaksi', KategoriTransaksi::where('kategori', 'Pencairan KPR')->pluck('id'))
            ->where(fn ($q) => $q->whereNull('keterangan')->orWhere('keterangan', 'NOT LIKE', 'Biaya ganti nama%'));
    }

    public function annotate($customers, bool $includeFuture = false): void
    {
        $schedules = DB::table('piutang_cicilan')->whereIn('id_customer', $customers->pluck('id'))
            ->orderBy('jatuh_tempo')->orderBy('id')->get()->groupBy('id_customer');
        if ($schedules->isEmpty()) {
            return;
        }
        $allocations = DB::table('piutang_cicilan_alokasi')->whereIn('id_cicilan', $schedules->flatten(1)->pluck('id'))->get()->groupBy('id_cicilan');
        $today = now('Asia/Jakarta')->toDateString();
        foreach ($customers as $customer) {
            $rows = $schedules->get($customer->id);
            if (! $rows) {
                continue;
            }
            $payments = $this->payments($customer->id)->when(! $includeFuture, fn ($query) => $query->whereDate('tanggal', '<=', $today))->get()->keyBy('id');
            $available = $payments->map(fn ($payment) => max(0, (int) $payment->nominal))->all();
            $nextDue = null;
            $dueBalance = 0;
            $details = [];
            foreach ($rows as $row) {
                $paid = 0;
                foreach ($allocations->get($row->id, collect()) as $allocation) {
                    $amount = min((int) $allocation->nominal, $available[$allocation->id_pemasukan] ?? 0, max(0, (int) $row->nominal - $paid));
                    $paid += $amount;
                    $available[$allocation->id_pemasukan] = ($available[$allocation->id_pemasukan] ?? 0) - $amount;
                }
                $remaining = max(0, (int) $row->nominal - $paid);
                if ($remaining > 0) {
                    $nextDue ??= $row->jatuh_tempo;
                    if ($row->jatuh_tempo <= $today) {
                        $dueBalance += $remaining;
                    }
                }
                $details[] = ['id' => $row->id, 'jatuh_tempo' => $row->jatuh_tempo, 'nominal' => (int) $row->nominal, 'terbayar' => $paid, 'sisa' => $remaining, 'keterangan' => $row->keterangan];
            }
            $customer->tanggal_jatuh_tempo = $nextDue;
            $customer->jadwal_cicilan = $details;
            $customer->sisa_jatuh_tempo = $dueBalance;
        }
    }
}
