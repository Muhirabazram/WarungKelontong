<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pelanggan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Perbaikan Desember (C2): pencarian dan penyimpanan identitas pelanggan.
 * Nama sama tidak otomatis dianggap orang yang sama; kode pelanggan yang membedakan.
 */
class PelangganController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $in = $request->validate([
            'nama' => ['nullable', 'string', 'max:100'],
            'telepon' => ['nullable', 'string', 'max:20'],
        ]);

        $query = Pelanggan::query()->orderBy('nama')->orderBy('kode');

        if (! empty($in['nama'])) {
            $query->where('nama', 'like', '%'.$in['nama'].'%');
        }
        if (! empty($in['telepon'])) {
            $query->where('telepon', 'like', '%'.$in['telepon'].'%');
        }

        $data = $query->limit(30)->get()->map(fn (Pelanggan $p) => [
            'kode' => $p->kode,
            'nama' => $p->nama,
            'telepon' => $p->telepon,
            'total_piutang' => $p->totalPiutang(),
        ]);

        return response()->json(['data' => $data]);
    }

    public function show(string $kode): JsonResponse
    {
        $pelanggan = Pelanggan::where('kode', $kode)->firstOrFail();

        return response()->json(['data' => [
            'kode' => $pelanggan->kode,
            'nama' => $pelanggan->nama,
            'telepon' => $pelanggan->telepon,
            'total_piutang' => $pelanggan->totalPiutang(),
            'pesanan' => $pelanggan->pesanan()->orderByDesc('id')->limit(20)->get(['kode', 'metode_bayar', 'total', 'terjadi_pada', 'status']),
        ]]);
    }

    /** Buat pelanggan baru (kode otomatis) atau perbarui nama/telepon bila kode dikirim. */
    public function store(Request $request): JsonResponse
    {
        $in = $request->validate([
            'kode' => ['nullable', 'string', 'exists:pelanggan,kode'],
            'nama' => ['required', 'string', 'max:100'],
            'telepon' => ['nullable', 'string', 'max:20'],
        ]);

        $pelanggan = DB::transaction(function () use ($in) {
            if (! empty($in['kode'])) {
                $p = Pelanggan::where('kode', $in['kode'])->lockForUpdate()->firstOrFail();
                $p->update(['nama' => $in['nama'], 'telepon' => $in['telepon'] ?? $p->telepon]);

                return [$p, false];
            }

            $terakhir = Pelanggan::pluck('kode')
                ->map(fn ($k) => (int) substr($k, strrpos($k, '-') + 1))
                ->max() ?? 0;

            return [Pelanggan::create([
                'kode' => 'CUST-'.str_pad((string) ($terakhir + 1), 4, '0', STR_PAD_LEFT),
                'nama' => $in['nama'],
                'telepon' => $in['telepon'] ?? null,
            ]), true];
        });

        [$pelanggan, $baru] = $pelanggan;

        return response()->json(['data' => [
            'kode' => $pelanggan->kode,
            'nama' => $pelanggan->nama,
            'telepon' => $pelanggan->telepon,
            'total_piutang' => $pelanggan->totalPiutang(),
            'baru' => $baru,
        ]], $baru ? 201 : 200);
    }
}
