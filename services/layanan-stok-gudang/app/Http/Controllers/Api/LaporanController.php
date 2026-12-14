<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PenerimaanKulakan;
use App\Models\Stok;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Tahap 3: laporan persediaan (nilai modal) dan pembelian. */
class LaporanController extends Controller
{
    public function persediaan(): JsonResponse
    {
        $baris = Stok::orderBy('sku')->orderBy('lokasi')->get();

        $nilai = $baris
            ->filter(fn (Stok $s) => $s->lokasi === 'gudang')
            ->sum(fn (Stok $s) => $s->jumlah * (int) ($s->harga_modal ?? 0));

        return response()->json(['data' => [
            'items' => $baris,
            'total_nilai_persediaan' => $nilai,
            'item_di_bawah_minimum' => $baris
                ->filter(fn (Stok $s) => $s->lokasi === 'gudang' && $s->kritis())
                ->pluck('sku')
                ->values(),
        ]]);
    }

    public function pembelian(Request $request): JsonResponse
    {
        $in = $request->validate([
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date'],
        ]);

        $query = PenerimaanKulakan::where('status', 'disahkan');

        if (! empty($in['dari'])) {
            $query->where('tanggal', '>=', $in['dari']);
        }
        if (! empty($in['sampai'])) {
            $query->where('tanggal', '<=', $in['sampai']);
        }

        $daftar = $query->orderBy('tanggal')->get();

        return response()->json(['data' => [
            'pembelian' => $daftar,
            'jumlah_nota' => $daftar->count(),
            'total_pembelian' => (int) $daftar->sum('total'),
        ]]);
    }
}
