<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Produk extends Model
{
    use SoftDeletes;

    protected $table = 'produk';

    protected $fillable = ['sku', 'nama', 'harga', 'gambar', 'stok', 'aktif', 'alasan_arsip'];

    protected $casts = [
        'harga' => 'integer',
        'stok' => 'integer',
        'aktif' => 'boolean',
    ];

    public function pesanan(): HasMany
    {
        return $this->hasMany(PesananItem::class, 'sku', 'sku');
    }

    public function riwayatHarga(): HasMany
    {
        return $this->hasMany(ProdukHargaRiwayat::class, 'sku', 'sku');
    }
}
