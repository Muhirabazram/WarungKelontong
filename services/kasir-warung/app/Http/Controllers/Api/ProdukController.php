<?php

namespace App\Http\Controllers\Api;

use App\Audit\CatatAudit;
use App\Exceptions\ProblemDetails;
use App\Exceptions\StokTidakTerjangkau;
use App\Http\Controllers\Controller;
use App\Models\Pesanan;
use App\Models\Produk;
use App\Models\ProdukHargaRiwayat;
use App\Services\InventoryClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Tahap 2 Roadmap: CRUD produk hanya untuk pemilik (scope produk:kelola).
 * Stok awal tidak diisi dari form produk; arsip memakai soft delete.
 */
class ProdukController extends Controller
{
    public function __construct(private InventoryClient $inventory) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Produk::orderBy('sku')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'harga' => ['required', 'integer', 'min:0'],
            'batas_aman_gudang' => ['nullable', 'integer', 'min:0'],
            'batas_aman_rak' => ['nullable', 'integer', 'min:0'],
            'kapasitas_rak' => ['nullable', 'integer', 'min:1'],
        ]);

        $produk = $this->simpanDenganSkuOtomatis([
            'nama' => $data['nama'],
            'harga' => $data['harga'],
            // Stok selalu mulai dari nol: stok masuk lewat penerimaan/penyesuaian yang tercatat.
            'stok' => 0,
            'aktif' => true,
        ]);

        // Barang baru harus ikut terdaftar di inventori agar muncul di Stok Gudang & Rak.
        try {
            $this->inventory->daftarBarang(
                $produk->sku, $produk->nama,
                $data['batas_aman_gudang'] ?? null,
                $data['batas_aman_rak'] ?? null,
                $data['kapasitas_rak'] ?? null,
            );
        } catch (StokTidakTerjangkau $e) {
            // Jangan tinggalkan produk yang tidak punya baris inventori.
            $produk->forceDelete();

            throw new ProblemDetails(
                status: 503,
                type: ProblemDetails::LAYANAN_TIDAK_TERJANGKAU,
                title: 'Layanan Inventori Tidak Terjangkau',
                detail: 'Barang tidak dibuat karena stok gudang/rak gagal didaftarkan: '.$e->getMessage(),
            );
        }

        CatatAudit::catat($request, 'produk.buat', $produk->sku, [], $produk->toArray());

        return response()->json(['data' => $produk], 201);
    }

    /**
     * SKU dibuat sistem (BRG-001, BRG-002, ...). Bila ada balapan dua permintaan,
     * unique constraint diulang beberapa kali dengan nomor berikutnya.
     */
    private function simpanDenganSkuOtomatis(array $data): Produk
    {
        for ($percobaan = 1; $percobaan <= 5; $percobaan++) {
            $terakhir = Produk::withTrashed()
                ->where('sku', 'like', 'BRG-%')
                ->pluck('sku')
                ->map(fn ($sku) => (int) substr($sku, 4))
                ->max() ?? 0;

            try {
                return Produk::create($data + [
                    'sku' => 'BRG-'.str_pad((string) ($terakhir + $percobaan), 3, '0', STR_PAD_LEFT),
                ]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                // Nomor sudah dipakai permintaan lain: coba nomor berikutnya.
            }
        }

        throw new \RuntimeException('Gagal membuat SKU unik setelah beberapa percobaan.');
    }

    public function update(Request $request, string $sku): JsonResponse
    {
        $produk = Produk::where('sku', $sku)->firstOrFail();

        $data = $request->validate([
            'nama' => ['sometimes', 'string', 'max:100'],
            'harga' => ['sometimes', 'integer', 'min:0'],
            'aktif' => ['sometimes', 'boolean'],
            'alasan' => ['nullable', 'string', 'max:255'],
        ]);

        return DB::transaction(function () use ($produk, $data, $request) {
            $sebelum = $produk->only(['nama', 'harga', 'aktif']);
            $hargaBaru = $data['harga'] ?? null;

            if ($hargaBaru !== null && $hargaBaru !== $produk->harga) {
                ProdukHargaRiwayat::create([
                    'sku' => $produk->sku,
                    'harga_lama' => $produk->harga,
                    'harga_baru' => $hargaBaru,
                    'alasan' => $data['alasan'] ?? null,
                    'diubah_oleh' => $this->pelaku($request),
                ]);
            }

            $produk->fill(collect($data)->only(['nama', 'harga', 'aktif'])->all())->save();

            CatatAudit::catat(
                $request, 'produk.ubah', $produk->sku, $sebelum,
                $produk->only(['nama', 'harga', 'aktif']), $data['alasan'] ?? null,
            );

            return response()->json(['data' => $produk->fresh()]);
        });
    }

    /** Arsipkan produk (soft delete), bukan hapus permanen. */
    public function arsip(Request $request, string $sku): JsonResponse
    {
        $produk = Produk::where('sku', $sku)->firstOrFail();

        try {
            $stok = $this->inventory->stokSku($produk->sku);
        } catch (StokTidakTerjangkau $e) {
            throw new ProblemDetails(503, ProblemDetails::LAYANAN_TIDAK_TERJANGKAU,
                'Layanan Inventori Tidak Terjangkau',
                'Tidak dapat memastikan reservasi kosong: '.$e->getMessage());
        }

        // Stok fisik boleh masih ada (barang tetap tercatat di inventori),
        // tetapi barang yang masih DIPESAN tidak boleh diarsipkan.
        if (($stok['direservasi'] ?? 0) > 0) {
            throw new ProblemDetails(
                status: 409,
                type: ProblemDetails::PRODUK_TIDAK_DAPAT_DIARSIP,
                title: 'Produk Tidak Dapat Diarsipkan',
                detail: 'Masih ada stok yang direservasi pesanan aktif.',
                perluasan: ['stok_inventori' => $stok],
            );
        }

        $pesananAktif = Pesanan::where('status', 'dikonfirmasi')
            ->whereHas('items', fn ($q) => $q->where('sku', $produk->sku))
            ->count();

        if ($pesananAktif > 0) {
            throw new ProblemDetails(
                status: 409,
                type: ProblemDetails::PRODUK_TIDAK_DAPAT_DIARSIP,
                title: 'Produk Tidak Dapat Diarsipkan',
                detail: "Masih ada {$pesananAktif} pesanan aktif yang memakai produk ini.",
                perluasan: ['pesanan_aktif' => $pesananAktif],
            );
        }

        $produk->forceFill([
            'aktif' => false,
            'alasan_arsip' => $request->input('alasan'),
        ])->save();

        $produk->delete();

        CatatAudit::catat($request, 'produk.arsip', $produk->sku, ['aktif' => true], ['aktif' => false], $request->input('alasan'));

        return response()->json(['data' => $produk->fresh()]);
    }

    public function riwayatHarga(string $sku): JsonResponse
    {
        $produk = Produk::withTrashed()->where('sku', $sku)->firstOrFail();

        return response()->json([
            'data' => $produk->riwayatHarga()->orderByDesc('id')->get(),
        ]);
    }

    /** Unggah/ganti foto produk (pemilik). */
    public function unggahGambar(Request $request, string $sku): JsonResponse
    {
        $request->validate([
            'gambar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $produk = Produk::where('sku', $sku)->firstOrFail();
        $berkas = $request->file('gambar');
        $nama = (string) \Illuminate\Support\Str::uuid().'.'.$berkas->getClientOriginalExtension();

        // Disimpan di public/ agar dapat dibuka browser lewat URL layanan kasir.
        $berkas->move(public_path('gambar-produk'), $nama);
        $lama = $produk->gambar;

        $produk->update(['gambar' => 'gambar-produk/'.$nama]);

        if ($lama && is_file(public_path($lama))) {
            @unlink(public_path($lama));
        }

        CatatAudit::catat($request, 'produk.gambar', $sku, ['gambar' => $lama], ['gambar' => $produk->gambar]);

        return response()->json(['data' => $produk->fresh()]);
    }

    /** Hapus foto produk (pemilik). */
    public function hapusGambar(Request $request, string $sku): JsonResponse
    {
        $produk = Produk::where('sku', $sku)->firstOrFail();
        $lama = $produk->gambar;

        if ($lama && is_file(public_path($lama))) {
            @unlink(public_path($lama));
        }

        $produk->update(['gambar' => null]);

        CatatAudit::catat($request, 'produk.gambar', $sku, ['gambar' => $lama], ['gambar' => null]);

        return response()->json(['data' => $produk->fresh()]);
    }

    private function pelaku(Request $request): ?string
    {
        $pengguna = $request->attributes->get('pengguna');

        return $pengguna['username'] ?? null;
    }
}
