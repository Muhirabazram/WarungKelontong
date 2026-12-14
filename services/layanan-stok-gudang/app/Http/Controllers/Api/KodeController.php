<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Penomoran;
use Illuminate\Http\JsonResponse;

/**
 * Pratinjau kode berikutnya (tidak memakai nomor) untuk UI gudang.
 */
class KodeController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => [
            'kul' => Penomoran::lihat('KUL'),
            'opn' => Penomoran::lihat('OPN'),
            'ret' => Penomoran::lihat('RET'),
            'trf' => Penomoran::lihat('TRF'),
        ]]);
    }
}
