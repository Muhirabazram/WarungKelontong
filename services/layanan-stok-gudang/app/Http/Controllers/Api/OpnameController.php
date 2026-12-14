<?php

namespace App\Http\Controllers\Api;

use App\Audit\CatatAudit;
use App\Gudang\Inventori;
use App\Gudang\OpnameTidakDapatDiterapkan;
use App\Gudang\StokTidakCukup;
use App\Http\Controllers\Controller;
use App\Models\Opname;
use App\Models\Stok;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Perbaikan Desember (F1): Stock Opname sederhana per lokasi.
 *
 * Alur: draf -> dihitung -> menunggu -> disetujui | ditolak.
 * Stok TIDAK berubah saat hitung; hanya setelah pemilik menyetujui.
 * Reservasi WhatsApp (kolom direservasi) tidak pernah diubah opname.
 */
class OpnameController extends Controller
{
    public function __construct(private Inventori $inventori) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => Opname::withCount('items')->orderByDesc('id')->limit(50)->get()]);
    }

    public function show(string $nomor): JsonResponse
    {
        return response()->json(['data' => Opname::with('items')->where('nomor', $nomor)->firstOrFail()]);
    }

    /** Pemilik membuat sesi untuk SATU lokasi: gudang atau rak. */
    public function store(Request $request): JsonResponse
    {
        $in = $request->validate([
            'lokasi' => ['required', 'in:gudang,rak'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ]);

        $opname = DB::transaction(function () use ($in, $request) {
            $opname = Opname::create([
                'nomor' => \App\Support\Penomoran::berikut('OPN'),
                'status' => 'draf',
                'lokasi' => $in['lokasi'],
                'dibuat_oleh' => $this->pelaku($request) ?? 'sistem',
                'catatan' => $in['catatan'] ?? null,
            ]);

            foreach (Stok::where('lokasi', $in['lokasi'])->orderBy('sku')->get() as $stok) {
                $opname->items()->create([
                    'sku' => $stok->sku,
                    'lokasi' => $stok->lokasi,
                    'stok_sistem' => $stok->jumlah,
                ]);
            }

            return $opname;
        });

        CatatAudit::catat($request, 'opname.buat', $opname->nomor, [], [
            'lokasi' => $opname->lokasi, 'jumlah_item' => $opname->items()->count(),
        ]);

        return response()->json(['data' => $opname->fresh('items')], 201);
    }

    /** Kasir atau pemilik mengisi hasil hitung fisik. Selisih wajib beralasan. */
    public function hitung(Request $request, string $nomor): JsonResponse
    {
        $in = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.sku' => ['required', 'string', 'max:16'],
            'items.*.stok_fisik' => ['required', 'integer', 'min:0'],
            'items.*.alasan' => ['nullable', 'string', 'max:255'],
        ]);

        $opname = Opname::where('nomor', $nomor)->firstOrFail();

        if (! in_array($opname->status, ['draf', 'dihitung'], true)) {
            return $this->konflik('opname-tidak-dapat-diubah', 'Opname Tidak Dapat Diubah',
                "Opname {$nomor} berstatus {$opname->status}.");
        }

        try {
            DB::transaction(function () use ($in, $opname, $request) {
                foreach ($in['items'] as $item) {
                    $baris = $opname->items()
                        ->where('sku', $item['sku'])
                        ->lockForUpdate()
                        ->first();

                    if (! $baris) {
                        continue;
                    }

                    $selisih = (int) $item['stok_fisik'] - $baris->stok_sistem;

                    if ($selisih !== 0 && trim((string) ($item['alasan'] ?? '')) === '') {
                        throw new \InvalidArgumentException(
                            "Selisih {$selisih} untuk {$item['sku']} wajib diberi alasan."
                        );
                    }

                    $baris->update([
                        'stok_fisik' => (int) $item['stok_fisik'],
                        'selisih' => $selisih,
                        'alasan' => $selisih !== 0 ? $item['alasan'] : null,
                    ]);
                }

                $opname->update(['status' => 'dihitung']);

                CatatAudit::catat($request, 'opname.hitung', $opname->nomor, [], ['jumlah_item' => count($in['items'])]);
            });
        } catch (\InvalidArgumentException $e) {
            return $this->konflik('isian-tidak-valid', 'Isian Tidak Valid', $e->getMessage());
        }

        return response()->json(['data' => $opname->fresh('items')]);
    }

    /** Kirim hasil untuk diperiksa pemilik. */
    public function kirim(Request $request, string $nomor): JsonResponse
    {
        $opname = Opname::with('items')->where('nomor', $nomor)->firstOrFail();

        if (! in_array($opname->status, ['draf', 'dihitung'], true)) {
            return $this->konflik('opname-tidak-dapat-dikirim', 'Opname Tidak Dapat Dikirim',
                "Opname {$nomor} berstatus {$opname->status}.");
        }

        $belum = $opname->items->whereNull('stok_fisik')->count();

        if ($belum > 0) {
            return $this->konflik('opname-belum-lengkap', 'Hitungan Belum Lengkap',
                "Masih ada {$belum} barang yang belum dihitung.");
        }

        $opname->update(['status' => 'menunggu', 'dikirim_pada' => now()]);

        CatatAudit::catat($request, 'opname.kirim', $nomor, ['status' => $opname->status], ['status' => 'menunggu']);

        return response()->json(['data' => $opname->fresh('items')]);
    }

    /**
     * Pemilik menyetujui: selisih diterapkan sebagai penyesuaian.
     * Ditolak bila saldo berubah sejak hitungan (ada penjualan/transfer saat opname)
     * atau bila hasil hitung rak lebih kecil dari stok yang direservasi.
     */
    public function setujui(Request $request, string $nomor): JsonResponse
    {
        $opname = Opname::with('items')->where('nomor', $nomor)->firstOrFail();

        if ($opname->status !== 'menunggu') {
            return $this->konflik('opname-tidak-dapat-disetujui', 'Opname Tidak Dapat Disetujui',
                "Opname {$nomor} berstatus {$opname->status}.");
        }

        try {
            DB::transaction(function () use ($opname, $request) {
                $bentrok = [];
                $reservasi = [];

                // Kunci saldo saat ini dan bandingkan dengan potret saat hitung.
                foreach ($opname->items as $item) {
                    $sekarang = Stok::where('sku', $item->sku)->where('lokasi', $item->lokasi)->lockForUpdate()->first();

                    if (! $sekarang) {
                        continue;
                    }

                    if ($sekarang->jumlah !== $item->stok_sistem) {
                        $bentrok[] = [
                            'sku' => $item->sku, 'lokasi' => $item->lokasi,
                            'saat_dihitung' => $item->stok_sistem, 'sekarang' => $sekarang->jumlah,
                        ];
                    }

                    if ($item->lokasi === 'rak' && $item->stok_fisik < $sekarang->direservasi) {
                        $reservasi[] = [
                            'sku' => $item->sku, 'stok_fisik' => $item->stok_fisik,
                            'direservasi' => $sekarang->direservasi,
                        ];
                    }
                }

                if ($bentrok !== []) {
                    throw new OpnameTidakDapatDiterapkan('opname-stok-berubah', 'Stok Berubah Saat Opname',
                        'Ada transaksi selama pemeriksaan. Lakukan pemeriksaan ulang agar hasil tidak menimpa transaksi.',
                        ['bentrok' => $bentrok]);
                }

                if ($reservasi !== []) {
                    throw new OpnameTidakDapatDiterapkan('opname-reservasi', 'Stok Fisik Lebih Kecil dari Reservasi',
                        'Stok rak yang direservasi pesanan WhatsApp tidak boleh dianggap hilang. Periksa kembali hitungan.',
                        ['reservasi' => $reservasi]);
                }

                foreach ($opname->items->whereNotNull('selisih')->where('selisih', '!=', 0)->sortBy('sku') as $item) {
                    $this->inventori->penyesuaian(
                        $item->sku,
                        $item->lokasi,
                        (int) $item->stok_fisik,
                        'Stock opname '.$opname->nomor.($item->alasan ? ': '.$item->alasan : ''),
                        "{$opname->nomor}-{$item->sku}-{$item->lokasi}",
                        $this->pelaku($request),
                    );
                }

                $opname->update([
                    'status' => 'disetujui',
                    'disetujui_oleh' => $this->pelaku($request),
                    'disetujui_pada' => now(),
                ]);

                CatatAudit::catat($request, 'opname.setujui', $opname->nomor,
                    ['status' => 'menunggu'], ['status' => 'disetujui']);
            });
        } catch (OpnameTidakDapatDiterapkan $e) {
            return $this->konflik($e->slug, $e->judul, $e->getMessage(), $e->tambahan);
        } catch (StokTidakCukup $e) {
            return $this->konflik('stok-tidak-cukup', 'Stok Tidak Mencukupi', $e->getMessage(), ['rincian' => $e->rincian]);
        }

        return response()->json(['data' => $opname->fresh('items')]);
    }

    /** Pemilik menolak: stok tidak berubah, sesi harus diulang. */
    public function tolak(Request $request, string $nomor): JsonResponse
    {
        $in = $request->validate(['catatan' => ['required', 'string', 'max:255']]);

        $opname = Opname::where('nomor', $nomor)->firstOrFail();

        if ($opname->status !== 'menunggu') {
            return $this->konflik('opname-tidak-dapat-ditolak', 'Opname Tidak Dapat Ditolak',
                "Opname {$nomor} berstatus {$opname->status}.");
        }

        $opname->update(['status' => 'ditolak', 'catatan_penolakan' => $in['catatan']]);

        CatatAudit::catat($request, 'opname.tolak', $nomor,
            ['status' => 'menunggu'], ['status' => 'ditolak'], $in['catatan']);

        return response()->json(['data' => $opname->fresh('items')]);
    }

    private function konflik(string $slug, string $judul, string $detail, array $tambahan = []): JsonResponse
    {
        return response()->json(array_merge([
            'type' => "urn:warung-kelontong:masalah:{$slug}",
            'title' => $judul,
            'status' => 409,
            'detail' => $detail,
        ], $tambahan), 409, ['Content-Type' => 'application/problem+json']);
    }

    private function pelaku(Request $request): ?string
    {
        $pengguna = $request->attributes->get('pengguna');
        $klien = $request->attributes->get('klien');

        return $pengguna['username'] ?? ($klien ? "klien:{$klien}" : null);
    }
}
