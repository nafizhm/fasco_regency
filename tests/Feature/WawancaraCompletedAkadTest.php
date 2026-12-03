<?php

namespace Tests\Feature;

use App\Http\Controllers\Transaksi\WawancaraController;
use App\Services\Sp3kExpiryService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WawancaraCompletedAkadTest extends TestCase
{
    public function test_completed_akad_is_hidden_from_rows_counts_and_search(): void
    {
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->mock(Sp3kExpiryService::class, fn ($mock) => $mock->shouldReceive('refresh')->andReturnNull());
        Schema::create('menu', function (Blueprint $t) { $t->id(); $t->string('route_name'); });
        Schema::create('customer', function (Blueprint $t) {
            $t->id(); $t->string('nama_lengkap'); $t->integer('stt_arsip')->default(0);
        });
        Schema::create('wawancara', function (Blueprint $t) {
            $t->id(); $t->integer('id_customer'); $t->integer('status')->default(1);
        });
        Schema::create('detail_akad', function (Blueprint $t) {
            $t->id(); $t->integer('id_customer'); $t->integer('status');
        });
        foreach ([1, 2, 3] as $id) {
            DB::table('customer')->insert(['id' => $id, 'nama_lengkap' => 'Customer '.$id]);
            DB::table('wawancara')->insert(['id' => $id, 'id_customer' => $id]);
        }
        DB::table('detail_akad')->insert([
            ['id_customer' => 2, 'status' => 2],
            ['id_customer' => 3, 'status' => 1],
        ]);
        Route::get('/_test/wawancara-active', [WawancaraController::class, 'index']);
        $headers = ['X-Requested-With' => 'XMLHttpRequest'];
        $response = $this->getJson('/_test/wawancara-active', $headers)->assertOk()
            ->assertJsonPath('recordsTotal', 2)->assertJsonPath('recordsFiltered', 2);
        $this->assertEqualsCanonicalizing([1, 3], array_column($response->json('data'), 'id'));
        $searched = $this->getJson('/_test/wawancara-active?search[value]=2', $headers)->assertOk();
        $this->assertNotContains(2, array_column($searched->json('data'), 'id'));
        $this->assertDatabaseCount('wawancara', 3);
    }
}
