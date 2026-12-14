<?php

namespace App\Services;

use App\Exceptions\StokTidakTerjangkau;
use App\Exceptions\StokTidakTersedia;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Jembatan REST dari Aplikasi POS ke Inventory Core Service.
 *
 * Checkpoint 2: layanan stok gudang meminta access token. kasir-warung memintanya
 * sendiri ke Keycloak dengan grant client credentials dan menyimpannya di cache.
 *
 * Tahap 1 Roadmap: stok rak adalah sumber kebenaran di layanan inventori.
 * POS meminta alokasi (langsung dikonsumsi) dan WhatsApp meminta reservasi
 * sebelum pesanan disimpan.
 */
class InventoryClient
{
    /**
     * Validasi lama (endpoint stok:validasi). Dipertahankan untuk kompatibilitas.
     *
     * @param  array<int, array{sku: string, jumlah: int}>  $items
     * @return array{ok: bool, alasan: string, detail: array<int, array<string, mixed>>}
     *
     * @throws StokTidakTerjangkau
     */
    public function validasi(array $items): array
    {
        return $this->panggil('post', '/api/v1/validasi-stok', ['items' => $items]);
    }

    /**
     * @param  array<int, array{sku: string, jumlah: int}>  $items
     * @return array{status: string, kode: string, sumber: string, kedaluwarsa_pada: ?string, detail: array<int, array<string, mixed>>}
     *
     * @throws StokTidakTerjangkau|StokTidakTersedia
     */
    public function alokasi(string $kode, array $items, string $sumber, ?int $ttlDetik = null): array
    {
        $data = [
            'kode' => $kode,
            'sumber' => $sumber,
            'items' => $items,
        ];

        if ($ttlDetik !== null) {
            $data['ttl_detik'] = $ttlDetik;
        }

        return $this->panggil('post', '/api/v1/stok/alokasi', $data)['data'];
    }

    /**
     * @return array{status: string, kode: string, detail: array<int, array<string, mixed>>}
     *
     * @throws StokTidakTerjangkau
     */
    public function selesaikan(string $kode): array
    {
        return $this->panggil('post', '/api/v1/stok/reservasi/selesaikan', ['kode' => $kode])['data'];
    }

    /**
     * @return array{status: string, kode: string, detail: array<int, array<string, mixed>>}
     *
     * @throws StokTidakTerjangkau
     */
    public function lepas(string $kode, string $alasan): array
    {
        return $this->panggil('post', '/api/v1/stok/reservasi/lepas', ['kode' => $kode, 'alasan' => $alasan])['data'];
    }

    /**
     * Daftar stok per lokasi dari layanan inventori.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws StokTidakTerjangkau
     */
    public function stokSemua(): array
    {
        return $this->panggil('get', '/api/v1/stok', [])['data'];
    }

    /**
     * Daftarkan barang baru ke inventori (baris gudang + rak, batas aman, kapasitas).
     *
     * @return array<string, mixed>
     *
     * @throws StokTidakTerjangkau
     */
    public function daftarBarang(string $sku, string $nama, ?int $batasGudang, ?int $batasRak, ?int $kapasitasRak): array
    {
        return $this->panggil('post', '/api/v1/stok/barang', array_filter([
            'sku' => $sku,
            'nama' => $nama,
            'batas_aman_gudang' => $batasGudang,
            'batas_aman_rak' => $batasRak,
            'kapasitas_rak' => $kapasitasRak,
        ], fn ($v) => $v !== null))['data'];
    }

    /**
     * Detail stok satu SKU (gudang, rak, tersedia).
     *
     * @return array<string, mixed>
     *
     * @throws StokTidakTerjangkau
     */
    public function stokSku(string $sku): array
    {
        return $this->panggil('get', '/api/v1/stok/'.rawurlencode($sku), [])['data'];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws StokTidakTerjangkau|StokTidakTersedia
     */
    private function panggil(string $metode, string $jalur, array $data): array
    {
        $permintaan = Http::timeout(config('inventory.timeout'))->acceptJson()->asJson();

        $token = $this->tokenLayanan();
        if ($token !== null) {
            $permintaan = $permintaan->withToken($token);
        }

        try {
            $respons = $permintaan->{$metode}(config('inventory.base_url').$jalur, $data);
        } catch (ConnectionException $e) {
            throw new StokTidakTerjangkau(
                'Layanan inventori tidak terjangkau. Pesanan ditahan, coba lagi beberapa detik lagi.'
            );
        }

        if ($respons->status() === 401) {
            // Token mungkin dirotasi/kedaluwarsa lebih awal: buang cache agar putaran berikutnya meminta ulang.
            Cache::forget('oidc.token-layanan');
        }

        if ($respons->status() === 409) {
            throw new StokTidakTersedia(
                $respons->json('detail', 'Stok rak tidak mencukupi.'),
                $respons->json('rincian', []),
            );
        }

        if ($respons->failed()) {
            throw new StokTidakTerjangkau(
                'Layanan inventori memberi balasan gagal (HTTP '.$respons->status().').'
            );
        }

        return $respons->json();
    }

    /**
     * Access token milik layanan kasir-warung sendiri (client credentials).
     * Null bila client_secret tidak diisi (lingkungan test).
     *
     * @throws StokTidakTerjangkau bila Keycloak tidak bisa dihubungi
     */
    private function tokenLayanan(): ?string
    {
        if (blank(config('oidc.client_secret'))) {
            Log::warning('OIDC_CLIENT_SECRET kosong: panggilan inventori dikirim tanpa access token.');

            return null;
        }

        if ($token = Cache::get('oidc.token-layanan')) {
            return $token;
        }

        try {
            $jawaban = Http::timeout(5)->asForm()->post(config('oidc.token_url'), [
                'grant_type' => 'client_credentials',
                'client_id' => config('oidc.client_id'),
                'client_secret' => config('oidc.client_secret'),
            ])->throw()->json();
        } catch (Throwable $e) {
            throw new StokTidakTerjangkau('Gagal meminta access token layanan ke Keycloak: '.$e->getMessage());
        }

        $token = $jawaban['access_token'];
        // Simpan sedikit lebih pendek dari umurnya agar tidak terpakai saat hampir kedaluwarsa.
        Cache::put('oidc.token-layanan', $token, max(((int) ($jawaban['expires_in'] ?? 60)) - 30, 10));

        return $token;
    }
}
