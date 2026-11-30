<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DashboardReceivableService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReceivableScheduleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo(\Carbon\Carbon::parse('2026-11-30 10:00:00', 'Asia/Jakarta'));
        Schema::create('customer', function (Blueprint $t) {
            $t->id(); $t->string('nama_lengkap'); $t->integer('stt_arsip')->default(0); $t->date('tanggal_jatuh_tempo')->nullable();
        });
        Schema::create('piutang', function (Blueprint $t) {
            $t->id(); $t->integer('id_customer'); $t->integer('nominal'); $t->string('jenis_piutang')->nullable();
        });
        Schema::create('pemasukan', function (Blueprint $t) {
            $t->boolean('tampilkan_kwitansi')->default(true);
            $t->id(); $t->integer('id_customer'); $t->integer('nominal'); $t->date('tanggal'); $t->string('keterangan')->nullable(); $t->integer('id_kategori_transaksi')->default(1);
        });
        Schema::create('kategori_transaksi', function (Blueprint $t) { $t->id(); $t->string('kategori'); });
        Schema::create('menu', function (Blueprint $t) { $t->id(); $t->string('route_name'); });
        Schema::create('hak_akses', function (Blueprint $t) { $t->id(); $t->integer('id_user'); $t->integer('id_menu'); $t->integer('lihat'); $t->integer('edit'); });
        Schema::create('konfigurasi', fn (Blueprint $t) => $t->id());
        Schema::create('konfigurasi_media', function (Blueprint $t) { $t->id(); $t->string('jenis_data'); $t->integer('stt_aktif'); });
        (require database_path('migrations/2026_11_30_030000_create_piutang_cicilan.php'))->up();
        DB::table('menu')->insert(['id' => 1, 'route_name' => 'pembayaran.index']);
        DB::table('hak_akses')->insert(['id_user' => 1, 'id_menu' => 1, 'lihat' => 1, 'edit' => 1]);
        DB::table('customer')->insert(['id' => 1, 'nama_lengkap' => 'SUPRIYADI', 'tanggal_jatuh_tempo' => '2026-11-30']);
        DB::table('piutang')->insert(['id_customer' => 1, 'nominal' => 30000000]);
        DB::table('pemasukan')->insert(['id' => 1, 'id_customer' => 1, 'nominal' => 5700000, 'tanggal' => '2026-11-25', 'keterangan' => 'DP 8']);
        DB::table('kategori_transaksi')->insert(['id' => 9, 'kategori' => 'Pencairan KPR']);
        $this->actingAs((new User)->forceFill(['id' => 1, 'username' => 'tutut']));
    }

    private function schedule(): array
    {
        return ['jadwal' => [
            ['jatuh_tempo' => '2026-11-30', 'nominal' => '5700000', 'keterangan' => 'November', 'alokasi' => [['id_pemasukan' => 1, 'nominal' => '5700000']]],
            ['jatuh_tempo' => '2026-12-30', 'nominal' => '5700000', 'keterangan' => 'Desember'],
        ]];
    }

    public function test_early_payment_clears_current_due_and_next_month_reappears(): void
    {
        $this->put(route('receivable-schedule.update', 1), $this->schedule())->assertSessionHasNoErrors()->assertRedirect();
        $service = app(DashboardReceivableService::class);
        $this->assertCount(0, $service->customers([], true));
        $this->assertSame(0, $service->summary()['notifikasi_piutang']);
        $customer = $service->customers()->first();
        $this->assertSame(24300000, $customer->sisa_piutang);
        $this->assertSame('2026-12-30', $customer->tanggal_jatuh_tempo);
        $this->get(route('receivable-schedule.edit', 1))->assertOk()->assertSee('DP 8')->assertSee('inputmode="numeric"', false);
        $this->travelTo(\Carbon\Carbon::parse('2026-12-30 10:00:00', 'Asia/Jakarta'));
        $this->assertCount(1, $service->customers([], true));
        $this->assertSame(1, $service->summary()['jatuh_tempo_hari_ini']);
        $this->assertSame(5700000, $service->customers([], true)->first()->sisa_jatuh_tempo);
    }

    public function test_partial_payment_and_previous_arrears_stay_due(): void
    {
        $input = $this->schedule();
        $input['jadwal'][0]['alokasi'][0]['nominal'] = '1000000';
        $this->put(route('receivable-schedule.update', 1), $input)->assertSessionHasNoErrors()->assertRedirect();
        $service = app(DashboardReceivableService::class);
        $this->assertSame(4700000, $service->customers([], true)->first()->sisa_jatuh_tempo);
        $input = $this->schedule();
        $input['jadwal'][] = ['jatuh_tempo' => '2026-10-30', 'nominal' => '1000000'];
        $this->put(route('receivable-schedule.update', 1), $input)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('2026-10-30', $service->customers([], true)->first()->tanggal_jatuh_tempo);
    }

    public function test_new_payment_allocates_selected_installment_and_future_payment_waits_for_its_date(): void
    {
        $this->put(route('receivable-schedule.update', 1), $this->schedule())->assertSessionHasNoErrors()->assertRedirect();
        $schedule = DB::table('piutang_cicilan')->where('jatuh_tempo', '2026-12-30')->first();
        $paymentId = DB::table('pemasukan')->insertGetId(['id_customer' => 1, 'nominal' => 5700000, 'tanggal' => '2026-12-25', 'keterangan' => 'DP 9', 'id_kategori_transaksi' => 1]);
        $payment = \App\Models\Pemasukan::findOrFail($paymentId);
        app(\App\Services\InstallmentReceivableService::class)->allocatePayment($payment, $schedule->id);
        $customer = app(DashboardReceivableService::class)->customers()->first();
        $this->assertSame('2026-12-30', $customer->tanggal_jatuh_tempo);
        $this->travelTo(\Carbon\Carbon::parse('2026-12-25 10:00:00', 'Asia/Jakarta'));
        $this->assertNull(app(DashboardReceivableService::class)->customers()->first()->tanggal_jatuh_tempo);
        $this->assertCount(0, app(DashboardReceivableService::class)->customers([], true));
    }

    public function test_without_schedule_uses_legacy_due_date_and_clearing_schedule_restores_it(): void
    {
        $this->assertCount(1, app(DashboardReceivableService::class)->customers([], true));
        $this->put(route('receivable-schedule.update', 1), $this->schedule())->assertSessionHasNoErrors()->assertRedirect();
        $this->assertCount(0, app(DashboardReceivableService::class)->customers([], true));
        $this->put(route('receivable-schedule.update', 1), [])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertCount(1, app(DashboardReceivableService::class)->customers([], true));
    }

    public function test_amended_deleted_excluded_and_future_payments_cannot_clear_due(): void
    {
        $this->put(route('receivable-schedule.update', 1), $this->schedule())->assertSessionHasNoErrors()->assertRedirect();
        $service = app(DashboardReceivableService::class);
        foreach ([['nominal' => 1000000], ['nominal' => 5700000, 'id_kategori_transaksi' => 9], ['id_kategori_transaksi' => 1, 'keterangan' => 'Biaya ganti nama rumah'], ['keterangan' => 'DP 8', 'tanggal' => '2026-12-01'], ['tanggal' => '2026-11-25', 'id_customer' => 2]] as $changes) {
            DB::table('pemasukan')->where('id', 1)->update($changes);
            $this->assertCount(1, $service->customers([], true));
        }
        DB::table('pemasukan')->delete();
        $this->assertSame(5700000, $service->customers([], true)->first()->sisa_jatuh_tempo);
    }

    public function test_invalid_allocations_and_permissions_are_rejected_without_changing_schedule(): void
    {
        $input = $this->schedule();
        $this->put(route('receivable-schedule.update', 1), $input)->assertSessionHasNoErrors()->assertRedirect();
        foreach (['-1', '1.5', '5.700.000'] as $invalid) {
            $bad = $input; $bad['jadwal'][0]['nominal'] = $invalid;
            $this->putJson(route('receivable-schedule.update', 1), $bad)->assertUnprocessable();
        }
        $bad = $input; $bad['jadwal'][1]['alokasi'] = [['id_pemasukan' => 1, 'nominal' => '1']];
        $this->putJson(route('receivable-schedule.update', 1), $bad)->assertUnprocessable();
        $bad = $input; $bad['jadwal'][0]['alokasi'][0]['id_pemasukan'] = 999;
        $this->putJson(route('receivable-schedule.update', 1), $bad)->assertUnprocessable();
        $bad = $input; $bad['jadwal'][0]['nominal'] = '1';
        $this->putJson(route('receivable-schedule.update', 1), $bad)->assertUnprocessable();
        $this->assertDatabaseCount('piutang_cicilan', 2);
        $this->assertDatabaseCount('pemasukan', 1);
        DB::table('hak_akses')->update(['edit' => 0]);
        $this->get(route('receivable-schedule.edit', 1))->assertForbidden();
        $this->putJson(route('receivable-schedule.update', 1), $input)->assertForbidden();
    }
}
