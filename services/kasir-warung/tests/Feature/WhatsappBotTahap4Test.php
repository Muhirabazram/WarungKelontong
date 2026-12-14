<?php

namespace Tests\Feature;

use App\Models\Pesanan;
use App\Models\Produk;
use App\Models\WhatsappPesan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Tahap 4 Roadmap: webhook WhatsApp, deduplikasi, dan bot pemesanan. */
class WhatsappBotTahap4Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Produk::create(['sku' => 'BRG-001', 'nama' => 'Beras Ramas 5 kg', 'harga' => 72000, 'stok' => 20]);
        Produk::create(['sku' => 'BRG-002', 'nama' => 'Minyak Goreng 1 liter', 'harga' => 18000, 'stok' => 10]);
    }

    /** Palsukan layanan inventori; 409 = stok rak kurang. */
    private function fakeInventori(int $statusAlokasi = 200): void
    {
        Http::fake([
            '*/api/v1/stok/alokasi' => $statusAlokasi === 409
                ? Http::response([
                    'type' => 'urn:warung-kelontong:masalah:stok-tidak-cukup',
                    'title' => 'Stok Tidak Mencukupi', 'status' => 409,
                    'detail' => 'Stok rak tidak mencukupi.', 'rincian' => [],
                ], 409)
                : Http::response(['data' => [
                    'status' => 'direservasi', 'kode' => 'WA-1', 'sumber' => 'whatsapp',
                    'kedaluwarsa_pada' => null, 'detail' => [],
                ]]),
            '*/api/v1/stok/reservasi/lepas' => Http::response(['data' => ['status' => 'dilepas']]),
        ]);
    }

    private function kirim(string $id, string $teks, string $nomor = '628111'): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/webhook/whatsapp', [
            'messages' => [['id' => $id, 'from' => $nomor, 'text' => $teks]],
        ]);
    }

    public function test_verifikasi_webhook_meta_mengembalikan_challenge(): void
    {
        config(['whatsapp.verify_token' => 'rahasia-verifikasi']);

        $this->get('/api/v1/webhook/whatsapp?hub.mode=subscribe&hub.verify_token=rahasia-verifikasi&hub.challenge=12345')
            ->assertOk()
            ->assertSee('12345');

        $this->get('/api/v1/webhook/whatsapp?hub.mode=subscribe&hub.verify_token=salah&hub.challenge=12345')
            ->assertForbidden();
    }

    public function test_webhook_wajib_bertanda_tangan_bila_secret_diisi(): void
    {
        config(['whatsapp.webhook_secret' => 'rahasia-hmac']);
        $bodi = json_encode(['messages' => [['id' => 'm1', 'from' => '628111', 'text' => 'beras 2']]]);

        $this->call('POST', '/api/v1/webhook/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json'], $bodi)
            ->assertStatus(401);

        $tanda = 'sha256='.hash_hmac('sha256', $bodi, 'rahasia-hmac');

        $this->call('POST', '/api/v1/webhook/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => $tanda,
        ], $bodi)->assertOk();
    }

    public function test_bot_membaca_barang_lalu_konfirmasi_membuat_pesanan(): void
    {
        $this->fakeInventori();

        $this->kirim('m1', 'beras 2 dan minyak 1')
            ->assertOk();

        $balasan = WhatsappPesan::where('provider_message_id', 'm1')->sole()->balasan;
        $this->assertStringContainsString('Ringkasan pesanan', $balasan);
        $this->assertStringContainsString('Ketik YA', $balasan);

        $this->kirim('m2', 'YA')->assertOk();

        $pesanan = Pesanan::sole();
        $this->assertSame('whatsapp', $pesanan->sumber);
        $this->assertCount(2, $pesanan->items);
        $this->assertSame(20 - 2, Produk::where('sku', 'BRG-001')->sole()->stok);

        Http::assertSent(fn ($r) => str_contains($r->url(), '/api/v1/stok/alokasi') && $r['sumber'] === 'whatsapp');
    }

    public function test_pesan_duplikat_tidak_diproses_dua_kali(): void
    {
        $this->fakeInventori();

        $this->kirim('m1', 'beras 2')->assertOk();
        $this->kirim('m1', 'beras 2')->assertOk();

        $this->assertSame(1, WhatsappPesan::count());

        $this->kirim('m2', 'YA')->assertOk();
        $this->kirim('m2', 'YA')->assertOk();

        $this->assertSame(1, Pesanan::count());
    }

    public function test_barang_tidak_dikenal_dijawab_sopan(): void
    {
        $this->kirim('m1', 'rokok 1')->assertOk();

        $balasan = WhatsappPesan::sole()->balasan;
        $this->assertStringContainsString('Halo!', $balasan);
        $this->assertSame(0, Pesanan::count());
    }

    public function test_format_gateway_umum_terbaca(): void
    {
        // Format ala Fonnte (sender/message).
        $this->postJson('/api/v1/webhook/whatsapp', [
            'device' => '628111', 'sender' => '628222', 'message' => 'beras 2', 'name' => 'Bu Ani',
        ])->assertOk();

        $this->assertStringContainsString('Ringkasan pesanan', WhatsappPesan::sole()->balasan);

        // Format ala Wablas (phone/message) tanpa id: tetap terdeduplikasi dari isi.
        $isi = ['phone' => '628333', 'message' => 'minyak 1'];
        $this->postJson('/api/v1/webhook/whatsapp', $isi)->assertOk();
        $this->postJson('/api/v1/webhook/whatsapp', $isi)->assertOk();

        $this->assertSame(2, WhatsappPesan::count());
    }

    public function test_payload_fonnte_sungguhan_memakai_field_message(): void
    {
        // Bentuk asli kiriman Fonnte: `text` hanya penanda tipe, isi ada di `message`/`pesan`.
        $this->postJson('/api/v1/webhook/whatsapp', [
            'device' => '08981553741', 'message' => 'Beras 2', 'msgid' => 'ACF4BADEEF529F9B39D1F66C1B0A8AC4',
            'name' => 'kiki', 'pengirim' => '6289657153033', 'pesan' => 'Beras 2',
            'sender' => '6289657153033', 'text' => 'non-button message', 'type' => 'text',
        ])->assertOk();

        $pesan = WhatsappPesan::sole();
        $this->assertSame('ACF4BADEEF529F9B39D1F66C1B0A8AC4', $pesan->provider_message_id);
        $this->assertSame('6289657153033', $pesan->nomor);
        $this->assertStringContainsString('Ringkasan pesanan', $pesan->balasan);
    }

    public function test_driver_fonnte_mengirim_target_dan_message(): void    {
        config([
            'whatsapp.driver' => 'fonnte',
            'whatsapp.kirim_url' => 'https://api.fonnte.com/send',
            'whatsapp.token' => 'token-fonnte',
        ]);
        Http::fake(['https://api.fonnte.com/send' => Http::response(['status' => true])]);

        app(\App\Whatsapp\Pengirim::class)->kirim('628111', 'halo');

        Http::assertSent(fn ($r) => $r->url() === 'https://api.fonnte.com/send'
            && $r['target'] === '628111'
            && $r['message'] === 'halo'
            && $r->hasHeader('Authorization', 'token-fonnte'));
    }

    public function test_konfirmasi_ditolak_bila_stok_rak_kurang(): void
    {
        $this->fakeInventori(409);

        $this->kirim('m1', 'beras 2')->assertOk();
        $this->kirim('m2', 'YA')->assertOk();

        $balasan = WhatsappPesan::where('provider_message_id', 'm2')->sole()->balasan;
        $this->assertStringContainsString('tidak mencukupi', $balasan);
        $this->assertSame(0, Pesanan::count());
    }
}
