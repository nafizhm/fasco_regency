<?php

namespace Tests\Feature;

use App\Http\Controllers\Keuangan\PemasukanController;
use App\Http\Controllers\Keuangan\PengeluaranController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

class FinanceOwnershipTest extends \Tests\TestCase
{
    use \Tests\FinanceUserSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::create('menu', function (Blueprint $table) {
            $table->id(); $table->string('route_name');
        });
        Schema::create('bank', function (Blueprint $table) {
            $table->id(); $table->string('nama');
        });
        Schema::create('kategori_transaksi', function (Blueprint $table) {
            $table->id(); $table->string('kategori');
        });
        Schema::create('pemasukan', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by')->nullable();
            foreach (['id_customer', 'id_hutang', 'id_mutasi', 'id_bank', 'id_kategori_transaksi', 'nominal'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->date('tanggal'); $table->string('keterangan');
        });
        foreach ([1, 2] as $id) {
            DB::table('pemasukan')->insert(['id' => $id, 'created_by' => 10, 'tanggal' => '2026-11-18', 'keterangan' => 'Milik Nita']);
        }
        $this->signInFinanceUser();
        Schema::create('pengeluaran', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by')->nullable();
            foreach (['id_bank', 'id_kategori_transaksi', 'id_po', 'id_mutasi', 'nominal'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->date('tanggal');
            $table->string('keterangan');
        });
        foreach (['pemasukan' => PemasukanController::class, 'pengeluaran' => PengeluaranController::class] as $table => $controller) {
            DB::table($table)->whereIn('id', [1, 2])->update(['created_by' => 10]);
            DB::table($table)->insert([
                ['id' => 11, 'created_by' => 20, 'tanggal' => '2026-12-03', 'nominal' => 900, 'keterangan' => 'Data user lain'],
                ['id' => 12, 'created_by' => null, 'tanggal' => '2026-12-03', 'nominal' => 700, 'keterangan' => 'Pemilik tidak diketahui'],
            ]);
            if ($table === 'pengeluaran') {
                DB::table($table)->insert(['id' => 1, 'created_by' => 10, 'tanggal' => '2026-12-03', 'nominal' => 100, 'keterangan' => 'Milik Nita']);
            }
            Route::get('/_test/'.$table, [$controller, 'index']);
            Route::get('/_test/'.$table.'/{id}/edit', [$controller, 'edit']);
            Route::get('/_test/'.$table.'/{id}', [$controller, 'show']);
            Route::put('/_test/'.$table.'/{id}', [$controller, 'update']);
            Route::delete('/_test/'.$table.'/{id}', [$controller, 'destroy']);
        }
        Route::get('/_test/pengeluaran/{id}/cetak', [PengeluaranController::class, 'cetak']);
    }

    public function test_all_users_only_see_their_own_rows_counts_and_search_results(): void
    {
        foreach ([10 => 'nita', 20 => 'master'] as $id => $username) {
            $this->signInFinanceUser($id, $username);
            foreach (['pemasukan', 'pengeluaran'] as $table) {
                $expected = $id === 20 ? [11] : ($table === 'pemasukan' ? [1, 2] : [1]);
                $result = $this->getJson('/_test/'.$table, ['X-Requested-With' => 'XMLHttpRequest'])
                    ->assertOk()->assertJsonPath('recordsTotal', count($expected))->assertJsonPath('recordsFiltered', count($expected));
                $this->assertEqualsCanonicalizing($expected, array_column($result->json('data'), 'id'));
                $this->getJson('/_test/'.$table.'?filter_tanggal=2026-12-03&search[value]=Data', ['X-Requested-With' => 'XMLHttpRequest'])
                    ->assertOk()->assertJsonPath('recordsFiltered', $id === 20 ? 1 : 0);
            }
        }
    }

    public function test_income_and_expense_period_filters_include_boundaries_and_preserve_ownership(): void
    {
        foreach (['pemasukan', 'pengeluaran'] as $table) {
            DB::table($table)->where('created_by', 10)->delete();
            foreach (['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04'] as $index => $date) {
                DB::table($table)->insert(['id' => $index + 1, 'created_by' => 10,
                    'tanggal' => $date, 'nominal' => 100, 'keterangan' => $index === 1 ? 'Pilihan' : 'Lainnya']);
            }
            foreach ([
                ['tanggal_awal=2026-12-02&tanggal_akhir=2026-12-03', [2, 3]],
                ['tanggal_awal=2026-12-03', [3, 4]],
                ['tanggal_akhir=2026-12-02', [1, 2]],
                ['tanggal_awal=2026-12-02&tanggal_akhir=2026-12-02', [2]],
                ['tanggal_awal=2026-12-02&tanggal_akhir=2026-12-03&search[value]=Pilihan', [2]],
                ['tanggal_awal=2026-12-05', []],
                ['', [1, 2, 3, 4]],
            ] as [$query, $expected]) {
                $this->app->forgetInstance('datatables.request');
                $response = $this->getJson('/_test/'.$table.'?'.$query, ['X-Requested-With' => 'XMLHttpRequest'])
                    ->assertOk()->assertJsonMissingPath('error')->assertJsonPath('recordsFiltered', count($expected));
                $this->assertEqualsCanonicalizing($expected, array_column($response->json('data'), 'id'));
            }
            foreach ([
                'tanggal_awal=invalid' => 'tanggal_awal',
                'tanggal_akhir=2026-02-30' => 'tanggal_akhir',
                'tanggal_awal=2026-12-03&tanggal_akhir=2026-12-02' => 'tanggal_akhir',
            ] as $query => $field) {
                $this->getJson('/_test/'.$table.'?'.$query, ['X-Requested-With' => 'XMLHttpRequest'])
                    ->assertUnprocessable()->assertJsonValidationErrors($field);
            }
        }
    }

    public function test_other_users_and_unknown_owners_cannot_be_accessed_by_direct_url(): void
    {
        foreach (['pemasukan', 'pengeluaran'] as $table) {
            $this->getJson('/_test/'.$table.'/1')->assertOk();
            foreach ([11, 12] as $id) {
                $url = '/_test/'.$table.'/'.$id;
                $this->getJson($url)->assertNotFound();
                $this->getJson($url.'/edit')->assertNotFound();
                $this->putJson($url, ['created_by' => 10])->assertNotFound();
                $this->deleteJson($url)->assertNotFound();
                if ($table === 'pengeluaran') {
                    $this->get($url.'/cetak')->assertNotFound();
                }
                $this->assertDatabaseHas($table, ['id' => $id]);
            }
        }
        $this->signInFinanceUser(20, 'master');
        $this->getJson('/_test/pemasukan/1')->assertNotFound();
        $this->getJson('/_test/pengeluaran/1')->assertNotFound();
    }

    public function test_migration_backfills_first_create_only_and_matches_exact_menu_and_id(): void
    {
        $migration = require database_path('migrations/2026_12_03_000000_add_finance_creators.php');
        $migration->down();
        foreach ([
            [20, 'Pemasukan melakukan edit data dengan id 1'],
            [10, 'Pemasukan melakukan create data dengan id 1'],
            [20, 'Pemasukan melakukan create data dengan id 1'],
            [20, 'Pemasukan melakukan create data dengan id 11'],
            [20, 'Pengeluaran melakukan create data dengan id 1'],
            [10, 'Detail Pembayaran melakukan create data dengan id 2'],
        ] as [$user, $message]) {
            DB::table('log_aktivitas_pengguna')->insert(['id_user' => $user, 'user_name' => 'test', 'aktivitas' => 'User test di menu '.$message]);
        }
        $migration->up();
        $migration->up();
        $this->assertDatabaseHas('pemasukan', ['id' => 1, 'created_by' => 10]);
        $this->assertDatabaseHas('pemasukan', ['id' => 11, 'created_by' => 20]);
        $this->assertDatabaseHas('pengeluaran', ['id' => 1, 'created_by' => 20]);
        $this->assertDatabaseHas('pemasukan', ['id' => 2, 'created_by' => null]);
        $this->assertDatabaseHas('pengeluaran', ['id' => 12, 'created_by' => null]);
    }
}
