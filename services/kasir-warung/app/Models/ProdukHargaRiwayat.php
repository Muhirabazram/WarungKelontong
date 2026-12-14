<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProdukHargaRiwayat extends Model
{
    protected $table = 'produk_harga_riwayat';

    protected $fillable = ['sku', 'harga_lama', 'harga_baru', 'alasan', 'diubah_oleh'];

    protected $casts = [
        'harga_lama' => 'integer',
        'harga_baru' => 'integer',
    ];
}
