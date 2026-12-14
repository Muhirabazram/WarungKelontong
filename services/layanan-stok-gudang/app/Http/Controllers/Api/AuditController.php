<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Tahap 5: audit aktivitas, hanya untuk pemilik (scope audit:baca). Tidak ada endpoint hapus. */
class AuditController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $in = $request->validate([
            'pengguna' => ['nullable', 'string', 'max:64'],
            'aktivitas' => ['nullable', 'string', 'max:120'],
            'hasil' => ['nullable', 'in:berhasil,gagal'],
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $query = AuditLog::query()->orderByDesc('id');

        foreach (['pengguna', 'aktivitas', 'hasil'] as $kolom) {
            if (! empty($in[$kolom])) {
                $query->where($kolom, 'like', $in[$kolom].($kolom === 'aktivitas' ? '%' : ''));
            }
        }
        if (! empty($in['dari'])) {
            $query->where('terjadi_pada', '>=', $in['dari']);
        }
        if (! empty($in['sampai'])) {
            $query->where('terjadi_pada', '<=', $in['sampai']);
        }

        return response()->json([
            'data' => $query->limit($in['limit'] ?? 100)->get(),
            'opsi' => $this->opsi(),
        ]);
    }

    /** Pilihan dropdown pengguna & aktivitas. */
    private function opsi(): array
    {
        return [
            'pengguna' => AuditLog::whereNotNull('pengguna')->distinct()->orderBy('pengguna')->pluck('pengguna'),
            'aktivitas' => AuditLog::whereNotNull('aktivitas')->distinct()->orderBy('aktivitas')->pluck('aktivitas'),
        ];
    }
}
