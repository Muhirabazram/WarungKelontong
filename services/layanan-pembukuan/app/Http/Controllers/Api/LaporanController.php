<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\JurnalPembayaran;
use App\Models\JurnalPenjualan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Tahap 3: laporan keuangan ringkas dari jurnal penjualan dan pembayaran piutang. */
class LaporanController extends Controller
{
    public function keuangan(Request $request): JsonResponse
    {        $in = $request->validate([
            'dari' => ['nullable', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:dari'],
        ]);

        $zona = config('pembukuan.zona_waktu');

        $penjualan = JurnalPenjualan::query();
        $pembayaran = JurnalPembayaran::query();

        if (! empty($in['dari'])) {
            $mulai = Carbon::parse($in['dari'], $zona)->startOfDay()->utc();
            $penjualan->where('terjadi_pada', '>=', $mulai);
            $pembayaran->where('terjadi_pada', '>=', $mulai);
        }
        if (! empty($in['sampai'])) {
            $akhir = Carbon::parse($in['sampai'], $zona)->endOfDay()->utc();
            $penjualan->where('terjadi_pada', '<=', $akhir);
            $pembayaran->where('terjadi_pada', '<=', $akhir);
        }

        $barisPenjualan = $penjualan->get();
        $totalPembayaran = (int) $pembayaran->sum('jumlah');

        $transaksi = $barisPenjualan->groupBy('message_id');

        $tunai = $transaksi->filter(fn ($b) => $b->first()->metode_bayar === 'tunai')->sum(fn ($b) => $b->first()->total_transaksi);
        $utang = $transaksi->filter(fn ($b) => $b->first()->metode_bayar === 'utang')->sum(fn ($b) => $b->first()->total_transaksi);

        return response()->json(['data' => [
            'penjualan' => [
                'jumlah_transaksi' => $transaksi->count(),
                'total' => (int) $barisPenjualan->groupBy('message_id')->sum(fn ($b) => $b->first()->total_transaksi),
                'tunai' => (int) $tunai,
                'utang' => (int) $utang,
            ],
            'pembayaran_piutang' => [
                'jumlah_pembayaran' => JurnalPembayaran::query()->when(! empty($in['dari']), fn ($q) => $q->where('terjadi_pada', '>=', Carbon::parse($in['dari'], $zona)->startOfDay()->utc()))
                    ->when(! empty($in['sampai']), fn ($q) => $q->where('terjadi_pada', '<=', Carbon::parse($in['sampai'], $zona)->endOfDay()->utc()))
                    ->count(),
                'total' => $totalPembayaran,
            ],
            'kas_masuk_estimasi' => (int) $tunai + $totalPembayaran,
            'filter' => ['dari' => $in['dari'] ?? null, 'sampai' => $in['sampai'] ?? null, 'zona_waktu' => $zona],
        ]]);
    }

    /**
     * Perbaikan Desember (10): rincian tiap perubahan (bukan hanya total akhir).
     * Menggabungkan penjualan per transaksi dan pembayaran piutang secara kronologis.
     */
    public function rincian(Request $request): JsonResponse
    {
        $in = $request->validate([
            'dari' => ['nullable', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:dari'],
        ]);

        $zona = config('pembukuan.zona_waktu');
        $penjualan = JurnalPenjualan::query();
        $pembayaran = JurnalPembayaran::query();

        if (! empty($in['dari'])) {
            $mulai = Carbon::parse($in['dari'], $zona)->startOfDay()->utc();
            $penjualan->where('terjadi_pada', '>=', $mulai);
            $pembayaran->where('terjadi_pada', '>=', $mulai);
        }
        if (! empty($in['sampai'])) {
            $akhir = Carbon::parse($in['sampai'], $zona)->endOfDay()->utc();
            $penjualan->where('terjadi_pada', '<=', $akhir);
            $pembayaran->where('terjadi_pada', '<=', $akhir);
        }

        $barisPenjualan = $penjualan->orderBy('terjadi_pada')->get()
            ->groupBy('message_id')
            ->map(function ($baris) {
                $p = $baris->first();

                return [
                    'tanggal' => $p->terjadi_pada->toIso8601String(),
                    'jenis' => 'penjualan',
                    'kode' => $p->kode,
                    'keterangan' => "Penjualan {$p->metode_bayar} · {$p->sumber}"
                        .($p->pelanggan ? " · {$p->pelanggan}" : '').' · '.$baris->count().' SKU',
                    'jumlah' => (int) $p->total_transaksi,
                    'dicatat_oleh' => $p->dicatat_oleh,
                ];
            })
            ->values();

        $barisPembayaran = $pembayaran->orderBy('terjadi_pada')->get()->map(fn (JurnalPembayaran $b) => [
            'tanggal' => $b->terjadi_pada->toIso8601String(),
            'jenis' => 'pembayaran-piutang',
            'kode' => $b->kode,
            'keterangan' => "Pembayaran piutang {$b->pesanan_kode}".($b->pelanggan ? " · {$b->pelanggan}" : ''),
            'jumlah' => (int) $b->jumlah,
            'dicatat_oleh' => $b->diterima_oleh,
        ]);

        $gabung = $barisPenjualan->concat($barisPembayaran)
            ->sortByDesc('tanggal')
            ->values();

        return response()->json(['data' => [
            'rincian' => $gabung,
            'ringkasan' => [
                'jumlah_baris' => $gabung->count(),
                'total_penjualan' => (int) $barisPenjualan->sum('jumlah'),
                'total_pembayaran_piutang' => (int) $barisPembayaran->sum('jumlah'),
            ],
            'filter' => ['dari' => $in['dari'] ?? null, 'sampai' => $in['sampai'] ?? null, 'zona_waktu' => $zona],
        ]]);
    }
}
