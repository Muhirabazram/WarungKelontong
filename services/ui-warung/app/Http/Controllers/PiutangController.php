<?php

namespace App\Http\Controllers;

use App\Services\WarungApi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Piutang pelanggan + mutasi pembayaran (kasir & pemilik). */
class PiutangController extends Controller
{
    public function __construct(private WarungApi $api) {}

    public function index(Request $request): View
    {
        $filter = array_filter([
            'cari' => $request->query('cari'),
            'pelanggan' => $request->query('pelanggan'),
            'kode' => $request->query('kode'),
            'dari' => $request->query('dari'),
            'sampai' => $request->query('sampai'),
        ], fn ($v) => $v !== null && $v !== '');

        $mutasi = $this->api->get('kasir', '/api/v1/piutang/pembayaran', $filter);
        $piutang = collect($this->api->get('kasir', '/api/v1/piutang', $filter)->json('data', []));

        // Akumulasi seluruh hutang per pelanggan dihitung oleh layanan kasir.
        $ringkasPelanggan = $this->api->get('kasir', '/api/v1/piutang/pelanggan', $filter);

        return view('piutang.index', [
            'piutang' => $piutang,
            'perPelanggan' => collect($ringkasPelanggan->json('data', [])),
            'ringkasanHutang' => $ringkasPelanggan->json('ringkasan', ['jumlah_pelanggan' => 0, 'total_sisa_hutang' => 0]),
            'pembayaran' => $mutasi->json('data', []),
            'ringkasan' => $mutasi->json('ringkasan', ['jumlah_pembayaran' => 0, 'total' => 0]),
            'filter' => $filter,
            'kode' => $this->api->get('kasir', '/api/v1/kode-berikut')->json('data', []),
        ]);
    }

    public function bayar(Request $request, string $kode): RedirectResponse
    {
        $request->validate([
            'jumlah' => ['required', 'integer', 'min:1'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ]);

        $respons = $this->api->post('kasir', '/api/v1/piutang/'.rawurlencode($kode).'/bayar', [
            'jumlah' => (int) $request->input('jumlah'),
            'catatan' => $request->input('catatan'),
        ]);

        return $respons->successful()
            ? redirect()->route('piutang.index')->with('sukses', "Pembayaran piutang {$kode} dicatat.")
            : redirect()->route('piutang.index')->withInput()->with('masalah', $respons->json());
    }
}
