<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/saya — "siapa saya menurut token ini?"
 * Dipakai ui-warung untuk memeriksa hasil login, dan berguna saat demo.
 */
class ProfilSayaController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $pengguna = $request->attributes->get('pengguna');

        return response()->json(['data' => [
            'jenis' => $pengguna ? 'pengguna' : 'service-account',
            'username' => $pengguna['username'] ?? null,
            'nama' => $pengguna['nama'] ?? null,
            'peran' => $pengguna['peran'] ?? [],
            'scope' => $request->attributes->get('scope', []),
            'klien' => $request->attributes->get('klien'),
        ]]);
    }
}
