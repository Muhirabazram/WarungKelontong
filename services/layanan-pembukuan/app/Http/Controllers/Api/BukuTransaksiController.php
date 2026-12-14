<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\JurnalPenjualan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Checkpoint 2 — Buku transaksi untuk pemilik (dibaca ui-warung lewat API).
 *
 * Data berasal dari jurnal_penjualan yang diisi consumer pembukuan:konsumsi dari event
 * TransaksiTercatat (RabbitMQ). Satu transaksi = semua baris jurnal dengan message_id yang sama.
 */
class BukuTransaksiController extends Controller
{
    /**
     * GET /api/v1/transaksi?dari=2026-11-01&sampai=2026-11-30&metode_bayar=tunai&sumber=kasir
     * Tanggal dibaca dalam zona waktu warung (default Asia/Jakarta).
     */
    public function index(Request $request): JsonResponse
    {
        $in = $request->validate([
            'dari' => ['nullable', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:dari'],
            'metode_bayar' => ['nullable', 'in:tunai,utang'],
            'sumber' => ['nullable', 'in:kasir,whatsapp'],
        ]);

        $zona = config('pembukuan.zona_waktu');
        $query = JurnalPenjualan::query();

        if (! empty($in['dari'])) {
            $query->where('terjadi_pada', '>=', Carbon::parse($in['dari'], $zona)->startOfDay()->utc());
        }
        if (! empty($in['sampai'])) {
            $query->where('terjadi_pada', '<=', Carbon::parse($in['sampai'], $zona)->endOfDay()->utc());
        }
        foreach (['metode_bayar', 'sumber'] as $kolom) {
            if (! empty($in[$kolom])) {
                $query->where($kolom, $in[$kolom]);
            }
        }

        $transaksi = $query->orderByDesc('terjadi_pada')->orderByDesc('id')
            ->limit(config('pembukuan.batas_baris'))
            ->get()
            ->groupBy('message_id')
            ->map(fn (Collection $baris) => $this->ringkas($baris))
            ->values();

        return response()->json([
            'data' => $transaksi,
            'ringkasan' => [
                'jumlah_transaksi' => $transaksi->count(),
                'total' => $transaksi->sum('total'),
                'total_tunai' => $transaksi->where('metode_bayar', 'tunai')->sum('total'),
                'total_utang' => $transaksi->where('metode_bayar', 'utang')->sum('total'),
            ],
            'filter' => [
                'dari' => $in['dari'] ?? null,
                'sampai' => $in['sampai'] ?? null,
                'metode_bayar' => $in['metode_bayar'] ?? null,
                'sumber' => $in['sumber'] ?? null,
                'zona_waktu' => $zona,
            ],
        ]);
    }

    /** GET /api/v1/transaksi/{kode} — detail satu transaksi beserta itemnya. */
    public function show(string $kode): JsonResponse
    {
        $baris = JurnalPenjualan::where('kode', $kode)->orderBy('sku')->get();

        abort_if($baris->isEmpty(), 404, "Transaksi {$kode} belum tercatat di buku. Bila baru saja dibuat, tunggu beberapa detik (pemrosesan asinkron).");

        return response()->json(['data' => $this->ringkas($baris) + [
            'items' => $baris->map(fn (JurnalPenjualan $j) => [
                'sku' => $j->sku,
                'jumlah' => $j->jumlah,
                'harga_satuan' => $j->harga_satuan,
                'subtotal' => $j->total,
            ])->values(),
        ]]);
    }

    /** Satu transaksi dari kumpulan baris jurnal yang message_id-nya sama. */
    private function ringkas(Collection $baris): array
    {
        $pertama = $baris->first();

        return [
            'kode' => $pertama->kode,
            'id_event' => $pertama->message_id,
            'sumber' => $pertama->sumber,
            'metode_bayar' => $pertama->metode_bayar,
            'pelanggan' => $pertama->pelanggan,
            'dicatat_oleh' => $pertama->dicatat_oleh,
            'jumlah_item' => (int) $baris->sum('jumlah'),
            'total' => $pertama->total_transaksi,
            'terjadi_pada' => $pertama->terjadi_pada->setTimezone(config('pembukuan.zona_waktu'))->toIso8601String(),
        ];
    }
}
