<?php

namespace Tests\Feature;

use App\Models\Customer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DashboardBankProcessTest extends TestCase
{
    public function test_bank_process_counts_customers_with_sp3k_and_no_completed_akad_once(): void
    {
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::create('customer', function (Blueprint $table) {
            $table->id(); $table->integer('id_lokasi'); $table->integer('stt_arsip')->default(0);
        });
        Schema::create('wawancara', function (Blueprint $table) {
            $table->id(); $table->integer('id_customer'); $table->integer('status')->default(1);
        });
        Schema::create('wawancara_sp3k', function (Blueprint $table) {
            $table->id(); $table->integer('id_wawancara'); $table->integer('status')->default(1);
        });
        Schema::create('detail_akad', function (Blueprint $table) {
            $table->id(); $table->integer('id_customer'); $table->integer('status');
        });
        foreach ([1, 2, 3, 4, 5, 6] as $id) {
            DB::table('customer')->insert(['id' => $id, 'id_lokasi' => $id === 6 ? 2 : 1, 'stt_arsip' => $id === 4 ? 1 : 0]);
            DB::table('wawancara')->insert(['id' => $id, 'id_customer' => $id]);
            if ($id !== 1) DB::table('wawancara_sp3k')->insert(['id_wawancara' => $id]);
        }
        // Repeated interviews/SP3Ks must not count a customer multiple times.
        DB::table('wawancara')->insert(['id' => 7, 'id_customer' => 2]);
        DB::table('wawancara_sp3k')->insert([['id_wawancara' => 2], ['id_wawancara' => 7]]);
        DB::table('detail_akad')->insert([
            ['id_customer' => 3, 'status' => 2],
            ['id_customer' => 5, 'status' => 1],
        ]);
        $this->assertEqualsCanonicalizing([2, 5, 6], Customer::prosesBank()->pluck('id')->all());
        $this->assertSame(2, Customer::prosesBank()->where('id_lokasi', 1)->count());
        $this->assertSame(1, Customer::prosesBank()->where('id_lokasi', 2)->count());
        DB::table('detail_akad')->insert(['id_customer' => 2, 'status' => 2]);
        $this->assertEqualsCanonicalizing([5, 6], Customer::prosesBank()->pluck('id')->all());
    }
}
