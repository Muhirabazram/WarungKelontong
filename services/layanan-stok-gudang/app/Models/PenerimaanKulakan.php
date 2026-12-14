<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PenerimaanKulakan extends Model
{
    protected $table = 'penerimaan_kulakan';

    protected $fillable = [
        'nomor', 'pemasok', 'tanggal', 'nomor_faktur', 'bukti_nota', 'status', 'total',
        'dicatat_oleh', 'disahkan_oleh', 'disahkan_pada',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'total' => 'integer',
        'disahkan_pada' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(PenerimaanKulakanItem::class, 'penerimaan_id');
    }
}
