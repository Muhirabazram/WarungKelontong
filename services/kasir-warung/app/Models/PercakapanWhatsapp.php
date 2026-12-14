<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PercakapanWhatsapp extends Model
{
    protected $table = 'whatsapp_percakapan';

    protected $fillable = ['nomor', 'status', 'draft', 'kedaluwarsa_pada'];

    protected $casts = [
        'draft' => 'array',
        'kedaluwarsa_pada' => 'datetime',
    ];
}
