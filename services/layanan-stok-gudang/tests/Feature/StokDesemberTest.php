<?php

namespace Tests\Feature;

use App\Models\Stok;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Http\Middleware\VerifikasiJwt;
use Tests\TestCase;

/** Perbaikan Desember: kapasitas rak, pendaftaran barang, batas aman, filter stok. */
class StokDesemberTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifikasiJwt::class);

        Stok::create(['sku' => 'BRG-001', 'lokasi' => 'gudang', 'nama' => 'Beras', 'jumlah' => 50, 'stok_minimum' => 10]);
        Stok::create(['sku' => 'BRG-001', 'lokasi' => 'rak', 'nama' => 'Beras', 'jumlah' => 8, 'direservasi' => 0, 'kapasitas' => 10, 'stok_minimum' => 3]);
        Stok::create(['sku' => 'BRG-002', 'lokasi' => 'gudang', 'nama' => 'Gula', 'jumlah' => 2, 'stok_minimum' => 5]);
        Stok::create(['sku' => 'BRG-002', 'lokasi' => 'rak', 'nama' => 'Gula', 'jumlah' => 1, 'direservasi' => 0, 'kapasitas' => 20, 'stok_minimum' => 3]);
    }

    public function test_transfer_dibatasi_sisa_kapasitas_rak(): void
    {
        $this->postJson('/api/v1/stok/transfer', ['sku' => 'BRG-001', 'jumlah' => 3])
            ->assertStatus(409)
            ->assertJsonPath('type', 'urn:warung-kelontong:masalah:stok-tidak-cukup')
            ->assertJsonPath('rincian.0.kapasitas', 10)
            ->assertJsonPath('rincian.0.sisa', 2);

        $this->assertSame(8, Stok::where('sku', 'BRG-001')->where('lokasi', 'rak')->sole()->jumlah);

        $this->postJson('/api/v1/stok/transfer', ['sku' => 'BRG-001', 'jumlah' => 2])->assertCreated();

        $this->assertSame(10, Stok::where('sku', 'BRG-001')->where('lokasi', 'rak')->sole()->jumlah);
        $this->assertSame(48, Stok::where('sku', 'BRG-001')->where('lokasi', 'gudang')->sole()->jumlah);
    }

    public function test_barang_baru_didaftarkan_ke_gudang_dan_rak_dengan_batas_aman(): void
    {
        $this->postJson('/api/v1/stok/barang', [
            'sku' => 'BRG-010', 'nama' => 'Kecap',
            'batas_aman_gudang' => 4, 'batas_aman_rak' => 2, 'kapasitas_rak' => 30,
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'terdaftar')
            ->assertJsonPath('data.gudang.stok_minimum', 4)
            ->assertJsonPath('data.rak.stok_minimum', 2)
            ->assertJsonPath('data.rak.kapasitas', 30);

        $this->assertSame(2, Stok::where('sku', 'BRG-010')->count());

        // Permintaan ulang idempoten (tidak menggandakan baris).
        $this->postJson('/api/v1/stok/barang', ['sku' => 'BRG-010', 'nama' => 'Kecap'])->assertOk();
        $this->assertSame(2, Stok::where('sku', 'BRG-010')->count());
    }

    public function test_pemilik_dapat_mengubah_batas_aman_gudang_dan_rak(): void
    {
        $this->putJson('/api/v1/stok/BRG-001/batas-aman', ['gudang' => 15, 'rak' => 6])
            ->assertOk()
            ->assertJsonPath('data.gudang.stok_minimum', 15)
            ->assertJsonPath('data.rak.stok_minimum', 6);

        $this->assertSame(15, Stok::where('sku', 'BRG-001')->where('lokasi', 'gudang')->sole()->stok_minimum);
        $this->assertSame(6, Stok::where('sku', 'BRG-001')->where('lokasi', 'rak')->sole()->stok_minimum);
    }

    public function test_pemilik_dapat_mengubah_kapasitas_gudang_dan_rak(): void
    {
        $this->putJson('/api/v1/stok/BRG-001/kapasitas', ['gudang' => 200, 'rak' => 15])
            ->assertOk()
            ->assertJsonPath('data.gudang.kapasitas', 200)
            ->assertJsonPath('data.rak.kapasitas', 15);

        $this->assertSame(200, Stok::where('sku', 'BRG-001')->where('lokasi', 'gudang')->sole()->kapasitas);
        $this->assertSame(15, Stok::where('sku', 'BRG-001')->where('lokasi', 'rak')->sole()->kapasitas);
    }

    public function test_daftar_stok_dapat_dicari_dan_disaring(): void
    {
        $this->getJson('/api/v1/stok?cari=gula')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.sku', 'BRG-002');

        $this->getJson('/api/v1/stok?lokasi=rak')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // BRG-002 rak (1 <= batas aman 3) dan gudang (2 <= 5) kritis.
        $this->getJson('/api/v1/stok?kritis=1')
            ->assertOk()
            ->assertJsonFragment(['sku' => 'BRG-002']);
    }
}
