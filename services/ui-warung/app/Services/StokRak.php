<?php

namespace App\Services;

use App\Exceptions\LayananTidakTerjangkau;

/**
 * Mengambil saldo rak dari layanan inventori (sumber kebenaran) untuk
 * ditampilkan di UI. produk.stok di kasir hanyalah proyeksi lama yang tidak
 * ikut berubah saat transfer gudang -> rak, jadi UI tidak boleh mengandalkannya.
 */
class StokRak
{
    public function __construct(private WarungApi $api) {}

    /**
     * @return array<string, array{fisik: int, tersedia: int, kapasitas: ?int, batas_aman: int}>
     */
    public function perSku(): array
    {
        try {
            $data = $this->api->get('gudang', '/api/v1/stok', ['lokasi' => 'rak'])->json('data', []);
        } catch (LayananTidakTerjangkau) {
            return [];
        }

        $hasil = [];

        foreach ($data as $baris) {
            if (($baris['lokasi'] ?? '') !== 'rak') {
                continue;
            }

            $hasil[$baris['sku']] = [
                'fisik' => (int) $baris['jumlah'],
                'tersedia' => (int) ($baris['tersedia'] ?? $baris['jumlah']),
                'kapasitas' => $baris['kapasitas'] ?? null,
                'batas_aman' => (int) ($baris['stok_minimum'] ?? 0),
            ];
        }

        return $hasil;
    }

    /**
     * Ganti stok proyeksi pada daftar produk dengan saldo rak terkini.
     * Bila inventori tidak terjangkau, daftar dikembalikan apa adanya.
     *
     * @param  array<int, array<string, mixed>>  $produk
     * @return array<int, array<string, mixed>>
     */
    public function gabungkan(array $produk): array
    {
        $rak = $this->perSku();

        if ($rak === []) {
            return $produk;
        }

        return array_map(function (array $p) use ($rak) {
            $p['stok_proyeksi'] = $p['stok'] ?? 0;

            if (isset($rak[$p['sku']])) {
                $p['stok'] = $rak[$p['sku']]['tersedia'];
                $p['stok_fisik'] = $rak[$p['sku']]['fisik'];
                $p['kapasitas_rak'] = $rak[$p['sku']]['kapasitas'];
            } else {
                // Barang ini belum punya baris rak: tidak ada yang bisa dijual.
                $p['stok'] = 0;
                $p['stok_fisik'] = 0;
                $p['kapasitas_rak'] = null;
            }

            return $p;
        }, $produk);
    }
}
