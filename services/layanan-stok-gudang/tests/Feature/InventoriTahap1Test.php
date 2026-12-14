<?php

namespace Tests\Feature;

use App\Gudang\Inventori;
use App\Gudang\PesanTidakValid;
use App\Gudang\StokTidakCukup;
use App\Models\Reservasi;
use App\Models\Stok;
use App\Models\StokMovemen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tahap 1 Roadmap: saldo gudang/rak, transfer, penyesuaian, reservasi,
 * penguncian, dan idempotensi.
 */
class InventoriTahap1Test extends TestCase
{
    use RefreshDatabase;

    private Inventori $inventori;

    protected function setUp(): void
    {
        parent::setUp();
        $this->inventori = app(Inventori::class);

        Stok::create(['sku' => 'BRG-001', 'lokasi' => 'gudang', 'nama' => 'Beras', 'jumlah' => 100, 'stok_minimum' => 10]);
        Stok::create(['sku' => 'BRG-001', 'lokasi' => 'rak', 'nama' => 'Beras', 'jumlah' => 5, 'direservasi' => 0, 'stok_minimum' => 0]);
    }

    private function rak(): Stok
    {
        return Stok::where('sku', 'BRG-001')->where('lokasi', 'rak')->sole();
    }

    private function gudang(): Stok
    {
        return Stok::where('sku', 'BRG-001')->where('lokasi', 'gudang')->sole();
    }

    public function test_barang_masuk_menambah_gudang_dan_mencatat_mutasi(): void
    {
        $hasil = $this->inventori->masuk('BRG-001', 30, 'KULAKAN-001', 'Dari distributor', 'pemilik1');

        $this->assertSame('tercatat', $hasil['status']);
        $this->assertSame(130, $this->gudang()->jumlah);
        $this->assertSame(5, $this->rak()->jumlah, 'Barang masuk tidak boleh menambah rak.');

        $mutasi = StokMovemen::where('referensi', 'KULAKAN-001')->sole();
        $this->assertSame('gudang', $mutasi->lokasi);
        $this->assertSame('masuk', $mutasi->jenis);
        $this->assertSame('pemilik1', $mutasi->dicatat_oleh);
    }

    public function test_barang_masuk_idempoten_berdasarkan_referensi(): void
    {
        $this->inventori->masuk('BRG-001', 30, 'KULAKAN-001', null, null);
        $kedua = $this->inventori->masuk('BRG-001', 30, 'KULAKAN-001', null, null);

        $this->assertSame('duplikat', $kedua['status']);
        $this->assertSame(130, $this->gudang()->jumlah);
        $this->assertSame(1, StokMovemen::count());
    }

    public function test_transfer_memindahkan_gudang_ke_rak_dan_mencatat_dua_mutasi(): void
    {
        $hasil = $this->inventori->transfer('BRG-001', 40, 'TRF-001', 'pemilik1');

        $this->assertSame('tercatat', $hasil['status']);
        $this->assertSame(60, $this->gudang()->jumlah);
        $this->assertSame(45, $this->rak()->jumlah);

        $this->assertSame(2, StokMovemen::where('referensi', 'TRF-001')->count());
        $this->assertTrue(StokMovemen::where('referensi', 'TRF-001')->where('lokasi', 'rak')->where('jenis', 'transfer-masuk')->exists());
    }

    public function test_transfer_yang_sama_tidak_diproses_dua_kali(): void
    {
        $this->inventori->transfer('BRG-001', 40, 'TRF-001', null);
        $kedua = $this->inventori->transfer('BRG-001', 40, 'TRF-001', null);

        $this->assertSame('duplikat', $kedua['status']);
        $this->assertSame(60, $this->gudang()->jumlah);
        $this->assertSame(45, $this->rak()->jumlah);
    }

    public function test_transfer_melebihi_stok_gudang_ditolak_tanpa_perubahan(): void
    {
        try {
            $this->inventori->transfer('BRG-001', 101, 'TRF-002', null);
            $this->fail('Transfer seharusnya ditolak.');
        } catch (StokTidakCukup $e) {
            $this->assertStringContainsString('tidak mencukupi', $e->getMessage());
        }

        $this->assertSame(100, $this->gudang()->jumlah);
        $this->assertSame(5, $this->rak()->jumlah);
        $this->assertSame(0, StokMovemen::count());
    }

