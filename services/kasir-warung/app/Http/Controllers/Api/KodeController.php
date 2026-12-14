<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Produk;
use App\Support\Penomoran;
use Illuminate\Http\JsonResponse;

/**
 * Pratinjau kode berikutnya (tidak memakai nomor).
 * Dipakai UI agar pengguna melihat kode yang akan dibuat sebelum menyimpan.
 */
class KodeController extends Controller
{
    public function index(): JsonResponse
    {
        $terakhir = Produk::withTrashed()->where('sku', 'like', 'BRG-%')->pluck('sku')
            ->map(fn ($sku) => (int) substr($sku, 4))->max() ?? 0;

        return response()->json(['data' => [
            'produk' => 'BRG-'.str_pad((string) ($terakhir + 1), 3, '0', STR_PAD_LEFT),
            'pos' => Penomoran::lihat('POS'),
            'wa' => Penomoran::lihat('WA'),
            'pay' => Penomoran::lihat('PAY'),
            'shift' => Penomoran::lihat('SHIFT'),
            'out' => Penomoran::lihat('OUT'),
        ]]);
    }
}
