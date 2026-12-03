<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pemasukan extends Model
{
    use \App\Traits\HasFinanceCreator;

    protected $table    = 'pemasukan';
    protected $fillable = ['persentase_termin', 'id', 'id_hutang', 'id_piutang', 'id_customer', 'id_lokasi', 'id_mutasi', 'id_bank', 'id_metode_bayar', 'id_pindah_unit', 'id_ganti_nama', 'tanggal', 'nominal', 'lampiran', 'no_kwitansi', 'id_kategori_transaksi', 'keterangan', 'keterangan_kategori', 'id_sp3k', 'no_sp3k', 'plafon_sp3k', 'id_bank_kpr_sp3k', 'catatan_pembayaran', 'gunakan_ttd', 'tampilkan_kwitansi'];
    protected $casts = ['gunakan_ttd' => 'boolean', 'tampilkan_kwitansi' => 'boolean'];
    protected $attributes = ['tampilkan_kwitansi' => true];
    public $timestamps  = false;

    public function scopeTampilDiKwitansi($query)
    {
        return $query->where('tampilkan_kwitansi', true);
    }


    public function metode()
    {
        return $this->belongsTo(MetodeBayar::class, 'id_metode_bayar');
    }

    public function bank()
    {
        return $this->belongsTo(Bank::class, 'id_bank');
    }

    public function kategori()
    {
        return $this->belongsTo(KategoriTransaksi::class, 'id_kategori_transaksi');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'id_customer');
    }

    public function retensiDetails()
    {
        return $this->hasMany(PemasukanRetensi::class, 'id_pemasukan');
    }
}
