<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StokMovemen;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Riwayat mutasi stok (gudang dan rak) untuk pemilik/kasir dengan scope stok:baca. */
class MutasiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $in = $request->validate([
            'sku' => ['nullable', 'string', 'max:16'],
            'lokasi' => ['nullable', 'in:gudang,rak'],
            'jenis' => ['nullable', 'string', 'max:24'],
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $query = StokMovemen::query()->orderByDesc('id');

        if (! empty($in['sku'])) {
            $query->where('sku', $in['sku']);
        }
        if (! empty($in['lokasi'])) {
            $query->where('lokasi', $in['lokasi']);
        }
        if (! empty($in['jenis'])) {
            $query->where('jenis', $in['jenis']);
        }
        if (! empty($in['dari'])) {
            $query->where('terjadi_pada', '>=', $in['dari']);
        }
        if (! empty($in['sampai'])) {
            $query->where('terjadi_pada', '<=', $in['sampai']);
        }

        return response()->json(['data' => $query->limit($in['limit'] ?? 100)->get()]);
    }
}
