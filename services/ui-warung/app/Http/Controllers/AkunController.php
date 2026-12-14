<?php

namespace App\Http\Controllers;

use App\Services\WarungApi;
use App\Support\Pengguna;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "Akun saya" + (khusus pemilik) kelola akun pegawai.
 * Identitas sendiri dibaca dari GET kasir-warung /api/v1/saya.
 */
class AkunController extends Controller
{
    public function __construct(private WarungApi $api) {}

    public function index(): View
    {
        return view('akun', [
            'saya' => $this->api->get('kasir', '/api/v1/saya')->json('data', []),
            'daftarAkun' => Pengguna::punyaPeran('pemilik')
                ? $this->api->get('kasir', '/api/v1/akun')->json('data', [])
                : [],
        ]);
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $in = $request->validate([
            'nama_depan' => ['required', 'string', 'max:100'],
            'nama_belakang' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:150'],
            'peran' => ['nullable', 'in:kasir,pemilik'],
            'password' => ['nullable', 'string', 'min:6', 'max:100'],
        ]);

        $respons = $this->api->put('kasir', '/api/v1/akun/'.rawurlencode($id), [
            'nama_depan' => $in['nama_depan'],
            'nama_belakang' => $in['nama_belakang'] ?? '',
            'email' => $in['email'] ?? null,
            'aktif' => $request->boolean('aktif'),
            'peran' => $in['peran'] ?? '',
            'password' => $in['password'] ?? null,
        ]);

        return $respons->successful()
            ? redirect()->route('akun')->with('sukses', 'Akun pegawai diperbarui.')
            : redirect()->route('akun')->with('masalah', $respons->json());
    }
}
