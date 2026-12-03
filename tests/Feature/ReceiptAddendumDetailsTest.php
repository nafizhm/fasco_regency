<?php

namespace Tests\Feature;

use App\Models\KategoriTransaksi;
use App\Models\Piutang;
use App\Services\ReceiptAddendumDetails;
use Tests\TestCase;

class ReceiptAddendumDetailsTest extends TestCase
{
    public function test_addendum_details_use_actual_bills_and_exclude_house_price_and_dp(): void
    {
        $bills = collect();
        foreach ([
            ['Harga Rumah Blok 16', null, 620000000],
            ['Add', 'ADD', 4485975],
            ['Tambahan pekerjaan <pagar>', 'Addendum User', 1000000],
            ['Adendum dapur', null, 500000],
            ['DP KPR', null, 11000000],
            ['Alamat tambahan', 'Administrasi', 200000],
        ] as [$description, $category, $amount]) {
            $bill = new Piutang(['deskripsi' => $description, 'nominal' => $amount]);
            $bill->setRelation('kategori', $category ? new KategoriTransaksi(['kategori' => $category]) : null);
            $bills->push($bill);
        }
        $addendum = (new ReceiptAddendumDetails)->rows($bills);
        $this->assertCount(3, $addendum);
        $this->assertEquals(5985975, $addendum->sum('nominal'));
        $html = view('admin.pembayaran.rekap-addendum', compact('addendum'))->render();
        $this->assertStringContainsString('4.485.975', $html);
        $this->assertStringContainsString('5.985.975', $html);
        $this->assertStringContainsString('&lt;pagar&gt;', $html);
        $this->assertStringNotContainsString('Harga Rumah', $html);
        $this->assertCount(0, (new ReceiptAddendumDetails)->rows(collect()));
    }
}
