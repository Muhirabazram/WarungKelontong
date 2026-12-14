<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Stok extends Model
{
    protected $table = 'stok';

    protected $fillable = ['sku', 'lokasi', 'nama', 'jumlah', 'direservasi', 'kapasitas', 'stok_minimum', 'harga_modal'];

    protected $casts = [
        'jumlah' => 'integer',
        'direservasi' => 'integer',
        'kapasitas' => 'integer',
        'stok_minimum' => 'integer',
        'harga_modal' => 'integer',
    ];

    /** Sisa daya tampung rak (null = tanpa batas). */
    public function sisaKapasitas(): ?int
    {
        return $this->kapasitas === null ? null : max(0, $this->kapasitas - $this->jumlah);
    }

    /** Stok tersedia = stok fisik - yang sedang direservasi. */
    public function tersedia(): int
    {
        return max(0, $this->jumlah - $this->direservasi);
    }

    /** Batas aman per lokasi: gudang memakai stok minimum; rak memakai ambang rak. */
    public function batasAman(): int
    {
        if ($this->lokasi === 'rak') {
            return $this->stok_minimum > 0 ? $this->stok_minimum : (int) config('warung.batas_aman_rak', 5);
        }

        return (int) $this->stok_minimum;
    }

    /** Status kritis: gudang dilihat dari jumlah, rak dari stok tersedia. */
    public function kritis(): bool
    {
        return $this->lokasi === 'rak'
            ? $this->tersedia() <= $this->batasAman()
            : $this->jumlah <= $this->batasAman();
    }
}
