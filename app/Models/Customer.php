<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use HasFactory;

    public function setNamaLengkapAttribute($value): void
    {
        $this->attributes['nama_lengkap'] = $value === null ? null : mb_strtoupper($value, 'UTF-8');
    }

    protected $table = 'customer';
    protected $fillable = [
        'kode_customer',
        'tanggal_verif',
        'tgl_booking',
        'id_bank_kpr',
        'id_lokasi',
        'id_kavling',
        'hrg_jual',
        'biaya_surat',
        'peningkatan_mutu',
        'total_harga',
        'harga_jual_awal',
        'diskon',
        'id_booking',
        'estimasi_plafon',
        'sbum',
        'id_status_progres',
        'nama_lengkap',
        'nik',
        'jenis_kelamin',
        'tempat_lahir',
        'tgl_lahir',
        'alamat_ktp',
        'alamat_domisili',
        'status_pernikahan',
        'nama_p',
        'nik_p',
        'no_bpjs_kes',
        'nama_saudara',
        'no_telp_saudara',
        'jenis_perumahan',
        'no_telp',
        'email',
        'npwp',
        'pekerjaan',
        'id_marketing',
        'jenis_pembelian',
        'dp_kpr',
        'an_surat_cash',
        'termin_x_cash_b',
        'stt_arsip',
    ];

    public function persyaratan()
    {
        return $this->hasOne(PersyaratanLegal::class, 'id_customer');
    }

    public function marketing()
    {
        return $this->belongsTo(MarketingOffline::class, 'id_marketing');
    }

    public function bank()
    {
        return $this->belongsTo(Bank::class, 'id_bank');
    }

    public function bankKPR()
    {
        return $this->belongsTo(BankKPR::class, 'id_bank_kpr');
    }

    public function lokasi()
    {
        return $this->belongsTo(LokasiKavling::class, 'id_lokasi');
    }

    public function kavling()
    {
        return $this->belongsTo(KavlingPeta::class, 'id_kavling');
    }

    public function progres()
    {
        return $this->belongsTo(ProgresListPenjualan::class, 'id_status_progres');
    }

    public function lokasiKavling()
    {
        return $this->belongsTo(LokasiKavling::class, 'id_lokasi');
    }

    public function kavlingPeta()
    {
        return $this->belongsTo(KavlingPeta::class, 'id_kavling');
    }

    public function scopeProsesBank($query)
    {
        return $query->where('stt_arsip', 0)
            ->whereHas('wawancara.wawancaraSp3k')
            ->whereDoesntHave('akadDetail', fn ($akad) => $akad->where('status', 2));
    }

    public function akadDetail()
    {
        return $this->hasMany(AkadDetail::class, 'id_customer');
    }

    public function piutangs()
    {
        return $this->hasMany(Piutang::class, 'id_customer');
    }

    public function pemasukans()
    {
        return $this->hasMany(Pemasukan::class, 'id_customer');
    }

    public function wawancara()
    {
        return $this->hasMany(Wawancara::class, 'id_customer');
    }

    public $timestamps = false;
}
