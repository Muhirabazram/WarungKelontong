<?php

namespace App\Http\Controllers\Api;

use App\Audit\CatatAudit;
use App\Http\Controllers\Controller;
use App\Models\Stok;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StokController extends Controller
{
    /** Daftar stok dengan filter/pencarian (Perbaikan Desember poin 6). */
    public function index(Request $request): JsonResponse
    {
        $in = $request->validate([
            'cari' => ['nullable', 'string', 'max:100'],
            'lokasi' => ['nullable', 'in:gudang,rak'],
            'kritis' => ['nullable', 'boolean'],
        ]);

        $query = Stok::query()->orderBy('sku')->orderBy('lokasi');

        if (! empty($in['cari'])) {
            $cari = $in['cari'];
            $query->where(fn ($q) => $q->where('sku', 'like', '%'.$cari.'%')->orWhere('nama', 'like', '%'.$cari.'%'));
        }
        if (! empty($in['lokasi'])) {
            $query->where('lokasi', $in['lokasi']);
        }

        $data = $query->get()->map(fn (Stok $s) => $s->toArray() + [
            'tersedia' => $s->tersedia(),
            'batas_aman' => $s->batasAman(),
            'kritis' => $s->kritis(),
            'sisa_kapasitas' => $s->sisaKapasitas(),
        ]);

        if (isset($in['kritis'])) {
            $data = $data->where('kritis', (bool) $in['kritis'])->values();
        }

        return response()->json(['data' => $data]);
    }

    public function show(string $sku): JsonResponse
    {
        $baris = Stok::where('sku', $sku)->orderBy('lokasi')->get();

        if ($baris->isEmpty()) {
            abort(404, "SKU {$sku} tidak ditemukan di gudang.");
        }

        $gudang = $baris->firstWhere('lokasi', 'gudang');
        $rak = $baris->firstWhere('lokasi', 'rak');

        return response()->json(['data' => [
            'sku' => $sku,
            'nama' => $baris->first()->nama,
            'gudang' => $gudang?->jumlah ?? 0,
            'rak' => $rak?->jumlah ?? 0,
            'direservasi' => $rak?->direservasi ?? 0,
            'tersedia' => $rak?->tersedia() ?? 0,
            'kapasitas_rak' => $rak?->kapasitas,
            'sisa_kapasitas' => $rak?->sisaKapasitas(),
            'stok_minimum' => $gudang?->stok_minimum ?? 0,
            'batas_aman_gudang' => $gudang?->batasAman() ?? 0,
            'batas_aman_rak' => $rak?->batasAman() ?? 0,
            'kritis' => $gudang?->kritis() ?? true,
            'per_lokasi' => $baris->values(),
        ]]);
    }

    /**
     * Daftarkan barang baru dari layanan kasir ke inventori
     * (dipanggil service account kasir-warung, scope stok:daftar).
     */
    public function daftar(Request $request): JsonResponse
    {
        $in = $request->validate([
            'sku' => ['required', 'string', 'max:16'],
            'nama' => ['required', 'string', 'max:100'],
            'batas_aman_gudang' => ['nullable', 'integer', 'min:0'],
            'batas_aman_rak' => ['nullable', 'integer', 'min:0'],
            'kapasitas_rak' => ['nullable', 'integer', 'min:1'],
        ]);

        $hasil = DB::transaction(function () use ($in, $request) {
            if (Stok::where('sku', $in['sku'])->exists()) {
                return ['status' => 'duplikat', 'sku' => $in['sku']];
            }

            $gudang = Stok::create([
                'sku' => $in['sku'], 'lokasi' => 'gudang', 'nama' => $in['nama'],
                'jumlah' => 0, 'direservasi' => 0,
                'kapasitas' => (int) config('warung.kapasitas_gudang', 1000),
                'stok_minimum' => $in['batas_aman_gudang'] ?? (int) config('warung.batas_aman_gudang', 5),
            ]);

            $rak = Stok::create([
                'sku' => $in['sku'], 'lokasi' => 'rak', 'nama' => $in['nama'],
                'jumlah' => 0, 'direservasi' => 0,
                'kapasitas' => $in['kapasitas_rak'] ?? (int) config('warung.kapasitas_rak', 100),
                'stok_minimum' => $in['batas_aman_rak'] ?? (int) config('warung.batas_aman_rak', 5),
            ]);

            CatatAudit::catat($request, 'barang.daftar', $in['sku'], [], [
                'nama' => $in['nama'],
                'batas_aman_gudang' => $gudang->stok_minimum,
                'batas_aman_rak' => $rak->stok_minimum,
                'kapasitas_rak' => $rak->kapasitas,
            ]);

            return ['status' => 'terdaftar', 'sku' => $in['sku'], 'gudang' => $gudang, 'rak' => $rak];
        });

        return response()->json(['data' => $hasil], $hasil['status'] === 'duplikat' ? 200 : 201);
    }

    /** Ubah batas aman gudang & rak (khusus pemilik, scope stok:kelola). */
    public function batasAman(Request $request, string $sku): JsonResponse
    {
        $in = $request->validate([
            'gudang' => ['required', 'integer', 'min:0'],
            'rak' => ['required', 'integer', 'min:0'],
        ]);

        $hasil = DB::transaction(function () use ($in, $sku, $request) {
            $gudang = Stok::where('sku', $sku)->where('lokasi', 'gudang')->lockForUpdate()->first();
            $rak = Stok::where('sku', $sku)->where('lokasi', 'rak')->lockForUpdate()->first();

            if (! $gudang) {
                abort(404, "SKU {$sku} tidak ditemukan.");
            }

            $sebelum = ['gudang' => $gudang->stok_minimum, 'rak' => $rak?->stok_minimum];

            $gudang->update(['stok_minimum' => (int) $in['gudang']]);
            $rak?->update(['stok_minimum' => (int) $in['rak']]);

            CatatAudit::catat($request, 'stok.batas-aman', $sku, $sebelum, [
                'gudang' => (int) $in['gudang'], 'rak' => (int) $in['rak'],
            ]);

            return ['sku' => $sku, 'gudang' => $gudang->fresh(), 'rak' => $rak?->fresh()];
        });

        return response()->json(['data' => $hasil]);
    }

    /** Ubah kapasitas gudang & rak (khusus pemilik, scope stok:kelola). */
    public function kapasitas(Request $request, string $sku): JsonResponse
    {
        $in = $request->validate([
            'gudang' => ['nullable', 'integer', 'min:1'],
            'rak' => ['nullable', 'integer', 'min:1'],
        ]);

        $hasil = DB::transaction(function () use ($in, $sku, $request) {
            $gudang = Stok::where('sku', $sku)->where('lokasi', 'gudang')->lockForUpdate()->first();
            $rak = Stok::where('sku', $sku)->where('lokasi', 'rak')->lockForUpdate()->first();

            if (! $gudang) {
                abort(404, "SKU {$sku} tidak ditemukan.");
            }

            $sebelum = ['gudang' => $gudang->kapasitas, 'rak' => $rak?->kapasitas];

            $gudang->update(['kapasitas' => $in['gudang'] ?? null]);
            $rak?->update(['kapasitas' => $in['rak'] ?? null]);

            CatatAudit::catat($request, 'stok.kapasitas', $sku, $sebelum, [
                'gudang' => $in['gudang'] ?? null, 'rak' => $in['rak'] ?? null,
            ]);

            return ['sku' => $sku, 'gudang' => $gudang->fresh(), 'rak' => $rak?->fresh()];
        });

        return response()->json(['data' => $hasil]);
    }

    /**
     * TITIK INTEGRASI 1 — jawaban sinkron untuk Aplikasi POS.
     * Tahap 1: yang diperiksa adalah stok RAK yang tersedia (fisik - reservasi),
     * bukan stok gudang, karena penjualan hanya boleh memakai stok rak.
     * Selalu menjawab 200; keputusan boleh/tidak ada di field ok.
     */
    public function validasi(Request $request): JsonResponse
    {
        $in = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.sku' => ['required', 'string', 'max:16'],
            'items.*.jumlah' => ['required', 'integer', 'min:1'],
        ]);

        $detail = [];
        $ok = true;

        foreach ($in['items'] as $item) {
            $rak = Stok::where('sku', $item['sku'])->where('lokasi', 'rak')->first();
            $gudang = Stok::where('sku', $item['sku'])->where('lokasi', 'gudang')->first();
            $tersedia = $rak !== null && $rak->tersedia() >= (int) $item['jumlah'];

            $detail[] = [
                'sku' => $item['sku'],
                'diminta' => (int) $item['jumlah'],
                'stok_rak' => $rak?->jumlah ?? 0,
                'direservasi' => $rak?->direservasi ?? 0,
                'stok_gudang' => $gudang?->jumlah ?? 0,
                'tersedia' => $tersedia,
            ];

            if (! $tersedia) {
                $ok = false;
            }
        }

        return response()->json([
            'ok' => $ok,
            'alasan' => $ok ? '' : 'Ada barang yang stok raknya tidak mencukupi.',
            'detail' => $detail,
        ]);
    }
}
