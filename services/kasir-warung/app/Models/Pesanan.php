<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pesanan extends Model
{
    protected $table = 'pesanan';

    protected $fillable = ['kode', 'sumber', 'metode_bayar', 'pelanggan', 'pelanggan_kode', 'dicatat_oleh', 'status', 'total', 'terjadi_pada', 'diserahkan_pada', 'dibatalkan_pada', 'alasan_batal'];

    protected $casts = [
        'total' => 'integer',
        'terjadi_pada' => 'datetime',
        'diserahkan_pada' => 'datetime',
        'dibatalkan_pada' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(PesananItem::class);
    }

    public function pembayaranPiutang(): HasMany
    {
        return $this->hasMany(PembayaranPiutang::class);
    }

    public function totalDibayar(): int
    {
        return (int) $this->pembayaranPiutang()->sum('jumlah');
    }

    public function sisaPiutang(): int
    {
        return max(0, $this->total - $this->totalDibayar());
    }

    /** belum | sebagian | lunas (hanya bermakna untuk metode utang). */
    public function statusPiutang(): string
    {
        $dibayar = $this->totalDibayar();

        return match (true) {
            $dibayar <= 0 => 'belum-dibayar',
            $dibayar < $this->total => 'sebagian',
            default => 'lunas',
        };
    }
}
