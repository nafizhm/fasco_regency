<?php
namespace Tests\Feature;

use App\Models\KavlingPeta;
use App\Models\User;
use App\Services\SiteplanColors;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SiteplanSalesStatusTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::create('kavling_peta', function (Blueprint $t) { $t->id(); $t->string('siteplan_status')->nullable(); });
        Schema::create('siteplan_sales_colors', function (Blueprint $t) { $t->string('status')->primary(); $t->string('color'); });
        (require database_path('migrations/2026_11_30_040000_add_sales_period_to_kavling_peta.php'))->up();
        Schema::table('kavling_peta', function (Blueprint $t) { $t->integer('id_lokasi')->nullable(); $t->string('nama_cluster')->nullable(); $t->string('kode_kavling')->nullable(); });
        Schema::create('customer', function (Blueprint $t) { $t->id(); $t->integer('id_kavling'); $t->integer('stt_arsip')->default(0); });
        Schema::create('pengajuan_hold', function (Blueprint $t) { $t->id(); $t->integer('id_kavling'); $t->integer('stt_reg'); });
        Schema::create('lokasi_kavling', function (Blueprint $t) { $t->id(); $t->integer('urutan')->default(1); $t->string('nama_kavling'); });
        Schema::create('konfigurasi', fn (Blueprint $t) => $t->id());
        Schema::create('hak_akses', function (Blueprint $t) { $t->id(); $t->integer('id_user'); $t->integer('id_menu'); $t->integer('lihat'); });
        Schema::create('menu', function (Blueprint $t) { $t->id(); $t->integer('id_parent'); $t->integer('urutan'); });
        Schema::create('konfigurasi_media', function (Blueprint $t) { $t->id(); $t->string('jenis_data'); $t->integer('stt_aktif'); });
    }
    private function loginAs(string $username): void
    {
        $user = new User; $user->id = 1; $user->username = $username;
        $this->actingAs($user);
    }
    public function test_manual_status_and_colors_are_restricted_to_safira(): void
    {
        $unit = KavlingPeta::create();
        $this->loginAs('other');
        $this->get(route('siteplan-status.index'))->assertForbidden();
        $this->patch(route('siteplan-status.update', $unit->id), ['status' => 'sold'])->assertForbidden();
        $this->patch(route('siteplan-status.colors'), ['sold' => '#ffffff', 'proses' => '#ffffff'])->assertForbidden();
        $this->loginAs('SaFiRa');
        $this->patch(route('siteplan-status.update', $unit->id), ['status' => 'hold'])->assertSessionHasErrors('status');
        $this->patch(route('siteplan-status.update', $unit->id), ['status' => 'sold'])->assertSessionHasErrors(['bulan_penjualan','tahun_penjualan']);
        $this->patch(route('siteplan-status.update', $unit->id), ['status' => 'sold','bulan_penjualan'=>11,'tahun_penjualan'=>2026])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('sold', $unit->fresh()->siteplan_status);
        $this->assertEquals(11, $unit->fresh()->bulan_penjualan);
        $this->patch(route('siteplan-status.update', $unit->id), ['status' => 'proses','bulan_penjualan'=>13,'tahun_penjualan'=>1999])->assertSessionHasErrors(['bulan_penjualan','tahun_penjualan']);
        $this->patch(route('siteplan-status.update', $unit->id), ['status' => 'ready'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNull($unit->fresh()->bulan_penjualan);
        $this->assertNull($unit->fresh()->tahun_penjualan);
        $this->patch(route('siteplan-status.colors'), ['sold' => 'red', 'proses' => '#ffffff'])->assertSessionHasErrors('sold');
        $this->patch(route('siteplan-status.colors'), ['sold' => '#123456', 'proses' => '#abcdef'])->assertRedirect();
        $this->assertSame('#123456', SiteplanColors::colors()['sold']);
    }
    public function test_status_labels_colors_and_override(): void
    {
        $unit = new KavlingPeta(['kode_kavling' => 'A1']);
        $unit->setRelation('customer', null); $unit->is_booked = false;
        $this->assertSame('ready', SiteplanColors::status($unit));
        $this->assertSame('A1', SiteplanColors::label($unit));
        $unit->is_booked = true;
        $this->assertSame('proses', SiteplanColors::status($unit));
        $this->assertSame('PROSES', SiteplanColors::label($unit));
        $unit->setRelation('customer', new \App\Models\Customer);
        $this->assertSame('sold', SiteplanColors::status($unit));
        $this->assertSame('SOLD', SiteplanColors::label($unit));
        $this->assertSame('#ef4444', SiteplanColors::sales($unit, '#000000'));
        $unit->siteplan_status = 'ready';
        $this->assertSame('A1', SiteplanColors::label($unit));
        $this->assertSame('#ffffff', SiteplanColors::sales($unit, '#000000', true));
    }

    public function test_filter_uses_effective_status_and_period_fields_are_available(): void
    {
        \Illuminate\Support\Facades\DB::table('lokasi_kavling')->insert(['id'=>1,'nama_kavling'=>'Project A']);
        foreach ([[1,'UNIT-READY','ready'],[2,'UNIT-SOLD','sold'],[3,'UNIT-PROSES',null],[4,'UNIT-AUTO-SOLD',null]] as [$id,$code,$status]) {
            \Illuminate\Support\Facades\DB::table('kavling_peta')->insert(['id'=>$id,'id_lokasi'=>1,'kode_kavling'=>$code,'siteplan_status'=>$status]);
        }
        \Illuminate\Support\Facades\DB::table('customer')->insert([['id_kavling'=>1],['id_kavling'=>4]]);
        \Illuminate\Support\Facades\DB::table('pengajuan_hold')->insert(['id_kavling'=>3,'stt_reg'=>1]);
        $this->loginAs('safira');
        $this->get(route('siteplan-status.index',['id_lokasi'=>1,'status_siteplan'=>'sold']))->assertOk()->assertSee('UNIT-SOLD')->assertSee('UNIT-AUTO-SOLD')->assertDontSee('UNIT-READY')->assertDontSee('UNIT-PROSES')->assertSee('Bulan Penjualan')->assertSee('Tahun Penjualan');
        $this->get(route('siteplan-status.index',['id_lokasi'=>1,'status_siteplan'=>'proses']))->assertOk()->assertSee('UNIT-PROSES')->assertDontSee('UNIT-SOLD');
        $this->get(route('siteplan-status.index',['status_siteplan'=>'invalid']))->assertSessionHasErrors('status_siteplan');
    }

    public function test_monthly_and_yearly_graphs_share_siteplan_periods_and_count_each_unit_once(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-30','Asia/Jakarta'));
        foreach ([[1,'sold',11,2026],[2,'proses',11,2026],[3,'sold',12,2025],[4,'ready',11,2026],[5,'sold',null,null],[6,null,1,2026],[7,null,2,2026],[8,null,2,2026]] as [$id,$status,$month,$year]) {
            \Illuminate\Support\Facades\DB::table('kavling_peta')->insert(['id'=>$id,'siteplan_status'=>$status,'bulan_penjualan'=>$month,'tahun_penjualan'=>$year]);
        }
        \Illuminate\Support\Facades\DB::table('customer')->insert([['id_kavling'=>4,'stt_arsip'=>0],['id_kavling'=>6,'stt_arsip'=>0],['id_kavling'=>6,'stt_arsip'=>0],['id_kavling'=>8,'stt_arsip'=>1]]);
        \Illuminate\Support\Facades\DB::table('pengajuan_hold')->insert(['id_kavling'=>7,'stt_reg'=>1]);
        $report=app(\App\Services\SiteplanSalesReport::class)->report(2026);
        $this->assertCount(12,$report['monthly']);
        $this->assertSame(['proses'=>1,'sold'=>1],$report['monthly'][11]);
        $this->assertSame(['proses'=>0,'sold'=>1],$report['monthly'][1]);
        $this->assertSame(['proses'=>0,'sold'=>0],$report['monthly'][12]);
        $this->assertSame(['proses'=>2,'sold'=>2],$report['yearly'][2026]);
        $this->assertSame(['proses'=>0,'sold'=>1],$report['yearly'][2025]);
        $this->assertSame(1,$report['missing']);
        foreach(['proses','sold'] as $status) $this->assertSame($report['yearly'][2026][$status],array_sum(array_column($report['monthly'],$status)));
        \Illuminate\Support\Facades\DB::table('kavling_peta')->where('id',2)->update(['siteplan_status'=>'sold','bulan_penjualan'=>3,'tahun_penjualan'=>2027]);
        $updated=app(\App\Services\SiteplanSalesReport::class)->report(2027);
        $this->assertSame(['proses'=>0,'sold'=>1],$updated['monthly'][3]);
        $this->assertSame(['proses'=>1,'sold'=>2],$updated['yearly'][2026]);
    }
}
