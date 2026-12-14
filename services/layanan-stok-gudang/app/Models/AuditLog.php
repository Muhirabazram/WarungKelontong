<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $table = 'audit_log';

    protected $fillable = [
        'pengguna', 'peran', 'aktivitas', 'referensi', 'data_sebelum', 'data_sesudah',
        'alasan', 'hasil', 'status_http', 'ip', 'terjadi_pada',
    ];

    protected $casts = [
        'data_sebelum' => 'array',
        'data_sesudah' => 'array',
        'terjadi_pada' => 'datetime',
        'status_http' => 'integer',
    ];
}
