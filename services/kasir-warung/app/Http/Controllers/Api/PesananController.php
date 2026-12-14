<?php

namespace App\Http\Controllers\Api;

use App\Audit\CatatAudit;
use App\Exceptions\ProblemDetails;
use App\Exceptions\StokTidakTerjangkau;
use App\Exceptions\StokTidakTersedia;
use App\Http\Controllers\Controller;
use App\Models\Pesanan;
use App\Models\ShiftKasir;
use App\Penjualan\LayananPesanan;
use App\Services\InventoryClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PesananController extends Controller
{
    public function __construct(
        private InventoryClient $inventory,
        private LayananPesanan $layanan,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $in = $request->validate([
            'sumber' => ['nullable', 'in:kasir,whatsapp'],
            'status' => ['nullable', 'in:dikonfirmasi,diserahkan,dibatalkan'],
        ]);

        $query = Pesanan::with('items')->latest('id');

        if (! empty($in['sumber'])) {
            $query->where('sumber', $in['sumber']);
        }
        if (! empty($in['status'])) {
            $query->where('status', $in['status']);
        }

        return response()->json(['data' => $query->limit(200)->get()]);
    }

    /**
     * TITIK INTEGRASI 1 — WhatsApp Order System -> POS Backend Service.
     * Stok rak dialokasikan SINKRON dulu (reservasi), baru pesanan dikonfirmasi.
     */
    public function whatsapp(Request $request): JsonResponse
    {
        $in = $request->validate([
            'kode' => ['required', 'string', 'max:32', 'unique:pesanan,kode'],
            'pelanggan' => ['nullable', 'string', 'max:100'],
            'pelanggan_kode' => ['nullable', 'required_if:metode_bayar,utang', 'string', 'exists:pelanggan,kode'],
            'metode_bayar' => ['required', 'in:tunai,utang'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.sku' => ['required', 'string', 'max:16'],
            'items.*.jumlah' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        return $this->proses($in, 'whatsapp', $request);
    }

    /** TITIK INTEGRASI 2 — POS: alokasi stok rak (langsung dikonsumsi) lalu simpan. */
    public function kasir(Request $request): JsonResponse
    {
        $in = $request->validate([
            'kode' => ['nullable', 'string', 'max:32', 'unique:pesanan,kode'],
            'pelanggan' => ['nullable', 'string', 'max:100'],
            'pelanggan_kode' => ['nullable', 'required_if:metode_bayar,utang', 'string', 'exists:pelanggan,kode'],
            'metode_bayar' => ['required', 'in:tunai,utang'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.sku' => ['required', 'string', 'max:16'],
            'items.*.jumlah' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        // Perbaikan E2: kasir tidak boleh bertransaksi sebelum membuka shift.
        $this->pastikanShiftTerbuka($request);

        $in['kode'] = $in['kode'] ?? \App\Support\Penomoran::berikut('POS');

        return $this->proses($in, 'kasir', $request);
    }

    /** Hanya pengguna berperan kasir (tanpa peran pemilik) yang wajib membuka shift. */
    private function pastikanShiftTerbuka(Request $request): void
    {
        $peran = $request->attributes->get('pengguna')['peran'] ?? [];

        if (! in_array('kasir', $peran, true) || in_array('pemilik', $peran, true)) {
            return;
        }

        if (! ShiftKasir::where('status', 'terbuka')->exists()) {
            throw new ProblemDetails(
                status: 409,
                type: ProblemDetails::SHIFT_BELUM_DIBUKA,
                title: 'Shift Belum Dibuka',
                detail: 'Buka shift kasir terlebih dahulu sebelum melakukan transaksi.',
            );
        }
    }

    /** Serahkan pesanan: reservasi WhatsApp diselesaikan, status pesanan berubah. */
    public function serahkan(Request $request, string $kode): JsonResponse
    {
        $pesanan = Pesanan::where('kode', $kode)->firstOrFail();

        if ($pesanan->status !== 'dikonfirmasi') {
            throw new ProblemDetails(
                status: 409,
                type: ProblemDetails::PESANAN_TIDAK_DAPAT_DIUBAH,
                title: 'Pesanan Tidak Dapat Diserahkan',
                detail: "Pesanan {$kode} berstatus {$pesanan->status}.",
            );
        }

        if ($pesanan->sumber === 'whatsapp') {
            try {
                $this->inventory->selesaikan($kode);
            } catch (StokTidakTerjangkau $e) {
                throw new ProblemDetails(503, ProblemDetails::LAYANAN_TIDAK_TERJANGKAU,
                    'Layanan Inventori Tidak Terjangkau', $e->getMessage(),
                    perluasan: ['saran' => 'Coba lagi setelah layanan inventori menyala.']);
            }
        }

        $pesanan->update([
            'status' => 'diserahkan',
            'diserahkan_pada' => now(),
            // Pesanan WhatsApp yang sudah diambil dihitung sebagai penjualan tunai.
            ...($pesanan->sumber === 'whatsapp' ? ['metode_bayar' => 'tunai'] : []),
        ]);

        CatatAudit::catat($request, 'pesanan.serahkan', $kode, ['status' => 'dikonfirmasi'], ['status' => 'diserahkan']);

        return response()->json(['data' => $pesanan->fresh('items')]);
    }

    /** Batalkan pesanan: reservasi (atau konsumsi POS) dilepas lewat layanan inventori. */
    public function batalkan(Request $request, string $kode): JsonResponse
    {
        $in = $request->validate(['alasan' => ['nullable', 'string', 'max:255']]);

        $pesanan = Pesanan::where('kode', $kode)->firstOrFail();

        if ($pesanan->status !== 'dikonfirmasi') {
            throw new ProblemDetails(
                status: 409,
                type: ProblemDetails::PESANAN_TIDAK_DAPAT_DIUBAH,
                title: 'Pesanan Tidak Dapat Dibatalkan',
                detail: "Pesanan {$kode} berstatus {$pesanan->status}.",
            );
        }

        // Bila sudah ada uang masuk, pembatalan harus lewat penyelesaian/refund yang tercatat.
        if ($pesanan->pembayaranPiutang()->exists()) {
            throw new ProblemDetails(
                status: 409,
                type: ProblemDetails::PESANAN_TIDAK_DAPAT_DIUBAH,
                title: 'Pesanan Tidak Dapat Dibatalkan',
                detail: 'Pesanan ini sudah menerima pembayaran piutang. Selesaikan pembayarannya terlebih dahulu.',
            );
        }

        try {
            $this->inventory->lepas($kode, $in['alasan'] ?? 'Pesanan dibatalkan');
        } catch (StokTidakTerjangkau $e) {
            throw new ProblemDetails(503, ProblemDetails::LAYANAN_TIDAK_TERJANGKAU,
                'Layanan Inventori Tidak Terjangkau', $e->getMessage(),
                perluasan: ['saran' => 'Coba lagi setelah layanan inventori menyala.']);
        }

        $pesanan->update([
            'status' => 'dibatalkan',
            'dibatalkan_pada' => now(),
            'alasan_batal' => $in['alasan'] ?? null,
        ]);

        CatatAudit::catat($request, 'pesanan.batalkan', $kode, ['status' => 'dikonfirmasi'], ['status' => 'dibatalkan'], $in['alasan'] ?? null);

        return response()->json(['data' => $pesanan->fresh('items')]);
    }

    /** Status pesanan untuk bot/pelanggan. */
    public function status(string $kode): JsonResponse
    {
        $pesanan = Pesanan::with('items')->where('kode', $kode)->firstOrFail();

        $tahap = match ($pesanan->status) {
            'dikonfirmasi' => $pesanan->sumber === 'whatsapp' ? 'stok-direservasi' : 'selesai',
            'diserahkan' => 'selesai',
            'dibatalkan' => 'dibatalkan',
            default => $pesanan->status,
        };

        return response()->json(['data' => [
            'kode' => $pesanan->kode,
            'status' => $pesanan->status,
            'tahap' => $tahap,
            'total' => $pesanan->total,
            'pelanggan' => $pesanan->pelanggan,
            'items' => $pesanan->items,
            'terjadi_pada' => $pesanan->terjadi_pada?->toIso8601String(),
        ]]);
    }

    private function proses(array $in, string $sumber, Request $request): JsonResponse
    {
        $oleh = $this->pelaku($request);

        try {
            ['pesanan' => $pesanan, 'ringkas' => $ringkas, 'total' => $total] = $this->layanan->catat($in, $sumber, $oleh);
        } catch (StokTidakTersedia $e) {
            throw new ProblemDetails(
                status: 409,
                type: ProblemDetails::STOK_RAK_KURANG,
                title: 'Stok Rak Tidak Mencukupi',
                detail: $e->getMessage(),
                perluasan: ['sisa_stok' => $e->rincian],
            );
        } catch (StokTidakTerjangkau $e) {
            throw new ProblemDetails(
                status: 503,
                type: ProblemDetails::LAYANAN_TIDAK_TERJANGKAU,
                title: 'Layanan Inventori Tidak Terjangkau',
                detail: $e->getMessage(),
                perluasan: ['saran' => 'Kirim ulang pesanan (retry) setelah layanan inventori menyala.'],
            );
        }

        CatatAudit::catat($request, $sumber === 'whatsapp' ? 'pesanan.whatsapp' : 'penjualan.pos', $pesanan->kode,
            [], ['total' => $total, 'items' => $ringkas]);

        return response()->json([
            'status' => 'dikonfirmasi',
            'kode' => $pesanan->kode,
            'sumber' => $sumber,
            'metode_bayar' => $pesanan->metode_bayar,
            'pelanggan' => $pesanan->pelanggan,
            'dicatat_oleh' => $oleh,
            'total' => $total,
            'items' => $ringkas,
            'pesan' => $sumber === 'whatsapp'
                ? 'Pesanan WhatsApp dikonfirmasi; stok rak direservasi.'
                : 'Transaksi tercatat; stok rak sudah dialokasikan.',
        ], 201);
    }

    /** Checkpoint 2: pegawai yang login, atau klien:<azp> untuk service account. */
    private function pelaku(Request $request): string
    {
        $pengguna = $request->attributes->get('pengguna');
        $klien = $request->attributes->get('klien');

        return $pengguna['username'] ?? ($klien ? "klien:{$klien}" : 'tidak-diketahui');
    }
}
