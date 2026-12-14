<?php

namespace App\Http\Controllers\Api;

use App\Audit\CatatAudit;
use App\Gudang\Inventori;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Tahap 1: perubahan saldo stok hanya untuk pemilik (scope stok:kelola). */
class MutasiStokController extends Controller
{
    public function __construct(private Inventori $inventori) {}

    public function masuk(Request $request): JsonResponse
    {
        $in = $request->validate([
            'sku' => ['required', 'string', 'max:16'],
            'jumlah' => ['required', 'integer', 'min:1'],
            'referensi' => ['required', 'string', 'max:64'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        $hasil = $this->inventori->masuk(
            $in['sku'], (int) $in['jumlah'], $in['referensi'], $in['keterangan'] ?? null, $this->pelaku($request),
        );

        CatatAudit::catat($request, 'stok.masuk', $in['sku'], [], $hasil, $in['keterangan'] ?? null);

        return response()->json(['data' => $hasil], $hasil['status'] === 'duplikat' ? 200 : 201);
    }

    public function transfer(Request $request): JsonResponse
    {
        $in = $request->validate([
            'sku' => ['required', 'string', 'max:16'],
            'jumlah' => ['required', 'integer', 'min:1'],
            'referensi' => ['nullable', 'string', 'max:64'],
        ]);

        $hasil = $this->inventori->transfer($in['sku'], (int) $in['jumlah'], $in['referensi'] ?? '', $this->pelaku($request));

        CatatAudit::catat($request, 'stok.transfer', $in['sku'], [], $hasil);

        return response()->json(['data' => $hasil], $hasil['status'] === 'duplikat' ? 200 : 201);
    }

    public function penyesuaian(Request $request): JsonResponse
    {
        $in = $request->validate([
            'sku' => ['required', 'string', 'max:16'],
            'lokasi' => ['required', 'in:gudang,rak'],
            'jumlah' => ['required', 'integer', 'min:0'],
            'alasan' => ['required', 'string', 'max:255'],
            'referensi' => ['required', 'string', 'max:64'],
        ]);

        $hasil = $this->inventori->penyesuaian(
            $in['sku'], $in['lokasi'], (int) $in['jumlah'], $in['alasan'], $in['referensi'], $this->pelaku($request),
        );

        CatatAudit::catat($request, 'stok.penyesuaian', $in['sku'], [], $hasil, $in['alasan']);

        return response()->json(['data' => $hasil], $hasil['status'] === 'tercatat' ? 201 : 200);
    }

    private function pelaku(Request $request): ?string
    {
        $pengguna = $request->attributes->get('pengguna');
        $klien = $request->attributes->get('klien');

        return $pengguna['username'] ?? ($klien ? "klien:{$klien}" : null);
    }
}
