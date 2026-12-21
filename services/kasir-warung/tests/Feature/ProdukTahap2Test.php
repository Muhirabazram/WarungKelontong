<?php

namespace Tests\Feature;

use App\Models\Produk;
use App\Models\ProdukHargaRiwayat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use App\Http\Middleware\VerifikasiJwt;
use Tests\TestCase;

/** Tahap 2 Roadmap: CRUD produk, arsip (soft delete), histori harga. */
class ProdukTahap2Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifikasiJwt::class);
    }

    /** Palsukan jawaban layanan inventori untuk pemeriksaan arsip. */
    private function fakeStok(int $rak = 0, int $direservasi = 0): void
    {
        Http::fake([
            '*/api/v1/stok/*' => Http::response(['data' => [
                'sku' => 'BRG-001', 'nama' => 'Beras', 'gudang' => 0, 'rak' => $rak,
                'direservasi' => $direservasi, 'tersedia' => max(0, $rak - $direservasi),
                'stok_minimum' => 0, 'kritis' => false, 'per_lokasi' => [],
            ]]),
        ]);
    }

    private function produk(array $ubah = []): Produk
    {
        return Produk::create(array_merge([
            'sku' => 'BRG-001', 'nama' => 'Beras Ramas 5 kg', 'harga' => 72000, 'stok' => 0,
        ], $ubah));
    }

    public function test_tambah_produk_tidak_menerima_stok_awal_dan_sku_otomatis(): void
    {
        Http::fake(['*/api/v1/stok/barang' => Http::response(['data' => ['status' => 'terdaftar']])]);

        $this->postJson('/api/v1/produk', [
            'sku' => 'SKU-DARI-USER', 'nama' => 'Kecap Manis', 'harga' => 15000, 'stok' => 99,
            'batas_aman_gudang' => 4, 'batas_aman_rak' => 2, 'kapasitas_rak' => 30,
        ])
            ->assertCreated()
            ->assertJsonPath('data.stok', 0)
            ->assertJsonPath('data.aktif', true)
            ->assertJsonPath('data.sku', 'BRG-001');

        $this->assertSame(0, Produk::sole()->stok);
        $this->assertNotSame('SKU-DARI-USER', Produk::sole()->sku);

        // Barang baru didaftarkan ke inventori beserta batas aman & kapasitas rak.
        Http::assertSent(fn ($r) => str_contains($r->url(), '/api/v1/stok/barang')
            && $r['sku'] === 'BRG-001'
            && $r['batas_aman_gudang'] === 4
            && $r['batas_aman_rak'] === 2
            && $r['kapasitas_rak'] === 30);
    }

    public function test_tambah_produk_gagal_bila_inventori_offline(): void
    {
        config(['inventory.base_url' => 'http://127.0.0.1:59999']);

        $this->postJson('/api/v1/produk', ['nama' => 'Kecap', 'harga' => 1000])
            ->assertStatus(503)
            ->assertJsonPath('type', 'urn:warung-kelontong:masalah:layanan-tidak-terjangkau');

        $this->assertSame(0, Produk::count(), 'Produk tidak boleh tertinggal tanpa baris inventori.');
    }

    public function test_ubah_harga_mencatat_histori_dengan_pelaku_dan_alasan(): void
    {
        $this->produk();

        $this->putJson('/api/v1/produk/BRG-001', [
            'harga' => 75000, 'alasan' => 'Harga kulakan naik',
        ])
            ->assertOk()
            ->assertJsonPath('data.harga', 75000);

        $riwayat = ProdukHargaRiwayat::sole();
        $this->assertSame(72000, $riwayat->harga_lama);
        $this->assertSame(75000, $riwayat->harga_baru);
        $this->assertSame('Harga kulakan naik', $riwayat->alasan);
    }

    public function test_ubah_nama_tanpa_harga_tidak_membuat_histori(): void
    {
        $this->produk();

        $this->putJson('/api/v1/produk/BRG-001', ['nama' => 'Beras Premium'])->assertOk();

        $this->assertSame('Beras Premium', Produk::sole()->nama);
        $this->assertSame(0, ProdukHargaRiwayat::count());
    }

    public function test_foto_produk_dapat_diunggah_dan_dihapus(): void
    {
        $this->produk();

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $berkas = \Illuminate\Http\UploadedFile::fake()->createWithContent('beras.png', $png);

        $this->post('/api/v1/produk/BRG-001/gambar', ['gambar' => $berkas])
            ->assertOk()
            ->assertJsonPath('data.sku', 'BRG-001');

        $path = Produk::sole()->gambar;
        $this->assertNotNull($path);
        $this->assertFileExists(public_path($path));

        $this->deleteJson('/api/v1/produk/BRG-001/gambar')
            ->assertOk()
            ->assertJsonPath('data.gambar', null);

        $this->assertNull(Produk::sole()->gambar);
        $this->assertFileDoesNotExist(public_path($path));
    }

    public function test_arsip_tetap_bisa_walau_masih_ada_stok_fisik(): void
    {
        $this->produk();
        $this->fakeStok(rak: 3);

        $this->deleteJson('/api/v1/produk/BRG-001')->assertOk();

        $this->assertSoftDeleted('produk', ['sku' => 'BRG-001']);
    }

    public function test_arsip_ditolak_bila_masih_ada_reservasi_inventori(): void
    {
        $this->produk();

        $this->fakeStok(rak: 2, direservasi: 1);

        $this->deleteJson('/api/v1/produk/BRG-001')->assertStatus(409);

        $this->assertNull(Produk::where('sku', 'BRG-001')->first()?->deleted_at);
    }

    public function test_arsip_berhasil_dan_katalog_tidak_lagi_menampilkannya(): void
    {
        $this->produk();
        $this->fakeStok();

        $this->deleteJson('/api/v1/produk/BRG-001', ['alasan' => 'Tidak dijual lagi'])
            ->assertOk()
            ->assertJsonPath('data.aktif', false)
            ->assertJsonPath('data.alasan_arsip', 'Tidak dijual lagi');

        $this->assertSoftDeleted('produk', ['sku' => 'BRG-001']);

        $this->getJson('/api/v1/produk')->assertOk()->assertJsonPath('data', []);

        // Riwayat tetap dapat dibuka walau produk sudah diarsip.
        $this->getJson('/api/v1/produk/BRG-001/riwayat-harga')->assertOk();
    }
}
