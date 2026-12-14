<?php

namespace App\Http\Controllers\Api;

use App\Audit\CatatAudit;
use App\Gudang\Inventori;
use App\Gudang\PesanTidakValid;
use App\Http\Controllers\Controller;
use App\Models\HargaModalRiwayat;
use App\Models\PenerimaanKulakan;
use App\Models\Stok;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tahap 3 Roadmap: penerimaan barang kulakan.
 * Stok gudang baru bertambah setelah penerimaan DISAHKAN, dan harga modal tercatat.
 */
class KulakanController extends Controller
{
    public function __construct(private Inventori $inventori) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => PenerimaanKulakan::with('items')->orderByDesc('id')->limit(50)->get(),
        ]);
    }

    public function show(string $nomor): JsonResponse
    {
        return response()->json([
            'data' => PenerimaanKulakan::with('items')->where('nomor', $nomor)->firstOrFail(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $in = $request->validate([
            'pemasok' => ['required', 'string', 'max:100'],
            'tanggal' => ['required', 'date'],
            'nomor_faktur' => ['nullable', 'string', 'max:64'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.sku' => ['required', 'string', 'max:16'],
            'items.*.jumlah_dipesan' => ['required', 'integer', 'min:0'],
            'items.*.jumlah_diterima' => ['required', 'integer', 'min:0'],
            'items.*.jumlah_rusak' => ['nullable', 'integer', 'min:0'],
            'items.*.harga_beli' => ['required', 'integer', 'min:0'],
            'bukti_nota' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);

        foreach ($in['items'] as $i => $item) {
            $rusak = (int) ($item['jumlah_rusak'] ?? 0);

            if ($rusak > (int) $item['jumlah_diterima']) {
                throw new PesanTidakValid("Baris ke-".($i + 1).': jumlah rusak tidak boleh melebihi jumlah diterima.');
            }

            if (! Stok::where('sku', $item['sku'])->where('lokasi', 'gudang')->exists()) {
                throw new PesanTidakValid("SKU {$item['sku']} tidak terdaftar di gudang.");
            }
        }

        $kulakan = DB::transaction(function () use ($in, $request) {
            $total = 0;

            $bukti = null;

            if ($request->hasFile('bukti_nota')) {
                $berkas = $request->file('bukti_nota');
                $nama = (string) Str::uuid().'.'.$berkas->getClientOriginalExtension();
                // Disimpan di public/ agar dapat dibuka langsung lewat URL layanan.
                $berkas->move(public_path('nota-kulakan'), $nama);
                $bukti = 'nota-kulakan/'.$nama;
            }

            $kulakan = PenerimaanKulakan::create([
                'nomor' => \App\Support\Penomoran::berikut('KUL'),
                'pemasok' => $in['pemasok'],
                'tanggal' => $in['tanggal'],
                'nomor_faktur' => $in['nomor_faktur'] ?? null,
                'bukti_nota' => $bukti,
                'status' => 'draft',
                'dicatat_oleh' => $this->pelaku($request) ?? 'tidak-diketahui',
            ]);

            foreach ($in['items'] as $item) {
                $layak = max(0, (int) $item['jumlah_diterima'] - (int) ($item['jumlah_rusak'] ?? 0));
                $subtotal = $layak * (int) $item['harga_beli'];
                $total += $subtotal;

                $kulakan->items()->create([
                    'sku' => $item['sku'],
                    'jumlah_dipesan' => (int) $item['jumlah_dipesan'],
                    'jumlah_diterima' => (int) $item['jumlah_diterima'],
                    'jumlah_rusak' => (int) ($item['jumlah_rusak'] ?? 0),
                    'harga_beli' => (int) $item['harga_beli'],
                    'subtotal' => $subtotal,
                ]);
            }

            $kulakan->update(['total' => $total]);

            CatatAudit::catat($request, 'kulakan.buat', $kulakan->nomor, [], ['total' => $total, 'pemasok' => $kulakan->pemasok]);

            return $kulakan;
        });

        return response()->json(['data' => $kulakan->fresh('items')], 201);
    }

    /** Sahkan: stok gudang bertambah dan harga modal diperbarui (idempoten). */
    public function sahkan(Request $request, string $nomor): JsonResponse
    {
        $hasil = DB::transaction(function () use ($nomor, $request) {
            $kulakan = PenerimaanKulakan::where('nomor', $nomor)->lockForUpdate()->firstOrFail();

            if ($kulakan->status === 'disahkan') {
                return ['status' => 'duplikat', 'kulakan' => $kulakan];
            }

            foreach ($kulakan->items()->orderBy('sku')->get() as $item) {
                $layak = $item->jumlahLayak();

                if ($layak > 0) {
                    $this->inventori->masuk(
                        $item->sku,
                        $layak,
                        "KUL-{$nomor}-{$item->sku}",
                        "Penerimaan kulakan dari {$kulakan->pemasok}",
                        $this->pelaku($request),
                    );
                }

                $gudang = Stok::where('sku', $item->sku)->where('lokasi', 'gudang')->lockForUpdate()->first();

                if ($gudang && $gudang->harga_modal !== $item->harga_beli) {
                    $gudang->harga_modal = $item->harga_beli;
                    $gudang->save();

                    HargaModalRiwayat::create([
                        'sku' => $item->sku,
                        'harga' => $item->harga_beli,
                        'sumber' => $nomor,
                        'dicatat_oleh' => $this->pelaku($request),
                    ]);
                }
            }

            $kulakan->update([
                'status' => 'disahkan',
                'disahkan_oleh' => $this->pelaku($request),
                'disahkan_pada' => now(),
            ]);

            CatatAudit::catat($request, 'kulakan.sahkan', $nomor, ['status' => 'draft'], ['status' => 'disahkan']);

            return ['status' => 'disahkan', 'kulakan' => $kulakan];
        });

        return response()->json(['data' => $hasil], $hasil['status'] === 'disahkan' ? 201 : 200);
    }

    private function pelaku(Request $request): ?string
    {
        $pengguna = $request->attributes->get('pengguna');
        $klien = $request->attributes->get('klien');

        return $pengguna['username'] ?? ($klien ? "klien:{$klien}" : null);
    }
}
