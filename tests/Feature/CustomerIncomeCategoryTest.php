<?php

namespace Tests\Feature;

use App\Http\Controllers\PembayaranController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerIncomeCategoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::create('kategori_transaksi', function (Blueprint $t) {
            $t->id(); $t->string('kategori'); $t->string('jenis_kategori');
        });
        Schema::create('customer', function (Blueprint $t) { $t->id(); $t->integer('id_lokasi')->nullable(); });
        Schema::create('lokasi_kavling', fn (Blueprint $t) => $t->id());
        Schema::create('piutang', function (Blueprint $t) { $t->id(); $t->integer('id_customer'); $t->integer('nominal'); });
        Schema::create('pemasukan', function (Blueprint $t) {
            $t->id();
            $t->boolean('tampilkan_kwitansi')->default(true);
            $t->boolean('gunakan_ttd')->default(false);
            foreach (['tanggal','id_customer','id_bank','id_piutang','id_kategori_transaksi','no_kwitansi','nominal','keterangan','keterangan_kategori','id_metode_bayar','lampiran'] as $field) $t->string($field)->nullable();
        });
        (require database_path('migrations/2026_11_30_030000_create_piutang_cicilan.php'))->up();
        DB::table('customer')->insert(['id' => 1]);
        DB::table('kategori_transaksi')->insert([
            ['id' => 99, 'kategori' => 'Pemasukan Baru', 'jenis_kategori' => 'PEMASUKAN'],
            ['id' => 5, 'kategori' => 'Biaya Kantor', 'jenis_kategori' => 'PENGELUARAN'],
        ]);
        Route::post('/_test/customer-income', fn (\Illuminate\Http\Request $r) => app(PembayaranController::class)->tambahPemasukan($r, 1));
        Route::get('/_test/customer-income', fn (\Illuminate\Http\Request $r) => app(PembayaranController::class)->detailPemasukan($r, 1));
    }

    private function payload(int $category): array
    {
        return ['tanggal_pembayaran' => '2026-11-05', 'id_kategori_transaksi' => $category,
            'id_bank' => 1, 'id_metode_bayar' => 1, 'nominal_bayar' => '100.000',
            'keterangan_pembayaran' => 'Pembayaran customer', 'no_kwitansi' => 'TEST-INCOME'];
    }

    public function test_income_can_be_allocated_directly_to_selected_installment(): void
    {
        $scheduleId = DB::table('piutang_cicilan')->insertGetId(['id_customer' => 1, 'jatuh_tempo' => '2026-11-30', 'nominal' => 200000]);
        $input = $this->payload(99);
        $input['id_cicilan'] = $scheduleId;
        $this->postJson('/_test/customer-income', $input)->assertOk();
        $this->assertDatabaseHas('piutang_cicilan_alokasi', ['id_cicilan' => $scheduleId, 'id_pemasukan' => 1, 'nominal' => 100000]);
        DB::table('piutang_cicilan')->where('id', $scheduleId)->update(['id_customer' => 2]);
        $this->postJson('/_test/customer-income', $input)->assertUnprocessable();
        $this->assertDatabaseCount('pemasukan', 1);
    }

    public function test_new_income_category_is_accepted_and_its_master_name_is_saved(): void
    {
        $this->postJson('/_test/customer-income', $this->payload(99))->assertOk();
        $this->assertDatabaseHas('pemasukan', ['id_kategori_transaksi' => 99, 'keterangan_kategori' => 'Pemasukan Baru', 'nominal' => 100000]);
    }

    public function test_payment_is_split_across_selected_periods_in_due_date_order(): void
    {
        $november = DB::table('piutang_cicilan')->insertGetId(['id_customer' => 1, 'jatuh_tempo' => '2026-11-30', 'nominal' => 60000]);
        $december = DB::table('piutang_cicilan')->insertGetId(['id_customer' => 1, 'jatuh_tempo' => '2026-12-30', 'nominal' => 80000]);
        $input = $this->payload(99);
        $input['periode_cicilan'] = [$december, $november];
        $response = $this->postJson('/_test/customer-income', $input)->assertOk();
        $this->assertDatabaseHas('piutang_cicilan_alokasi', ['id_cicilan' => $november, 'nominal' => 60000]);
        $this->assertDatabaseHas('piutang_cicilan_alokasi', ['id_cicilan' => $december, 'nominal' => 40000]);
        $response->assertJsonPath('periode_cicilan.0.periode', 'Desember 2026')->assertJsonPath('periode_cicilan.0.sisa', 40000);
        $this->assertDatabaseCount('pemasukan', 1);
        $this->mock(\App\Services\KprDisbursementService::class)->shouldReceive('summary')->once()->with(1)->andReturn([]);
        $this->getJson('/_test/customer-income', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('Periode: November 2026')->assertSee('Periode: Desember 2026');
    }

    public function test_partial_payments_accumulate_and_periods_with_full_allocation_are_hidden(): void
    {
        $id = DB::table('piutang_cicilan')->insertGetId(['id_customer' => 1, 'jatuh_tempo' => '2026-11-30', 'nominal' => 200000]);
        $input = $this->payload(99);
        $input['periode_cicilan'] = [$id];
        $this->postJson('/_test/customer-income', $input)->assertOk()->assertJsonPath('periode_cicilan.0.sisa', 100000);
        $this->postJson('/_test/customer-income', $input)->assertOk()->assertJsonCount(0, 'periode_cicilan');
        $this->postJson('/_test/customer-income', $input)->assertUnprocessable()->assertJsonValidationErrors('periode_cicilan');
        $this->assertDatabaseCount('pemasukan', 2);
    }

    public function test_period_overallocation_duplicate_and_foreign_periods_are_rejected(): void
    {
        $id = DB::table('piutang_cicilan')->insertGetId(['id_customer' => 1, 'jatuh_tempo' => '2026-11-30', 'nominal' => 50000]);
        $foreign = DB::table('piutang_cicilan')->insertGetId(['id_customer' => 2, 'jatuh_tempo' => '2026-11-30', 'nominal' => 100000]);
        foreach ([[$id], [$id, $id], [$foreign]] as $periods) {
            $input = $this->payload(99);
            $input['periode_cicilan'] = $periods;
            $this->postJson('/_test/customer-income', $input)->assertUnprocessable();
        }
        $this->assertDatabaseCount('pemasukan', 0);
        $this->assertDatabaseCount('piutang_cicilan_alokasi', 0);
    }

    public function test_expense_and_unknown_categories_are_rejected(): void
    {
        foreach ([5, 1000] as $category) {
            $this->postJson('/_test/customer-income', $this->payload($category))
                ->assertUnprocessable()->assertJsonValidationErrors('id_kategori_transaksi');
        }
        $this->assertDatabaseCount('pemasukan', 0);
    }

    public function test_transfer_payment_can_be_saved_without_attachment(): void
    {
        $payload = $this->payload(99);
        $payload['id_metode_bayar'] = 2;
        $this->postJson('/_test/customer-income', $payload)->assertOk();
        $this->assertDatabaseHas('pemasukan', ['id_metode_bayar' => 2, 'lampiran' => '', 'nominal' => 100000]);
    }
}
