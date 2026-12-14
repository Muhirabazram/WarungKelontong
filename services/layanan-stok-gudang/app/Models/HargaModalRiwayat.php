<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HargaModalRiwayat extends Model
{
    protected $table = 'harga_modal_riwayat';

    protected $fillable = ['sku', 'harga', 'sumber', 'dicatat_oleh'];

    protected $casts = ['harga' => 'integer'];
}
