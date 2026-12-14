<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HargaModalRiwayat;
use App\Models\OpnameItem;
use App\Models\StokMovemen;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Tahap 5 Roadmap: peringatan aktivitas tidak wajar.
 * Ini indikator untuk diperiksa, bukan bukti kecurangan.
 */
class PeringatanController extends Controller
{
    public function index(): JsonResponse
    {
        $peringatan = [];

        // 1. Penyesuaian stok berulang oleh pengguna yang sama dalam sehari.
        $penyesuaian = StokMovemen::where('jenis', 'penyesuaian')
            ->whereNotNull('dicatat_oleh')
            ->get()
            ->groupBy(fn (StokMovemen $m) => $m->dicatat_oleh.'|'.$m->terjadi_pada->toDateString())
            ->filter(fn ($grup) => $grup->count() >= 3);

        foreach ($penyesuaian as $kunci => $grup) {
            [$pengguna, $tanggal] = explode('|', $kunci);
            $peringatan[] = [
                'jenis' => 'penyesuaian-berulang',
                'pesan' => "{$grup->count()} penyesuaian stok oleh {$pengguna} pada {$tanggal}.",
                'data' => ['pengguna' => $pengguna, 'tanggal' => $tanggal, 'jumlah' => $grup->count()],
            ];
        }

        // 2. Selisih opname besar yang sudah tercatat.
        $selisih = OpnameItem::whereNotNull('selisih')->where('selisih', '!=', 0)->get();
        if ($selisih->sum(fn ($i) => abs($i->selisih)) >= 10) {
            $peringatan[] = [
                'jenis' => 'selisih-opname-besar',
                'pesan' => 'Total selisih opname mencapai '.$selisih->sum(fn ($i) => abs($i->selisih)).' unit.',
                'data' => ['total_selisih' => $selisih->sum(fn ($i) => abs($i->selisih))],
            ];
        }

        // 4. Harga modal berubah mendadak (> 20%) dibanding catatan sebelumnya.
        foreach (HargaModalRiwayat::orderBy('sku')->orderBy('id')->get()->groupBy('sku') as $sku => $riwayat) {
            $sebelum = null;

            foreach ($riwayat as $baris) {
                if ($sebelum !== null && $sebelum > 0) {
                    $persen = abs($baris->harga - $sebelum) / $sebelum * 100;

                    if ($persen > 20) {
                        $peringatan[] = [
                            'jenis' => 'harga-modal-melompat',
                            'pesan' => "Harga modal {$sku} berubah dari {$sebelum} menjadi {$baris->harga} (".round($persen). '%).',
                            'data' => ['sku' => $sku, 'lama' => $sebelum, 'baru' => $baris->harga],
                        ];
                    }
                }
                $sebelum = $baris->harga;
            }
        }

        return response()->json(['data' => $peringatan]);
    }
}
