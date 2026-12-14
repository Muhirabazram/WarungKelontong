<?php

namespace App\Http\Controllers;

use App\Services\WarungApi;
use App\Support\Pengguna;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Perbaikan Desember: Pengawasan berisi Stock Opname.
 * (Sistem retur dihapus atas permintaan; data lama tetap tersimpan di database.)
 * Audit aktivitas ada di halaman tersendiri (khusus pemilik).
 */
class PengawasanController extends Controller
{
    public function __construct(private WarungApi $api) {}

    public function index(): View
    {
        $opname = $this->api->get('gudang', '/api/v1/opname')->json('data', []);

        // Detail sesi yang masih berjalan, supaya kasir/pemilik dapat langsung menghitung.
        $detailOpname = collect($opname)
            ->filter(fn ($o) => in_array($o['status'], ['draf', 'dihitung', 'menunggu'], true))
            ->take(3)
            ->mapWithKeys(fn ($o) => [$o['nomor'] => $this->api->get('gudang', '/api/v1/opname/'.$o['nomor'])->json('data')]);

        return view('pengawasan.index', [
            'pemilik' => Pengguna::punyaPeran('pemilik'),
            'opname' => $opname,
            'detailOpname' => $detailOpname,
            'stok' => $this->api->get('gudang', '/api/v1/stok')->json('data', []),
            'kode' => $this->api->get('gudang', '/api/v1/kode-berikut')->json('data', []),
        ]);
    }

    public function opnameBuat(Request $request): RedirectResponse
    {
        $request->validate(['lokasi' => ['required', 'in:gudang,rak']]);

        $respons = $this->api->post('gudang', '/api/v1/opname', ['lokasi' => $request->input('lokasi')]);

        return $respons->successful()
            ? redirect()->route('pengawasan.index')->with('sukses', 'Sesi opname dibuat. Masukkan hasil hitung fisik.')
            : redirect()->route('pengawasan.index')->with('masalah', $respons->json());
    }

    public function opnameHitung(Request $request, string $nomor): RedirectResponse
    {
        $request->validate([
            'items' => ['required', 'array'],
            'items.*.sku' => ['required', 'string'],
            'items.*.stok_fisik' => ['required', 'integer', 'min:0'],
            'items.*.alasan' => ['nullable', 'string', 'max:255'],
        ]);

        $respons = $this->api->put('gudang', '/api/v1/opname/'.rawurlencode($nomor).'/hitung', [
            'items' => array_values($request->input('items')),
        ]);

        return $respons->successful()
            ? redirect()->route('pengawasan.index')->with('sukses', 'Hasil hitung disimpan. Kirim untuk persetujuan bila sudah lengkap.')
            : redirect()->route('pengawasan.index')->with('masalah', $respons->json());
    }

    public function opnameKirim(string $nomor): RedirectResponse
    {
        $respons = $this->api->post('gudang', '/api/v1/opname/'.rawurlencode($nomor).'/kirim');

        return $respons->successful()
            ? redirect()->route('pengawasan.index')->with('sukses', 'Hasil opname dikirim untuk persetujuan pemilik.')
            : redirect()->route('pengawasan.index')->with('masalah', $respons->json());
    }

    public function opnameSetujui(string $nomor): RedirectResponse
    {
        $respons = $this->api->post('gudang', '/api/v1/opname/'.rawurlencode($nomor).'/setujui');

        return $respons->successful()
            ? redirect()->route('pengawasan.index')->with('sukses', 'Opname disetujui; stok disesuaikan.')
            : redirect()->route('pengawasan.index')->with('masalah', $respons->json());
    }

    public function opnameTolak(Request $request, string $nomor): RedirectResponse
    {
        $request->validate(['catatan' => ['required', 'string', 'max:255']]);

        $respons = $this->api->post('gudang', '/api/v1/opname/'.rawurlencode($nomor).'/tolak', [
            'catatan' => $request->input('catatan'),
        ]);

        return $respons->successful()
            ? redirect()->route('pengawasan.index')->with('sukses', 'Opname ditolak; stok tidak berubah.')
            : redirect()->route('pengawasan.index')->with('masalah', $respons->json());
    }
}
