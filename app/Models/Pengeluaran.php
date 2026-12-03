<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pengeluaran extends Model
{
    use \App\Traits\HasFinanceCreator;

    protected $table    = 'pengeluaran';
    protected $fillable = [
        'id_hutang',
        'id_piutang',
        'id_po',
        'id_mutasi',
        'id_pembelian_cancel',
        'tanggal',
        'no_tanda_terima',
        'diterima_dari',
        'nama_penerima',
        'id_bank',
        'nama_bank',
        'rekening_tujuan',
        'nominal',
        'lampiran',
        'id_kategori_transaksi',
        'id_metode_bayar',
        'keterangan',
    ];
    public $timestamps = false;
}
