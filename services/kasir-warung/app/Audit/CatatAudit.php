<?php

namespace App\Audit;

use App\Models\AuditLog;
use Illuminate\Http\Request;

/** Pencatat audit aktivitas (Tahap 5). Tidak ada endpoint untuk menghapusnya. */
class CatatAudit
{
    public static function catat(
        Request $request,
        string $aktivitas,
        ?string $referensi = null,
        array $sebelum = [],
        array $sesudah = [],
        ?string $alasan = null,
        string $hasil = 'berhasil',
        ?int $statusHttp = null,
    ): AuditLog {
        $pengguna = $request->attributes->get('pengguna');
        $klien = $request->attributes->get('klien');

        return AuditLog::create([
            'pengguna' => $pengguna['username'] ?? ($klien ? "klien:{$klien}" : 'sistem'),
            'peran' => isset($pengguna['peran']) ? implode(',', $pengguna['peran']) : null,
            'aktivitas' => $aktivitas,
            'referensi' => $referensi,
            'data_sebelum' => $sebelum === [] ? null : $sebelum,
            'data_sesudah' => $sesudah === [] ? null : $sesudah,
            'alasan' => $alasan,
            'hasil' => $hasil,
            'status_http' => $statusHttp,
            'ip' => $request->ip(),
            'terjadi_pada' => now(),
        ]);
    }
}
