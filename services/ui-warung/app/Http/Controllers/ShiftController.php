<?php

namespace App\Http\Controllers;

use App\Services\WarungApi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Tahap 3: shift dan tutup kasir. */
class ShiftController extends Controller
{
    public function __construct(private WarungApi $api) {}

    public function index(): View
    {
        return view('shift.index', [
            'aktif' => $this->api->get('kasir', '/api/v1/shift/aktif')->json('data'),
            'daftar' => $this->api->get('kasir', '/api/v1/shift')->json('data', []),
            'pengguna' => \App\Support\Pengguna::data(),
            'kode' => $this->api->get('kasir', '/api/v1/kode-berikut')->json('data', []),
        ]);
    }

    public function buka(Request $request): RedirectResponse
    {
        $request->validate(['modal_awal' => ['required', 'integer', 'min:0']]);

        $respons = $this->api->post('kasir', '/api/v1/shift/buka', ['modal_awal' => (int) $request->input('modal_awal')]);

        return $respons->successful()
            ? redirect()->route('shift.index')->with('sukses', 'Shift dibuka.')
            : redirect()->route('shift.index')->with('masalah', $respons->json());
    }

    public function tutup(Request $request, string $nomor): RedirectResponse
    {
        $request->validate([
            'kas_fisik' => ['required', 'integer', 'min:0'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ]);

        $respons = $this->api->post('kasir', '/api/v1/shift/'.rawurlencode($nomor).'/tutup', [
            'kas_fisik' => (int) $request->input('kas_fisik'),
            'catatan' => $request->input('catatan'),
        ]);

        return $respons->successful()
            ? redirect()->route('shift.index')->with('sukses', 'Shift ditutup; selisih kas dihitung.')
            : redirect()->route('shift.index')->with('masalah', $respons->json());
    }

    public function setujui(string $nomor): RedirectResponse
    {
        $respons = $this->api->post('kasir', '/api/v1/shift/'.rawurlencode($nomor).'/setujui');

        return $respons->successful()
            ? redirect()->route('shift.index')->with('sukses', 'Tutup kasir disetujui.')
            : redirect()->route('shift.index')->with('masalah', $respons->json());
    }

    public function pengeluaran(Request $request): RedirectResponse
    {
        $request->validate([
            'jumlah' => ['required', 'integer', 'min:1'],
            'keterangan' => ['required', 'string', 'max:255'],
        ]);

        $respons = $this->api->post('kasir', '/api/v1/pengeluaran-kas', [
            'jumlah' => (int) $request->input('jumlah'),
            'keterangan' => $request->input('keterangan'),
        ]);

        return $respons->successful()
            ? redirect()->route('shift.index')->with('sukses', 'Pengeluaran kas dicatat.')
            : redirect()->route('shift.index')->with('masalah', $respons->json());
    }
}
