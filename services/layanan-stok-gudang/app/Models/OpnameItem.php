<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OpnameItem extends Model
{
    protected $table = 'opname_item';

    protected $fillable = ['opname_id', 'sku', 'lokasi', 'stok_sistem', 'stok_fisik', 'selisih', 'alasan'];

    protected $casts = [
        'stok_sistem' => 'integer',
        'stok_fisik' => 'integer',
        'selisih' => 'integer',
    ];
}
