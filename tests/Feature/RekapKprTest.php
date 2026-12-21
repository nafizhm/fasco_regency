<?php

namespace Tests\Feature;

use App\Models\RekapKpr;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RekapKprTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('username');
        });
        DB::table('users')->insert([['id' => 1, 'username' => 'Tutut'], ['id' => 2, 'username' => 'other']]);
        Schema::create('menu', function (Blueprint $t) {
            $t->id();
            $t->integer('id_parent');
            $t->string('title');
            $t->string('route_name');
            $t->string('icon');
            $t->integer('urutan');
            foreach (['lihat', 'tambah', 'edit', 'hapus'] as $key) {
                $t->integer($key);
            }
        });
        foreach (['hak_akses' => 'id_user', 'role_user' => 'id_role'] as $table => $owner) {
            Schema::create($table, function (Blueprint $t) use ($owner) {
                $t->id();
                $t->integer($owner);
                $t->integer('id_menu');
                $t->integer('beranda')->default(0);
                foreach (['lihat', 'tambah', 'edit', 'hapus'] as $key) {
                    $t->integer($key);
                }
            });
        }
        Schema::create('konfigurasi', fn (Blueprint $t) => $t->id());
        Schema::create('konfigurasi_media', function (Blueprint $t) {
            $t->id();
            $t->string('jenis_data');
            $t->integer('stt_aktif');
        });
        Schema::create('bank_kpr', function (Blueprint $t) {
            $t->id();
            $t->string('nama');
        });
        DB::table('bank_kpr')->insert(['nama' => 'BRI']);
        (require database_path('migrations/2026_11_28_020000_create_rekap_kpr.php'))->up();
        $user = new User;
        $user->id = 1;
        $user->username = 'Tutut';
        $this->actingAs($user);
        Storage::fake('local');
    }

    private function payload(): array
    {
        return ['bank' => 'bri', 'nama_user' => 'YENI', 'blok' => 'Biru 18', 'tanggal_booking' => '2026-09-30',
            'tanggal_itj' => null, 'tanggal_masuk' => null, 'keterangan' => 'pengembalian', 'perumahan' => 'FR', 'tandai_merah' => '1'];
    }

    public function test_crud_grouping_filters_and_optional_dates(): void
    {
        $this->get(route('rekap-kpr.index'))->assertOk()->assertSee('DATA USER KPR NAUFAL GROUP')->assertSee('Belum ada data rekap KPR')->assertDontSee('USER KPR BRI')->assertDontSee('USER KPR BSN');
        $this->get(route('rekap-kpr.create'))->assertOk()->assertViewIs('admin.rekap_kpr.form');
        $this->post(route('rekap-kpr.store'), $this->payload())->assertRedirect(route('rekap-kpr.index'));
        $data = RekapKpr::firstOrFail();
        $this->assertSame('BRI', $data->bank);
        $this->assertTrue($data->tandai_merah);
        $this->assertNull($data->tanggal_itj);
        $this->get(route('rekap-kpr.index'))->assertOk()->assertSee('YENI')->assertSee('30/09/2026')->assertSee('pengembalian');
        $this->get(route('rekap-kpr.show', $data->id))->assertOk()->assertSee('Biru 18');
        $this->get(route('rekap-kpr.edit', $data->id))->assertOk()->assertSee('YENI');
        $input = $this->payload();
        DB::table('bank_kpr')->insert(['nama' => 'BNI']);
        $input['bank'] = 'BNI';
        $input['nama_user'] = 'FABIA HULWA';
        $input['tandai_merah'] = '0';
        $this->put(route('rekap-kpr.update', $data->id), $input)->assertRedirect();
        $this->assertSame('BNI', $data->fresh()->bank);
        $this->assertFalse($data->fresh()->tandai_merah);
        $this->get(route('rekap-kpr.index', ['bank' => 'BNI', 'q' => 'FABIA']))->assertOk()->assertSee('FABIA HULWA')->assertDontSee('USER KPR BRI');
        $this->get(route('rekap-kpr.index', ['bank' => 'BRI']))->assertOk()->assertDontSee('FABIA HULWA');
        $this->delete(route('rekap-kpr.destroy', $data->id))->assertRedirect();
        $this->assertDatabaseCount('rekap_kpr', 0);
    }

    public function test_validation_and_crud_permissions(): void
    {
        $input = $this->payload();
        $input['tanggal_itj'] = 'not-a-date';
        $this->postJson(route('rekap-kpr.store'), $input)->assertUnprocessable()->assertJsonValidationErrors('tanggal_itj');
        $input = $this->payload();
        $input['nama_user'] = '';
        $this->postJson(route('rekap-kpr.store'), $input)->assertUnprocessable()->assertJsonValidationErrors('nama_user');
        $this->assertSame(1, DB::table('hak_akses')->where('id_user', 1)->count());
        $this->assertSame(0, DB::table('hak_akses')->where('id_user', 2)->count());
        $this->post(route('rekap-kpr.store'), $this->payload())->assertRedirect();
        DB::table('hak_akses')->update(['tambah' => 0, 'edit' => 0, 'hapus' => 0]);
        $this->get(route('rekap-kpr.create'))->assertForbidden();
        $this->post(route('rekap-kpr.store'), $this->payload())->assertForbidden();
        $this->get(route('rekap-kpr.edit', 1))->assertForbidden();
        $this->put(route('rekap-kpr.update', 1), $this->payload())->assertForbidden();
        $this->delete(route('rekap-kpr.destroy', 1))->assertForbidden();
        DB::table('hak_akses')->update(['lihat' => 0]);
        $this->get(route('rekap-kpr.index'))->assertForbidden();
        $this->get(route('rekap-kpr.show',1))->assertForbidden();
    }

    public function test_bank_options_use_only_master_and_reject_unknown_bank(): void
    {
        RekapKpr::create(array_merge($this->payload(), ['bank' => 'BANK LAMA']));
        DB::table('bank_kpr')->insert(['nama' => 'Bank Baru']);
        $this->get(route('rekap-kpr.create'))->assertOk()
            ->assertViewHas('banks', ['BRI', 'BANK BARU'])
            ->assertSee('select id="bank"', false)->assertDontSee('BANK LAMA');
        $this->get(route('rekap-kpr.index'))->assertOk()
            ->assertViewHas('banks', ['BRI', 'BANK BARU'])
            ->assertSee('USER KPR BANK LAMA')->assertDontSee('USER KPR BRI');
        $input = array_merge($this->payload(), ['bank' => 'BANK LAMA']);
        $this->postJson(route('rekap-kpr.store'), $input)->assertUnprocessable()->assertJsonValidationErrors('bank');
        $this->putJson(route('rekap-kpr.update', RekapKpr::first()->id), $input)
            ->assertUnprocessable()->assertJsonValidationErrors('bank');
    }

    public function test_empty_filtered_groups_are_hidden_in_report_and_pdf(): void
    {
        $this->post(route('rekap-kpr.store'), $this->payload())->assertRedirect();
        DB::table('bank_kpr')->insert(['nama' => 'BNI']);
        $this->get(route('rekap-kpr.index', ['q' => 'tidak ditemukan']))->assertOk()
            ->assertViewHas('groups', fn ($groups) => $groups->isEmpty())->assertDontSee('USER KPR BRI');
        $this->get(route('rekap-kpr.index', ['bank' => 'BNI']))->assertOk()
            ->assertViewHas('groups', fn ($groups) => $groups->isEmpty())->assertDontSee('USER KPR BNI');
        $html = view('admin.rekap_kpr.pdf', [
            'groups' => collect(), 'items' => collect(), 'bank' => 'BNI', 'q' => '',
        ])->render();
        $this->assertStringNotContainsString('USER KPR BNI', $html);
        $this->assertStringContainsString('Belum ada data rekap KPR', $html);
        $this->get(route('rekap-kpr.pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_sync_sql_adds_missing_banks_without_duplicates_or_changing_rekap(): void
    {
        DB::table('bank_kpr')->insert(['nama' => 'Bank Lama']);
        foreach (['bri', ' BANK LAMA ', 'Bank Baru', ' BANK BARU ', ''] as $bank) {
            RekapKpr::create(array_merge($this->payload(), ['bank' => $bank]));
        }
        $before = RekapKpr::all()->toArray();
        $sql = file_get_contents(database_path('sql/2026-12-21-sync-rekap-kpr-banks.sql'));
        DB::unprepared($sql);
        DB::unprepared($sql);
        $this->assertDatabaseCount('bank_kpr', 3);
        $this->assertDatabaseHas('bank_kpr', ['nama' => 'BANK BARU']);
        $this->assertSame($before, RekapKpr::all()->toArray());
    }
}
