<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JurnalPembayaran extends Model
{
    protected $table = 'jurnal_pembayaran';

    protected $fillable = [
        'message_id', 'kode', 'pesanan_kode', 'pelanggan', 'jumlah',
        'total_transaksi', 'diterima_oleh', 'terjadi_pada',
    ];

    protected $casts = [
        'jumlah' => 'integer',
        'total_transaksi' => 'integer',
        'terjadi_pada' => 'datetime',
    ];
}
