<?php

namespace App\Http\Controllers;

use App\Services\WarungApi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Halaman Pesanan WhatsApp: konfirmasi serah terima.
 * Transaksi POS tidak ditampilkan karena sudah selesai di kasir.
 */
class PesananController extends Controller
{
    public function __construct(private WarungApi $api) {}

    public function index(Request $request): View
    {
        $status = $request->query('status');

        $semua = collect($this->api->get('kasir', '/api/v1/pesanan', array_filter([
            'sumber' => 'whatsapp',
            'status' => $status,
        ]))->json('data', []));

        return view('pesanan.index', [
            'pesanan' => $semua,
            'status' => $status,
            'ringkasan' => [
                'jumlah' => $semua->count(),
                'dikonfirmasi' => $semua->where('status', 'dikonfirmasi')->count(),
                'diserahkan' => $semua->where('status', 'diserahkan')->count(),
                'dibatalkan' => $semua->where('status', 'dibatalkan')->count(),
            ],
        ]);
    }

    public function serahkan(Request $request, string $kode): RedirectResponse
    {
        $respons = $this->api->post('kasir', '/api/v1/pesanan/'.rawurlencode($kode).'/serahkan');

        return $respons->successful()
            ? redirect()->route('pesanan.index')->with('sukses', "Pesanan {$kode} diserahkan dan dicatat sebagai penjualan tunai.")
            : redirect()->route('pesanan.index')->with('masalah', $respons->json());
    }

    public function batalkan(Request $request, string $kode): RedirectResponse
    {
        $request->validate(['alasan' => ['nullable', 'string', 'max:255']]);

        $respons = $this->api->post('kasir', '/api/v1/pesanan/'.rawurlencode($kode).'/batalkan', [
            'alasan' => $request->input('alasan'),
        ]);

        return $respons->successful()
            ? redirect()->route('pesanan.index')->with('sukses', "Pesanan {$kode} dibatalkan. Reservasi stok dilepas.")
            : redirect()->route('pesanan.index')->with('masalah', $respons->json());
    }
}
