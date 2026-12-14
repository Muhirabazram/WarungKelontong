<?php

namespace App\Http\Controllers\Api;

use App\Gudang\Inventori;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tahap 1: alokasi stok rak untuk POS dan WhatsApp.
 * POS langsung mengurangi rak; WhatsApp menahan stok (reservasi).
 */
class ReservasiController extends Controller
{
    public function __construct(private Inventori $inventori) {}

    public function alokasi(Request $request): JsonResponse
    {
        $in = $request->validate([
            'kode' => ['required', 'string', 'max:64'],
            'sumber' => ['required', 'in:pos,whatsapp'],
            'ttl_detik' => ['nullable', 'integer', 'min:30', 'max:86400'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.sku' => ['required', 'string', 'max:16'],
            'items.*.jumlah' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        $hasil = $this->inventori->alokasi(
            $in['kode'], $in['items'], $in['sumber'], $in['ttl_detik'] ?? null, $this->pelaku($request),
        );

        return response()->json(['data' => $hasil], 200);
    }

    public function selesaikan(Request $request): JsonResponse
    {
        $in = $request->validate(['kode' => ['required', 'string', 'max:64']]);

        return response()->json(['data' => $this->inventori->selesaikan($in['kode'], $this->pelaku($request))]);
    }

    public function lepas(Request $request): JsonResponse
    {
        $in = $request->validate([
            'kode' => ['required', 'string', 'max:64'],
            'alasan' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json(['data' => $this->inventori->lepas(
            $in['kode'], $in['alasan'] ?? 'Dilepas oleh pengguna', $this->pelaku($request),
        )]);
    }

    private function pelaku(Request $request): ?string
    {
        $pengguna = $request->attributes->get('pengguna');
        $klien = $request->attributes->get('klien');

        return $pengguna['username'] ?? ($klien ? "klien:{$klien}" : null);
    }
}
