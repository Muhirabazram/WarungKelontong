<?php

namespace Tests\Feature;

use App\Models\Pelanggan;
use App\Models\PembayaranPiutang;
use App\Models\Pesanan;
use App\Models\Produk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use App\Http\Middleware\VerifikasiJwt;
use Tests\TestCase;

/** Perbaikan Desember: SKU otomatis, pelanggan, dan mutasi piutang (A1, C1, C2). */
class KasirPerbaikanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifikasiJwt::class);
    }

    // --- A1: SKU otomatis -------------------------------------------------------

    public function test_sku_dibuat_otomatis_dan_berurutan(): void
    {
        Http::fake(['*/api/v1/stok/barang' => Http::response(['data' => ['status' => 'terdaftar']])]);

        $this->postJson('/api/v1/produk', ['nama' => 'Beras', 'harga' => 10000])
            ->assertCreated()->assertJsonPath('data.sku', 'BRG-001');

        $this->postJson('/api/v1/produk', ['nama' => 'Gula', 'harga' => 15000])
            ->assertCreated()->assertJsonPath('data.sku', 'BRG-002');

        $this->assertSame(['BRG-001', 'BRG-002'], Produk::orderBy('sku')->pluck('sku')->all());
    }

    // --- C2: pelanggan ---------------------------------------------------------

    private function pelangganContoh(string $kode = 'CUST-0001', string $nama = 'Bu Ani', string $telepon = '0811'): Pelanggan
    {
        return Pelanggan::create(['kode' => $kode, 'nama' => $nama, 'telepon' => $telepon]);
    }

    private function pesananUtang(Pelanggan $p, int $total = 100000): Pesanan
    {
        return Pesanan::create([
            'kode' => 'POS-UTANG-'.uniqid(), 'sumber' => 'kasir', 'metode_bayar' => 'utang',
            'pelanggan' => $p->nama, 'pelanggan_kode' => $p->kode, 'status' => 'dikonfirmasi',
            'total' => $total, 'terjadi_pada' => now(),
        ]);
    }

    public function test_pelanggan_baru_mendapat_kode_otomatis(): void
    {
        $this->postJson('/api/v1/pelanggan', ['nama' => 'Pak Udin', 'telepon' => '0812'])
            ->assertCreated()
            ->assertJsonPath('data.kode', 'CUST-0001')
            ->assertJsonPath('data.baru', true);
    }

    public function test_nama_sama_tetapi_kode_pelanggan_berbeda(): void
    {
        $this->postJson('/api/v1/pelanggan', ['nama' => 'Budi', 'telepon' => '0811'])->assertCreated();
        $this->postJson('/api/v1/pelanggan', ['nama' => 'Budi', 'telepon' => '0822'])->assertCreated();

        $this->assertSame(2, Pelanggan::where('nama', 'Budi')->count());
        $this->assertNotSame(Pelanggan::all()[0]->kode, Pelanggan::all()[1]->kode);
    }

    public function test_pencarian_nama_menampilkan_kode_telepon_dan_total_hutang(): void
    {
        $p = $this->pelangganContoh();
        $order = $this->pesananUtang($p);
        PembayaranPiutang::create([
            'pesanan_id' => $order->id, 'kode' => 'PAY-1', 'jumlah' => 40000, 'diterima_oleh' => 'kasir1',
        ]);

        $this->getJson('/api/v1/pelanggan?nama=Ani')
            ->assertOk()
            ->assertJsonPath('data.0.kode', 'CUST-0001')
            ->assertJsonPath('data.0.telepon', '0811')
            ->assertJsonPath('data.0.total_piutang', 60000);
    }

    public function test_pelanggan_dapat_diubah_nama_dan_nomernya(): void
    {
        $this->pelangganContoh();

        $this->postJson('/api/v1/pelanggan', ['kode' => 'CUST-0001', 'nama' => 'Bu Ani Baru', 'telepon' => '0899'])
            ->assertOk()
            ->assertJsonPath('data.baru', false);

        $p = Pelanggan::sole();
        $this->assertSame('Bu Ani Baru', $p->nama);
        $this->assertSame('0899', $p->telepon);
    }

    public function test_transaksi_utang_wajib_memakai_kode_pelanggan(): void
    {
        Http::fake(['*/api/v1/stok/alokasi' => Http::response(['data' => ['status' => 'dikonsumsi']])]);

        Produk::create(['sku' => 'BRG-001', 'nama' => 'Beras', 'harga' => 10000, 'stok' => 5]);

        $this->postJson('/api/v1/penjualan', [
            'metode_bayar' => 'utang', 'items' => [['sku' => 'BRG-001', 'jumlah' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors('pelanggan_kode');
    }

    public function test_daftar_pesanan_dapat_disaring_sumber_whatsapp(): void
    {
        Pesanan::create([
            'kode' => 'POS-900', 'sumber' => 'kasir', 'metode_bayar' => 'tunai', 'status' => 'dikonfirmasi',
            'total' => 1000, 'terjadi_pada' => now(),
        ]);
        Pesanan::create([
            'kode' => 'WA-900', 'sumber' => 'whatsapp', 'metode_bayar' => 'tunai', 'status' => 'dikonfirmasi',
            'total' => 2000, 'terjadi_pada' => now(),
        ]);

        $this->getJson('/api/v1/pesanan?sumber=whatsapp')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.kode', 'WA-900');
    }

    public function test_pesanan_whatsapp_yang_diserahkan_dicatat_tunai(): void
    {
        Pesanan::create([
            'kode' => 'WA-801', 'sumber' => 'whatsapp', 'metode_bayar' => 'utang', 'pelanggan' => '628999',
            'status' => 'dikonfirmasi', 'total' => 50000, 'terjadi_pada' => now(),
        ]);

        Http::fake(['*/api/v1/stok/reservasi/selesaikan' => Http::response(['data' => ['status' => 'tidak-ada', 'detail' => []]])]);

        $this->postJson('/api/v1/pesanan/WA-801/serahkan')->assertOk();

        $this->assertSame('tunai', Pesanan::where('kode', 'WA-801')->sole()->metode_bayar);
        $this->assertSame('diserahkan', Pesanan::where('kode', 'WA-801')->sole()->status);
    }

    public function test_akumulasi_hutang_per_pelanggan_menjumlahkan_semua_transaksi(): void
    {
        $p = $this->pelangganContoh();

        $o1 = Pesanan::create([
            'kode' => 'POS-AKUM-1', 'sumber' => 'kasir', 'metode_bayar' => 'utang', 'pelanggan' => $p->nama,
            'pelanggan_kode' => $p->kode, 'status' => 'diserahkan', 'total' => 100000, 'terjadi_pada' => now()->subDays(3),
        ]);
        Pesanan::create([
            'kode' => 'POS-AKUM-2', 'sumber' => 'kasir', 'metode_bayar' => 'utang', 'pelanggan' => $p->nama,
            'pelanggan_kode' => $p->kode, 'status' => 'dikonfirmasi', 'total' => 30000, 'terjadi_pada' => now(),
        ]);
        // Pesanan batal tidak dihitung.
        Pesanan::create([
            'kode' => 'POS-AKUM-3', 'sumber' => 'kasir', 'metode_bayar' => 'utang', 'pelanggan' => $p->nama,
            'pelanggan_kode' => $p->kode, 'status' => 'dibatalkan', 'total' => 50000, 'terjadi_pada' => now(),
        ]);
        PembayaranPiutang::create(['pesanan_id' => $o1->id, 'kode' => 'PAY-AKUM', 'jumlah' => 20000, 'diterima_oleh' => 'kasir1']);

        $this->getJson('/api/v1/piutang/pelanggan')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.pelanggan_kode', 'CUST-0001')
            ->assertJsonPath('data.0.total_hutang', 130000)
            ->assertJsonPath('data.0.total_dibayar', 20000)
            ->assertJsonPath('data.0.sisa', 110000)
            ->assertJsonPath('ringkasan.total_sisa_hutang', 110000);
    }

    // --- C1: mutasi pembayaran piutang ------------------------------------------

    public function test_mutasi_pembayaran_dapat_disaring_nama_kode_dan_tanggal(): void
    {
        $p = $this->pelangganContoh();
        $order = $this->pesananUtang($p);
        PembayaranPiutang::create(['pesanan_id' => $order->id, 'kode' => 'PAY-AAA', 'jumlah' => 40000, 'diterima_oleh' => 'kasir1']);
        PembayaranPiutang::create(['pesanan_id' => $order->id, 'kode' => 'PAY-BBB', 'jumlah' => 10000, 'diterima_oleh' => 'kasir1']);

        $this->getJson('/api/v1/piutang/pembayaran?pelanggan=Ani')
            ->assertOk()
            ->assertJsonPath('ringkasan.total', 50000)
            ->assertJsonPath('ringkasan.jumlah_pembayaran', 2);

        $this->getJson('/api/v1/piutang/pembayaran?kode=PAY-AAA')
            ->assertOk()
            ->assertJsonPath('ringkasan.total', 40000);

        $this->getJson('/api/v1/piutang/pembayaran?kode='.$order->kode)
            ->assertOk()
            ->assertJsonPath('ringkasan.total', 50000);

        $this->getJson('/api/v1/piutang/pembayaran?dari='.now()->addDay()->toDateString())
            ->assertOk()
            ->assertJsonPath('ringkasan.total', 0);
    }
}