    public function test_penyesuaian_wajib_alasan_dan_mengubah_saldo(): void
    {
        $this->expectException(PesanTidakValid::class);
        $this->inventori->penyesuaian('BRG-001', 'rak', 3, '   ', 'OPN-001', null);
    }

    public function test_penyesuaian_mencatat_selisih(): void
    {
        $hasil = $this->inventori->penyesuaian('BRG-001', 'rak', 3, 'Stock opname', 'OPN-001', 'pemilik1');

        $this->assertSame('tercatat', $hasil['status']);
        $this->assertSame(-2, $hasil['selisih']);
        $this->assertSame(3, $this->rak()->jumlah);
        $this->assertSame('keluar', StokMovemen::sole()->arah);
        $this->assertSame('penyesuaian', StokMovemen::sole()->jenis);
    }

    public function test_alokasi_pos_langsung_mengurangi_rak(): void
    {
        $hasil = $this->inventori->alokasi('POS-0001', [['sku' => 'BRG-001', 'jumlah' => 2]], 'pos', null, 'kasir1');

        $this->assertSame('dikonsumsi', $hasil['status']);
        $this->assertSame(3, $this->rak()->jumlah);
        $this->assertSame(100, $this->gudang()->jumlah);
        $this->assertSame('penjualan', StokMovemen::sole()->jenis);
    }

    public function test_alokasi_pos_idempoten_untuk_kode_yang_sama(): void
    {
        $this->inventori->alokasi('POS-0001', [['sku' => 'BRG-001', 'jumlah' => 2]], 'pos', null, null);
        $kedua = $this->inventori->alokasi('POS-0001', [['sku' => 'BRG-001', 'jumlah' => 2]], 'pos', null, null);

        $this->assertSame('duplikat', $kedua['status']);
        $this->assertSame(3, $this->rak()->jumlah);
        $this->assertSame(1, StokMovemen::count());
    }

    public function test_unit_terakhir_hanya_dapat_diambil_satu_transaksi(): void
    {
        $this->inventori->alokasi('POS-A', [['sku' => 'BRG-001', 'jumlah' => 5]], 'pos', null, null);

        $this->expectException(StokTidakCukup::class);
        $this->inventori->alokasi('POS-B', [['sku' => 'BRG-001', 'jumlah' => 1]], 'pos', null, null);
    }

    public function test_pos_tidak_dapat_mengambil_stok_yang_direservasi_whatsapp(): void
    {
        // WhatsApp lebih dulu menahan 4 dari 5 unit.
        $this->inventori->alokasi('WA-0001', [['sku' => 'BRG-001', 'jumlah' => 4]], 'whatsapp', 1800, null);

        try {
            $this->inventori->alokasi('POS-A', [['sku' => 'BRG-001', 'jumlah' => 2]], 'pos', null, null);
            $this->fail('POS seharusnya tidak boleh mengambil stok yang sudah direservasi.');
        } catch (StokTidakCukup $e) {
            $this->assertSame(1, $e->rincian[0]['tersedia']);
        }

        // Sisa 1 unit tetap boleh dijual POS.
        $this->inventori->alokasi('POS-B', [['sku' => 'BRG-001', 'jumlah' => 1]], 'pos', null, null);
        $this->assertSame(4, $this->rak()->jumlah);
        $this->assertSame(4, $this->rak()->direservasi);
    }

    public function test_reservasi_whatsapp_menahan_stok_tanpa_mengubah_fisik(): void
    {
        $hasil = $this->inventori->alokasi('WA-0001', [['sku' => 'BRG-001', 'jumlah' => 4]], 'whatsapp', 1800, null);

        $this->assertSame('direservasi', $hasil['status']);
        $this->assertSame(5, $this->rak()->jumlah);
        $this->assertSame(4, $this->rak()->direservasi);
        $this->assertSame(1, $this->rak()->tersedia());
        $this->assertSame(1, Reservasi::count());
    }

