<?php

namespace Tests\Feature;

use App\Models\OutboxMessage;
use App\Models\Pesanan;
use App\Models\Produk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use App\Http\Middleware\VerifikasiJwt;
use Tests\TestCase;

class PenjualanKasirTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Sejak Checkpoint 2: autentikasi diuji tersendiri di AutentikasiTest.
        $this->withoutMiddleware(VerifikasiJwt::class);
    }

    /** Tahap 1: POS meminta alokasi stok ke layanan inventori sebelum menyimpan. */
    private function fakeAlokasiSukses(): void
    {
        Http::fake([
            '*/api/v1/stok/alokasi' => Http::response(['data' => [
                'status' => 'dikonsumsi', 'kode' => 'POS-1', 'sumber' => 'pos',
                'kedaluwarsa_pada' => null, 'detail' => [],
            ]], 200),
            '*/api/v1/stok/reservasi/lepas' => Http::response(['data' => ['status' => 'dikompensasi']], 200),
        ]);
    }

    private function produkContoh(int $stok = 20): void
    {
        Produk::create([
            'sku' => 'BRG-001',
            'nama' => 'Beras Ramas 5 kg',
            'harga' => 72000,
            'stok' => $stok,
        ]);
    }

    public function test_penjualan_tunai_tercatat_dan_event_dimasukkan_ke_outbox(): void
    {
        $this->fakeAlokasiSukses();
        $this->produkContoh(stok: 20);

        $this->postJson('/api/v1/penjualan', [
            'metode_bayar' => 'tunai',
            'items' => [
                ['sku' => 'BRG-001', 'jumlah' => 2],
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('status', 'dikonfirmasi')
            ->assertJsonPath('sumber', 'kasir')
            ->assertJsonPath('total', 144000);

        $pesanan = Pesanan::sole();

        $this->assertStringStartsWith('POS-', $pesanan->kode);
        $this->assertMatchesRegularExpression('/^POS-\d{3}$/', $pesanan->kode);
        $this->assertSame(18, Produk::where('sku', 'BRG-001')->sole()->stok);

        $outbox = OutboxMessage::sole();

        $this->assertSame('TransaksiTercatat', $outbox->event_type);
        $this->assertSame('transaksi.tunai', $outbox->routing_key);
        $this->assertSame('pending', $outbox->status);
        $this->assertSame('tunai', $outbox->payload['metode_bayar']);
        $this->assertSame(144000, $outbox->payload['total']);
        $this->assertTrue($outbox->payload['stok_dialokasikan']);

        // Alokasi POS dikirim ke layanan inventori dengan sumber pos.
        Http::assertSent(fn ($permintaan) => str_contains($permintaan->url(), '/api/v1/stok/alokasi')
            && $permintaan['sumber'] === 'pos'
            && $permintaan['items'][0]['sku'] === 'BRG-001');
    }

    public function test_penjualan_utang_menghasilkan_routing_key_utang(): void
    {
        $this->fakeAlokasiSukses();
        $this->produkContoh(stok: 20);
        $pelanggan = \App\Models\Pelanggan::create(['kode' => 'CUST-0001', 'nama' => 'Pak Udin', 'telepon' => '0812']);

        $this->postJson('/api/v1/penjualan', [
            'pelanggan' => 'Pak Udin',
            'pelanggan_kode' => $pelanggan->kode,
            'metode_bayar' => 'utang',
            'items' => [
                ['sku' => 'BRG-001', 'jumlah' => 1],
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('metode_bayar', 'utang');

        $pesanan = Pesanan::sole();

        $this->assertSame('utang', $pesanan->metode_bayar);
        $this->assertSame('Pak Udin', $pesanan->pelanggan);
        $this->assertSame('CUST-0001', $pesanan->pelanggan_kode);

        $outbox = OutboxMessage::sole();

        $this->assertSame('transaksi.utang', $outbox->routing_key);
        $this->assertSame('Pak Udin', $outbox->payload['pelanggan']);
        $this->assertSame('utang', $outbox->payload['metode_bayar']);
        $this->assertSame('pending', $outbox->status);
    }

    public function test_penjualan_ditolak_bila_inventori_menyatakan_stok_kurang(): void
    {
        $this->produkContoh(stok: 20);

        Http::fake([
            '*/api/v1/stok/alokasi' => Http::response([
                'type' => 'urn:warung-kelontong:masalah:stok-tidak-cukup',
                'title' => 'Stok Tidak Mencukupi',
                'status' => 409,
                'detail' => 'Stok rak tidak mencukupi untuk dialokasikan.',
                'rincian' => [['sku' => 'BRG-001', 'lokasi' => 'rak', 'tersedia' => 1, 'diminta' => 5]],
            ], 409),
        ]);

        $this->postJson('/api/v1/penjualan', [
            'metode_bayar' => 'tunai',
            'items' => [
                ['sku' => 'BRG-001', 'jumlah' => 5],
            ],
        ])
            ->assertStatus(409)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 409)
            ->assertJsonPath('title', 'Stok Rak Tidak Mencukupi')
            ->assertJsonPath('sisa_stok.0.sku', 'BRG-001');

        $this->assertSame(20, Produk::where('sku', 'BRG-001')->sole()->stok);
        $this->assertSame(0, Pesanan::count());
        $this->assertDatabaseCount('outbox_messages', 0);
    }

    public function test_penjualan_ditolak_bila_layanan_inventori_offline(): void
    {
        $this->produkContoh(stok: 20);
        config(['inventory.base_url' => 'http://127.0.0.1:59999']);

        $this->postJson('/api/v1/penjualan', [
            'metode_bayar' => 'tunai',
            'items' => [['sku' => 'BRG-001', 'jumlah' => 1]],
        ])
            ->assertStatus(503)
            ->assertJsonPath('type', 'urn:warung-kelontong:masalah:layanan-tidak-terjangkau');

        $this->assertSame(0, Pesanan::count());
        $this->assertDatabaseCount('outbox_messages', 0);
    }

    public function test_alokasi_dikompensasi_bila_penyimpanan_pesanan_gagal(): void
    {
        $this->fakeAlokasiSukses();
        $this->produkContoh(stok: 20);

        OutboxMessage::creating(function (): void {
            throw new \RuntimeException('outbox rusak (uji)');
        });

        $this->postJson('/api/v1/penjualan', [
            'metode_bayar' => 'tunai',
            'items' => [['sku' => 'BRG-001', 'jumlah' => 1]],
        ])->assertStatus(500);

        // Stok yang sudah dialokasikan dikembalikan lewat endpoint lepas.
        Http::assertSent(fn ($permintaan) => str_contains($permintaan->url(), '/api/v1/stok/reservasi/lepas'));
    }
}
