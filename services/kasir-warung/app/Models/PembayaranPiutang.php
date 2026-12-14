<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PembayaranPiutang extends Model
{
    protected $table = 'pembayaran_piutang';

    protected $fillable = ['pesanan_id', 'kode', 'jumlah', 'diterima_oleh', 'catatan'];

    protected $casts = ['jumlah' => 'integer'];

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class);
    }
}
