<?php

namespace Tests\Feature;

use App\Pembukuan\CatatPenjualan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TokenUji;
use Tests\TestCase;

/**
 * Checkpoint 2 — API buku transaksi (pemilik), diisi dari event TransaksiTercatat.
 */
class BukuTransaksiTest extends TestCase
{
    use RefreshDatabase, TokenUji;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanJwks();

        $catat = app(CatatPenjualan::class);
        // Jam warung (WIB): 2 Nov 23.30 masih tanggal 2; 3 Nov 00.30 sudah tanggal 3.
        $catat($this->event('POS-0001', 'tunai', '2026-11-02T23:30:00+07:00', [
            ['sku' => 'BRG-001', 'jumlah' => 2, 'harga' => 72000],
            ['sku' => 'BRG-002', 'jumlah' => 1, 'harga' => 18000],
        ]), 'pesan-1');
        $catat($this->event('POS-0002', 'utang', '2026-11-03T00:30:00+07:00', [
            ['sku' => 'BRG-001', 'jumlah' => 1, 'harga' => 72000],
        ], 'Pak Udin'), 'pesan-2');
    }

    private function event(string $kode, string $metode, string $waktu, array $items, ?string $pelanggan = null): array
    {
        return [
            'kode' => $kode,
            'sumber' => 'kasir',
            'metode_bayar' => $metode,
            'pelanggan' => $pelanggan,
            'items' => $items,
            'total' => array_sum(array_map(fn ($i) => $i['jumlah'] * $i['harga'], $items)),
            'dicatat_oleh' => 'kasir1',
            'terjadi_pada' => $waktu,
        ];
    }

    public function test_tanpa_token_ditolak_401(): void
    {
        $this->getJson('/api/v1/transaksi')
            ->assertStatus(401)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertHeader('WWW-Authenticate', 'Bearer realm="layanan-pembukuan"');
    }

    public function test_token_kedaluwarsa_ditolak_401(): void
    {
        $this->withToken($this->token(['iat' => time() - 900, 'exp' => time() - 600]))
            ->getJson('/api/v1/transaksi')
            ->assertStatus(401)
            ->assertJsonPath('detail', 'Expired token');
    }

    public function test_kasir_tidak_boleh_membaca_buku_transaksi(): void
    {
        $this->withToken($this->tokenKasir())->getJson('/api/v1/transaksi')
            ->assertStatus(403)
            ->assertHeader('WWW-Authenticate', 'Bearer error="insufficient_scope", scope="buku:baca"');
    }

    public function test_pemilik_melihat_daftar_transaksi_terbaru_dulu_dengan_ringkasan(): void
    {
        $this->withToken($this->tokenPemilik())->getJson('/api/v1/transaksi')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.kode', 'POS-0002')
            ->assertJsonPath('data.1.kode', 'POS-0001')
            ->assertJsonPath('data.1.jumlah_item', 3)
            ->assertJsonPath('data.1.total', 162000)
            ->assertJsonPath('data.1.dicatat_oleh', 'kasir1')
            ->assertJsonPath('data.1.terjadi_pada', '2026-11-02T23:30:00+07:00')
            ->assertJsonPath('ringkasan.jumlah_transaksi', 2)
            ->assertJsonPath('ringkasan.total', 234000)
            ->assertJsonPath('ringkasan.total_tunai', 162000)
            ->assertJsonPath('ringkasan.total_utang', 72000)
            ->assertJsonMissingPath('data.0.id');
    }

    public function test_filter_tanggal_mengikuti_jam_warung(): void
    {
        $this->withToken($this->tokenPemilik())->getJson('/api/v1/transaksi?dari=2026-11-02&sampai=2026-11-02')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.kode', 'POS-0001');

        $this->withToken($this->tokenPemilik())->getJson('/api/v1/transaksi?dari=2026-11-03')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.kode', 'POS-0002');
    }

    public function test_filter_metode_bayar(): void
    {
        $this->withToken($this->tokenPemilik())->getJson('/api/v1/transaksi?metode_bayar=utang')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.pelanggan', 'Pak Udin');
    }

    public function test_tanggal_tidak_valid_dijawab_422_problem_details(): void
    {
        $this->withToken($this->tokenPemilik())->getJson('/api/v1/transaksi?dari=2026-11-05&sampai=2026-11-01')
            ->assertStatus(422)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonStructure(['type', 'title', 'status', 'detail', 'errors' => ['sampai']]);
    }

    public function test_detail_transaksi_menampilkan_item(): void
    {
        $this->withToken($this->tokenPemilik())->getJson('/api/v1/transaksi/POS-0001')
            ->assertOk()
            ->assertJsonPath('data.kode', 'POS-0001')
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.sku', 'BRG-001')
            ->assertJsonPath('data.items.0.subtotal', 144000);
    }

    public function test_detail_transaksi_yang_tidak_ada_dijawab_404_problem_details(): void
    {
        $this->withToken($this->tokenPemilik())->getJson('/api/v1/transaksi/POS-9999')
            ->assertStatus(404)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 404);
    }

    public function test_sku_panjang_dari_katalog_kasir_tetap_tercatat(): void
    {
        app(CatatPenjualan::class)($this->event('POS-0003', 'tunai', '2026-11-04T09:00:00+07:00', [
            ['sku' => 'MNY-GORENG-2L', 'jumlah' => 1, 'harga' => 38000],
        ]), 'pesan-3');

        $this->withToken($this->tokenPemilik())->getJson('/api/v1/transaksi/POS-0003')->assertOk();
    }
}
