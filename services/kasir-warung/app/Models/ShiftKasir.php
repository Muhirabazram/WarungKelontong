<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShiftKasir extends Model
{
    protected $table = 'shift_kasir';

    protected $fillable = [
        'nomor', 'status', 'modal_awal', 'dibuka_pada', 'dibuka_oleh', 'ditutup_pada',
        'penjualan_tunai', 'pembayaran_piutang', 'pengeluaran', 'kas_diharapkan',
        'kas_fisik', 'selisih', 'catatan', 'disetujui_oleh', 'disetujui_pada',
    ];

    protected $casts = [
        'modal_awal' => 'integer',
        'penjualan_tunai' => 'integer',
        'pembayaran_piutang' => 'integer',
        'pengeluaran' => 'integer',
        'kas_diharapkan' => 'integer',
        'kas_fisik' => 'integer',
        'selisih' => 'integer',
        'dibuka_pada' => 'datetime',
        'ditutup_pada' => 'datetime',
        'disetujui_pada' => 'datetime',
    ];
}
