<?php

namespace App\Http\Controllers;

use App\Services\WarungApi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Tahap 3: penerimaan kulakan di layanan inventori (pemilik). */
class KulakanController extends Controller
{
    public function __construct(private WarungApi $api) {}

    public function index(): View
    {
        return view('kulakan.index', [
            'kulakan' => $this->api->get('gudang', '/api/v1/kulakan')->json('data', []),
            'stok' => $this->api->get('gudang', '/api/v1/stok')->json('data', []),
            'kode' => $this->api->get('gudang', '/api/v1/kode-berikut')->json('data', []),
        ]);
    }

    public function simpan(Request $request): RedirectResponse
    {
        $request->validate([
            'pemasok' => ['required', 'string', 'max:100'],
            'tanggal' => ['required', 'date'],
            'nomor_faktur' => ['nullable', 'string', 'max:64'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.sku' => ['required', 'string', 'max:16'],
            'items.*.jumlah_dipesan' => ['required', 'integer', 'min:0'],
            'items.*.jumlah_diterima' => ['required', 'integer', 'min:0'],
            'items.*.jumlah_rusak' => ['nullable', 'integer', 'min:0'],
            'items.*.harga_beli' => ['required', 'integer', 'min:0'],
            'bukti_nota' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);

        $items = collect($request->input('items'))
            ->map(fn ($i) => [
                'sku' => strtoupper(trim((string) ($i['sku'] ?? ''))),
                'jumlah_dipesan' => (int) ($i['jumlah_dipesan'] ?? 0),
                'jumlah_diterima' => (int) ($i['jumlah_diterima'] ?? 0),
                'jumlah_rusak' => (int) ($i['jumlah_rusak'] ?? 0),
                'harga_beli' => (int) ($i['harga_beli'] ?? 0),
            ])
            ->filter(fn ($i) => $i['sku'] !== '')
            ->values()
            ->all();

        // Multipart tidak mendukung array bersarang: ratakan items[...] menjadi nama medan.
        $data = [
            'pemasok' => $request->input('pemasok'),
            'tanggal' => $request->input('tanggal'),
        ];
        if ($request->filled('nomor_faktur')) {
            $data['nomor_faktur'] = $request->input('nomor_faktur');
        }
        foreach ($items as $i => $item) {
            foreach ($item as $k => $v) {
                $data["items[$i][$k]"] = $v;
            }
        }

        $respons = $request->hasFile('bukti_nota')
            ? $this->api->postBerkas('gudang', '/api/v1/kulakan', $data, 'bukti_nota', $request->file('bukti_nota'))
            : $this->api->post('gudang', '/api/v1/kulakan', $data);

        return $respons->successful()
            ? redirect()->route('kulakan.index')->with('sukses', 'Nota kulakan dibuat (draft). Sahkan untuk menambah stok gudang.')
            : redirect()->route('kulakan.index')->withInput()->with('masalah', $respons->json());
    }

    public function sahkan(string $nomor): RedirectResponse
    {
        $respons = $this->api->post('gudang', '/api/v1/kulakan/'.rawurlencode($nomor).'/sahkan');

        return $respons->successful()
            ? redirect()->route('kulakan.index')->with('sukses', "Kulakan {$nomor} disahkan; stok gudang bertambah.")
            : redirect()->route('kulakan.index')->with('masalah', $respons->json());
    }
}
