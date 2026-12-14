<?php

namespace Tests\Feature;

use App\Models\JurnalPembayaran;
use App\Models\JurnalPenjualan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TokenUji;
use Tests\TestCase;

/** Perbaikan Desember (10): laporan rinci tiap perubahan. */
class LaporanRincianTest extends TestCase
{
    use RefreshDatabase, TokenUji;

    protected function setUp(): void
    {
        parent::setUp();
        $this->palsukanJwks();
    }

    private function penjualan(string $kode = 'POS-001', int $total = 72000): JurnalPenjualan
    {
        return JurnalPenjualan::create([
            'message_id' => 'pesan-'.$kode, 'kode' => $kode, 'sumber' => 'kasir',
            'metode_bayar' => 'tunai', 'pelanggan' => null, 'dicatat_oleh' => 'kasir1',
            'sku' => 'BRG-001', 'jumlah' => 1, 'harga_satuan' => $total, 'total' => $total,
            'total_transaksi' => $total, 'terjadi_pada' => now(),
        ]);
    }

    public function test_rincian_menggabungkan_penjualan_dan_pembayaran(): void
    {
        $this->penjualan();

        JurnalPembayaran::create([
            'message_id' => 'pesan-bayar', 'kode' => 'PAY-001', 'pesanan_kode' => 'POS-001',
            'pelanggan' => 'Pak Udin', 'jumlah' => 20000, 'total_transaksi' => 72000,
            'diterima_oleh' => 'kasir1', 'terjadi_pada' => now(),
        ]);

        $this->withToken($this->tokenPemilik())->getJson('/api/v1/laporan/rincian')
            ->assertOk()
            ->assertJsonPath('data.ringkasan.jumlah_baris', 2)
            ->assertJsonPath('data.ringkasan.total_penjualan', 72000)
            ->assertJsonPath('data.ringkasan.total_pembayaran_piutang', 20000);
    }

    public function test_rincian_dapat_disaring_rentang_tanggal(): void
    {
        $this->penjualan();

        $besok = now()->addDay()->toDateString();

        $this->withToken($this->tokenPemilik())->getJson('/api/v1/laporan/rincian?dari='.$besok)
            ->assertOk()
            ->assertJsonPath('data.ringkasan.jumlah_baris', 0);
    }
}
