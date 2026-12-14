<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pelanggan extends Model
{
    protected $table = 'pelanggan';

    protected $fillable = ['kode', 'nama', 'telepon'];

    public function pesanan(): HasMany
    {
        return $this->hasMany(Pesanan::class, 'pelanggan_kode', 'kode');
    }

    /** Total piutang berjalan pelanggan ini (utang dikurangi seluruh pembayaran sah). */
    public function totalPiutang(): int
    {
        $pesanan = $this->pesanan()->where('metode_bayar', 'utang')->where('status', '!=', 'dibatalkan');

        $total = (int) (clone $pesanan)->sum('total');
        $dibayar = (int) PembayaranPiutang::whereIn('pesanan_id', (clone $pesanan)->select('id'))->sum('jumlah');

        return max(0, $total - $dibayar);
    }
}
