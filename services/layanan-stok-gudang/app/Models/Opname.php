<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Opname extends Model
{
    protected $table = 'opname';

    protected $fillable = [
        'nomor', 'status', 'lokasi', 'dibuat_oleh', 'disetujui_oleh',
        'disetujui_pada', 'dikirim_pada', 'catatan', 'catatan_penolakan',
    ];

    protected $casts = [
        'disetujui_pada' => 'datetime',
        'dikirim_pada' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(OpnameItem::class, 'opname_id');
    }
}
