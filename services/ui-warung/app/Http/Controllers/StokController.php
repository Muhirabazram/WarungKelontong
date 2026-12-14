<?php

namespace App\Http\Controllers;

use App\Services\WarungApi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Stok gudang & rak. Baca: semua peran (stok:baca). Transfer: kasir & pemilik
 * (stok:transfer). Batas aman: pemilik (stok:kelola).
 */
class StokController extends Controller
{
    public function __construct(private WarungApi $api) {}

    public function index(Request $request): View
    {
        $filter = array_filter([
            'cari' => $request->query('cari'),
            'lokasi' => $request->query('lokasi'),
            'kritis' => $request->query('kritis'),
        ], fn ($v) => $v !== null && $v !== '');

        $filterMutasi = array_filter([
            'jenis' => $request->query('jenis'),
            'dari' => $request->query('dari'),
            'sampai' => $request->query('sampai'),
            'limit' => 100,
        ], fn ($v) => $v !== null && $v !== '');

        return view('stok.index', [
            'stok' => $this->api->get('gudang', '/api/v1/stok', $filter)->json('data', []),
            // Data tanpa filter untuk dropdown transfer & batas aman.
            'stokSemua' => $this->api->get('gudang', '/api/v1/stok')->json('data', []),
            'mutasi' => $this->api->get('gudang', '/api/v1/mutasi', $filterMutasi)->json('data', []),
            'filter' => $filter,
            'filterMutasi' => $filterMutasi,
            'kode' => $this->api->get('gudang', '/api/v1/kode-berikut')->json('data', []),
        ]);
    }

    public function transfer(Request $request): RedirectResponse
    {
        $in = $request->validate([
            'sku' => ['required', 'string', 'max:16'],
            'jumlah' => ['required', 'integer', 'min:1'],
        ]);

        // Kode transfer dibuat otomatis oleh layanan inventori.
        $respons = $this->api->post('gudang', '/api/v1/stok/transfer', [
            'sku' => strtoupper(trim($in['sku'])),
            'jumlah' => (int) $in['jumlah'],
        ]);

        return $respons->successful()
            ? redirect()->route('stok.index')->with('sukses', 'Stok dipindahkan dari gudang ke rak.')
            : redirect()->route('stok.index')->withInput()->with('masalah', $respons->json());
    }

    public function batasAman(Request $request, string $sku): RedirectResponse
    {
        $in = $request->validate([
            'gudang' => ['required', 'integer', 'min:0'],
            'rak' => ['required', 'integer', 'min:0'],
        ]);

        $respons = $this->api->put('gudang', '/api/v1/stok/'.rawurlencode($sku).'/batas-aman', [
            'gudang' => (int) $in['gudang'],
            'rak' => (int) $in['rak'],
        ]);

        return $respons->successful()
            ? redirect()->route('stok.index')->with('sukses', "Batas aman {$sku} diperbarui.")
            : redirect()->route('stok.index')->with('masalah', $respons->json());
    }

    public function kapasitas(Request $request, string $sku): RedirectResponse
    {
        $in = $request->validate([
            'gudang' => ['nullable', 'integer', 'min:1'],
            'rak' => ['nullable', 'integer', 'min:1'],
        ]);

        $respons = $this->api->put('gudang', '/api/v1/stok/'.rawurlencode($sku).'/kapasitas', [
            'gudang' => $in['gudang'] ?? null,
            'rak' => $in['rak'] ?? null,
        ]);

        return $respons->successful()
            ? redirect()->route('stok.index')->with('sukses', "Kapasitas {$sku} diperbarui.")
            : redirect()->route('stok.index')->with('masalah', $respons->json());
    }
}
