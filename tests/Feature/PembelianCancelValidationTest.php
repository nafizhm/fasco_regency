<?php

namespace Tests\Feature;

use App\Http\Controllers\Transaksi\PembelianCancelController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PembelianCancelValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::create('customer', function (Blueprint $table) {
            $table->id();
            $table->integer('id_kavling')->nullable();
            $table->integer('id_lokasi')->nullable();
            $table->boolean('stt_arsip')->default(false);
        });
        Schema::create('kavling_peta', fn (Blueprint $table) => $table->id());
        Schema::create('lokasi_kavling', fn (Blueprint $table) => $table->id());
        DB::table('customer')->insert(['id' => 1]);
        Route::post('/_test/pembelian-cancel', [PembelianCancelController::class, 'store']);
    }

    private function payload(): array
    {
        return ['tgl_batal' => '2026-12-07', 'id_customer' => 1,
            'keterangan_batal' => 'Pembatalan', 'biaya_admin' => '0', 'jumlah_bayar' => '2500000'];
    }

    public function test_missing_unit_returns_validation_error_without_changing_customer(): void
    {
        $this->postJson('/_test/pembelian-cancel', $this->payload())
            ->assertUnprocessable()->assertJsonValidationErrors('id_customer');
        $this->assertSame(0, DB::transactionLevel());
        $this->assertDatabaseHas('customer', ['id' => 1, 'stt_arsip' => 0]);
    }

    public function test_invalid_amounts_are_rejected(): void
    {
        foreach (['-1', '1.5', 'abc', '1,5'] as $amount) {
            $this->postJson('/_test/pembelian-cancel', array_replace($this->payload(), [
                'biaya_admin' => $amount, 'jumlah_bayar' => $amount,
            ]))->assertUnprocessable()->assertJsonValidationErrors(['biaya_admin', 'jumlah_bayar']);
        }
    }
}
