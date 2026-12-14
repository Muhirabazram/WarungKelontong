<?php

namespace Tests\Feature;

use App\Events\TransaksiTercatat;
use App\Models\OutboxMessage;
use App\Models\Pesanan;
use App\Models\Produk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use App\Http\Middleware\VerifikasiJwt;
use Tests\TestCase;

/**
 * Uji Titik Integrasi 1: WhatsApp Order System -> POS (REST / RPC).
 * Tahap 1: stok rak direservasi lewat layanan inventori sebelum pesanan disimpan.
 */
class PesananWhatsappTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Sejak Checkpoint 2: autentikasi diuji tersendiri di AutentikasiTest.
        $this->withoutMiddleware(VerifikasiJwt::class);
        Event::fake([TransaksiTercatat::class]);
    }

    private function produkContoh(int $stok = 20): void
    {
        Produk::create(['sku' => 'BRG-001', 'nama' => 'Beras Ramas 5 kg', 'harga' => 72000, 'stok' => $stok]);
    }

    private function body(array $ubah = []): array
    {
        return array_merge([
            'kode' => 'WA-0001',
            'pelanggan' => 'Bu Ani',
            'metode_bayar' => 'tunai',
            'items' => [['sku' => 'BRG-001', 'jumlah' => 2]],
        ], $ubah);
    }

    private function fakeAlokasiBerhasil(): void
    {
        Http::fake([
            '*/api/v1/stok/alokasi' => Http::response(['data' => [
                'status' => 'direservasi', 'kode' => 'WA-0001', 'sumber' => 'whatsapp',
                'kedaluwarsa_pada' => '2026-12-12T10:00:00+07:00',
                'detail' => [['sku' => 'BRG-001', 'jumlah' => 2, 'status' => 'aktif']],
            ]], 200),
        ]);
    }

    public function test_pesanan_whatsapp_dikonfirmasi_bila_stok_rak_tersedia(): void
    {
        $this->produkContoh(stok: 20);
        $this->fakeAlokasiBerhasil();

        $this->postJson('/api/v1/pesanan-whatsapp', $this->body())
            ->assertCreated()
            ->assertJsonPath('kode', 'WA-0001')
            ->assertJsonPath('status', 'dikonfirmasi')
            ->assertJsonPath('total', 144000);

        // stok rak di kasir (proyeksi) ikut berkurang dan pesanan tersimpan
        $this->assertSame(18, Produk::where('sku', 'BRG-001')->sole()->stok);
        $this->assertSame(1, Pesanan::count());
        $this->assertSame('whatsapp', Pesanan::sole()->sumber);

        // alokasi benar-benar dipanggil secara sinkron dengan sumber whatsapp
        Http::assertSent(fn ($permintaan) => str_contains($permintaan->url(), '/api/v1/stok/alokasi')
            && $permintaan['sumber'] === 'whatsapp'
            && $permintaan['items'][0]['sku'] === 'BRG-001'
            && $permintaan['items'][0]['jumlah'] === 2);

        $outbox = OutboxMessage::sole();

        $this->assertSame('TransaksiTercatat', $outbox->event_type);
        $this->assertSame('transaksi.tunai', $outbox->routing_key);
        $this->assertSame('pending', $outbox->status);
        $this->assertSame('whatsapp', $outbox->payload['sumber']);
        $this->assertSame(144000, $outbox->payload['total']);
        $this->assertTrue($outbox->payload['stok_dialokasikan']);
    }

    public function test_pesanan_ditolak_bila_stok_rak_tidak_mencukupi(): void
    {
        $this->produkContoh(stok: 20);

        Http::fake([
            '*/api/v1/stok/alokasi' => Http::response([
                'type' => 'urn:warung-kelontong:masalah:stok-tidak-cukup',
                'title' => 'Stok Tidak Mencukupi',
                'status' => 409,
                'detail' => 'Stok rak tidak mencukupi untuk dialokasikan.',
                'rincian' => [['sku' => 'BRG-001', 'lokasi' => 'rak', 'tersedia' => 1, 'diminta' => 2]],
            ], 409),
        ]);

        $this->postJson('/api/v1/pesanan-whatsapp', $this->body())
            ->assertStatus(409)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 409)
            ->assertJsonPath('title', 'Stok Rak Tidak Mencukupi')
            ->assertJsonPath('sisa_stok.0.sku', 'BRG-001');

        $this->assertSame(20, Produk::where('sku', 'BRG-001')->sole()->stok);
        $this->assertSame(0, Pesanan::count());
        Event::assertNotDispatched(TransaksiTercatat::class);
    }

    public function test_layanan_stok_offline_menghasilkan_503(): void
    {
        $this->produkContoh(stok: 20);

        // alamat sengaja ditujukan ke port yang tidak melayani apa pun
        config(['inventory.base_url' => 'http://127.0.0.1:59999']);

        $this->postJson('/api/v1/pesanan-whatsapp', $this->body())
            ->assertStatus(503)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 503)
            ->assertJsonPath('type', 'urn:warung-kelontong:masalah:layanan-tidak-terjangkau')
            ->assertJsonPath('title', 'Layanan Inventori Tidak Terjangkau')
            ->assertJsonStructure(['saran']);

        $this->assertSame(20, Produk::where('sku', 'BRG-001')->sole()->stok);
        $this->assertSame(0, Pesanan::count());
        Event::assertNotDispatched(TransaksiTercatat::class);
    }

    public function test_pesanan_whatsapp_dapat_diserahkan_dan_reservasi_diselesaikan(): void
    {
        $this->produkContoh(stok: 20);
        $this->fakeAlokasiBerhasil();

        $this->postJson('/api/v1/pesanan-whatsapp', $this->body())->assertCreated();

        Http::fake([
            '*/api/v1/stok/reservasi/selesaikan' => Http::response(['data' => [
                'status' => 'selesai', 'kode' => 'WA-0001', 'detail' => [],
            ]], 200),
        ]);

        $this->postJson('/api/v1/pesanan/WA-0001/serahkan')
            ->assertOk()
            ->assertJsonPath('data.status', 'diserahkan');

        Http::assertSent(fn ($permintaan) => str_contains($permintaan->url(), '/api/v1/stok/reservasi/selesaikan')
            && $permintaan['kode'] === 'WA-0001');
    }

    public function test_pesanan_whatsapp_dapat_dibatalkan_dan_reservasi_dilepas(): void
    {
        $this->produkContoh(stok: 20);
        $this->fakeAlokasiBerhasil();

        $this->postJson('/api/v1/pesanan-whatsapp', $this->body())->assertCreated();

        Http::fake([
            '*/api/v1/stok/reservasi/lepas' => Http::response(['data' => [
                'status' => 'dilepas', 'kode' => 'WA-0001', 'detail' => [],
            ]], 200),
        ]);

        $this->postJson('/api/v1/pesanan/WA-0001/batalkan', ['alasan' => 'Pelanggan batal'])
            ->assertOk()
            ->assertJsonPath('data.status', 'dibatalkan')
            ->assertJsonPath('data.alasan_batal', 'Pelanggan batal');

        Http::assertSent(fn ($permintaan) => str_contains($permintaan->url(), '/api/v1/stok/reservasi/lepas'));
    }
}
