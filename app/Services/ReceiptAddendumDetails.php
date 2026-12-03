<?php

namespace App\Services;

use Illuminate\Support\Collection;

class ReceiptAddendumDetails
{
    public function rows(Collection $bills): Collection
    {
        return $bills->filter(function ($bill) {
            foreach ([$bill->kategori?->kategori, $bill->deskripsi] as $label) {
                if (preg_match('/^(?:add|addendum|adendum)\b/iu', trim($label ?? ''))) {
                    return true;
                }
            }

            return false;
        })->values();
    }
}
