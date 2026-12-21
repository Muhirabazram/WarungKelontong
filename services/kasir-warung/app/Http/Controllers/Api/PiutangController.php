<?php

namespace App\Http\Controllers\Api;

use App\Audit\CatatAudit;
use App\Exceptions\ProblemDetails;
use App\Http\Controllers\Controller;
use App\Models\OutboxMessage;
use App\Models\PembayaranPiutang;
use App\Models\Pesanan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tahap 3 Roadmap: piutang pelanggan.
 * Pembayaran adalah entri ledger baru, BUKAN penjualan baru; tidak ada hapus biasa.
 */
class PiutangController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $in = $request->validate([
            'cari' => ['nullable', 'string', 'max:100'],
            'pelanggan' => ['nullable', 'string', 'max:100'],
            'kode' => ['nullable', 'string', 'max:40'],
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date'],
        ]);

        $query = Pesanan::where('metode_bayar', 'utang')
            ->where('status', '!=', 'dibatalkan')
            ->with('items')
            ->withSum('pembayaranPiutang as total_dibayar', 'jumlah')
            ->orderByDesc('id');

        if (! empty($in['cari'])) {
            $cari = $in['cari'];
            $query->where(fn ($q) => $q->where('pelanggan', 'like', '%'.$cari.'%')->orWhere('kode', 'like', '%'.$cari.'%'));
        }
        if (! empty($in['pelanggan'])) {
            $query->where('pelanggan', 'like', '%'.$in['pelanggan'].'%');
        }
        if (! empty($in['kode'])) {
            $query->where('kode', 'like', '%'.$in['kode'].'%');
        }
        if (! empty($in['dari'])) {
            $query->whereDate('terjadi_pada', '>=', $in['dari']);
        }
        if (! empty($in['sampai'])) {
            $query->whereDate('terjadi_pada', '<=', $in['sampai']);
        }

        $data = $query->get()->map(fn (Pesanan $p) => $this->ringkas($p));

        return response()->json(['data' => $data, 'filter' => $in]);
    }

    /**
     * Akumulasi hutang per pelanggan (Customer ID): seluruh transaksi utang
     * dijumlahkan lalu dikurangi seluruh pembayaran sah.
     */
    public function pelanggan(Request $request): JsonResponse
    {
        $in = $request->validate([
            'cari' => ['nullable', 'string', 'max:100'],
            'pelanggan' => ['nullable', 'string', 'max:100'],
        ]);

        $kata = $in['cari'] ?? $in['pelanggan'] ?? null;

        $query = Pesanan::where('metode_bayar', 'utang')
            ->where('status', '!=', 'dibatalkan');

        if (! empty($kata)) {
            $query->where(fn ($q) => $q->where('pelanggan', 'like', '%'.$kata.'%')
                ->orWhere('pelanggan_kode', 'like', '%'.$kata.'%'));
        }

        $data = $query->get()
            ->groupBy(fn (Pesanan $p) => $p->pelanggan_kode ?? ('nama:'.($p->pelanggan ?? 'tanpa-nama')))
            ->map(function ($grup) {
                $pertama = $grup->first();
                $pelanggan = $pertama->pelanggan_kode
                    ? \App\Models\Pelanggan::where('kode', $pertama->pelanggan_kode)->first()
                    : null;

                $total = (int) $grup->sum('total');
                $dibayar = (int) PembayaranPiutang::whereIn('pesanan_id', $grup->pluck('id'))->sum('jumlah');

                return [
                    'pelanggan_kode' => $pertama->pelanggan_kode,
                    'pelanggan' => $pelanggan->nama ?? $pertama->pelanggan ?? 'Tanpa nama',
                    'telepon' => $pelanggan->telepon ?? null,
                    'jumlah_transaksi' => $grup->count(),
                    'total_hutang' => $total,
                    'total_dibayar' => $dibayar,
                    'sisa' => max(0, $total - $dibayar),
                ];
            })
            ->sortByDesc('sisa')
            ->values();

        return response()->json([
            'data' => $data,
            'ringkasan' => [
                'jumlah_pelanggan' => $data->count(),
                'total_sisa_hutang' => (int) $data->sum('sisa'),
            ],
        ]);
    }

    public function show(string $kode): JsonResponse
    {
        $pesanan = Pesanan::where('kode', $kode)->with(['items', 'pembayaranPiutang'])->firstOrFail();

        return response()->json(['data' => $this->ringkas($pesanan) + [
            'pembayaran' => $pesanan->pembayaranPiutang()->orderBy('id')->get(),
        ]]);
    }

    /**
     * Perbaikan Desember (C1): mutasi pembayaran piutang dengan filter
     * nama pelanggan, kode pesanan/pembayaran, dan tanggal.
     */
    public function pembayaran(Request $request): JsonResponse
    {
        $in = $request->validate([
            'cari' => ['nullable', 'string', 'max:100'],
            'pelanggan' => ['nullable', 'string', 'max:100'],
            'kode' => ['nullable', 'string', 'max:40'],
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date'],
        ]);

        $query = PembayaranPiutang::query()
            ->with('pesanan:id,kode,pelanggan,pelanggan_kode,metode_bayar,total')
            ->orderByDesc('id');

        if (! empty($in['cari'])) {
            $cari = $in['cari'];
            $query->where(function ($q) use ($cari) {
                $q->where('kode', 'like', '%'.$cari.'%')
                    ->orWhereHas('pesanan', fn ($p) => $p->where('kode', 'like', '%'.$cari.'%')->orWhere('pelanggan', 'like', '%'.$cari.'%'));
            });
        }

        if (! empty($in['pelanggan'])) {
            $query->whereHas('pesanan', fn ($q) => $q->where('pelanggan', 'like', '%'.$in['pelanggan'].'%'));
        }

        if (! empty($in['kode'])) {
            $kode = $in['kode'];
            $query->where(function ($q) use ($kode) {
                $q->where('kode', 'like', '%'.$kode.'%')
                    ->orWhereHas('pesanan', fn ($p) => $p->where('kode', 'like', '%'.$kode.'%'));
            });
        }

        if (! empty($in['dari'])) {
            $query->whereDate('created_at', '>=', $in['dari']);
        }
        if (! empty($in['sampai'])) {
            $query->whereDate('created_at', '<=', $in['sampai']);
        }

        $data = $query->limit(200)->get()->map(fn (PembayaranPiutang $p) => [
            'kode' => $p->kode,
            'pesanan_kode' => $p->pesanan?->kode,
            'pelanggan' => $p->pesanan?->pelanggan,
            'pelanggan_kode' => $p->pesanan?->pelanggan_kode,
            'jumlah' => $p->jumlah,
            'diterima_oleh' => $p->diterima_oleh,
            'catatan' => $p->catatan,
            'tanggal' => $p->created_at?->toIso8601String(),
        ]);

        return response()->json([
            'data' => $data,
            'ringkasan' => ['jumlah_pembayaran' => $data->count(), 'total' => (int) $data->sum('jumlah')],
            'filter' => $in,
        ]);
    }

    public function bayar(Request $request, string $kode): JsonResponse
    {
        $in = $request->validate([
            'jumlah' => ['required', 'integer', 'min:1'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ]);

        $oleh = $this->pelaku($request);

        $hasil = DB::transaction(function () use ($in, $kode, $oleh) {
            $pesanan = Pesanan::where('kode', $kode)->lockForUpdate()->firstOrFail();

            if ($pesanan->metode_bayar !== 'utang') {
                throw new ProblemDetails(
                    status: 409,
                    type: ProblemDetails::PIUTANG_TIDAK_VALID,
                    title: 'Bukan Transaksi Utang',
                    detail: "Pesanan {$kode} bukan transaksi utang.",
                );
            }

            if ($pesanan->status === 'dibatalkan') {
                throw new ProblemDetails(
                    status: 409,
                    type: ProblemDetails::PIUTANG_TIDAK_VALID,
                    title: 'Pesanan Sudah Dibatalkan',
                    detail: "Piutang pesanan {$kode} sudah dibatalkan dan tidak dapat dibayar.",
                );
            }

            $dibayar = (int) PembayaranPiutang::where('pesanan_id', $pesanan->id)->sum('jumlah');
            $sisa = $pesanan->total - $dibayar;

            if ((int) $in['jumlah'] > $sisa) {
                throw new ProblemDetails(
                    status: 409,
                    type: ProblemDetails::PIUTANG_TIDAK_VALID,
                    title: 'Pembayaran Melebihi Sisa Piutang',
                    detail: "Sisa piutang {$kode} adalah {$sisa}.",
                    perluasan: ['sisa' => $sisa],
                );
            }

            $pembayaran = PembayaranPiutang::create([
                'pesanan_id' => $pesanan->id,
                'kode' => \App\Support\Penomoran::berikut('PAY'),
                'jumlah' => (int) $in['jumlah'],
                'diterima_oleh' => $oleh,
                'catatan' => $in['catatan'] ?? null,
            ]);

            // Event ke pembukuan lewat outbox (transaksional dengan pencatatan pembayaran).
            OutboxMessage::create([
                'message_id' => (string) Str::uuid(),
                'event_type' => 'PembayaranPiutangDiterima',
                'exchange' => config('rabbitmq.exchange'),
                'routing_key' => 'pembayaran.piutang',
                'payload' => [
                    'kode' => $pembayaran->kode,
                    'pesanan_kode' => $pesanan->kode,
                    'pelanggan' => $pesanan->pelanggan,
                    'jumlah' => $pembayaran->jumlah,
                    'total_transaksi' => $pesanan->total,
                    'diterima_oleh' => $oleh,
                    'terjadi_pada' => now()->toIso8601String(),
                ],
                'status' => 'pending',
                'attempts' => 0,
                'available_at' => now(),
            ]);

            return $pembayaran;
        });

        CatatAudit::catat($request, 'piutang.bayar', $kode, [], ['pembayaran' => $hasil->kode, 'jumlah' => $hasil->jumlah]);

        return response()->json(['data' => $hasil], 201);
    }

    private function ringkas(Pesanan $p): array
    {
        $dibayar = (int) ($p->total_dibayar ?? $p->totalDibayar());

        return [
            'kode' => $p->kode,
            'pelanggan' => $p->pelanggan,
            'pelanggan_kode' => $p->pelanggan_kode,
            'tanggal' => $p->terjadi_pada?->toIso8601String(),
            'total_transaksi' => $p->total,
            'total_dibayar' => $dibayar,
            'sisa' => max(0, $p->total - $dibayar),
            'status' => match (true) {
                $dibayar <= 0 => 'belum-dibayar',
                $dibayar < $p->total => 'sebagian',
                default => 'lunas',
            },
        ];
    }

    private function pelaku(Request $request): string
    {
        $pengguna = $request->attributes->get('pengguna');
        $klien = $request->attributes->get('klien');

        return $pengguna['username'] ?? ($klien ? "klien:{$klien}" : 'tidak-diketahui');
    }
}
