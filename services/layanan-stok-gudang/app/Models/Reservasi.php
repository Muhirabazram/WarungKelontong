<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Reservasi extends Model
{
    protected $table = 'reservasi';

    protected $fillable = [
        'kode', 'sku', 'jumlah', 'sumber', 'status',
        'referensi', 'kedaluwarsa_pada', 'catatan',
    ];

    protected $casts = [
        'jumlah' => 'integer',
        'kedaluwarsa_pada' => 'datetime',
    ];

    public function aktif(): bool
    {
        return $this->status === 'aktif';
    }
}
