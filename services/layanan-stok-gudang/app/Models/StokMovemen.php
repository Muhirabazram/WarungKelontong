<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StokMovemen extends Model
{
    protected $table = 'stok_movemen';

    protected $fillable = [
        'message_id', 'sku', 'lokasi', 'jumlah', 'saldo_sebelum', 'saldo_sesudah', 'arah', 'jenis',
        'sumber', 'referensi', 'keterangan', 'dicatat_oleh', 'terjadi_pada',
    ];

    protected $casts = [
        'jumlah' => 'integer',
        'terjadi_pada' => 'datetime',
    ];
}
