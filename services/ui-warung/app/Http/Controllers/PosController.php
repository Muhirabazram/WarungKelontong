<?php

namespace App\Http\Controllers;

use App\Services\StokRak;
use App\Services\WarungApi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * POS untuk kasir: pilih barang, lihat total, simpan transaksi.
 * Perbaikan Desember (C2): pelanggan dicari/didaftarkan lebih dulu untuk kasbon;
 * tombol simpan transaksi tidak aktif sebelum pelanggan dipilih.
 */
class PosController extends Controller
{
    public function __construct(private WarungApi $api, private StokRak $stokRak) {}

    public function index(Request $request): View
    {
        // Stok rak dibaca dari layanan inventori agar sama dengan halaman Stok Gudang.
        $produk = $this->stokRak->gabungkan($this->api->get('kasir', '/api/v1/produk')->json('data', []));

        $nama = $request->query('nama');
        $telepon = $request->query('telepon');
        $sudahCari = filled($nama) || filled($telepon);

        $hasilCari = $sudahCari
            ? $this->api->get('kasir', '/api/v1/pelanggan', array_filter(['nama' => $nama, 'telepon' => $telepon]))->json('data', [])
            : [];

        return view('pos.index', [
            'produk' => $produk,
            'namaCari' => $nama,
            'teleponCari' => $telepon,
            'sudahCari' => $sudahCari,
            'hasilCari' => $hasilCari,
            'terpilih' => $request->session()->get('pelanggan_terpilih'),
        ]);
    }

    /** Pilih pelanggan yang ada, daftarkan pelanggan baru, atau ubah nama/telepon. */
    public function pelanggan(Request $request): RedirectResponse
    {
        $in = $request->validate([
            'kode' => ['nullable', 'string', 'max:20'],
            'nama' => ['nullable', 'string', 'max:100'],
            'telepon' => ['nullable', 'string', 'max:20'],
        ]);

        $kode = $in['kode'] ?? null;

        if ($kode && blank($in['nama'] ?? null) && blank($in['telepon'] ?? null)) {
            // Hanya memilih pelanggan yang sudah ada.
            $respons = $this->api->get('kasir', '/api/v1/pelanggan/'.rawurlencode($kode));
        } else {
            $request->validate(['nama' => ['required', 'string', 'max:100']], [
                'nama.required' => 'Nama pelanggan wajib diisi.',
            ]);

            $respons = $this->api->post('kasir', '/api/v1/pelanggan', array_filter([
                'kode' => $kode,
                'nama' => $in['nama'] ?? null,
                'telepon' => $in['telepon'] ?? null,
            ], fn ($v) => $v !== null));
        }

        if (! $respons->successful()) {
            return redirect()->route('pos')->withInput()->with('masalah', $respons->json());
        }

        $data = $respons->json('data');
        $request->session()->put('pelanggan_terpilih', [
            'kode' => $data['kode'],
            'nama' => $data['nama'],
            'telepon' => $data['telepon'] ?? null,
            'total_piutang' => $data['total_piutang'] ?? 0,
        ]);

        return redirect()->route('pos')->with('sukses', "Pelanggan {$data['nama']} ({$data['kode']}) dipilih.");
    }

    public function lupakanPelanggan(Request $request): RedirectResponse
    {
        $request->session()->forget('pelanggan_terpilih');

        return redirect()->route('pos');
    }

    public function simpan(Request $request): RedirectResponse
    {
        // Pemeriksaan ringan di UI agar pesan cepat; aturan sebenarnya tetap di API.
        $in = $request->validate([
            'metode_bayar' => ['required', 'in:tunai,utang'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sku' => ['required', 'string'],
            'items.*.jumlah' => ['required', 'integer', 'min:1'],
        ], [
            'items.required' => 'Keranjang masih kosong. Pilih barang terlebih dahulu.',
        ]);

        $terpilih = $request->session()->get('pelanggan_terpilih');

        if ($in['metode_bayar'] === 'utang' && ! $terpilih) {
            return redirect()->route('pos')->withInput()
                ->withErrors(['pelanggan' => 'Cari dan pilih pelanggan terlebih dahulu sebelum mencatat transaksi utang.']);
        }

        $respons = $this->api->post('kasir', '/api/v1/penjualan', [
            'metode_bayar' => $in['metode_bayar'],
            'pelanggan' => $terpilih['nama'] ?? null,
            'pelanggan_kode' => $terpilih['kode'] ?? null,
            'items' => array_values(array_map(fn ($i) => ['sku' => $i['sku'], 'jumlah' => (int) $i['jumlah']], $in['items'])),
        ]);

        if ($respons->status() === 201) {
            $request->session()->forget('pelanggan_terpilih');

            return redirect()->route('pos')->with('struk', $respons->json());
        }

        // 409 stok kurang, 422 validasi, dst: tampilkan Problem Details dari API apa adanya.
        return redirect()->route('pos')->withInput()->with('masalah', $respons->json());
    }
}
