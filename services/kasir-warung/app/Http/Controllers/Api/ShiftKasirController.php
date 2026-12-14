<?php

namespace App\Http\Controllers\Api;

use App\Audit\CatatAudit;
use App\Exceptions\ProblemDetails;
use App\Http\Controllers\Controller;
use App\Models\PembayaranPiutang;
use App\Models\PengeluaranKas;
use App\Models\Pesanan;
use App\Models\ShiftKasir;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tahap 3 Roadmap: shift dan tutup kasir.
 * Kas yang diharapkan = modal awal + penjualan tunai + pembayaran piutang - pengeluaran.
 */
class ShiftKasirController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => ShiftKasir::orderByDesc('id')->limit(30)->get()]);
    }

    public function aktif(): JsonResponse
    {
        $shift = ShiftKasir::where('status', 'terbuka')->latest('id')->first();

        return response()->json(['data' => $shift ? $this->hitung($shift) : null]);
    }

    public function buka(Request $request): JsonResponse
    {
        $in = $request->validate(['modal_awal' => ['required', 'integer', 'min:0']]);

        if (ShiftKasir::where('status', 'terbuka')->exists()) {
            throw new ProblemDetails(409, ProblemDetails::SHIFT_TIDAK_VALID, 'Shift Masih Terbuka',
                'Tutup shift yang sedang berjalan sebelum membuka shift baru.');
        }

        $shift = ShiftKasir::create([
            'nomor' => \App\Support\Penomoran::berikut('SHIFT'),
            'status' => 'terbuka',
            'modal_awal' => (int) $in['modal_awal'],
            'dibuka_pada' => now(),
            'dibuka_oleh' => $this->pelaku($request),
        ]);

        CatatAudit::catat($request, 'shift.buka', $shift->nomor, [], ['modal_awal' => $shift->modal_awal]);

        return response()->json(['data' => $this->hitung($shift)], 201);
    }

    public function tutup(Request $request, string $nomor): JsonResponse
    {
        $in = $request->validate([
            'kas_fisik' => ['required', 'integer', 'min:0'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ]);

        $shift = DB::transaction(function () use ($in, $nomor) {
            $shift = ShiftKasir::where('nomor', $nomor)->lockForUpdate()->firstOrFail();

            if ($shift->status !== 'terbuka') {
                throw new ProblemDetails(409, ProblemDetails::SHIFT_TIDAK_VALID, 'Shift Tidak Dapat Ditutup',
                    "Shift {$nomor} berstatus {$shift->status}.");
            }

            $angka = $this->angka($shift);
            $kasFisik = (int) $in['kas_fisik'];

            $shift->update([
                'status' => 'ditutup',
                'ditutup_pada' => now(),
                'penjualan_tunai' => $angka['penjualan_tunai'],
                'pembayaran_piutang' => $angka['pembayaran_piutang'],
                'pengeluaran' => $angka['pengeluaran'],
                'kas_diharapkan' => $angka['kas_diharapkan'],
                'kas_fisik' => $kasFisik,
                'selisih' => $kasFisik - $angka['kas_diharapkan'],
                'catatan' => $in['catatan'] ?? null,
            ]);

            return $shift;
        });

        CatatAudit::catat($request, 'shift.tutup', $shift->nomor, ['status' => 'terbuka'], [
            'status' => 'ditutup', 'kas_diharapkan' => $shift->kas_diharapkan,
            'kas_fisik' => $shift->kas_fisik, 'selisih' => $shift->selisih,
        ], $shift->catatan);

        return response()->json(['data' => $shift]);
    }

    public function setujui(Request $request, string $nomor): JsonResponse
    {
        $shift = ShiftKasir::where('nomor', $nomor)->firstOrFail();

        if ($shift->status !== 'ditutup') {
            throw new ProblemDetails(409, ProblemDetails::SHIFT_TIDAK_VALID, 'Shift Tidak Dapat Disetujui',
                "Shift {$nomor} berstatus {$shift->status}.");
        }

        $shift->update([
            'status' => 'disetujui',
            'disetujui_oleh' => $this->pelaku($request),
            'disetujui_pada' => now(),
        ]);

        CatatAudit::catat($request, 'shift.setujui', $shift->nomor, ['status' => 'ditutup'], ['status' => 'disetujui']);

        return response()->json(['data' => $shift]);
    }

    public function pengeluaran(Request $request): JsonResponse
    {
        $in = $request->validate([
            'jumlah' => ['required', 'integer', 'min:1'],
            'keterangan' => ['required', 'string', 'max:255'],
        ]);

        $shift = ShiftKasir::where('status', 'terbuka')->latest('id')->first();

        $pengeluaran = PengeluaranKas::create([
            'kode' => \App\Support\Penomoran::berikut('OUT'),
            'shift_kasir_id' => $shift?->id,
            'jumlah' => (int) $in['jumlah'],
            'keterangan' => $in['keterangan'],
            'dicatat_oleh' => $this->pelaku($request),
            'terjadi_pada' => now(),
        ]);

        CatatAudit::catat($request, 'kas.pengeluaran', $pengeluaran->kode, [], ['jumlah' => $pengeluaran->jumlah], $pengeluaran->keterangan);

        return response()->json(['data' => $pengeluaran], 201);
    }

    private function hitung(ShiftKasir $shift): array
    {
        return ['shift' => $shift] + $this->angka($shift);
    }

    /** @return array{penjualan_tunai: int, pembayaran_piutang: int, pengeluaran: int, kas_diharapkan: int} */
    private function angka(ShiftKasir $shift): array
    {
        $penjualanTunai = (int) Pesanan::where('metode_bayar', 'tunai')
            ->where('terjadi_pada', '>=', $shift->dibuka_pada)
            ->sum('total');

        $pembayaran = (int) PembayaranPiutang::where('created_at', '>=', $shift->dibuka_pada)->sum('jumlah');
        $pengeluaran = (int) PengeluaranKas::where('shift_kasir_id', $shift->id)->sum('jumlah');

        return [
            'penjualan_tunai' => $penjualanTunai,
            'pembayaran_piutang' => $pembayaran,
            'pengeluaran' => $pengeluaran,
            'kas_diharapkan' => $shift->modal_awal + $penjualanTunai + $pembayaran - $pengeluaran,
        ];
    }

    private function pelaku(Request $request): string
    {
        $pengguna = $request->attributes->get('pengguna');
        $klien = $request->attributes->get('klien');

        return $pengguna['username'] ?? ($klien ? "klien:{$klien}" : 'tidak-diketahui');
    }
}
