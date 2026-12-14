<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PenerimaanKulakanItem extends Model
{
    protected $table = 'penerimaan_kulakan_item';

    protected $fillable = [
        'penerimaan_id', 'sku', 'jumlah_dipesan', 'jumlah_diterima',
        'jumlah_rusak', 'harga_beli', 'subtotal',
    ];

    protected $casts = [
        'jumlah_dipesan' => 'integer',
        'jumlah_diterima' => 'integer',
        'jumlah_rusak' => 'integer',
        'harga_beli' => 'integer',
        'subtotal' => 'integer',
    ];

    public function penerimaan(): BelongsTo
    {
        return $this->belongsTo(PenerimaanKulakan::class, 'penerimaan_id');
    }

    public function jumlahLayak(): int
    {
        return max(0, $this->jumlah_diterima - $this->jumlah_rusak);
    }
}