    public function test_reservasi_whatsapp_idempoten_saat_webhook_dikirim_ulang(): void
    {
        $this->inventori->alokasi('WA-0001', [['sku' => 'BRG-001', 'jumlah' => 4]], 'whatsapp', 1800, null);
        $kedua = $this->inventori->alokasi('WA-0001', [['sku' => 'BRG-001', 'jumlah' => 4]], 'whatsapp', 1800, null);

        $this->assertSame('direservasi', $kedua['status']);
        $this->assertSame(4, $this->rak()->direservasi);
        $this->assertSame(1, Reservasi::count());
    }

    public function test_menyelesaikan_reservasi_mengurangi_fisik_dan_reservasi(): void
    {
        $this->inventori->alokasi('WA-0001', [['sku' => 'BRG-001', 'jumlah' => 4]], 'whatsapp', 1800, null);

        $hasil = $this->inventori->selesaikan('WA-0001', 'kasir1');

        $this->assertSame('selesai', $hasil['status']);
        $this->assertSame(1, $this->rak()->jumlah);
        $this->assertSame(0, $this->rak()->direservasi);
        $this->assertSame('selesai', Reservasi::sole()->status);
    }

    public function test_melepas_reservasi_mengembalikan_stok_tersedia(): void
    {
        $this->inventori->alokasi('WA-0001', [['sku' => 'BRG-001', 'jumlah' => 4]], 'whatsapp', 1800, null);

        $hasil = $this->inventori->lepas('WA-0001', 'Pesanan dibatalkan', null);

        $this->assertSame('dilepas', $hasil['status']);
        $this->assertSame(5, $this->rak()->jumlah);
        $this->assertSame(0, $this->rak()->direservasi);
        $this->assertSame('dilepas', Reservasi::sole()->status);
    }

    public function test_reservasi_kedaluwarsa_dilepas_otomatis(): void
    {
        $this->inventori->alokasi('WA-0001', [['sku' => 'BRG-001', 'jumlah' => 4]], 'whatsapp', 30, null);

        $this->travel(31)->seconds();

        $this->assertSame(1, $this->inventori->kedaluwarsakan());
        $this->assertSame(0, $this->rak()->direservasi);
        $this->assertSame('kedaluwarsa', Reservasi::sole()->status);
    }

    public function test_transfer_tanpa_referensi_mendapat_kode_pendek_otomatis(): void    {
        $hasil = $this->inventori->transfer('BRG-001', 5, '', null);

        $this->assertSame('tercatat', $hasil['status']);
        $this->assertMatchesRegularExpression('/^TRF-\d{3}$/', StokMovemen::where('jenis', 'transfer-keluar')->sole()->referensi);
    }

    public function test_serah_terima_setelah_reservasi_kedaluwarsa_tetap_mengurangi_stok(): void
    {
        $this->inventori->alokasi('WA-0001', [['sku' => 'BRG-001', 'jumlah' => 4]], 'whatsapp', 30, null);

        $this->travel(31)->seconds();
        $this->inventori->kedaluwarsakan();

        $this->assertSame(0, $this->rak()->direservasi);

        // Barang tetap diambil pelanggan: stok fisik harus berkurang saat serah terima.
        $hasil = $this->inventori->selesaikan('WA-0001', 'kasir1');

        $this->assertSame('dikonsumsi', $hasil['status']);
        $this->assertSame(1, $this->rak()->jumlah);

        // Memanggil ulang tidak mengurangi dua kali.
        $this->assertSame('sudah-selesai', $this->inventori->selesaikan('WA-0001', null)['status']);
        $this->assertSame(1, $this->rak()->jumlah);
    }

    public function test_kompensasi_pos_mengembalikan_stok_yang_sudah_dikonsumsi(): void    {
        $this->inventori->alokasi('POS-0001', [['sku' => 'BRG-001', 'jumlah' => 2]], 'pos', null, null);
        $this->assertSame(3, $this->rak()->jumlah);

        $hasil = $this->inventori->lepas('POS-0001', 'Gagal menyimpan pesanan', null);

        $this->assertSame('dikompensasi', $hasil['status']);
        $this->assertSame(5, $this->rak()->jumlah);

        // Kompensasi kedua tidak menambah stok lagi.
        $this->inventori->lepas('POS-0001', 'ulang', null);
        $this->assertSame(5, $this->rak()->jumlah);
    }
}
