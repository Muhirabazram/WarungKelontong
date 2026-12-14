<?php

namespace Tests\Feature;

use App\Models\OutboxMessage;
use App\Models\PembayaranPiutang;
use App\Models\Pesanan;
use App\Models\ShiftKasir;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Http\Middleware\VerifikasiJwt;
use Tests\TestCase;

/** Tahap 3 Roadmap: piutang, cicilan/pelunasan, shift dan tutup kasir. */
class KeuanganTahap3Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifikasiJwt::class);
    }

    private function pesananUtang(string $kode = 'POS-UTANG-1', int $total = 150000, string $pelanggan = 'Pak Udin'): Pesanan
    {
        return Pesanan::create([
            'kode' => $kode, 'sumber' => 'kasir', 'metode_bayar' => 'utang',
            'pelanggan' => $pelanggan, 'status' => 'dikonfirmasi', 'total' => $total,
            'terjadi_pada' => now(),
        ]);
    }

    private function pesananTunai(int $total = 50000): Pesanan
    {
        return Pesanan::create([
            'kode' => 'POS-TUNAI-'.uniqid(), 'sumber' => 'kasir', 'metode_bayar' => 'tunai',
            'status' => 'dikonfirmasi', 'total' => $total, 'terjadi_pada' => now(),
        ]);
    }

    public function test_cicilan_mengurangi_sisa_dan_pelunasan_menjadikan_lunas(): void
    {
        $this->pesananUtang();

        $this->postJson('/api/v1/piutang/POS-UTANG-1/bayar', ['jumlah' => 50000, 'catatan' => 'Cicilan 1'])
            ->assertCreated();

        $this->getJson('/api/v1/piutang/POS-UTANG-1')
            ->assertOk()
            ->assertJsonPath('data.sisa', 100000)
            ->assertJsonPath('data.status', 'sebagian');

        $this->postJson('/api/v1/piutang/POS-UTANG-1/bayar', ['jumlah' => 100000])->assertCreated();

        $this->getJson('/api/v1/piutang/POS-UTANG-1')
            ->assertOk()
            ->assertJsonPath('data.sisa', 0)
            ->assertJsonPath('data.status', 'lunas')
            ->assertJsonCount(2, 'data.pembayaran');
    }

    public function test_pembayaran_melebihi_sisa_ditolak(): void
    {
        $this->pesananUtang();

        $this->postJson('/api/v1/piutang/POS-UTANG-1/bayar', ['jumlah' => 150001])
            ->assertStatus(409)
            ->assertJsonPath('type', 'urn:warung-kelontong:masalah:piutang-tidak-valid');

        $this->assertSame(0, PembayaranPiutang::count());
    }

    public function test_pembayaran_bukan_penjualan_baru_dan_masuk_outbox(): void
    {
        $this->pesananUtang();

        $this->postJson('/api/v1/piutang/POS-UTANG-1/bayar', ['jumlah' => 20000])->assertCreated();

        $this->assertSame(1, Pesanan::count(), 'Pembayaran tidak boleh membuat pesanan baru.');
        $outbox = OutboxMessage::sole();
        $this->assertSame('PembayaranPiutangDiterima', $outbox->event_type);
        $this->assertSame('pembayaran.piutang', $outbox->routing_key);
        $this->assertSame(20000, $outbox->payload['jumlah']);
    }

    public function test_shift_dibuka_ditutup_dan_selisih_kas_dihitung(): void
    {
        $this->postJson('/api/v1/shift/buka', ['modal_awal' => 100000])->assertCreated();

        $this->pesananTunai(50000);
        $this->pesananUtang();
        $this->postJson('/api/v1/piutang/POS-UTANG-1/bayar', ['jumlah' => 30000])->assertCreated();
        $this->postJson('/api/v1/pengeluaran-kas', ['jumlah' => 20000, 'keterangan' => 'Beli plastik'])->assertCreated();

        $nomor = ShiftKasir::sole()->nomor;

        $this->getJson('/api/v1/shift/aktif')
            ->assertOk()
            ->assertJsonPath('data.kas_diharapkan', 160000); // 100.000 + 50.000 + 30.000 - 20.000

        $this->postJson("/api/v1/shift/{$nomor}/tutup", ['kas_fisik' => 155000, 'catatan' => 'Kurang 5rb'])
            ->assertOk()
            ->assertJsonPath('data.kas_diharapkan', 160000)
            ->assertJsonPath('data.selisih', -5000)
            ->assertJsonPath('data.status', 'ditutup');

        $this->postJson("/api/v1/shift/{$nomor}/setujui", [])
            ->assertOk()
            ->assertJsonPath('data.status', 'disetujui');
    }

    public function test_tidak_bisa_membuka_dua_shift_sekaligus(): void
    {
        $this->postJson('/api/v1/shift/buka', ['modal_awal' => 0])->assertCreated();
        $this->postJson('/api/v1/shift/buka', ['modal_awal' => 0])->assertStatus(409);
    }

    public function test_pesanan_utang_yang_dibatalkan_tidak_menjadi_piutang_dan_tidak_bisa_dibayar(): void
    {
        $pesanan = $this->pesananUtang('POS-UTANG-BATAL');
        $pesanan->update(['status' => 'dibatalkan', 'dibatalkan_pada' => now()]);

        $this->getJson('/api/v1/piutang')->assertOk()->assertJsonCount(0, 'data');

        $this->postJson('/api/v1/piutang/POS-UTANG-BATAL/bayar', ['jumlah' => 1000])
            ->assertStatus(409)
            ->assertJsonPath('title', 'Pesanan Sudah Dibatalkan');
    }

    public function test_pesanan_dengan_pembayaran_tidak_dapat_dibatalkan(): void
    {
        $this->pesananUtang('POS-UTANG-BAYAR');
        $this->postJson('/api/v1/piutang/POS-UTANG-BAYAR/bayar', ['jumlah' => 1000])->assertCreated();

        $this->postJson('/api/v1/pesanan/POS-UTANG-BAYAR/batalkan', ['alasan' => 'uji'])
            ->assertStatus(409)
            ->assertJsonPath('title', 'Pesanan Tidak Dapat Dibatalkan');
    }
}
