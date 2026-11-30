<?php

namespace App\Services;

use App\Models\KavlingPeta;

class SiteplanSalesReport
{
    public function report(int $year): array
    {
        $units = KavlingPeta::withBookingState()->with('customer')->get();
        $monthly = array_fill(1, 12, ['proses' => 0, 'sold' => 0]);
        $yearly = [];
        $missing = 0;
        foreach ($units as $unit) {
            $status = SiteplanColors::status($unit);
            if (! in_array($status, ['proses', 'sold'], true)) {
                continue;
            }
            $saleYear = (int) $unit->tahun_penjualan;
            $month = (int) $unit->bulan_penjualan;
            if ($saleYear < 2000 || $saleYear > 2100 || $month < 1 || $month > 12) {
                $missing++;

                continue;
            }
            $yearly[$saleYear] ??= ['proses' => 0, 'sold' => 0];
            $yearly[$saleYear][$status]++;
            if ($saleYear === $year) {
                $monthly[$month][$status]++;
            }
        }
        $yearly[$year] ??= ['proses' => 0, 'sold' => 0];
        $yearly[(int) now('Asia/Jakarta')->year] ??= ['proses' => 0, 'sold' => 0];
        ksort($yearly);

        return ['monthly' => $monthly, 'yearly' => $yearly, 'missing' => $missing];
    }
}
