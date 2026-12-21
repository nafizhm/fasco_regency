<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TukangAttendanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        (require database_path('migrations/2026_11_10_010000_restore_inventory_modules.php'))->up();
        Schema::create('menu', function (Blueprint $t) {
            $t->id(); $t->integer('id_parent')->default(0); $t->string('title'); $t->string('route_name');
            $t->string('icon'); $t->integer('urutan')->default(0);
            foreach (['lihat', 'tambah', 'edit', 'hapus'] as $key) $t->integer($key)->default(1);
        });
        Schema::create('hak_akses', function (Blueprint $t) {
            $t->id(); $t->integer('id_user'); $t->integer('id_menu'); $t->integer('beranda')->default(0);
            foreach (['lihat', 'tambah', 'edit', 'hapus'] as $key) $t->integer($key)->default(1);
        });
        Schema::create('konfigurasi', fn (Blueprint $t) => $t->id());
        Schema::create('konfigurasi_media', function (Blueprint $t) {
            $t->id(); $t->string('jenis_data'); $t->integer('stt_aktif')->default(1);
        });
        DB::table('menu')->insert(['id' => 1, 'title' => 'Data Tukang', 'route_name' => 'tukang.index', 'icon' => 'fas fa-users']);
        DB::table('hak_akses')->insert(['id_user' => 1, 'id_menu' => 1]);
        (require database_path('migrations/2026_11_14_010000_add_tukang_attendance.php'))->up();
        (require database_path('migrations/2026_11_16_010000_add_jenis_to_tukang_table.php'))->up();
        (require database_path('migrations/2026_11_17_030000_add_bonus_to_absen_tukang.php'))->up();
        (require database_path('migrations/2026_11_20_010000_add_laporan_tukang_menu.php'))->up();
        DB::table('tukang')->where('id', 1)->update(['gaji_per_hari' => 150000]);
        $user = new User(); $user->id = 1; $user->username = 'test'; $this->actingAs($user);
    }

    private function payload(): array
    {
        return ['mulai' => '2026-11-09', 'versi' => 0,
            'rows' => [['id' => 1, 'hari' => ['07:30', 'M', '½', 'I', 'S', '']]]];
    }

    public function test_other_project_attendance_is_saved_normalized_and_shown_in_weekly_report(): void
    {
        $payload = $this->payload();
        $payload['rows'][0]['hari'] = ['pl', 'PL', 'M', 'I', 'S', ''];
        $this->postJson(route('absen-tukang.store'), $payload)->assertOk();
        $days = json_decode(DB::table('absen_tukang_detail')->where('id_tukang', 1)->value('hari'), true);
        $this->assertSame(['PL', 'PL', 'M', 'I', 'S', ''], $days);
        $this->get(route('absen-tukang.index', ['minggu' => '2026-11-09']))->assertOk()
            ->assertSee('<option value="PL">Proyek Lain</option>', false)
            ->assertSee('value="PL"', false);
        $this->get(route('laporan-tukang.index', ['jenis' => 'mingguan', 'minggu' => '2026-11-09', 'preview' => 1]))
            ->assertOk()->assertSee('PL')
            ->assertViewHas('report', fn ($r) => $r['rows'][0]['cells'][0]['count'] == 1 && $r['grandTotal'] == 150000);
        $this->get(route('laporan-tukang.index', ['jenis' => 'bulanan', 'bulan' => '2026-11', 'preview' => 1]))
            ->assertOk()->assertViewHas('report', fn ($r) => $r['grandTotal'] == 150000);
    }

    public function test_ruko_counts_as_full_workday_in_weekly_and_monthly_salary(): void
    {
        $payload = $this->payload();
        $payload['rows'][0]['hari'] = ['r', 'R', 'M', '0.5', 'PL', ''];
        $payload['rows'][0]['tambahan_gaji'] = 25000;
        $this->postJson(route('absen-tukang.store'), $payload)->assertOk();
        $days = json_decode(DB::table('absen_tukang_detail')->where('id_tukang', 1)->value('hari'), true);
        $this->assertSame(['R', 'R', 'M', '0.5', 'PL', ''], $days);
        $this->get(route('absen-tukang.index', ['minggu' => '2026-11-09']))->assertOk()
            ->assertSee('<option value="R">Ruko</option>', false)->assertSee('value="R"', false);
        foreach (['mingguan', 'bulanan'] as $type) {
            $this->get(route('laporan-tukang.index', [
                'jenis' => $type, 'minggu' => '2026-11-09', 'bulan' => '2026-11', 'preview' => 1,
            ]))->assertOk()->assertViewHas('report', fn ($r) => $r['grandTotal'] == 550000);
        }
        $this->get(route('laporan-tukang.index', ['jenis' => 'mingguan', 'minggu' => '2026-11-09', 'preview' => 1]))
            ->assertOk()->assertSee('R (Ruko)')
            ->assertViewHas('report', fn ($r) => $r['rows'][0]['cells'][0]['count'] == 3.5);
    }

    public function test_reports_start_with_form_and_weekly_preview_uses_saved_rate_and_bonus(): void
    {
        $this->get(route('laporan-tukang.index'))->assertOk()->assertSee('Tampilkan Preview')->assertDontSee('Cetak PDF');
        $payload = $this->payload();
        $payload['rows'][0]['tambahan_gaji'] = 50000;
        $this->postJson(route('absen-tukang.store'), $payload)->assertOk();
        DB::table('tukang')->where('id', 1)->update(['gaji_per_hari' => 900000]);
        $this->get(route('laporan-tukang.index', ['jenis' => 'mingguan', 'minggu' => '2026-11-12', 'preview' => 1]))
            ->assertOk()->assertSee('Cetak PDF')->assertSee('Rp 425.000')
            ->assertViewHas('report', fn ($r) => $r['grandTotal'] == 425000 && $r['rows'][0]['cells'][0]['count'] === 2.5);
    }

    public function test_monthly_report_groups_full_weeks_by_saturday_without_double_counting(): void
    {
        foreach (['2026-09-28', '2026-10-26', '2026-11-02'] as $start) {
            $payload = $this->payload(); $payload['mulai'] = $start;
            $payload['rows'][0]['hari'] = ['M', 'M', 'M', 'M', 'M', 'M'];
            $payload['rows'][0]['tambahan_gaji'] = 10000;
            $this->postJson(route('absen-tukang.store'), $payload)->assertOk();
        }
        $this->get(route('laporan-tukang.index', ['jenis' => 'bulanan', 'bulan' => '2026-10', 'preview' => 1]))
            ->assertOk()->assertSee('TOTAL GAJI')->assertSee('Rp 1.820.000')->assertSee('Belum disimpan')
            ->assertViewHas('report', fn ($r) => count($r['columns']) === 5 && $r['grandTotal'] == 1820000
                && $r['columns'][0]['start']->toDateString() === '2026-09-28'
                && $r['columns'][4]['end']->toDateString() === '2026-10-31');
        $this->get(route('laporan-tukang.index', ['jenis' => 'bulanan', 'bulan' => '2026-11', 'preview' => 1]))
            ->assertOk()->assertViewHas('report', fn ($r) => count($r['columns']) === 4 && $r['grandTotal'] == 910000);
    }

    public function test_report_pdf_is_generated_and_access_and_dates_are_validated(): void
    {
        $this->postJson(route('absen-tukang.store'), $this->payload())->assertOk();
        foreach (['mingguan', 'bulanan'] as $type) {
            $response = $this->get(route('laporan-tukang.index', ['jenis' => $type, 'minggu' => '2026-11-09', 'bulan' => '2026-11', 'format' => 'pdf']))
                ->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $response->getContent());
        }
        $this->getJson(route('laporan-tukang.index', ['bulan' => '2026-13', 'preview' => 1]))->assertUnprocessable();
        $this->getJson(route('laporan-tukang.index', ['jenis' => 'lainnya']))->assertUnprocessable();
        $menu = DB::table('menu')->where('route_name', 'laporan-tukang.index')->value('id');
        DB::table('hak_akses')->where('id_menu', $menu)->update(['lihat' => 0]);
        $this->get(route('laporan-tukang.index'))->assertForbidden();
        $this->get(route('laporan-tukang.index', ['format' => 'pdf']))->assertForbidden();
    }

    public function test_week_is_saved_reopened_and_rate_is_preserved(): void
    {
        $this->postJson(route('absen-tukang.store'), $this->payload())->assertOk();
        $this->assertDatabaseHas('absen_tukang_detail', ['id_tukang' => 1, 'gaji_per_hari' => 150000]);
        $this->get(route('absen-tukang.index', ['minggu' => '2026-11-12']))->assertOk()
            ->assertSee('value="07:30"', false)->assertSee('150.000')->assertSee('Rekap pekan sudah tersimpan.');
        DB::table('tukang')->where('id', 1)->update(['gaji_per_hari' => 200000]);
        $payload = $this->payload(); $payload['versi'] = 1; $payload['rows'][0]['hari'][5] = 'M';
        $this->postJson(route('absen-tukang.store'), $payload)->assertOk();
        $this->assertDatabaseHas('absen_tukang_detail', ['id_tukang' => 1, 'gaji_per_hari' => 150000]);
        $this->assertDatabaseHas('absen_tukang_pekan', ['mulai' => '2026-11-09', 'versi' => 2]);
    }

    public function test_invalid_times_duplicate_workers_and_stale_edits_are_rejected(): void
    {
        $payload = $this->payload(); $payload['rows'][0]['hari'][0] = '25:70';
        $this->postJson(route('absen-tukang.store'), $payload)->assertUnprocessable();
        $payload = $this->payload(); $payload['rows'][] = $payload['rows'][0];
        $this->postJson(route('absen-tukang.store'), $payload)->assertUnprocessable();
        $this->assertDatabaseCount('absen_tukang_pekan', 0);
        $this->postJson(route('absen-tukang.store'), $this->payload())->assertOk();
        $this->postJson(route('absen-tukang.store'), $this->payload())->assertUnprocessable()->assertJsonValidationErrors('versi');
        $this->assertDatabaseHas('absen_tukang_pekan', ['versi' => 1]);
    }

    public function test_attendance_permissions_and_historical_worker_deletion_are_enforced(): void
    {
        $menu = DB::table('menu')->where('route_name', 'absen-tukang.index')->value('id');
        DB::table('hak_akses')->where('id_menu', $menu)->update(['tambah' => 0]);
        $this->postJson(route('absen-tukang.store'), $this->payload())->assertForbidden();
        DB::table('hak_akses')->where('id_menu', $menu)->update(['tambah' => 1, 'edit' => 0]);
        $this->postJson(route('absen-tukang.store'), $this->payload())->assertOk();
        $payload = $this->payload(); $payload['versi'] = 1;
        $this->postJson(route('absen-tukang.store'), $payload)->assertForbidden();
        $this->deleteJson(route('tukang.destroy', 1))->assertUnprocessable();
        $this->assertDatabaseHas('tukang', ['id' => 1]);
    }

    public function test_worker_modal_payload_saves_salary_and_reference_import_is_repeatable(): void
    {
        $count = DB::table('tukang')->count();
        (new \Database\Seeders\TukangReferenceSeeder)->run();
        $this->assertDatabaseCount('tukang', $count);
        $this->postJson(route('tukang.store'), ['nama' => 'Test Tukang', 'jenis' => 'Mandor', 'gaji_per_hari' => 125000])->assertOk();
        $id = DB::table('tukang')->where('nama', 'Test Tukang')->value('id');
        $this->assertDatabaseHas('tukang', ['id' => $id, 'jenis' => 'Mandor']);
        $this->putJson(route('tukang.update', $id), ['nama' => 'Test Tukang', 'jenis' => 'Borongan', 'gaji_per_hari' => 175000])->assertOk();
        $this->assertDatabaseHas('tukang', ['id' => $id, 'jenis' => 'Borongan', 'gaji_per_hari' => 175000]);
        $this->putJson(route('tukang.update', $id), ['nama' => 'Test Tukang', 'gaji_per_hari' => -1])->assertUnprocessable();
    }

    public function test_worker_type_is_required_and_limited_to_available_choices(): void
    {
        $payload = ['nama' => 'Test Jenis', 'gaji_per_hari' => 100000];
        $this->postJson(route('tukang.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('jenis');
        $this->postJson(route('tukang.store'), $payload + ['jenis' => 'Lainnya'])->assertUnprocessable()->assertJsonValidationErrors('jenis');
        foreach (\App\Models\Tukang::JENIS as $jenis) {
            $this->postJson(route('tukang.store'), ['nama' => 'Test ' . $jenis, 'jenis' => $jenis, 'gaji_per_hari' => 100000])->assertOk();
        }
        $id = DB::table('tukang')->where('nama', 'Test Mandor')->value('id');
        $this->putJson(route('tukang.update', $id), $payload + ['jenis' => '08123456789'])->assertUnprocessable()->assertJsonValidationErrors('jenis');
        $this->assertDatabaseHas('tukang', ['id' => $id, 'jenis' => 'Mandor']);
    }
    public function test_weekly_bonus_is_saved_reopened_updated_and_validated(): void
    {
        $payload = $this->payload();
        $payload['rows'][0]['tambahan_gaji'] = 50000;
        $this->postJson(route('absen-tukang.store'), $payload)->assertOk();
        $this->assertDatabaseHas('absen_tukang_detail', ['id_tukang' => 1, 'tambahan_gaji' => 50000]);
        $this->get(route('absen-tukang.index', ['minggu' => '2026-11-09']))->assertOk()->assertSee('Tambahan Gaji')->assertSee('value="50.000"', false);
        $payload['versi'] = 1;
        $payload['rows'][0]['tambahan_gaji'] = 75000;
        $this->postJson(route('absen-tukang.store'), $payload)->assertOk();
        $this->assertDatabaseHas('absen_tukang_detail', ['id_tukang' => 1, 'tambahan_gaji' => 75000]);
        $payload['versi'] = 2;
        foreach ([-1, 'abc', 1000000001, 2.5] as $bonus) {
            $payload['rows'][0]['tambahan_gaji'] = $bonus;
            $this->postJson(route('absen-tukang.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('rows.0.tambahan_gaji');
        }
        $payload['rows'][0]['tambahan_gaji'] = 0;
        $this->postJson(route('absen-tukang.store'), $payload)->assertOk();
        $this->assertDatabaseHas('absen_tukang_detail', ['id_tukang' => 1, 'tambahan_gaji' => 0]);
    }

}
