<?php

namespace App\Http\Controllers;

use App\Services\StokRak;
use App\Services\WarungApi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Kelola barang untuk pemilik: GET/POST/PUT/DELETE kasir-warung /api/v1/produk. */
class ProdukController extends Controller
{
    public function __construct(private WarungApi $api, private StokRak $stokRak) {}

    public function index(): View
    {
        return view('produk.index', [
            'produk' => $this->stokRak->gabungkan($this->api->get('kasir', '/api/v1/produk')->json('data', [])),
            'kode' => $this->api->get('kasir', '/api/v1/kode-berikut')->json('data', []),
        ]);
    }

    public function simpan(Request $request): RedirectResponse
    {
        $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'harga' => ['required', 'integer', 'min:0'],
            'batas_aman_gudang' => ['nullable', 'integer', 'min:0'],
            'batas_aman_rak' => ['nullable', 'integer', 'min:0'],
            'kapasitas_rak' => ['nullable', 'integer', 'min:1'],
        ]);

        // SKU tidak dikirim: dibuat otomatis oleh layanan kasir (perbaikan A1).
        $respons = $this->api->post('kasir', '/api/v1/produk', array_filter([
            'nama' => $request->input('nama'),
            'harga' => (int) $request->input('harga'),
            'batas_aman_gudang' => $request->filled('batas_aman_gudang') ? (int) $request->input('batas_aman_gudang') : null,
            'batas_aman_rak' => $request->filled('batas_aman_rak') ? (int) $request->input('batas_aman_rak') : null,
            'kapasitas_rak' => $request->filled('kapasitas_rak') ? (int) $request->input('kapasitas_rak') : null,
        ], fn ($v) => $v !== null));

        if ($respons->status() === 201) {
            return redirect()->route('produk.index')->with('sukses', "Barang {$respons->json('data.nama')} ({$respons->json('data.sku')}) ditambahkan.");
        }

        return redirect()->route('produk.index')->withInput()->with('masalah', $respons->json());
    }

    public function ubah(Request $request, string $sku): RedirectResponse
    {
        $respons = $this->api->put('kasir', '/api/v1/produk/'.rawurlencode($sku), array_filter([
            'nama' => $request->input('nama'),
            'harga' => $request->filled('harga') ? (int) $request->input('harga') : null,
            'aktif' => $request->has('aktif') ? $request->boolean('aktif') : null,
            'alasan' => $request->input('alasan'),
        ], fn ($v) => $v !== null));

        return $respons->successful()
            ? redirect()->route('produk.index')->with('sukses', "Barang {$sku} diperbarui.")
            : redirect()->route('produk.index')->withInput()->with('masalah', $respons->json());
    }

    public function arsip(Request $request, string $sku): RedirectResponse
    {
        $respons = $this->api->delete('kasir', '/api/v1/produk/'.rawurlencode($sku), [
            'alasan' => $request->input('alasan'),
        ]);

        return $respons->successful()
            ? redirect()->route('produk.index')->with('sukses', "Barang {$sku} diarsipkan.")
            : redirect()->route('produk.index')->with('masalah', $respons->json());
    }

    public function unggahGambar(Request $request, string $sku): RedirectResponse
    {
        $request->validate([
            'gambar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $respons = $this->api->postBerkas('kasir', '/api/v1/produk/'.rawurlencode($sku).'/gambar',
            [], 'gambar', $request->file('gambar'));

        return $respons->successful()
            ? redirect()->route('produk.index')->with('sukses', "Foto {$sku} diperbarui.")
            : redirect()->route('produk.index')->with('masalah', $respons->json());
    }

    public function hapusGambar(string $sku): RedirectResponse
    {
        $respons = $this->api->delete('kasir', '/api/v1/produk/'.rawurlencode($sku).'/gambar');

        return $respons->successful()
            ? redirect()->route('produk.index')->with('sukses', "Foto {$sku} dihapus.")
            : redirect()->route('produk.index')->with('masalah', $respons->json());
    }
}
