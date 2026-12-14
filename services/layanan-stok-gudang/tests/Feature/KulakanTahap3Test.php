<?php

namespace Tests\Feature;

use App\Models\HargaModalRiwayat;
use App\Models\PenerimaanKulakan;
use App\Models\Stok;
use App\Models\StokMovemen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Http\Middleware\VerifikasiJwt;
use Tests\TestCase;

/** Tahap 3 Roadmap: penerimaan kulakan, harga modal, laporan persediaan. */
class KulakanTahap3Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifikasiJwt::class);

        Stok::create(['sku' => 'BRG-001', 'lokasi' => 'gudang', 'nama' => 'Beras', 'jumlah' => 10, 'stok_minimum' => 5]);
        Stok::create(['sku' => 'BRG-001', 'lokasi' => 'rak', 'nama' => 'Beras', 'jumlah' => 2, 'direservasi' => 0, 'stok_minimum' => 0]);
    }

    private function buatKulakan(?array $items = null): string
    {
        $items ??= [
            ['sku' => 'BRG-001', 'jumlah_dipesan' => 20, 'jumlah_diterima' => 18, 'jumlah_rusak' => 2, 'harga_beli' => 60000],
        ];

        $respons = $this->postJson('/api/v1/kulakan', [
            'pemasok' => 'CV Sumber Rejeki',
            'tanggal' => '2026-12-12',
            'nomor_faktur' => 'FJ-001',
            'items' => $items,
        ])->assertCreated();

        return $respons->json('data.nomor');
    }

    private function gudang(): Stok
    {
        return Stok::where('sku', 'BRG-001')->where('lokasi', 'gudang')->sole();
    }

    public function test_kulakan_draft_belum_menambah_stok(): void
    {
        $this->buatKulakan();

        $this->assertSame(10, $this->gudang()->jumlah);
        $this->assertSame('draft', PenerimaanKulakan::sole()->status);
        $this->assertSame(1, PenerimaanKulakan::sole()->items()->count());
    }

    public function test_pengesahan_menambah_stok_layak_dan_mencatat_harga_modal(): void
    {
        $nomor = $this->buatKulakan();

        $this->postJson("/api/v1/kulakan/{$nomor}/sahkan")
            ->assertCreated()
            ->assertJsonPath('data.status', 'disahkan');

        // 18 diterima - 2 rusak = 16 layak
        $this->assertSame(26, $this->gudang()->jumlah);
        $this->assertSame(2, Stok::where('sku', 'BRG-001')->where('lokasi', 'rak')->sole()->jumlah, 'Kulakan tidak boleh menambah rak.');
        $this->assertSame(60000, $this->gudang()->harga_modal);

        $this->assertSame(1, HargaModalRiwayat::count());
        $this->assertSame('masuk', StokMovemen::where('sku', 'BRG-001')->where('lokasi', 'gudang')->sole()->jenis);
    }

    public function test_pengesahan_kedua_idempoten(): void
    {
        $nomor = $this->buatKulakan();

        $this->postJson("/api/v1/kulakan/{$nomor}/sahkan")->assertCreated();
        $this->postJson("/api/v1/kulakan/{$nomor}/sahkan")->assertOk();

        $this->assertSame(26, $this->gudang()->jumlah);
        $this->assertSame(1, StokMovemen::where('lokasi', 'gudang')->count());
    }

    public function test_laporan_persediaan_menghitung_nilai_modal(): void
    {
        $nomor = $this->buatKulakan();
        $this->postJson("/api/v1/kulakan/{$nomor}/sahkan")->assertCreated();

        $this->getJson('/api/v1/laporan/persediaan')
            ->assertOk()
            ->assertJsonPath('data.total_nilai_persediaan', 26 * 60000);
    }

    public function test_barang_rusak_melebihi_diterima_ditolak(): void
    {
        $this->postJson('/api/v1/kulakan', [
            'pemasok' => 'CV Sumber Rejeki', 'tanggal' => '2026-12-12',
            'items' => [['sku' => 'BRG-001', 'jumlah_dipesan' => 5, 'jumlah_diterima' => 2, 'jumlah_rusak' => 3, 'harga_beli' => 1000]],
        ])->assertStatus(422);
    }
}
