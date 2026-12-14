<?php

namespace App\Http\Controllers;

use App\Services\WarungApi;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Audit aktivitas dua layanan backend; hanya pemilik (scope audit:baca). */
class AuditController extends Controller
{
    public function __construct(private WarungApi $api) {}

    public function index(Request $request): View
    {
        $filter = array_filter([
            'pengguna' => $request->query('pengguna'),
            'aktivitas' => $request->query('aktivitas'),
            'dari' => $request->query('dari'),
            'sampai' => $request->query('sampai'),
            'limit' => 100,
        ], fn ($v) => $v !== null && $v !== '');

        $kasir = $this->api->get('kasir', '/api/v1/audit', $filter);
        $gudang = $this->api->get('gudang', '/api/v1/audit', $filter);

        // Gabungkan pilihan dropdown dari kedua layanan.
        $opsi = [
            'pengguna' => collect($kasir->json('opsi.pengguna', []))
                ->merge($gudang->json('opsi.pengguna', []))->unique()->sort()->values(),
            'aktivitas' => collect($kasir->json('opsi.aktivitas', []))
                ->merge($gudang->json('opsi.aktivitas', []))->unique()->sort()->values(),
        ];

        return view('audit.index', [
            'auditKasir' => $kasir->json('data', []),
            'auditGudang' => $gudang->json('data', []),
            'opsi' => $opsi,
            'filter' => $filter,
        ]);
    }
}
