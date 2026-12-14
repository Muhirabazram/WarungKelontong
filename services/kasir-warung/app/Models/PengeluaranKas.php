<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PengeluaranKas extends Model
{
    protected $table = 'pengeluaran_kas';

    protected $fillable = ['kode', 'shift_kasir_id', 'jumlah', 'keterangan', 'dicatat_oleh', 'terjadi_pada'];

    protected $casts = ['jumlah' => 'integer', 'terjadi_pada' => 'datetime'];
}
